import { test, expect } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// The carrier account line (SPEC §8 F3): once on the order-received page and My Account order view, not for another customer.
const PASSWORD = 'Passw0rd!perfcsa';

test.describe( 'Display of the carrier account', () => {
	let checkoutUrl: string;
	let productId: number;
	let login: string;
	let otherLogin: string;

	test.beforeAll( async ( {}, testInfo ) => {
		const requestUtils = await RequestUtils.setup( {
			baseURL: testInfo.project.use.baseURL,
			user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
		} );
		const product = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Display widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		// Without this, WooCommerce's coming-soon page replaces the order pages for customers.
		await requestUtils.rest( { method: 'PUT', path: '/wc-admin/options', data: { woocommerce_coming_soon: 'no' } } );
		await requestUtils.rest( { method: 'PUT', path: '/wc/v3/payment_gateways/cod', data: { enabled: true } } );
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Display checkout' } } );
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
			data: { title: 'Display checkout', status: 'publish', content: '<!-- wp:woocommerce/checkout -->\n<div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"></div>\n<!-- /wp:woocommerce/checkout -->' },
		} );
		checkoutUrl = page.link;
		login = `display${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} );
		otherLogin = `other${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: otherLogin, email: `${ otherLogin }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} );
	} );

	test( 'the line shows once for the buyer, and not for another customer', async ( { page, browser } ) => {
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
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'other' );
		await page.getByLabel( 'Carrier name' ).fill( 'Acme Freight' );
		await page.getByLabel( 'Carrier account number' ).fill( '123-ABC' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );

		// WordPress prints the apostrophe curly.
		const line = /Ship on customer['’]s account: Acme Freight, account 123-ABC/;
		await expect( page.getByText( line ) ).toHaveCount( 1 );
		await expect( page.getByText( '123-ABC' ) ).toHaveCount( 1 );

		const orderId = new URL( page.url() ).pathname.match( /order-received\/(\d+)/ )![ 1 ];
		await page.goto( `/my-account/view-order/${ orderId }/` );
		await expect( page.getByText( line ) ).toHaveCount( 1 );
		await expect( page.getByText( '123-ABC' ) ).toHaveCount( 1 );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const other = await context.newPage();
		await submitLoginForm( other, otherLogin, PASSWORD );
		await other.goto( `/my-account/view-order/${ orderId }/` );
		await expect( other.getByText( '123-ABC' ) ).toHaveCount( 0 );
		await context.close();
	} );
} );
