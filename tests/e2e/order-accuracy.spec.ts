import { test, expect } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { capturedMail, mailCapture, wpCli } from './utils/debug-log';

// Accuracy (QUALITY §9, SPEC §8 F3): a known order is placed, then the admin box and the store's New order
// email are compared with the order as WooCommerce reads it (wc_get_order()->get_meta()), not with our own functions.
const PASSWORD = 'Passw0rd!perfcsa';
const NUMBER = '123-ABC';

test.describe( 'Accuracy of the order box and the New order email', () => {
	let checkoutUrl: string;
	let productId: number;
	let login: string;

	test.beforeAll( async ( {}, testInfo ) => {
		const requestUtils = await RequestUtils.setup( {
			baseURL: testInfo.project.use.baseURL,
			user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
		} );
		const product = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Accuracy widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );
		await requestUtils.rest( { method: 'PUT', path: '/wc/v3/payment_gateways/cod', data: { enabled: true } } );
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Accuracy checkout' } } );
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
			data: { title: 'Accuracy checkout', status: 'publish', content: '<!-- wp:woocommerce/checkout -->\n<div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"></div>\n<!-- /wp:woocommerce/checkout -->' },
		} );
		checkoutUrl = page.link;
		login = `accuracy${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} );
		mailCapture( 'on' );
	} );

	test.afterAll( () => mailCapture( 'off' ) );

	test( 'the admin box and the New order email match the order', async ( { page, browser } ) => {
		await submitLoginForm( page, login, PASSWORD );
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( checkoutUrl );

		const fill = async ( label: string, value: string ) => page.getByLabel( label, { exact: true } ).first().fill( value );
		await fill( 'First name', 'Test' );
		await fill( 'Last name', 'Buyer' );
		await fill( 'Address', '1 Main Street' );
		await fill( 'City', 'Los Angeles' );
		await fill( 'ZIP Code', '90210' );
		await fill( 'Phone (optional)', '5555550100' ).catch( () => {} );

		await page.locator( 'input[value^="perfcsa_account:"]' ).check();
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'ups' );
		await page.getByLabel( 'Carrier account number' ).fill( NUMBER );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		const orderId = new URL( page.url() ).pathname.match( /order-received\/(\d+)/ )![ 1 ];

		// Source of truth: the order as WooCommerce reads it.
		const read = ( key: string ) =>
			wpCli( `eval 'echo wc_get_order( ${ Number( orderId ) } )->get_meta( "${ key }" );'` ).trim();
		const carrier = read( '_perfcsa_carrier' );
		const carrierName = read( '_perfcsa_carrier_name' );
		const number = read( '_perfcsa_account_number' );
		expect( carrier, 'order meta: carrier' ).toBe( 'ups' );
		expect( carrierName, 'order meta: carrier name' ).toBe( 'UPS' );
		expect( number, 'order meta: account number' ).toBe( NUMBER );

		// Admin box: claim "the box shows the carrier's name and the number of the order".
		const admin = await browser.newContext( { storageState: process.env.STORAGE_STATE_PATH } );
		const adminPage = await admin.newPage();
		await adminPage.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
		if ( ! ( await adminPage.locator( '#perfcsa-order-screen' ).count() ) ) {
			await adminPage.goto( `/wp-admin/post.php?post=${ orderId }&action=edit` );
		}
		const box = adminPage.locator( '#perfcsa-order-screen' );
		await expect( box.locator( 'h2, h3' ).first() ).toContainText( 'Customer shipping account' );
		await expect( box.getByLabel( 'Carrier', { exact: true } ).locator( 'option:checked' ) ).toHaveText( carrierName );
		await expect( box.getByLabel( 'Carrier account number' ) ).toHaveValue( number );
		await expect( box.locator( `input[value="${ number }"]` ), 'the number once in the box' ).toHaveCount( 1 );
		// Once on the whole screen, not only in our box: WooCommerce's own copy of the field must not show (SPEC §8 F3).
		// Input values are not text, so count in the markup.
		const screenHtml = await adminPage.locator( '#wpbody-content' ).innerHTML();
		expect( screenHtml.split( number ).length - 1, 'the number once on the order screen' ).toBe( 1 );
		await admin.close();

		// Emails: claim "the New order email has the line once; the customer's email has neither carrier nor number".
		await expect.poll( () => capturedMail().some( ( m ) => /new order/i.test( m.subject ) ), { timeout: 20_000 } ).toBe( true );
		const mails = capturedMail();
		const newOrder = mails.filter( ( m ) => /new order/i.test( m.subject ) );
		expect( newOrder ).toHaveLength( 1 );
		const text = newOrder[ 0 ].message.replace( /<[^>]+>/g, ' ' ).replace( /&#0?39;|&rsquo;|&#8217;/g, "'" ).replace( /\s+/g, ' ' );
		const line = `Ship on customer's account: ${ carrierName }, account ${ number }`;
		expect( text.split( line ).length - 1, 'the line, once' ).toBe( 1 );

		const customerMail = mails.filter( ( m ) => m.to.includes( `${ login }@example.com` ) );
		expect( customerMail.length, 'the customer got an email' ).toBeGreaterThan( 0 );
		for ( const mail of customerMail ) {
			expect( mail.message ).not.toContain( number );
			expect( mail.message ).not.toContain( 'Ship on customer' );
			expect( mail.message ).not.toContain( 'UPS' );
		}
	} );
} );
