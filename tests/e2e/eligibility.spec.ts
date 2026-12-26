import { test, expect, type APIRequestContext, type Browser } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// Who is offered "Ship on my carrier account" (SPEC §8 F1): guests and customers without a chosen role
// are not; a user with one is. The shipping rates come from the Store API, which the block checkout and the
// classic checkout's rate calculation both end up in.
const RATE = 'perfcsa_account';
const PASSWORD = 'Passw0rd!perfcsa';
const TITLE = 'My account';
// A country no other spec uses. The checkout specs leave a United States zone behind, and WooCommerce
// offers the first zone that matches (#59), so a zone with no place of its own would never be reached.
const COUNTRY = 'NZ';

type Rate = { rate_id: string; name: string };

async function rates( request: APIRequestContext, productId: number ): Promise< Rate[] > {
	const home = await request.get( '/?rest_route=/wc/store/v1/cart' );
	const nonce = home.headers().nonce ?? home.headers()[ 'x-wc-store-api-nonce' ] ?? '';
	await request.post( '/?rest_route=/wc/store/v1/cart/add-item', {
		headers: { Nonce: nonce },
		data: { id: productId, quantity: 1 },
	} );
	await request.post( '/?rest_route=/wc/store/v1/cart/update-customer', {
		headers: { Nonce: nonce },
		data: { shipping_address: { country: COUNTRY, state: '', postcode: '6011', city: 'Wellington', address_1: '1 Main' } },
	} );
	const cart = await ( await request.get( '/?rest_route=/wc/store/v1/cart' ) ).json();
	return ( cart.shipping_rates ?? [] ).flatMap( ( p: any ) => p.shipping_rates.map( ( r: any ) => ( { rate_id: r.rate_id, name: r.name } ) ) );
}

test.describe( 'Eligibility', () => {
	let requestUtils: RequestUtils;
	let adminId: number;
	let productId: number;
	let zoneId: number;
	let instanceId: number;

	// Fixed logins, so a run that died half way leaves nothing that breaks the next one.
	const loginFor = ( role: string ) => `perfcsa-e2e-${ role }`;

	async function removeUsers( login: string ): Promise< void > {
		const found = await requestUtils.rest< any[] >( {
			method: 'GET',
			path: '/wp/v2/users',
			params: { search: login, context: 'edit' },
		} );
		for ( const user of found.filter( ( u ) => u.username === login ) ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/users/${ user.id }`,
				params: { force: true, reassign: adminId },
			} );
		}
	}

	test.beforeAll( async ( {}, testInfo ) => {
		requestUtils = await RequestUtils.setup( {
			baseURL: testInfo.project.use.baseURL,
			user: { username: process.env.WP_USERNAME ?? 'admin', password: process.env.WP_PASSWORD ?? 'password' },
		} );
		adminId = ( await requestUtils.rest< any >( { method: 'GET', path: '/wp/v2/users/me' } ) ).id;
		await removeUsers( loginFor( 'customer' ) );
		await removeUsers( loginFor( 'subscriber' ) );

		// A zone left by a run that died would be offered first for the same country.
		const zones = await requestUtils.rest< any[] >( { method: 'GET', path: '/wc/v3/shipping/zones' } );
		for ( const stale of zones.filter( ( z ) => z.name === 'Eligibility' ) ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/shipping/zones/${ stale.id }`, params: { force: true } } );
		}

		const product = await requestUtils.rest< any >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Eligibility widget', regular_price: '10', status: 'publish' },
		} );
		productId = product.id;
		const zone = await requestUtils.rest< any >( { method: 'POST', path: '/wc/v3/shipping/zones', data: { name: 'Eligibility' } } );
		zoneId = zone.id;
		await requestUtils.rest( {
			method: 'PUT',
			path: `/wc/v3/shipping/zones/${ zone.id }/locations`,
			data: [ { code: COUNTRY, type: 'country' } ],
		} );
		const method = await requestUtils.rest< any >( {
			method: 'POST',
			path: `/wc/v3/shipping/zones/${ zone.id }/methods`,
			data: { method_id: RATE, settings: { title: TITLE, mode: 'roles', roles: [ 'customer' ] } },
		} );
		instanceId = method.id;
	} );

	test.afterAll( async () => {
		await removeUsers( loginFor( 'customer' ) );
		await removeUsers( loginFor( 'subscriber' ) );
		// Only what beforeAll made: a failed beforeAll must show its own error, not a call to /zones/undefined.
		if ( zoneId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/shipping/zones/${ zoneId }`, params: { force: true } } );
		}
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
	} );

	test( 'a guest does not see the method', async ( { request } ) => {
		const ids = ( await rates( request, productId ) ).map( ( r ) => r.rate_id );
		expect( ids ).not.toContain( `${ RATE }:${ instanceId }` );
	} );

	async function ratesFor( browser: Browser, role: string ): Promise< Rate[] > {
		const login = loginFor( role );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: PASSWORD, roles: [ role ] },
		} );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await context.newPage(), login, PASSWORD );
		const found = await rates( context.request, productId );
		await context.close();
		return found;
	}

	test( 'a user without the chosen role does not see it', async ( { browser } ) => {
		const ids = ( await ratesFor( browser, 'subscriber' ) ).map( ( r ) => r.rate_id );
		expect( ids ).not.toContain( `${ RATE }:${ instanceId }` );
	} );

	test( 'a user with the chosen role sees it, with the instance title', async ( { browser } ) => {
		const found = await ratesFor( browser, 'customer' );
		const ours = found.find( ( r ) => r.rate_id === `${ RATE }:${ instanceId }` );
		expect( ours, 'rate offered to the chosen role' ).toBeDefined();
		expect( ours?.name ).toBe( TITLE );
	} );
} );
