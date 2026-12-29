<?php
	/**
	 * Self-hosted WordPress plugin updates.
	 * 
	 * Keep a zipped version of the plugin in the updates/ directory, and
	 * match the main plugin file's version number in the info.json file.
	 * 
	 * @package Aqua_Pattern_Library
	 */
	
	defined( 'ABSPATH' ) || exit;
	
	/*
	 * The class is anonymous so each plugin always runs its own copy of this file,
	 * even when several plugins on the same site include different versions of it.
	 */
	( new class( dirname( __DIR__, 2 ) ) {
	
		/**
		 * How long to remember a remote response, whether it succeeded or failed.
		 */
		private const CACHE_TTL = 12 * HOUR_IN_SECONDS;
	
		/**
		 * Absolute plugin directory, without a trailing slash.
		 *
		 * @var string
		 */
		private $plugin_dir;
	
		/**
		 * Plugin directory name (e.g. my-plugin).
		 *
		 * @var string
		 */
		private $slug;
	
		/**
		 * Absolute path to the main plugin file, or an empty string if not found.
		 *
		 * @var string
		 */
		private $plugin_file;
	
		/**
		 * Plugin basename (e.g. my-plugin/my-plugin.php).
		 *
		 * @var string
		 */
		private $plugin_basename;
	
		/**
		 * Public URL to info.json.
		 *
		 * @var string
		 */
		private $info_url;
	
		/**
		 * Transient key for caching the remote info.json.
		 *
		 * @var string
		 */
		private $cache_key;
	
		/**
		 * @param string $plugin_dir Absolute plugin directory.
		 */
		public function __construct( $plugin_dir ) {
			$info = $this->read_local_info();
	
			$this->plugin_dir      = $plugin_dir;
			$this->slug            = basename( $plugin_dir );
			$this->plugin_file     = $this->find_main_file();
			$this->plugin_basename = plugin_basename( $this->plugin_file );
			$this->info_url        = is_array( $info ) ? ( $info['info_url'] ?? '' ) : '';
			$this->cache_key       = $this->slug . '_custom_upd';
		}
	
		/**
		 * Hook into WordPress.
		 */
		public function register(): void {
			if ( ! $this->plugin_file || ! $this->info_url || ! $this->plugin_headers()['Version'] ) {
				return;
			}
	
			add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 20, 3 );
			add_filter( 'site_transient_update_plugins', array( $this, 'filter_update_plugins' ) );
			add_action( 'upgrader_process_complete', array( $this, 'purge_cache' ), 10, 2 );
		}
	
		/**
		 * Read this plugin's own info.json.
		 *
		 * @return array<string, mixed>|null Null if missing or invalid.
		 */
		private function read_local_info() {
			$path = __DIR__ . '/info.json';
			$info = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;
	
			return is_array( $info ) ? $info : null;
		}
	
		/**
		 * Find the main plugin file in the plugin directory.
		 */
		private function find_main_file(): string {
			foreach ( glob( $this->plugin_dir . '/*.php' ) ?: array() as $file ) {
				if ( get_file_data( $file, array( 'Name' => 'Plugin Name' ) )['Name'] ) {
					return $file;
				}
			}
	
			return '';
		}
	
		/**
		 * Read metadata from the installed plugin header.
		 *
		 * @return array<string, string>
		 */
		private function plugin_headers() {
			return get_file_data(
				$this->plugin_file,
				array(
					'Name'        => 'Plugin Name',
					'Description' => 'Description',
					'Version'     => 'Version',
					'Author'      => 'Author',
					'AuthorURI'   => 'Author URI',
					'RequiresWP'  => 'Requires at least',
					'RequiresPHP' => 'Requires PHP',
					'TestedUpTo'  => 'Tested up to',
				)
			);
		}
	
		/**
		 * Fetch and decode the remote info.json (cached).
		 *
		 * @return object|false
		 */
		private function request() {
			$body = get_transient( $this->cache_key );
	
			if ( ! is_string( $body ) ) {
				$response = wp_safe_remote_get(
					$this->info_url,
					array(
						'timeout' => 5,
						'headers' => array(
							'Accept' => 'application/json',
						),
					)
				);
	
				// Failures are cached as an empty string so an outage can't stall every admin page.
				$body = 200 === wp_remote_retrieve_response_code( $response )
					? wp_remote_retrieve_body( $response )
					: '';
	
				set_transient( $this->cache_key, $body, self::CACHE_TTL );
			}
	
			$decoded = json_decode( $body );
	
			return is_object( $decoded ) ? $decoded : false;
		}
	
		/**
		 * Prefer a remote info.json string, otherwise use a local fallback.
		 *
		 * @param object $remote   Remote manifest.
		 * @param string $key      Field name.
		 * @param string $fallback Fallback value.
		 */
		private function meta_value( $remote, $key, $fallback = '' ) {
			if ( isset( $remote->$key ) && is_string( $remote->$key ) && '' !== $remote->$key ) {
				return $remote->$key;
			}
	
			return is_string( $fallback ) ? $fallback : '';
		}
	
		/**
		 * Populate the plugin details modal (“View details”).
		 *
		 * @param false|object|array $result plugins_api result.
		 * @param string             $action API action.
		 * @param object             $args   Request args.
		 * @return false|object|array
		 */
		public function filter_plugins_api( $result, $action, $args ) {
			if (
				'plugin_information' !== $action
				|| ! is_object( $args )
				|| empty( $args->slug )
				|| ! in_array( $args->slug, array( $this->slug, $this->plugin_basename ), true )
			) {
				return $result;
			}
	
			$remote = $this->request();
			if ( ! $remote ) {
				return $result;
			}
	
			$headers = $this->plugin_headers();
			$author  = $headers['Author'];
			if ( $author && $headers['AuthorURI'] ) {
				$author = '<a href="' . esc_url( $headers['AuthorURI'] ) . '">' . esc_html( $author ) . '</a>';
			}
	
			$download_url = esc_url_raw( $this->meta_value( $remote, 'download_url' ) );
	
			$res                 = new stdClass();
			$res->name           = sanitize_text_field( $this->meta_value( $remote, 'name', $headers['Name'] ) );
			$res->slug           = $this->slug;
			$res->version        = sanitize_text_field( $this->meta_value( $remote, 'version', $headers['Version'] ) );
			$res->tested         = sanitize_text_field( $this->meta_value( $remote, 'tested', $headers['TestedUpTo'] ) );
			$res->requires       = sanitize_text_field( $this->meta_value( $remote, 'requires', $headers['RequiresWP'] ) );
			$res->author         = wp_kses_post( $this->meta_value( $remote, 'author', $author ) );
			$res->author_profile = esc_url_raw( $this->meta_value( $remote, 'author_profile' ) );
			$res->download_link  = $download_url;
			$res->trunk          = $download_url;
			$res->requires_php   = sanitize_text_field( $this->meta_value( $remote, 'requires_php', $headers['RequiresPHP'] ) );
			$res->last_updated   = sanitize_text_field( $this->meta_value( $remote, 'last_updated' ) );
	
			$res->sections = array();
			foreach ( array( 'description', 'installation', 'changelog', 'screenshots' ) as $section ) {
				if ( ! empty( $remote->sections->$section ) && is_string( $remote->sections->$section ) ) {
					$res->sections[ $section ] = wp_kses_post( $remote->sections->$section );
				}
			}
	
			if ( empty( $res->sections['description'] ) && $headers['Description'] ) {
				$res->sections['description'] = wp_kses_post( $headers['Description'] );
			}
	
			if ( ! empty( $remote->banners ) && is_object( $remote->banners ) ) {
				$res->banners = array(
					'low'  => isset( $remote->banners->low ) && is_string( $remote->banners->low ) ? esc_url_raw( $remote->banners->low ) : '',
					'high' => isset( $remote->banners->high ) && is_string( $remote->banners->high ) ? esc_url_raw( $remote->banners->high ) : '',
				);
			}
	
			return $res;
		}
	
		/**
		 * Push an update into the plugins update transient when a newer version exists.
		 *
		 * @param false|object $transient site_transient_update_plugins value.
		 * @return false|object
		 */
		public function filter_update_plugins( $transient ) {
			if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
				return $transient;
			}
	
			$remote = $this->request();
			if ( ! $remote ) {
				return $transient;
			}
	
			$remote_version = sanitize_text_field( $this->meta_value( $remote, 'version' ) );
			$download_url   = esc_url_raw( $this->meta_value( $remote, 'download_url' ) );
			if ( '' === $remote_version || '' === $download_url ) {
				return $transient;
			}
	
			$headers      = $this->plugin_headers();
			$requires     = sanitize_text_field( $this->meta_value( $remote, 'requires', $headers['RequiresWP'] ) );
			$requires_php = sanitize_text_field( $this->meta_value( $remote, 'requires_php', $headers['RequiresPHP'] ) );
	
			if (
				version_compare( $headers['Version'], $remote_version, '<' )
				&& ( ! $requires || version_compare( get_bloginfo( 'version' ), $requires, '>=' ) )
				&& ( ! $requires_php || version_compare( PHP_VERSION, $requires_php, '>=' ) )
			) {
				$res              = new stdClass();
				$res->slug        = $this->slug;
				$res->plugin      = $this->plugin_basename;
				$res->new_version = $remote_version;
				$res->tested      = sanitize_text_field( $this->meta_value( $remote, 'tested', $headers['TestedUpTo'] ) );
				$res->package     = $download_url;
	
				$transient->response[ $this->plugin_basename ] = $res;
			}
	
			return $transient;
		}
	
		/**
		 * Clear the cached manifest after a plugin update.
		 *
		 * @param \WP_Upgrader $upgrader Upgrader instance.
		 * @param array        $options  Upgrade options.
		 */
		public function purge_cache( $upgrader, $options ): void {
			if (
				'update' === ( $options['action'] ?? '' )
				&& 'plugin' === ( $options['type'] ?? '' )
				&& in_array( $this->plugin_basename, (array) ( $options['plugins'] ?? array() ), true )
			) {
				delete_transient( $this->cache_key );
			}
		}
	} )->register();
	