<?php
/**
 * Plugin settings.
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
 * Add settings page under Settings.
 */
function aqua_patterns_add_settings_page() {
	add_options_page(
		__( 'Pattern Library', 'aqua-pattern-library' ),
		__( 'Pattern Library', 'aqua-pattern-library' ),
		'manage_options',
		'all-the-things',
		'aqua_patterns_render_settings_page'
	);
}
add_action( 'admin_menu', 'aqua_patterns_add_settings_page' );

/**
 * Register settings.
 */
function aqua_patterns_register_settings() {
	register_setting(
		'all_the_things_settings',
		'all_the_things_for_domain',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'aqua_patterns_sanitize_for_domain',
			'default'           => array(),
		)
	);

	register_setting(
		'all_the_things_settings',
		'all_the_things_for_user',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'aqua_patterns_sanitize_for_user',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'aqua_patterns_register_settings' );

/**
 * Sanitize and merge per-domain Pattern Access and Menu Visibility.
 *
 * Settings form posts radios separately; non-form updates (e.g. WP-CLI) pass
 * the full option array as $input.
 *
 * @param mixed $input Raw option value from update_option / register_setting.
 * @return array
 */
function aqua_patterns_sanitize_for_domain( $input ) {
	$existing = get_option( 'all_the_things_for_domain', false );

	if ( ! current_user_can( 'manage_options' ) ) {
		return is_array( $existing ) ? $existing : array();
	}

	$nonce = isset( $_POST['_wpnonce'] )
		? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) )
		: '';

	// Settings form (settings_fields nonce). Otherwise normalize $input (e.g. WP-CLI).
	if ( ! wp_verify_nonce( $nonce, 'all_the_things_settings-options' ) ) {
		if ( ! is_array( $input ) ) {
			return is_array( $existing ) ? $existing : array();
		}

		$normalized = array();
		foreach ( $input as $host_key => $stored ) {
			if ( ! is_string( $host_key ) || '' === $host_key ) {
				continue;
			}
			$normalized[ $host_key ] = aqua_patterns_normalize_domain_settings( $stored );
		}

		return $normalized;
	}

	$host     = aqua_patterns_get_current_host();
	$defaults = aqua_patterns_default_domain_settings();

	$access = isset( $_POST['all_the_things_pattern_access'] )
		? sanitize_text_field( wp_unslash( $_POST['all_the_things_pattern_access'] ) )
		: $defaults['access'];
	$menu   = isset( $_POST['all_the_things_menu_visibility'] )
		? sanitize_text_field( wp_unslash( $_POST['all_the_things_menu_visibility'] ) )
		: $defaults['menu'];

	$settings = aqua_patterns_normalize_domain_settings(
		array(
			'access' => $access,
			'menu'   => $menu,
		)
	);

	if ( '' === $host ) {
		return is_array( $existing ) ? $existing : array();
	}

	$is_default = ( $settings['access'] === $defaults['access'] && $settings['menu'] === $defaults['menu'] );

	// No option yet and still at defaults: skip writing to the database.
	if ( false === $existing && $is_default ) {
		add_filter( 'pre_update_option_all_the_things_for_domain', 'aqua_patterns_skip_option_update', 10, 2 );
		return array();
	}

	$domains          = is_array( $existing ) ? $existing : array();
	$domains[ $host ] = $settings;

	return $domains;
}

/**
 * Sanitize and merge per-user, per-domain pattern access overrides.
 *
 * Settings form posts the current user's checkbox; non-form updates (e.g. WP-CLI)
 * pass the full option array as $input.
 *
 * @param mixed $input Raw option value from update_option / register_setting.
 * @return array
 */
function aqua_patterns_sanitize_for_user( $input ) {
	$existing = get_option( 'all_the_things_for_user', false );
	$map      = aqua_patterns_normalize_user_access_map( $existing );

	if ( ! current_user_can( 'manage_options' ) ) {
		return $map;
	}

	$nonce = isset( $_POST['_wpnonce'] )
		? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) )
		: '';

	// Settings form (settings_fields nonce). Otherwise normalize $input (e.g. WP-CLI).
	if ( ! wp_verify_nonce( $nonce, 'all_the_things_settings-options' ) ) {
		if ( ! is_array( $input ) ) {
			return $map;
		}

		return aqua_patterns_normalize_user_access_map( $input );
	}

	$host    = aqua_patterns_get_current_host();
	$user_id = get_current_user_id();

	if ( '' === $host || $user_id < 1 ) {
		return $map;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
	$enabled = isset( $_POST['all_the_things_user_access_override'] )
		&& '1' === sanitize_text_field( wp_unslash( $_POST['all_the_things_user_access_override'] ) );

	if ( $enabled ) {
		if ( ! isset( $map[ $host ] ) || ! is_array( $map[ $host ] ) ) {
			$map[ $host ] = array();
		}
		$map[ $host ][ $user_id ] = true;
	} elseif ( isset( $map[ $host ][ $user_id ] ) ) {
		unset( $map[ $host ][ $user_id ] );
		if ( empty( $map[ $host ] ) ) {
			unset( $map[ $host ] );
		}
	}

	return $map;
}

/**
 * Prevent creating all_the_things_for_domain when still at default.
 *
 * @param mixed $value     New value.
 * @param mixed $old_value Old value.
 * @return mixed
 */
function aqua_patterns_skip_option_update( $value, $old_value ) {
	unset( $value );
	remove_filter( 'pre_update_option_all_the_things_for_domain', 'aqua_patterns_skip_option_update', 10 );
	return $old_value;
}

/**
 * Render the settings page.
 */
function aqua_patterns_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = aqua_patterns_get_domain_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php settings_fields( 'all_the_things_settings' ); ?>

			<h2><?php esc_html_e( 'Pattern Access for This Domain', 'aqua-pattern-library' ); ?></h2>
			<fieldset>
				<legend class="screen-reader-text">
					<?php esc_html_e( 'Pattern Access for This Domain', 'aqua-pattern-library' ); ?>
				</legend>
				<p>
					<label>
						<input
							type="radio"
							name="all_the_things_pattern_access"
							value="restrict"
							<?php checked( $settings['access'], 'restrict' ); ?>
						/>
						<?php esc_html_e( 'Restrict all access to patterns', 'aqua-pattern-library' ); ?>
					</label>
				</p>
				<p>
					<label>
						<input
							type="radio"
							name="all_the_things_pattern_access"
							value="logged_in"
							<?php checked( $settings['access'], 'logged_in' ); ?>
						/>
						<?php esc_html_e( 'Enable pattern access for all logged-in users', 'aqua-pattern-library' ); ?>
					</label>
				</p>
				<p>
					<label>
						<input
							type="radio"
							name="all_the_things_pattern_access"
							value="public"
							<?php checked( $settings['access'], 'public' ); ?>
						/>
						<?php esc_html_e( 'Enable public pattern access for all site visitors', 'aqua-pattern-library' ); ?>
					</label>
				</p>
				<p>
					<label>
						<input
							type="checkbox"
							name="all_the_things_user_access_override"
							value="1"
							<?php checked( aqua_patterns_current_user_has_access_override() ); ?>
						/>
						<?php esc_html_e( 'Always allow my user to access patterns when logged in.', 'aqua-pattern-library' ); ?>
					</label>
				</p>
			</fieldset>

			<h2><?php esc_html_e( 'Menu Visibility for This Domain', 'aqua-pattern-library' ); ?></h2>
			<fieldset>
				<legend class="screen-reader-text">
					<?php esc_html_e( 'Menu Visibility for This Domain', 'aqua-pattern-library' ); ?>
				</legend>
				<p>
					<label>
						<input
							type="radio"
							name="all_the_things_menu_visibility"
							value="hide"
							<?php checked( $settings['menu'], 'hide' ); ?>
						/>
						<?php esc_html_e( 'Hide the pattern menu', 'aqua-pattern-library' ); ?>
					</label>
				</p>
				<p>
					<label>
						<input
							type="radio"
							name="all_the_things_menu_visibility"
							value="show"
							<?php checked( $settings['menu'], 'show' ); ?>
						/>
						<?php esc_html_e( 'Show the pattern menu to visitors who can view patterns', 'aqua-pattern-library' ); ?>
					</label>
				</p>
			</fieldset>

			<input type="hidden" name="all_the_things_for_domain" value="1" />
			<input type="hidden" name="all_the_things_for_user" value="1" />
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Plugin Updates', 'aqua-pattern-library' ); ?></h2>
		<form method="post" action="">
			<?php wp_nonce_field( 'aqua_patterns_check_updates' ); ?>
			<?php
			submit_button(
				esc_attr__( 'Re-check for available updates', 'aqua-pattern-library' ),
				'secondary',
				'aqua_patterns_check_updates',
				false
			);
			?>
		</form>
	</div>
	<?php
}

/**
 * Handle the Check for updates button.
 */
function aqua_patterns_handle_check_updates() {
	if ( ! isset( $_POST['aqua_patterns_check_updates'] ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to check for updates.', 'aqua-pattern-library' ) );
	}

	check_admin_referer( 'aqua_patterns_check_updates' );

	delete_transient( basename( untrailingslashit( AQUA_PATTERNS_PLUGIN_DIR ) ) . '_custom_upd' );

	wp_safe_redirect(
		add_query_arg(
			's',
			'Pattern Library',
			admin_url( 'plugins.php' )
		)
	);
	exit;
}
add_action( 'admin_init', 'aqua_patterns_handle_check_updates' );
