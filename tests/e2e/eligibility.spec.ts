import { test, expect, type APIRequestContext, type Browser } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// Who is offered "Ship on my carrier account" (SPEC §8 F1): guests and customers without a chosen role
// are not; a user with one is. The shipping rates come from the Store API, which the block checkout and the
// classic checkout's rate calculation both end up in.
const RATE = 'perfcsa_account';
const PASSWORD = 'Passw0rd!perfcsa';

async function rateIds( request: APIRequestContext, productId: number ): Promise< string[] > {
	const home = await request.get( '/?rest_route=/wc/store/v1/cart' );
	const nonce = home.headers().nonce ?? home.headers()[ 'x-wc-store-api-nonce' ] ?? '';
	await request.post( '/?rest_route=/wc/store/v1/cart/add-item', {
		headers: { Nonce: nonce },
		data: { id: productId, quantity: 1 },
	} );
	await request.post( '/?rest_route=/wc/store/v1/cart/update-customer', {
		headers: { Nonce: nonce },
		data: { shipping_address: { country: 'US', state: 'CA', postcode: '90210', city: 'LA', address_1: '1 Main' } },
	} );
	const cart = await ( await request.get( '/?rest_route=/wc/store/v1/cart' ) ).json();
	return ( cart.shipping_rates ?? [] ).flatMap( ( p: any ) => p.shipping_rates.map( ( r: any ) => r.rate_id ) );
}

test.describe( 'Eligibility', () => {
	let requestUtils: RequestUtils;
	let productId: number;
	let instanceId: number;

	test.beforeAll( async ( {}, testInfo ) => {
		requestUtils = await RequestUtils.setup( {
			baseURL: testInfo.project.use.baseURL,
			user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
		} );
		const product = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Eligibility widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Eligibility' } } );
		const method = await requestUtils.rest< any >( {
			method: 'POST',
			path: `/wc/v3/shipping/zones/${ zone.id }/methods`,
			data: { method_id: RATE, settings: { title: 'My account', mode: 'roles', roles: [ 'customer' ] } },
		} );
		instanceId = method.id;
	} );

	test( 'a guest does not see the method', async ( { request } ) => {
		expect( await rateIds( request, productId ) ).not.toContain( `${ RATE }:${ instanceId }` );
	} );

	async function ratesFor( browser: Browser, role: string ): Promise< string[] > {
		const login = `${ role }${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ role ] },
		} );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await context.newPage(), login, PASSWORD );
		const ids = await rateIds( context.request, productId );
		await context.close();
		return ids;
	}

	test( 'a user without the chosen role does not see it', async ( { browser } ) => {
		expect( await ratesFor( browser, 'subscriber' ) ).not.toContain( `${ RATE }:${ instanceId }` );
	} );

	test( 'a user with the chosen role sees it', async ( { browser } ) => {
		expect( await ratesFor( browser, 'customer' ) ).toContain( `${ RATE }:${ instanceId }` );
	} );
} );
