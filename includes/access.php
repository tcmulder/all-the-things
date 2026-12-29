<?php
/**
 * Access control for the pattern library.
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
 * Get the current site host for domain-scoped options.
 *
 * @return string
 */
function aqua_patterns_get_current_host() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) ? $host : '';
}

/**
 * Default per-domain settings.
 *
 * @return array{access: string, menu: string}
 */
function aqua_patterns_default_domain_settings() {
	return array(
		'access' => 'restrict',
		'menu'   => 'hide',
	);
}

/**
 * Normalize a stored per-domain settings array.
 *
 * @param mixed $stored Raw value for one host.
 * @return array{access: string, menu: string}
 */
function aqua_patterns_normalize_domain_settings( $stored ) {
	$defaults = aqua_patterns_default_domain_settings();

	if ( ! is_array( $stored ) ) {
		return $defaults;
	}

	$access = isset( $stored['access'] ) ? $stored['access'] : $defaults['access'];
	$menu   = isset( $stored['menu'] ) ? $stored['menu'] : $defaults['menu'];

	$allowed_access = array( 'restrict', 'logged_in', 'public' );
	$allowed_menu   = array( 'hide', 'show' );

	if ( ! in_array( $access, $allowed_access, true ) ) {
		$access = $defaults['access'];
	}
	if ( ! in_array( $menu, $allowed_menu, true ) ) {
		$menu = $defaults['menu'];
	}

	return array(
		'access' => $access,
		'menu'   => $menu,
	);
}

/**
 * Get Pattern Access and Menu Visibility for the current domain.
 *
 * @return array{access: string, menu: string}
 */
function aqua_patterns_get_domain_settings() {
	$host = aqua_patterns_get_current_host();
	if ( '' === $host ) {
		return aqua_patterns_default_domain_settings();
	}

	$domains = get_option( 'all_the_things_for_domain', array() );
	if ( ! is_array( $domains ) || ! array_key_exists( $host, $domains ) ) {
		return aqua_patterns_default_domain_settings();
	}

	return aqua_patterns_normalize_domain_settings( $domains[ $host ] );
}

/**
 * Whether the current request is a pattern singular or archive view.
 *
 * @return bool
 */
function aqua_patterns_is_pattern_request() {
	return is_singular( 'all-the-things' ) || is_post_type_archive( 'all-the-things' );
}

/**
 * Normalize a stored per-user access override map.
 *
 * Shape: host => user ID => true.
 *
 * @param mixed $stored Raw option value.
 * @return array<string, array<int, true>>
 */
function aqua_patterns_normalize_user_access_map( $stored ) {
	$normalized = array();

	if ( ! is_array( $stored ) ) {
		return $normalized;
	}

	foreach ( $stored as $host_key => $users ) {
		if ( ! is_string( $host_key ) || '' === $host_key || ! is_array( $users ) ) {
			continue;
		}

		$host_users = array();
		foreach ( $users as $user_id => $enabled ) {
			$user_id = absint( $user_id );
			if ( $user_id < 1 || ! $enabled ) {
				continue;
			}
			$host_users[ $user_id ] = true;
		}

		if ( ! empty( $host_users ) ) {
			$normalized[ $host_key ] = $host_users;
		}
	}

	return $normalized;
}

/**
 * Whether the current logged-in user has a pattern access override for this host.
 *
 * @return bool
 */
function aqua_patterns_current_user_has_access_override() {
	if ( ! is_user_logged_in() ) {
		return false;
	}

	$host = aqua_patterns_get_current_host();
	if ( '' === $host ) {
		return false;
	}

	$user_id = get_current_user_id();
	$map     = aqua_patterns_normalize_user_access_map( get_option( 'all_the_things_for_user', array() ) );

	return ! empty( $map[ $host ][ $user_id ] );
}

/**
 * Whether the current visitor may view patterns on the front end.
 *
 * @return bool
 */
function aqua_patterns_visitor_can_access_patterns() {
	$settings = aqua_patterns_get_domain_settings();

	if ( 'public' === $settings['access'] ) {
		return true;
	}

	if ( aqua_patterns_current_user_has_access_override() ) {
		return true;
	}

	if ( 'logged_in' === $settings['access'] ) {
		return is_user_logged_in();
	}

	return false;
}

/**
 * Whether the pattern nav menu should render for the current visitor.
 *
 * @return bool
 */
function aqua_patterns_should_show_menu() {
	$settings = aqua_patterns_get_domain_settings();

	if ( 'show' !== $settings['menu'] ) {
		return false;
	}

	return aqua_patterns_visitor_can_access_patterns();
}

/**
 * Block visitors who are not allowed to view patterns (HTML).
 */
function aqua_patterns_redirect_to_specific_page() {
	if ( ! aqua_patterns_is_pattern_request() ) {
		return;
	}

	if ( aqua_patterns_visitor_can_access_patterns() ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		auth_redirect();
		return;
	}

	// Restrict-all (and no personal override): logged-in users get a forbidden response (not login, which can loop).
	wp_die(
		esc_html__( 'You do not have permission to view patterns on this domain.', 'aqua-pattern-library' ),
		esc_html__( 'Forbidden', 'aqua-pattern-library' ),
		array( 'response' => 403 )
	);
}
add_action( 'template_redirect', 'aqua_patterns_redirect_to_specific_page' );

/**
 * Block pattern REST routes when the visitor may not view patterns.
 *
 * @param mixed           $result  Response to replace the requested version with.
 * @param WP_REST_Server  $server  Server instance.
 * @param WP_REST_Request $request Request used to generate the response.
 * @return mixed|WP_Error
 */
function aqua_patterns_rest_pre_dispatch( $result, $server, $request ) {
	unset( $server );

	if ( null !== $result ) {
		return $result;
	}

	$route = $request->get_route();
	if ( ! is_string( $route ) || ! preg_match( '#^/wp/v2/all-the-things(/|$)#', $route ) ) {
		return $result;
	}

	if ( aqua_patterns_visitor_can_access_patterns() ) {
		return $result;
	}

	return new WP_Error(
		'aqua_patterns_rest_forbidden',
		__( 'You do not have permission to view patterns on this domain.', 'aqua-pattern-library' ),
		array( 'status' => rest_authorization_required_code() )
	);
}
add_filter( 'rest_pre_dispatch', 'aqua_patterns_rest_pre_dispatch', 10, 3 );
