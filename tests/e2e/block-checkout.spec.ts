import { test, expect, type Page } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// The Checkout block's carrier fields (SPEC §8 F2, §9): hidden until our method is chosen, then placed with the order.
const PASSWORD = 'Passw0rd!perfcsa';

test.describe( 'Block checkout fields', () => {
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
			data: { name: 'Block widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		await requestUtils.rest( { method: 'PUT', path: '/wc/v3/payment_gateways/cod', data: { enabled: true } } );
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Block checkout' } } );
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
			data: { title: 'Block checkout', status: 'publish', content: '<!-- wp:woocommerce/checkout -->\n<div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"></div>\n<!-- /wp:woocommerce/checkout -->' },
		} );
		checkoutUrl = page.link;
		login = `block${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} );
	} );

	test( 'hidden until our method is chosen; places with a carrier and number; no script of ours', async ( { page } ) => {
		const scripts: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.url().includes( 'performant-customer-shipping-account/' ) && r.url().includes( '.js' ) ) {
				scripts.push( r.url() );
			}
		} );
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

		const ours = page.locator( 'input[value^="perfcsa_account:"]' );
		const flat = page.locator( 'input[value^="flat_rate:"]' );
		const number = page.getByLabel( 'Carrier account number' );
		await flat.check();
		await expect( number ).toBeHidden();

		await ours.check();
		await expect( number ).toBeVisible();
		await expect( page.getByLabel( 'Carrier name' ) ).toBeHidden();
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'other' );
		await expect( page.getByLabel( 'Carrier name' ) ).toBeVisible();
		await page.getByLabel( 'Carrier name' ).fill( 'Acme Freight' );
		await number.fill( '123-ABC' );

		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		expect( scripts ).toEqual( [] );
	} );
} );
