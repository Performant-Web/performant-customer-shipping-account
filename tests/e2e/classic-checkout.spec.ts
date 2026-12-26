import { test, expect, type Page, type TestInfo } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// The shortcode checkout's carrier fields (SPEC §8 F2, §9): hidden until our method is chosen, required then,
// saved with the order, and dropped when the customer switches to another method.
const PASSWORD = 'Passw0rd!perfcsa';
const LOGIN = 'perfcsa-classic';
const EMAIL = 'perfcsa-classic@example.com';
const ACCOUNT_KEYS = [ '_perfcsa_carrier', '_perfcsa_carrier_name', '_perfcsa_account_number' ];

function adminRequests( testInfo: TestInfo ) {
	return RequestUtils.setup( {
		baseURL: testInfo.project.use.baseURL,
		user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
	} );
}

test.describe( 'Classic checkout fields', () => {
	let checkoutUrl: string;
	let productId: number;
	let admin: RequestUtils;

	test.beforeAll( async ( {}, testInfo ) => {
		// One admin client for the whole file: each setup logs in again, which is slow on the dev stack.
		const requestUtils = await adminRequests( testInfo );
		admin = requestUtils;
		const product = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Classic widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		await requestUtils.rest( { method: 'PUT', path: '/wc/v3/payment_gateways/cod', data: { enabled: true } } );
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Classic checkout' } } );
		await requestUtils.rest( {
			method: 'PUT',
			path: `/wc/v3/shipping/zones/${ zone.id }/locations`,
			data: [ { code: 'US', type: 'country' } ],
		} );
		await requestUtils.rest( { method: 'POST', path: `/wc/v3/shipping/zones/${ zone.id }/methods`, data: { method_id: 'flat_rate', settings: { cost: '5' } } } );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wc/v3/shipping/zones/${ zone.id }/methods`,
			data: { method_id: 'perfcsa_account', settings: { title: 'My carrier account', mode: 'roles', roles: [ 'customer' ] } },
		} );
		const page = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Classic checkout', status: 'publish', content: '[woocommerce_checkout]' },
		} );
		checkoutUrl = page.link;

		// A fixed customer, created only when missing, so reruns use the same user.
		const found = await requestUtils.rest< any[] >( { method: 'GET', path: `/wp/v2/users?search=${ LOGIN }` } );
		if ( ! found.some( ( user ) => user.slug === LOGIN ) ) {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/users',
				data: { username: LOGIN, email: EMAIL, password: PASSWORD, roles: [ 'customer' ] },
			} );
		}
	} );

	async function openCheckout( page: Page ) {
		await submitLoginForm( page, LOGIN, PASSWORD );
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( checkoutUrl );
		const set = async ( id: string, value: string ) => page.locator( id ).fill( value );
		// A store that sells to one country prints the country as text, not as a select: then there is nothing to choose.
		const country = page.locator( '#billing_country' );
		if ( ( await country.evaluate( ( el ) => el.tagName ) ) === 'SELECT' ) {
			await country.selectOption( 'US' );
		}
		await set( '#billing_first_name', 'Test' );
		await set( '#billing_last_name', 'Buyer' );
		await set( '#billing_address_1', '1 Main Street' );
		await set( '#billing_city', 'Los Angeles' );
		await page.locator( '#billing_state' ).selectOption( 'CA' );
		await set( '#billing_postcode', '90210' );
		await set( '#billing_phone', '5555550100' );
		await set( '#billing_email', EMAIL );
		await expect( page.locator( 'input[name^="shipping_method"]' ).first() ).toBeAttached();
		await page.locator( '#payment_method_cod' ).check();
	}

	// The account fields the placed order holds, read as the admin through the REST API.
	async function placedAccountMeta( page: Page ): Promise< Record< string, string > > {
		const id = page.url().match( /order-received\/(\d+)/ )?.[ 1 ];
		if ( ! id ) {
			throw new Error( `No order-received page at ${ page.url() }` );
		}
		const order = await admin.rest< any >( { method: 'GET', path: `/wc/v3/orders/${ id }` } );
		return Object.fromEntries(
			( order.meta_data as { key: string; value: string }[] )
				.filter( ( meta ) => ACCOUNT_KEYS.includes( meta.key ) )
				.map( ( meta ) => [ meta.key, String( meta.value ) ] )
		);
	}

	const ours = ( page: Page ) => page.locator( 'input[value^="perfcsa_account:"]' );
	const flat = ( page: Page ) => page.locator( 'input[value^="flat_rate:"]' );

	test( 'hidden until our method is chosen; required; places with a carrier and number', async ( { page } ) => {
		await openCheckout( page );
		await flat( page ).check();
		await expect( page.locator( '#perfcsa_account_number' ) ).toBeHidden();

		await ours( page ).check();
		await expect( page.locator( '#perfcsa_account_number' ) ).toBeVisible();
		await expect( page.locator( '#perfcsa_carrier_name' ) ).toBeHidden();

		await page.locator( '#place_order' ).click();
		await expect( page.locator( '.woocommerce-NoticeGroup-checkout' ) ).toContainText( 'Enter your carrier account number.' );

		await page.locator( '#perfcsa_carrier' ).selectOption( 'ups' );
		await page.locator( '#perfcsa_account_number' ).fill( '123-ABC' );
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( await placedAccountMeta( page ) ).toEqual( {
			_perfcsa_carrier: 'ups',
			_perfcsa_carrier_name: 'UPS',
			_perfcsa_account_number: '123-ABC',
		} );
	} );

	test( 'switching to Flat rate places the order without the account', async ( { page } ) => {
		await openCheckout( page );
		await ours( page ).check();
		await page.locator( '#perfcsa_carrier' ).selectOption( 'ups' );
		await page.locator( '#perfcsa_account_number' ).fill( '123-ABC' );
		await flat( page ).check();
		await expect( page.locator( '#perfcsa_account_number' ) ).toBeHidden();
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( await placedAccountMeta( page ) ).toEqual( {} );
	} );
} );
