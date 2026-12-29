<?php
/**
 * Enqueue pattern library styles and scripts.
 *
 * @package Aqua_Pattern_Library
 */

/**
 * Exit if accessed directly
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue styles and scripts
 */
function aqua_patterns_register_scripts() {

	// Menu and archive assets when the visitor may see them (not inside an archive iframe).
	if ( ! isset( $_GET['iframe-things'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag.
		if ( aqua_patterns_should_show_menu() ) {
			wp_enqueue_style( 'aqua-all-the-things-style', AQUA_PATTERNS_PLUGIN_URI . 'assets/all-the-things.css', array(), AQUA_PATTERNS_VERSION, 'all' );
			wp_enqueue_script( 'aqua-all-the-things-script', AQUA_PATTERNS_PLUGIN_URI . 'assets/all-the-things.js', array(), AQUA_PATTERNS_VERSION, true );
			wp_localize_script(
				'aqua-all-the-things-script',
				'aquaAllTheThings',
				array(
					'restUrl'  => esc_url_raw( wp_make_link_relative( rest_url( 'wp/v2/all-the-things' ) ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'loading'  => __( 'Loading...', 'aqua-pattern-library' ),
					'noThings' => __( 'No things.', 'aqua-pattern-library' ),
				)
			);
		}

		if ( aqua_patterns_visitor_can_access_patterns() && is_post_type_archive( 'all-the-things' ) ) {
			wp_enqueue_style( 'aqua-all-the-things-archive-style', AQUA_PATTERNS_PLUGIN_URI . 'assets/all-the-things-archive.css', array(), AQUA_PATTERNS_VERSION, 'all' );
			wp_enqueue_script( 'aqua-all-the-things-archive-script', AQUA_PATTERNS_PLUGIN_URI . 'assets/all-the-things-archive.js', array(), AQUA_PATTERNS_VERSION, true );
		}
	}

	// If we're within an archive iframe then don't show the header/footer.
	if ( is_singular( 'all-the-things' ) && isset( $_GET['hide-things'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag.
		wp_register_style( 'aqua-hide-all-the-things', false, array(), AQUA_PATTERNS_VERSION );
		wp_enqueue_style( 'aqua-hide-all-the-things' );
		wp_add_inline_style( 'aqua-hide-all-the-things', '.site-header, .site-footer, #__bs_notify__ { display: none !important; }' );
	}
}
add_action( 'wp_enqueue_scripts', 'aqua_patterns_register_scripts' );
