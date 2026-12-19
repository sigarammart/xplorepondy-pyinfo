<?php
/**
 * Plugin Name: pyinfo.in – Xplore Pondy Events
 * Description: Displays upcoming events from Xplore Pondy on pyinfo.in using the public Xplore Pondy Events REST API.
 * Version: 1.5.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Sigaram Creations
 * License: GPL-2.0-or-later
 * Text Domain: pyinfo-xplore-events
 */

defined( 'ABSPATH' ) || exit;

final class PYINFO_Xplore_Events {
	const VERSION      = '1.5.0';
	const OPTION       = 'pyinfo_xplore_events_settings';
	const CACHE_PREFIX = 'pyinfo_xpev_';
	const LAST_GOOD    = 'pyinfo_xpev_last_good_events';

	public function __construct() {
		$this->migrate_legacy_api_url();
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_pyinfo_xpev_test_api', array( $this, 'test_api' ) );
		add_shortcode( 'xplore_pondy_events', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function defaults() {
		return array(
			'api_url'       => 'https://xplorepondy.com/wp-json/xplore/v1/events',
			'cache_minutes' => 5,
			'show_category' => 1,
			'show_excerpt'  => 1,
			'button_label'  => 'View event',
		);
	}

	/**
	 * Move installations using the old PWA-host API URL to the WordPress backend.
	 * Only the exact former default is migrated; custom API URLs are preserved.
	 */
	private function migrate_legacy_api_url() {
		$stored = get_option( self::OPTION, array() );
		$old_url = 'https://app.xplorepondy.com/wp-json/xplore/v1/events';
		$new_url = 'https://xplorepondy.com/wp-json/xplore/v1/events';
		if ( is_array( $stored ) && isset( $stored['api_url'] ) && untrailingslashit( $stored['api_url'] ) === $old_url ) {
			$stored['api_url'] = $new_url;
			update_option( self::OPTION, $stored, false );
		}
	}

	private function settings() {
		return wp_parse_args( get_option( self::OPTION, array() ), $this->defaults() );
	}

	public function admin_menu() {
		add_options_page( 'Xplore Pondy Events', 'Xplore Pondy Events', 'manage_options', 'pyinfo-xplore-events', array( $this, 'settings_page' ) );
	}

	public function register_settings() {
		register_setting( 'pyinfo_xplore_events_group', self::OPTION, array( $this, 'sanitize_settings' ) );
	}

	public function sanitize_settings( $input ) {
		$defaults = $this->defaults();
		$url = isset( $input['api_url'] ) ? esc_url_raw( trim( $input['api_url'] ) ) : $defaults['api_url'];
		if ( ! $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			$url = $defaults['api_url'];
		}
		return array(
			'api_url'       => $url,
			'cache_minutes' => min( 120, max( 1, absint( $input['cache_minutes'] ?? $defaults['cache_minutes'] ) ) ),
			'show_category' => empty( $input['show_category'] ) ? 0 : 1,
			'show_excerpt'  => empty( $input['show_excerpt'] ) ? 0 : 1,
			'button_label'  => sanitize_text_field( $input['button_label'] ?? $defaults['button_label'] ),
		);
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s = $this->settings();
		$test = isset( $_GET['xpev_test'] ) ? sanitize_key( wp_unslash( $_GET['xpev_test'] ) ) : '';
		$message = isset( $_GET['xpev_message'] ) ? sanitize_text_field( wp_unslash( $_GET['xpev_message'] ) ) : '';
		?>
		<div class="wrap">
			<h1>Xplore Pondy Events</h1>
			<p>Connect pyinfo.in to the public events feed on app.xplorepondy.com.</p>
			<?php if ( 'success' === $test ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $message ? $message : 'The API connection succeeded.' ); ?></p></div>
			<?php elseif ( 'error' === $test ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $message ? $message : 'The API connection failed. Check the diagnostic details.' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'pyinfo_xplore_events_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="pyinfo-xpev-api">Events API URL</label></th><td><input id="pyinfo-xpev-api" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[api_url]" value="<?php echo esc_attr( $s['api_url'] ); ?>" required><p class="description">Default: https://xplorepondy.com/wp-json/xplore/v1/events</p></td></tr>
					<tr><th scope="row"><label for="pyinfo-xpev-cache">Cache duration</label></th><td><input id="pyinfo-xpev-cache" type="number" min="1" max="120" name="<?php echo esc_attr( self::OPTION ); ?>[cache_minutes]" value="<?php echo esc_attr( $s['cache_minutes'] ); ?>"> minutes</td></tr>
					<tr><th scope="row">Card details</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_category]" value="1" <?php checked( $s['show_category'], 1 ); ?>> Show event category</label><br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_excerpt]" value="1" <?php checked( $s['show_excerpt'], 1 ); ?>> Show short description</label></td></tr>
					<tr><th scope="row"><label for="pyinfo-xpev-button">Button label</label></th><td><input id="pyinfo-xpev-button" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>"></td></tr>
				</table>
				<?php submit_button( 'Save settings' ); ?>
			</form>
			<hr>
			<h2>API connection diagnostic</h2>
			<p>Test the configured endpoint from the pyinfo.in server. This checks server-to-server access, not browser access.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pyinfo_xpev_test_api">
				<?php wp_nonce_field( 'pyinfo_xpev_test_api' ); ?>
				<?php submit_button( 'Test API connection', 'secondary', 'submit', false ); ?>
			</form>
			<hr>
			<p><strong>Shortcode:</strong> <code>[xplore_pondy_events]</code></p>
			<p><strong>Example:</strong> <code>[xplore_pondy_events limit="8" columns="4" category="all" layout="grid"]</code></p>
			<p>Use <code>layout="carousel"</code> for a horizontally scrollable row. Set <code>category</code> to an Xplore Pondy event category ID.</p>
		</div>
		<?php
	}

	public function test_api() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to run this test.', 'pyinfo-xplore-events' ) ); }
		check_admin_referer( 'pyinfo_xpev_test_api' );
		$result = $this->request_events( 3 );
		$status = is_wp_error( $result ) ? 'error' : 'success';
		$message = is_wp_error( $result ) ? $result->get_error_message() : sprintf( 'Connection successful. The API returned %d event(s).', count( $result ) );
		$url = add_query_arg(
			array( 'page' => 'pyinfo-xplore-events', 'xpev_test' => $status, 'xpev_message' => rawurlencode( $message ) ),
			admin_url( 'options-general.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public function register_assets() {
		wp_register_style( 'pyinfo-xplore-events', plugins_url( 'assets/events.css', __FILE__ ), array(), self::VERSION );
	}

	private function cache_key( $api, $query ) {
		return self::CACHE_PREFIX . md5( $api . wp_json_encode( $query ) );
	}

	private function request_events( $limit, $category = 'all' ) {
		$s = $this->settings();
		$api = trim( $s['api_url'] );
		if ( ! $api || ! wp_http_validate_url( $api ) || 'https' !== wp_parse_url( $api, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'pyinfo_xpev_invalid_url', 'The configured API URL is invalid. Use a valid HTTPS URL.' );
		}
		$query = array( 'per_page' => min( 50, max( 1, absint( $limit ) ) ), 'page' => 1, 'upcoming' => 'true' );
		if ( 'all' !== $category && absint( $category ) ) { $query['category'] = absint( $category ); }

		$request_args = array(
			'timeout'             => 20,
			'redirection'         => 3,
			'headers'             => array( 'Accept' => 'application/json, text/html;q=0.9, */*;q=0.8' ),
			'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
			'limit_response_size' => 2 * MB_IN_BYTES,
		);
		$primary_url = add_query_arg( $query, $api );
		$response = wp_remote_get( $primary_url, $request_args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'pyinfo_xpev_transport', 'Primary API request failed (' . $primary_url . '): ' . $response->get_error_message() );
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$attempt_diagnostics = array( $this->response_diagnostic( 'REST path', $primary_url, $response ) );

		// Some hosting/WAF configurations reject the /wp-json/ path. Retry the
		// same public route through WordPress' rest_route query-string endpoint.
		if ( 406 === $http_code ) {
			$parts = wp_parse_url( $api );
			if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
				$origin = $parts['scheme'] . '://' . $parts['host'] . ( empty( $parts['port'] ) ? '' : ':' . absint( $parts['port'] ) ) . '/';
				$fallback_url = add_query_arg( array_merge( array( 'rest_route' => '/xplore/v1/events' ), $query ), $origin );
				$fallback_response = wp_remote_get( $fallback_url, $request_args );
				if ( is_wp_error( $fallback_response ) ) {
					$attempt_diagnostics[] = 'rest_route fallback transport error: ' . $fallback_response->get_error_message();
				} else {
					$attempt_diagnostics[] = $this->response_diagnostic( 'rest_route fallback', $fallback_url, $fallback_response );
					$response = $fallback_response;
					$http_code = (int) wp_remote_retrieve_response_code( $response );
				}
			}
		}
		$body = wp_remote_retrieve_body( $response );
		if ( 200 !== $http_code ) {
			$detail = wp_strip_all_tags( substr( (string) $body, 0, 800 ) );
			$diagnostic = implode( ' || ', $attempt_diagnostics );
			return new WP_Error(
				'pyinfo_xpev_http_' . $http_code,
				sprintf( 'Xplore Pondy API request failed. Final HTTP status: %d. Attempts: %s. Final response body: %s', $http_code, $diagnostic, $detail ? $detail : '(empty response)' )
			);
		}
		$data = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new WP_Error( 'pyinfo_xpev_bad_json', 'The Xplore Pondy API returned invalid JSON: ' . json_last_error_msg() );
		}
		if ( isset( $data['code'], $data['message'] ) && isset( $data['data'] ) ) {
			return new WP_Error( sanitize_key( $data['code'] ), 'Xplore Pondy API error: ' . sanitize_text_field( $data['message'] ) );
		}
		$items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : ( isset( $data['events'] ) && is_array( $data['events'] ) ? $data['events'] : $data );
		if ( ! is_array( $items ) ) { return new WP_Error( 'pyinfo_xpev_bad_shape', 'The Xplore Pondy API response did not contain an events array.' ); }
		$items = array_values( array_filter( $items, 'is_array' ) );
		return $items;
	}


	/**
	 * Build a concise diagnostic for an upstream HTTP response.
	 */
	private function response_diagnostic( $label, $url, $response ) {
		$headers = wp_remote_retrieve_headers( $response );
		$content_type = isset( $headers['content-type'] ) ? (string) $headers['content-type'] : '(not supplied)';
		$server = isset( $headers['server'] ) ? (string) $headers['server'] : '(not supplied)';
		$via = isset( $headers['via'] ) ? (string) $headers['via'] : '(not supplied)';
		return sprintf(
			'%s: HTTP %d; URL %s; Content-Type %s; Server %s; Via %s',
			sanitize_text_field( $label ),
			(int) wp_remote_retrieve_response_code( $response ),
			esc_url_raw( $url ),
			sanitize_text_field( $content_type ),
			sanitize_text_field( $server ),
			sanitize_text_field( $via )
		);
	}

	private function fetch_events( $args ) {
		$s = $this->settings();
		$api = trailingslashit( $s['api_url'] );
		$query = array( 'per_page' => min( 50, max( 1, absint( $args['limit'] ) ) ), 'page' => 1, 'upcoming' => 'true' );
		if ( 'all' !== $args['category'] && absint( $args['category'] ) ) { $query['category'] = absint( $args['category'] ); }
		$cache_key = $this->cache_key( $api, $query );
		$cached = get_transient( $cache_key );
		if ( false !== $cached ) { return $cached; }

		$items = $this->request_events( $args['limit'], $args['category'] );
		if ( is_wp_error( $items ) ) {
			$last_good = get_option( self::LAST_GOOD, array() );
			$stale_key = md5( $api . '|' . $args['category'] );
			if ( isset( $last_good[ $stale_key ]['items'] ) && is_array( $last_good[ $stale_key ]['items'] ) ) {
				return array_slice( $last_good[ $stale_key ]['items'], 0, $args['limit'] );
			}
			return $items;
		}
		set_transient( $cache_key, $items, MINUTE_IN_SECONDS * absint( $s['cache_minutes'] ) );
		$last_good = get_option( self::LAST_GOOD, array() );
		$stale_key = md5( $api . '|' . $args['category'] );
		$last_good[ $stale_key ] = array( 'items' => $items, 'updated' => time() );
		update_option( self::LAST_GOOD, $last_good, false );
		return $items;
	}

	private function field( $item, $keys, $default = '' ) {
		foreach ( $keys as $key ) {
			if ( isset( $item[ $key ] ) && '' !== $item[ $key ] && null !== $item[ $key ] ) { return $item[ $key ]; }
		}
		return $default;
	}

	private function image_url( $item ) {
		$image = $this->field( $item, array( 'cover_image', 'image', 'featured_image', 'image_url', 'thumbnail' ) );
		if ( is_array( $image ) ) { $image = $this->field( $image, array( 'url', 'source_url', 'src' ) ); }
		if ( ! $image && ! empty( $item['_embedded']['wp:featuredmedia'][0]['source_url'] ) ) { $image = $item['_embedded']['wp:featuredmedia'][0]['source_url']; }
		return esc_url( $image );
	}

	private function category_label( $item ) {
		$category = $this->field( $item, array( 'category_name', 'category', 'event_category' ) );
		if ( ! $category && ! empty( $item['categories'][0] ) ) { $category = $item['categories'][0]; }
		if ( is_array( $category ) ) { $category = $this->field( $category, array( 'name', 'title', 'label' ) ); }
		if ( is_numeric( $category ) ) { return ''; }
		return sanitize_text_field( wp_strip_all_tags( (string) $category ) );
	}


	private function archive_term_names( $terms ) {
		$names = array();
		if ( ! is_array( $terms ) ) return $names;
		foreach ( $terms as $term ) {
			$name = is_array( $term ) ? ( $term['name'] ?? $term['label'] ?? '' ) : $term;
			if ( is_string( $name ) && '' !== trim( $name ) ) $names[] = sanitize_text_field( $name );
		}
		return array_values( array_unique( $names ) );
	}

	private function archive_starting_price( $item ) {
		$prices = array();
		$tickets = isset( $item['ticket_types'] ) && is_array( $item['ticket_types'] ) ? $item['ticket_types'] : array();
		foreach ( $tickets as $ticket ) {
			if ( ! is_array( $ticket ) ) continue;
			foreach ( array( 'price', 'ticket_price', 'amount', 'regular_price' ) as $key ) {
				if ( isset( $ticket[ $key ] ) && is_numeric( $ticket[ $key ] ) && (float) $ticket[ $key ] > 0 ) {
					$prices[] = (float) $ticket[ $key ];
					break;
				}
			}
		}
		return $prices ? 'Tickets from ₹' . number_format_i18n( min( $prices ), 0 ) : '';
	}

	private function render_archive_card( $item, $settings ) {
		$title = $this->field( $item, array( 'title', 'name' ), 'Event' );
		$title = wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
		$url = $this->field( $item, array( 'url', 'link', 'permalink' ) );
		if ( ! $url && ! empty( $item['slug'] ) ) $url = 'https://app.xplorepondy.com/events/' . rawurlencode( $item['slug'] ) . '/';
		$url = esc_url( $url );
		if ( ! $url ) return '';
		$image = $this->image_url( $item );
		$start = $this->field( $item, array( 'start_datetime', 'start_date', 'event_date', 'date' ) );
		$date_label = '';
		if ( $start ) {
			try {
				$date = new DateTime( (string) $start, wp_timezone() );
				$date_label = wp_date( 'D, j M, Y · g:i A', $date->getTimestamp(), wp_timezone() );
			} catch ( Exception $e ) {}
		}
		$venue = sanitize_text_field( $this->field( $item, array( 'venue_name', 'venue', 'location_name' ) ) );
		$address = sanitize_text_field( $this->field( $item, array( 'venue_address', 'address' ) ) );
		$tags = array_merge(
			$this->archive_term_names( $item['categories'] ?? array() ),
			$this->archive_term_names( $item['event_types'] ?? array() )
		);
		$tags = array_slice( array_values( array_unique( $tags ) ), 0, 3 );
		$price = $this->archive_starting_price( $item );
		$excerpt = $this->field( $item, array( 'excerpt', 'description', 'summary' ) );
		if ( is_array( $excerpt ) ) $excerpt = $excerpt['rendered'] ?? '';
		$excerpt = wp_trim_words( wp_strip_all_tags( html_entity_decode( (string) $excerpt, ENT_QUOTES, 'UTF-8' ) ), 16 );
		ob_start(); ?>
		<article class="pyinfo-xpev-archive-card">
			<a class="pyinfo-xpev-archive-poster" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php if ( $image ) : ?><img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy"><?php else : ?><span class="pyinfo-xpev-no-image">Event poster</span><?php endif; ?>
			</a>
			<div class="pyinfo-xpev-archive-info">
				<?php if ( $tags ) : ?><div class="pyinfo-xpev-tags"><?php foreach ( $tags as $tag ) : ?><span><?php echo esc_html( $tag ); ?></span><?php endforeach; ?></div><?php endif; ?>
				<h3><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $title ); ?></a></h3>
				<?php if ( $excerpt && $settings['show_excerpt'] ) : ?><p class="pyinfo-xpev-archive-excerpt"><?php echo esc_html( $excerpt ); ?></p><?php endif; ?>
				<?php if ( $venue ) : ?><p class="pyinfo-xpev-archive-meta">⌖ <?php echo esc_html( $venue ); ?></p><?php endif; ?>
				<?php if ( $address ) : ?><p class="pyinfo-xpev-archive-meta">◇ <?php echo esc_html( $address ); ?></p><?php endif; ?>
				<?php if ( $date_label ) : ?><p class="pyinfo-xpev-archive-meta">▦ <?php echo esc_html( $date_label ); ?></p><?php endif; ?>
				<div class="pyinfo-xpev-archive-footer"><strong><?php echo esc_html( $price ? $price : ( ! empty( $item['booking_enabled'] ) ? 'Book tickets' : 'Event details' ) ); ?></strong><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">View event →</a></div>
			</div>
		</article>
		<?php return ob_get_clean();
	}

	private function render_card( $item, $settings ) {
		$title = $this->field( $item, array( 'title', 'name' ), 'Event' );
		if ( is_array( $title ) ) { $title = $this->field( $title, array( 'rendered' ), 'Event' ); }
		$title = wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
		$url = $this->field( $item, array( 'url', 'link', 'permalink' ) );
		if ( ! $url && ! empty( $item['slug'] ) ) { $url = 'https://app.xplorepondy.com/events/' . rawurlencode( $item['slug'] ) . '/'; }
		$url = esc_url( $url );
		if ( ! $url ) { return ''; }
		$start = $this->field( $item, array( 'start_datetime', 'start_date', 'event_date', 'date' ) );
		$venue = sanitize_text_field( $this->field( $item, array( 'venue_name', 'venue', 'location_name' ) ) );
		$address = sanitize_text_field( $this->field( $item, array( 'venue_address', 'address' ) ) );
		$category = $this->category_label( $item );
		$excerpt = $this->field( $item, array( 'excerpt', 'description', 'summary' ) );
		if ( is_array( $excerpt ) ) { $excerpt = $this->field( $excerpt, array( 'rendered' ) ); }
		$excerpt = wp_trim_words( wp_strip_all_tags( html_entity_decode( (string) $excerpt, ENT_QUOTES, 'UTF-8' ) ), 20 );
		$image = $this->image_url( $item );
		$start_label = '';
		if ( $start ) {
			try {
				$date = new DateTime( (string) $start, wp_timezone() );
				$start_label = wp_date( 'D, j M Y · g:i A', $date->getTimestamp(), wp_timezone() );
			} catch ( Exception $e ) {
				$start_label = '';
			}
		}
		ob_start(); ?>
		<article class="pyinfo-xpev-card">
			<a class="pyinfo-xpev-media" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php if ( $image ) : ?><img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy"><?php else : ?><span class="pyinfo-xpev-no-image">Upcoming Event</span><?php endif; ?>
			</a>
			<div class="pyinfo-xpev-body">
				<?php if ( $settings['show_category'] && $category ) : ?><span class="pyinfo-xpev-category"><?php echo esc_html( $category ); ?></span><?php endif; ?>
				<h3><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $title ); ?></a></h3>
				<?php if ( $start_label ) : ?><p class="pyinfo-xpev-meta"><span aria-hidden="true">▦</span> <?php echo esc_html( $start_label ); ?></p><?php endif; ?>
				<?php if ( $venue || $address ) : ?><p class="pyinfo-xpev-meta"><span aria-hidden="true">⌖</span> <?php echo esc_html( $venue ? $venue : $address ); ?><?php if ( $venue && $address ) : ?> · <?php echo esc_html( $address ); ?><?php endif; ?></p><?php endif; ?>
				<?php if ( $settings['show_excerpt'] && $excerpt ) : ?><p class="pyinfo-xpev-excerpt"><?php echo esc_html( $excerpt ); ?></p><?php endif; ?>
				<a class="pyinfo-xpev-button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $settings['button_label'] ); ?> <span aria-hidden="true">→</span></a>
			</div>
		</article>
		<?php return ob_get_clean();
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'limit' => 24, 'columns' => 3, 'category' => 'all', 'layout' => 'grid', 'title' => '', 'empty_message' => 'No upcoming events are available right now.' ), $atts, 'xplore_pondy_events' );
		$args = array( 'limit' => min( 50, max( 1, absint( $atts['limit'] ) ) ), 'category' => sanitize_text_field( $atts['category'] ) );
		$items = $this->fetch_events( $args );
		if ( is_wp_error( $items ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="pyinfo-xpev-notice">' . esc_html( $items->get_error_message() ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=pyinfo-xplore-events' ) ) . '">Check API settings</a>.</p>';
			}
			return '<p class="pyinfo-xpev-empty">' . esc_html( $atts['empty_message'] ) . '</p>';
		}
		$settings = $this->settings();
		$columns = min( 6, max( 1, absint( $atts['columns'] ) ) );
		$layout = in_array( $atts['layout'], array( 'grid', 'carousel', 'archive' ), true ) ? $atts['layout'] : 'grid';
		wp_enqueue_style( 'pyinfo-xplore-events' );
		ob_start(); ?>
		<section class="pyinfo-xpev-wrap pyinfo-xpev-<?php echo esc_attr( $layout ); ?>" style="--pyinfo-xpev-columns:<?php echo esc_attr( $columns ); ?>">
			<?php if ( $atts['title'] ) : ?><h2 class="pyinfo-xpev-heading"><?php echo esc_html( $atts['title'] ); ?></h2><?php endif; ?>
			<?php if ( $items ) : ?><?php if ( 'archive' === $layout ) : ?><div class="pyinfo-xpev-archive-grid">
				<?php foreach ( array_slice( $items, 0, $args['limit'] ) as $item ) { echo $this->render_archive_card( $item, $settings ); } ?>
			</div><?php else : ?><div class="pyinfo-xpev-list">
				<?php foreach ( array_slice( $items, 0, $args['limit'] ) as $item ) { echo $this->render_card( $item, $settings ); } ?>
			</div><?php endif; ?><?php else : ?><p class="pyinfo-xpev-empty"><?php echo esc_html( $atts['empty_message'] ); ?></p><?php endif; ?>
		</section>
		<?php return ob_get_clean();
	}
}

new PYINFO_Xplore_Events();
