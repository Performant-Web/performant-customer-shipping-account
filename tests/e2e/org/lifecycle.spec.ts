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
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'with the remove box ticked, uninstall also removes order data', async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option update perfcsa_remove_order_data yes' );
		wpCli( "eval 'update_post_meta( wp_insert_post( array( \"post_type\" => \"shop_order_placehold\", \"post_status\" => \"draft\" ) ), \"_perfcsa_account_number\", \"A1\" );'" );
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-customer-shipping-account --skip-delete' ) ).toContain( 'Success' );
		expect( leftovers(), 'nothing with our prefix after uninstall' ).toEqual( [] );
	} );
} );
