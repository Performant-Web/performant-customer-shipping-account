import { test, expect, type Page } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// The shortcode checkout's carrier fields (SPEC §8 F2, §9): hidden until our method is chosen, required then,
// saved with the order, and dropped when the customer switches to another method.
const PASSWORD = 'Passw0rd!perfcsa';

test.describe( 'Classic checkout fields', () => {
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
		login = `classic${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} );
	} );

	async function openCheckout( page: Page ) {
		await submitLoginForm( page, login, PASSWORD );
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( checkoutUrl );
		const set = async ( id: string, value: string ) => page.locator( id ).fill( value );
		await page.locator( '#billing_country' ).selectOption( 'US' ).catch( () => {} );
		await set( '#billing_first_name', 'Test' );
		await set( '#billing_last_name', 'Buyer' );
		await set( '#billing_address_1', '1 Main Street' );
		await set( '#billing_city', 'Los Angeles' );
		await page.locator( '#billing_state' ).selectOption( 'CA' );
		await set( '#billing_postcode', '90210' );
		await set( '#billing_phone', '5555550100' );
		await set( '#billing_email', `${ login }@example.com` );
		await expect( page.locator( 'input[name^="shipping_method"]' ).first() ).toBeAttached();
		await page.locator( '#payment_method_cod' ).check();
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
		await expect( page.locator( 'body' ) ).not.toContainText( '123-ABC' );
	} );
} );
