import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. When the plugin can keep its
// data on uninstall, a second run ticks the box (perfcsa_remove_order_data) and finds nothing after.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-customer-shipping-account/tests/e2e/fixtures/leftovers.php' ) );
}

// Order data stays on uninstall unless the box is ticked (SPEC §14, §9 data table): orders the other specs
// placed keep these three keys, on purpose. Anything else with our prefix is still a leftover. The ticked-box
// test below proves the keys go when asked.
const KEPT_ORDER_META = /^(ordermeta|postmeta):_perfcsa_(carrier|carrier_name|account_number)$/;

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-customer-shipping-account --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		const left = leftovers().filter( ( found ) => ! KEPT_ORDER_META.test( found ) );
		expect( left, 'nothing with our prefix after uninstall, but the order data kept by default (QUALITY §3.1, SPEC §14)' ).toEqual( [] );
	} );

	test( 'with the remove box ticked, uninstall also removes order data', async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option update perfcsa_remove_order_data yes' );
		// A real order, in whichever storage the site uses (HPOS or posts).
		wpCli( "eval '$o = wc_create_order(); $o->update_meta_data( \"_perfcsa_account_number\", \"A1\" ); $o->save();'" );
		expect( leftovers(), 'the order meta is there before uninstall' ).toEqual( expect.arrayContaining( [ expect.stringMatching( /^(ordermeta|postmeta):_perfcsa_account_number$/ ) ] ) );
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-customer-shipping-account --skip-delete' ) ).toContain( 'Success' );
		expect( leftovers(), 'nothing with our prefix after uninstall' ).toEqual( [] );
	} );
} );
