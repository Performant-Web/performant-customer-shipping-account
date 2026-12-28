import { test, expect, type Page } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// The Checkout block's carrier fields (SPEC §8 F2, §9): hidden until our method is chosen, then placed with the order.
const PASSWORD = 'Passw0rd!perfcsa';
const LOGIN = 'perfcsa-block-customer';
const OUR_KEY = /^(_perfcsa_|_wc_other\/performant-csa\/)/;
const ACCOUNT_KEY = /^_perfcsa_/;

test.describe( 'Block checkout fields', () => {
	let checkoutUrl: string;
	let productId: number;
	let customerId: number;
	let admin: RequestUtils;

	test.beforeAll( async ( {}, testInfo ) => {
		const requestUtils = await RequestUtils.setup( {
			baseURL: testInfo.project.use.baseURL,
			user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
		} );
		admin = requestUtils;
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
		// A fixed customer, created only when missing, so reruns use the same user.
		const found = await requestUtils.rest< any[] >( { method: 'GET', path: `/wp/v2/users?search=${ LOGIN }` } );
		const existing = found.find( ( user ) => user.slug === LOGIN );
		const customer = existing ?? ( await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: LOGIN, email: `${ LOGIN }@example.com`, password: PASSWORD, roles: [ 'customer' ] },
		} ) );
		customerId = customer.id;
	} );

	async function fillAddress( page: Page ) {
		// The customer's first order saves the address, and the block then shows it collapsed: fill only what is open.
		await expect( page.getByRole( 'button', { name: 'Place Order' } ) ).toBeVisible();
		const fill = async ( label: string, value: string ) => {
			const field = page.getByLabel( label, { exact: true } ).first();
			if ( await field.isVisible() ) {
				await field.fill( value );
			}
		};
		await fill( 'First name', 'Test' );
		await fill( 'Last name', 'Buyer' );
		await fill( 'Address', '1 Main Street' );
		await fill( 'City', 'Los Angeles' );
		await fill( 'ZIP Code', '90210' );
		await fill( 'Phone (optional)', '5555550100' );
	}

	async function openCheckout( page: Page ) {
		await submitLoginForm( page, LOGIN, PASSWORD );
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( checkoutUrl );
		await fillAddress( page );
	}

	// The block saves a chosen rate in a delayed background request and applies its reply when it lands. Wait for
	// that reply before the next action, or a late one puts the old rate back over a click that followed it.
	async function chooseRate( page: Page, idPrefix: string ) {
		const saved = page.waitForResponse(
			( response ) =>
				response.request().method() === 'POST' &&
				decodeURIComponent( response.url() ).includes( '/wc/store/v1/batch' ) &&
				( response.request().postData() ?? '' ).includes( `"rate_id":"${ idPrefix }` )
		);
		await page.locator( `input[value^="${ idPrefix }"]` ).check();
		await saved;
	}

	// The account keys the placed order holds, read as the admin through the REST API.
	async function placedMeta( page: Page, keys: RegExp ): Promise< Record< string, string > > {
		const id = page.url().match( /order-received\/(\d+)/ )?.[ 1 ];
		if ( ! id ) {
			throw new Error( `No order-received page at ${ page.url() }` );
		}
		const order = await admin.rest< any >( { method: 'GET', path: `/wc/v3/orders/${ id }` } );
		return Object.fromEntries(
			( order.meta_data as { key: string; value: unknown }[] )
				.filter( ( meta ) => keys.test( meta.key ) )
				.map( ( meta ) => [ meta.key, String( meta.value ) ] )
		);
	}

	async function placedOrderCount(): Promise< number > {
		const orders = await admin.rest< any[] >( { method: 'GET', path: `/wc/v3/orders?customer=${ customerId }&status=any&per_page=100` } );
		return orders.filter( ( order ) => order.status !== 'checkout-draft' ).length;
	}

	test( 'hidden until our method is chosen; places with a carrier and number; no script of ours', async ( { page } ) => {
		const scripts: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.url().includes( 'performant-customer-shipping-account/' ) && r.url().includes( '.js' ) ) {
				scripts.push( r.url() );
			}
		} );
		await openCheckout( page );

		const flat = page.locator( 'input[value^="flat_rate:"]' );
		const number = page.getByLabel( 'Carrier account number' );
		await flat.check();
		await expect( number ).toBeHidden();

		await chooseRate( page, 'perfcsa_account:' );
		await expect( number ).toBeVisible();
		await expect( page.getByLabel( 'Carrier name' ) ).toBeHidden();
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'other' );
		await expect( page.getByLabel( 'Carrier name' ) ).toBeVisible();
		await page.getByLabel( 'Carrier name' ).fill( 'Acme Freight' );
		await number.fill( '123-ABC' );

		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		expect( scripts ).toEqual( [] );
		expect( await placedMeta( page, ACCOUNT_KEY ) ).toEqual( {
			_perfcsa_carrier: 'other',
			_perfcsa_carrier_name: 'Acme Freight',
			_perfcsa_account_number: '123-ABC',
		} );
	} );

	test( 'a listed carrier is placed with its name and number', async ( { page } ) => {
		await openCheckout( page );
		await chooseRate( page, 'perfcsa_account:' );
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'ups' );
		await page.getByLabel( 'Carrier account number' ).fill( '123-ABC' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( await placedMeta( page, ACCOUNT_KEY ) ).toEqual( {
			_perfcsa_carrier: 'ups',
			_perfcsa_carrier_name: 'UPS',
			_perfcsa_account_number: '123-ABC',
		} );
	} );

	test( 'filled fields are dropped when Flat rate is chosen', async ( { page } ) => {
		await openCheckout( page );
		await chooseRate( page, 'perfcsa_account:' );
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'ups' );
		await page.getByLabel( 'Carrier account number' ).fill( '123-ABC' );
		await chooseRate( page, 'flat_rate:' );
		await expect( page.getByLabel( 'Carrier account number' ) ).toBeHidden();
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( await placedMeta( page, OUR_KEY ) ).toEqual( {} );
	} );

	test( 'our rate without a number is refused and no order is placed', async ( { page } ) => {
		const before = await placedOrderCount();
		await openCheckout( page );
		await chooseRate( page, 'perfcsa_account:' );
		await page.getByLabel( 'Carrier', { exact: true } ).selectOption( 'ups' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		// The block's own required check refuses first, at the field, so the page never posts (the server's
		// "Enter your carrier account number." is for a request made without the browser: forged-request.spec).
		await expect( page.getByText( 'Please enter a valid carrier account number' ) ).toBeVisible();
		await expect( page ).not.toHaveURL( /order-received/ );

		expect( await placedOrderCount() ).toBe( before );
	} );
} );
