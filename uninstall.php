<?php
/**
 * Uninstall handler for IndexPilot.
 *
 * @package IndexPilot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'indexpilot_settings' );
delete_option( 'indexpilot_gone_rules' );
delete_option( 'indexpilot_ping_log' );
