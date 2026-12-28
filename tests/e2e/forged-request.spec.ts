import { test, expect, type APIRequestContext, type Browser, type Page } from '@playwright/test';
import { submitLoginForm } from './utils/login';
import { wpCli } from './utils/debug-log';

// SPEC §8 F1, §12 `forged-request.spec`: a hand-made checkout request with our rate, from a customer who may not
// choose it (or with a bad account number), is refused on both checkouts, and no order is made.
const PLUGIN_DIR = 'performant-customer-shipping-account';
const PASSWORD = 'Passw0rd!perfcsa';
const REFUSAL = 'This shipping method is not available for your account.';
const BAD_NUMBER = 'bad!number';
// The F2 message from src/AccountNumber.php, which WooCommerce must pass through in the response body.
const BAD_NUMBER_MESSAGE = 'The account number can use letters, digits, spaces and hyphens, up to 40 characters.';
// Canada, so no zone made by another spec (they use the US) matches first.
const ADDRESS = {
	first_name: 'Forged',
	last_name: 'Buyer',
	address_1: '1 King Street',
	city: 'Toronto',
	state: 'ON',
	postcode: 'M5V 2T6',
	country: 'CA',
	email: 'forged@example.com',
	phone: '5555550100',
};

test.describe( 'Forged checkout requests', () => {
	let productId: number;
	let instanceId: number;
	let checkoutUrl: string;
	const rateId = () => `perfcsa_account:${ instanceId }`;

	test.beforeAll( () => {
		// The fixture needs WooCommerce loaded. The stack's PHPUnit step reinstalls the tests site, which can leave it
		// inactive, so activate it first (a no-op when it is already active; wpCli() never throws).
		wpCli( 'plugin activate woocommerce' );
		// WP-CLI, not the REST session: the cart cookies below must never reach the shared admin state.
		const out = wpCli( `eval-file wp-content/plugins/${ PLUGIN_DIR }/tests/e2e/fixtures/forged-setup.php` );
		const setup = JSON.parse( out.slice( out.indexOf( '{' ) ) );
		expect( setup.error, 'forged-setup.php needs WooCommerce active' ).toBeUndefined();
		( { product: productId, instance: instanceId, checkout: checkoutUrl } = setup );
	} );

	/** The orders whose status is not checkout-draft (ids and statuses); the list must not change on a refusal. */
	function placedOrders(): string {
		const php = 'foreach ( wc_get_orders( array( "limit" => -1, "status" => array_keys( wc_get_order_statuses() ) ) ) as $o ) { if ( "checkout-draft" !== $o->get_status() ) { echo $o->get_id() . ":" . $o->get_status() . " "; } }';
		return wpCli( `eval '${ php }'` ).trim();
	}

	/** Set who may choose our rate, straight in the option so WooCommerce's cached rates stay as a stale cart has them. */
	function allow( mode: 'everyone' | 'roles' ): void {
		const php = `update_option( "woocommerce_perfcsa_account_${ instanceId }_settings", array( "title" => "My carrier account", "mode" => "${ mode }", "roles" => array( "wholesale" ) ) ); ${ mode === 'everyone' ? 'WC_Cache_Helper::get_transient_version( "shipping", true );' : '' }`;
		wpCli( `eval '${ php }'` );
	}

	/** A page with no session of the tests' administrator, which the project's storage state would give it. */
	async function freshPage( browser: Browser ): Promise< Page > {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		return context.newPage();
	}

	async function signIn( page: Page, login: string | null ) {
		if ( login ) {
			await submitLoginForm( page, login, PASSWORD );
		}
		await page.goto( `/?add-to-cart=${ productId }` );
	}

	/** Fill the cart through the Store API and take its nonce, as the Checkout block would. */
	async function storeApiSession( request: APIRequestContext ) {
		const cart = await request.get( '/wp-json/wc/store/v1/cart' );
		const headers = { Nonce: cart.headers()[ 'nonce' ] };
		const added = await request.post( '/wp-json/wc/store/v1/cart/add-item', { headers, data: { id: productId, quantity: 1 } } );
		expect( added.ok(), await added.text() ).toBeTruthy();
		// A guest has no address yet, so no rates to choose from until the cart is given one.
		const updated = await request.post( '/wp-json/wc/store/v1/cart/update-customer', {
			headers,
			data: { billing_address: ADDRESS, shipping_address: ADDRESS },
		} );
		expect( updated.ok(), await updated.text() ).toBeTruthy();
		const selected = await request.post( '/wp-json/wc/store/v1/cart/select-shipping-rate', {
			headers,
			data: { package_id: 0, rate_id: rateId() },
		} );
		expect( selected.ok(), await selected.text() ).toBeTruthy();
		return headers;
	}

	function storeApiCheckout( request: APIRequestContext, headers: Record< string, string >, number: string ) {
		return request.post( '/wp-json/wc/store/v1/checkout', {
			headers,
			data: {
				billing_address: ADDRESS,
				shipping_address: ADDRESS,
				payment_method: 'cod',
				additional_fields: {
					'performant-csa/carrier': 'ups',
					'performant-csa/carrier-other': '',
					'performant-csa/account-number': number,
				},
			},
		} );
	}

	for ( const [ label, login ] of [ [ 'a guest', null ], [ 'a customer who is not allowed', 'perfcsa-forged-customer' ] ] as const ) {
		test( `Store API checkout from ${ label } with our rate is refused, no order`, async ( { browser } ) => {
			const page = await freshPage( browser );
			const before = placedOrders();
			await signIn( page, login );
			// Our rate is hidden from this customer, so the request can only carry it from a cart made while it was offered.
			allow( 'everyone' );
			const headers = await storeApiSession( page.request );
			allow( 'roles' );
			const response = await storeApiCheckout( page.request, headers, '123-ABC' );
			expect( response.status(), ( await response.text() ).slice( 0, 1500 ) ).toBe( 400 );
			const body = await response.json();
			expect( body.code ).toBe( 'perfcsa_not_allowed' );
			expect( body.message ).toBe( REFUSAL );
			expect( placedOrders() ).toBe( before );
		} );

		test( `classic checkout post from ${ label } with our rate is refused, no order`, async ( { browser } ) => {
			const page = await freshPage( browser );
			const before = placedOrders();
			await signIn( page, login );
			await page.goto( checkoutUrl );
			const nonce = await page.locator( '#woocommerce-process-checkout-nonce' ).getAttribute( 'value' );
			const response = await page.request.post( '/?wc-ajax=checkout', {
				form: {
					'woocommerce-process-checkout-nonce': nonce ?? '',
					...Object.fromEntries( Object.entries( ADDRESS ).map( ( [ k, v ] ) => [ `billing_${ k }`, v ] ) ),
					payment_method: 'cod',
					'shipping_method[0]': rateId(),
					perfcsa_carrier: 'ups',
					perfcsa_account_number: '123-ABC',
				},
			} );
			const body = await response.json();
			expect( body.result ).toBe( 'failure' );
			expect( body.messages ).toContain( REFUSAL );
			expect( placedOrders() ).toBe( before );
		} );
	}

	test( 'an allowed customer with a bad account number is refused without echoing it', async ( { browser } ) => {
		const page = await freshPage( browser );
		const before = placedOrders();
		await signIn( page, 'perfcsa-forged-wholesale' );
		const headers = await storeApiSession( page.request );
		const response = await storeApiCheckout( page.request, headers, BAD_NUMBER );
		expect( response.status(), ( await response.text() ).slice( 0, 1500 ) ).toBe( 400 );
		// WooCommerce runs our field validation (BlockCheckout::validate_field) before ServerCheck sees the request,
		// so the refusal is our F2 message, not ServerCheck's perfcsa_invalid_field (#27 criterion relaxed, #50).
		const text = await response.text();
		expect( JSON.parse( text ).code ).toBe( 'rest_invalid_param' );
		expect( text ).toContain( BAD_NUMBER_MESSAGE );
		expect( text ).not.toContain( BAD_NUMBER );
		expect( placedOrders() ).toBe( before );
	} );
} );
