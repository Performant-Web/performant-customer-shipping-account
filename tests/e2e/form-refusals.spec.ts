import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type Page } from '@playwright/test';
import { submitLoginForm } from './utils/login';
import { wpCli } from './utils/debug-log';

// QUALITY §9 item 4, SPEC §9 "Routes that carry our data": the two forms of ours that post through WooCommerce's
// save hooks (not REST, admin-ajax or admin-post, so tests/e2e/org/security.spec.ts cannot see them) refuse
// anonymous users, a subscriber, a customer and a missing or wrong nonce, and nothing changes.
// FORMS must list every save hook of ours. tests/phpunit/FormsListTest.php fails when src/ has another,
// until it is added here with its refusals.
const FORMS = [ 'woocommerce_process_shop_order_meta', 'woocommerce_update_options_shipping_*' ];
const PASSWORD = 'Passw0rd!perfcsa';
const ORDER_NOTE = 'Customer shipping account changed.';
const SETTINGS_PATH = '/wp-admin/admin.php?page=wc-settings&tab=shipping&section=perfcsa';

type Fields = Record< string, string >;

/** The form's fields as the browser would send them. */
async function formFields( page: Page, selector: string ): Promise< Fields > {
	return page.locator( selector ).first().evaluate( ( el ) => {
		const out: Record< string, string > = {};
		const form = el.closest( 'form' ) as HTMLFormElement;
		out.__action = new URL( form.getAttribute( 'action' ) || location.href, location.href ).href; // An input named action shadows form.action.
		for ( const [ key, value ] of new FormData( form ).entries() ) {
			if ( typeof value === 'string' ) {
				out[ key ] = value;
			}
		}
		return out;
	} );
}

test.describe( 'Form refusals', () => {
	let orderId: number;
	let adminFields: Fields;
	let settingsFields: Fields;
	const logins: Record< string, string > = {};
	const contexts: Record< string, BrowserContext > = {};

	const orderState = () =>
		wpCli(
			`eval '$o = wc_get_order( ${ orderId } ); echo wp_json_encode( array( $o->get_meta( "_perfcsa_carrier" ), $o->get_meta( "_perfcsa_carrier_name" ), $o->get_meta( "_perfcsa_account_number" ), array_map( function ( $n ) { return $n->content; }, wc_get_order_notes( array( "order_id" => ${ orderId } ) ) ) ) );'`
		).trim();
	const settingsState = () =>
		wpCli( `eval 'echo wp_json_encode( array( get_option( "perfcsa_carriers" ), get_option( "perfcsa_remove_order_data" ) ) );'` ).trim();

	async function signedIn( browser: Browser, role: string ): Promise< BrowserContext > {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, logins[ role ], PASSWORD );
		await page.close();
		return context;
	}

	test.beforeAll( async ( { browser } ) => {
		wpCli( 'plugin activate woocommerce' );
		const stamp = Date.now();
		for ( const role of [ 'subscriber', 'customer' ] ) {
			logins[ role ] = `formref-${ role }-${ stamp }`;
			wpCli( `user create ${ logins[ role ] } ${ logins[ role ] }@example.com --role=${ role } --user_pass=${ PASSWORD }` );
		}
		const php =
			'$o = new WC_Order(); $i = new WC_Order_Item_Shipping(); $i->set_method_id( "perfcsa_account" ); $o->add_item( $i ); ' +
			'$o->update_meta_data( "_perfcsa_carrier", "ups" ); $o->update_meta_data( "_perfcsa_carrier_name", "UPS" ); ' +
			'$o->update_meta_data( "_perfcsa_account_number", "123-ABC" ); $o->save(); echo "ID:" . $o->get_id();';
		orderId = Number( wpCli( `eval '${ php }'` ).match( /ID:(\d+)/ )?.[ 1 ] );
		expect( orderId, 'the order was made' ).toBeGreaterThan( 0 );

		const admin = await browser.newContext( { storageState: process.env.STORAGE_STATE_PATH } );
		const page = await admin.newPage();
		await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
		if ( ! ( await page.locator( '#perfcsa-order-screen' ).count() ) ) {
			await page.goto( `/wp-admin/post.php?post=${ orderId }&action=edit` );
		}
		adminFields = await formFields( page, '#perfcsa-order-screen' );
		await page.goto( SETTINGS_PATH );
		settingsFields = await formFields( page, '#mainform input[name^="perfcsa_carrier_rows"]' );
		await admin.close();
		for ( const role of [ 'subscriber', 'customer' ] ) {
			contexts[ role ] = await signedIn( browser, role );
		}
		contexts.anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		contexts.admin = await browser.newContext( { storageState: process.env.STORAGE_STATE_PATH } );
	} );

	test.afterAll( async () => {
		for ( const context of Object.values( contexts ) ) {
			await context.close();
		}
	} );

	test( 'name the forms this spec checks', () => {
		expect( FORMS ).toHaveLength( 2 );
	} );

	const orderChanges: Fields = { perfcsa_carrier: 'fedex', perfcsa_carrier_name: 'Changed', perfcsa_account_number: '999-ZZZ' };
	const orderCases: [ string, string, ( f: Fields ) => Fields ][] = [
		[ 'anonymous', 'anonymous', ( f ) => f ],
		[ 'subscriber', 'subscriber', ( f ) => f ],
		[ 'customer', 'customer', ( f ) => f ],
		[ 'the administrator with no nonce', 'admin', ( { perfcsa_order_screen_nonce: _n, ...rest } ) => rest ],
		[ 'the administrator with a wrong nonce', 'admin', ( f ) => ( { ...f, perfcsa_order_screen_nonce: 'abc1234567' } ) ],
	];
	for ( const [ label, who, shape ] of orderCases ) {
		test( `order screen save by ${ label } changes nothing`, async () => {
			const before = orderState();
			const request: APIRequestContext = contexts[ who ].request;
			const { __action: url, ...fields } = adminFields;
			await request.post( url, { form: shape( { ...fields, ...orderChanges } ), maxRedirects: 0, failOnStatusCode: false } );
			const after = orderState();
			expect( after, 'order meta and notes' ).toBe( before );
			expect( after ).not.toContain( ORDER_NOTE );
		} );
	}

	const settingsChanges: Fields = {
		'perfcsa_carrier_rows[0][key]': '',
		'perfcsa_carrier_rows[0][name]': 'Changed carrier',
		'perfcsa_carrier_rows[0][enabled]': '1',
		perfcsa_remove_order_data: '1',
		save: 'Save changes',
	};
	const settingsCases: [ string, string, boolean ][] = [
		[ 'anonymous', 'anonymous', true ],
		[ 'subscriber', 'subscriber', true ],
		[ 'customer', 'customer', true ],
		[ 'the administrator without the settings nonce', 'admin', false ],
	];
	for ( const [ label, who, keepNonce ] of settingsCases ) {
		test( `carrier settings save by ${ label } changes nothing`, async () => {
			const before = settingsState();
			const { __action: _a, ...base } = settingsFields;
			const fields: Fields = { ...base, ...settingsChanges };
			if ( ! keepNonce ) {
				delete fields._wpnonce;
			} else {
				fields._wpnonce = settingsFields._wpnonce ?? 'abc1234567';
			}
			await contexts[ who ].request.post( SETTINGS_PATH, { form: fields, maxRedirects: 0, failOnStatusCode: false } );
			expect( settingsState(), 'perfcsa_carriers and perfcsa_remove_order_data' ).toBe( before );
		} );
	}
} );
