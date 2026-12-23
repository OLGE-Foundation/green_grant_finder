<?php
/**
 * Plugin Name: OLGE Green Grant Finder
 * Description: The Green Grant Finder, built into the site. Use the shortcode [olge_grant_finder].
 * Version: 2.0.2
 * Requires PHP: 8.0
 * Author: OLGE Foundation
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'OLGE_GF_VERSION', '2.0.2' );
define( 'OLGE_GF_DIR', plugin_dir_path( __FILE__ ) );
define( 'OLGE_GF_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'data', 'form', 'public', 'rest', 'jobs' ) as $olge_gf_part ) {
	require OLGE_GF_DIR . 'includes/class-olge-gf-' . $olge_gf_part . '.php';
}
unset( $olge_gf_part );

OLGE_GF_Public::init();
OLGE_GF_Rest::init();
OLGE_GF_Jobs::init();

if ( is_admin() ) {
	require OLGE_GF_DIR . 'includes/class-olge-gf-admin.php';
	OLGE_GF_Admin::init();
}

register_activation_hook(
	__FILE__,
	function () {
		OLGE_GF_Public::routes();
		flush_rewrite_rules( false );
		OLGE_GF_Jobs::schedule();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( OLGE_GF_Jobs::DAILY );
		wp_clear_scheduled_hook( OLGE_GF_Jobs::LINKS );
		flush_rewrite_rules( false );
	}
);
