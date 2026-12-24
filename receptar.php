<?php
/**
 * Plugin Name:       Rodinný receptár
 * Description:       Súkromná rodinná kuchárka s vlastným konektorom pre Claude a ChatGPT: recepty, varenie krok za krokom, poznámky po varení, skeny starých rodinných receptov, denník jedál a nákupný zoznam. Beží na adrese /recepty/, vidia ju len prihlásení členovia rodiny.
 * Version:           1.0.6
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * License:           GPL-2.0-or-later
 * Text Domain:       receptar
 */

defined( 'ABSPATH' ) || exit;

// Keby bol receptár nainštalovaný dvakrát (ZIP aj Sync plug v inom priečinku), druhá kópia sa nenačíta.
if ( defined( 'RCP_VERSION' ) ) {
	return;
}

define( 'RCP_VERSION', '1.0.6' );
define( 'RCP_FILE', __FILE__ );
define( 'RCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'RCP_URL', plugin_dir_url( __FILE__ ) );
define( 'RCP_CAP', 'receptar' );       // kto smie receptár používať
define( 'RCP_ROLE', 'rodina' );
define( 'RCP_NS', 'receptar/v1' );

foreach ( array( 'db', 'mnozstvo', 'recepty', 'dennik', 'subory', 'rest', 'app', 'oauth', 'mcp', 'admin' ) as $rcp_part ) {
	require_once RCP_DIR . 'includes/' . $rcp_part . '.php';
}
unset( $rcp_part );

register_activation_hook( __FILE__, function () {
	Rcp_DB::install();
	Rcp_Subory::ensure_dir();
} );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'rcp_cleanup' );
} );

add_action( 'plugins_loaded', function () {
	Rcp_DB::maybe_upgrade();
	Rcp_OAuth::init();
	Rcp_App::init();
	Rcp_Rest::init();
	Rcp_MCP::init();
	Rcp_Admin::init();
} );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'rcp_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'rcp_cleanup' );
	}
} );
add_action( 'rcp_cleanup', array( 'Rcp_OAuth', 'cleanup' ) );
add_action( 'rcp_cleanup', array( 'Rcp_Subory', 'cleanup' ) );
