<?php
/**
 * Plugin Name: pyinfo.in – Xplore Pondy Events
 * Description: Displays upcoming events from Xplore Pondy on pyinfo.in using the public Xplore Pondy Events REST API.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Sigaram Creations
 * License: GPL-2.0-or-later
 * Text Domain: pyinfo-xplore-events
 */

defined( 'ABSPATH' ) || exit;

final class PYINFO_Xplore_Events {
	const VERSION = '1.0.0';
	const OPTION  = 'pyinfo_xplore_events_settings';
	const CACHE_PREFIX = 'pyinfo_xpev_';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_shortcode( 'xplore_pondy_events', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function defaults() {
		return array(
			'api_url'       => 'https://app.xplorepondy.com/wp-json/xplore/v1/events',
			'cache_minutes' => 10,
			'show_category' => 1,
			'show_excerpt'  => 1,
			'button_label'  => 'View event',
		);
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
		return array(
			'api_url'       => esc_url_raw( isset( $input['api_url'] ) ? trim( $input['api_url'] ) : $defaults['api_url'] ),
			'cache_minutes' => min( 120, max( 1, absint( $input['cache_minutes'] ?? 10 ) ) ),
			'show_category' => empty( $input['show_category'] ) ? 0 : 1,
			'show_excerpt'  => empty( $input['show_excerpt'] ) ? 0 : 1,
			'button_label'  => sanitize_text_field( $input['button_label'] ?? $defaults['button_label'] ),
		);
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s = $this->settings();
		?>
		<div class="wrap">
			<h1>Xplore Pondy Events</h1>
			<p>Connect pyinfo.in to the public events feed on app.xplorepondy.com.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'pyinfo_xplore_events_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="pyinfo-xpev-api">Events API URL</label></th><td><input id="pyinfo-xpev-api" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[api_url]" value="<?php echo esc_attr( $s['api_url'] ); ?>" required><p class="description">Default: https://app.xplorepondy.com/wp-json/xplore/v1/events</p></td></tr>
					<tr><th scope="row"><label for="pyinfo-xpev-cache">Cache duration</label></th><td><input id="pyinfo-xpev-cache" type="number" min="1" max="120" name="<?php echo esc_attr( self::OPTION ); ?>[cache_minutes]" value="<?php echo esc_attr( $s['cache_minutes'] ); ?>"> minutes</td></tr>
					<tr><th scope="row">Card details</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_category]" value="1" <?php checked( $s['show_category'], 1 ); ?>> Show event category</label><br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_excerpt]" value="1" <?php checked( $s['show_excerpt'], 1 ); ?>> Show short description</label></td></tr>
					<tr><th scope="row"><label for="pyinfo-xpev-button">Button label</label></th><td><input id="pyinfo-xpev-button" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>"></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<hr><p><strong>Shortcode:</strong> <code>[xplore_pondy_events]</code></p>
			<p><strong>Example:</strong> <code>[xplore_pondy_events limit="8" columns="4" category="all" layout="grid"]</code></p>
			<p>Use <code>layout="carousel"</code> for a horizontally scrollable row. Set <code>category</code> to an Xplore Pondy event category ID.</p>
		</div>
		<?php
	}

	public function register_assets() {
		wp_register_style( 'pyinfo-xplore-events', plugins_url( 'assets/events.css', __FILE__ ), array(), self::VERSION );
	}

	private function fetch_events( $args ) {
		$s = $this->settings();
		$api = trailingslashit( $s['api_url'] );
		$query = array(
			'per_page' => min( 50, max( 1, absint( $args['limit'] ) ) ),
			'page'     => 1,
			'upcoming' => 'true',
		);
		if ( 'all' !== $args['category'] && absint( $args['category'] ) ) {
			$query['category'] = absint( $args['category'] );
		}
		$cache_key = self::CACHE_PREFIX . md5( $api . wp_json_encode( $query ) );
		$cached = get_transient( $cache_key );
		if ( false !== $cached ) { return $cached; }

		$response = wp_remote_get( add_query_arg( $query, $api ), array(
			'timeout'     => 12,
			'redirection' => 3,
			'headers'     => array( 'Accept' => 'application/json' ),
			'user-agent'  => 'pyinfo.in Xplore Pondy Events/' . self::VERSION,
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'pyinfo_xpev_api_error', 'Events from Xplore Pondy are temporarily unavailable.' );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) { return new WP_Error( 'pyinfo_xpev_bad_response', 'The Xplore Pondy events feed returned an invalid response.' ); }
		$items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : ( isset( $data['events'] ) && is_array( $data['events'] ) ? $data['events'] : $data );
		if ( ! is_array( $items ) ) { $items = array(); }
		set_transient( $cache_key, $items, MINUTE_IN_SECONDS * absint( $s['cache_minutes'] ) );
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

	private function render_card( $item, $settings, $args ) {
		$title = sanitize_text_field( $this->field( $item, array( 'title', 'name' ), 'Event' ) );
		if ( is_array( $title ) ) { $title = $this->field( $title, array( 'rendered' ), 'Event' ); }
		$title = wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
		$url = $this->field( $item, array( 'url', 'link', 'permalink' ) );
		if ( ! $url && ! empty( $item['slug'] ) ) { $url = 'https://app.xplorepondy.com/events/' . rawurlencode( $item['slug'] ) . '/'; }
		$url = esc_url( $url );
		if ( ! $url ) { return ''; }
		$start = $this->field( $item, array( 'start_datetime', 'start_date', 'event_date', 'date' ) );
		$venue = sanitize_text_field( $this->field( $item, array( 'venue_name', 'venue', 'location_name' ) ) );
		$address = sanitize_text_field( $this->field( $item, array( 'venue_address', 'address', 'location' ) ) );
		$category = $this->field( $item, array( 'category_name', 'category', 'event_category' ) );
		if ( is_array( $category ) ) { $category = $this->field( $category, array( 'name', 'title' ) ); }
		$excerpt = $this->field( $item, array( 'excerpt', 'description', 'summary' ) );
		if ( is_array( $excerpt ) ) { $excerpt = $this->field( $excerpt, array( 'rendered' ) ); }
		$excerpt = wp_trim_words( wp_strip_all_tags( html_entity_decode( (string) $excerpt, ENT_QUOTES, 'UTF-8' ) ), 20 );
		$image = $this->image_url( $item );
		$start_label = '';
		if ( $start ) {
			$timestamp = is_numeric( $start ) ? (int) $start : strtotime( (string) $start );
			if ( $timestamp ) { $start_label = wp_date( 'D, j M Y · g:i A', $timestamp, wp_timezone() ); }
		}
		ob_start(); ?>
		<article class="pyinfo-xpev-card">
			<a class="pyinfo-xpev-media" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">
				<?php if ( $image ) : ?><img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy"><?php else : ?><span class="pyinfo-xpev-no-image">Upcoming Event</span><?php endif; ?>
			</a>
			<div class="pyinfo-xpev-body">
				<?php if ( $settings['show_category'] && $category ) : ?><span class="pyinfo-xpev-category"><?php echo esc_html( $category ); ?></span><?php endif; ?>
				<h3><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $title ); ?></a></h3>
				<?php if ( $start_label ) : ?><p class="pyinfo-xpev-meta"><span aria-hidden="true">▦</span> <?php echo esc_html( $start_label ); ?></p><?php endif; ?>
				<?php if ( $venue || $address ) : ?><p class="pyinfo-xpev-meta"><span aria-hidden="true">⌖</span> <?php echo esc_html( $venue ? $venue : $address ); ?><?php if ( $venue && $address ) : ?> · <?php echo esc_html( $address ); ?><?php endif; ?></p><?php endif; ?>
				<?php if ( $settings['show_excerpt'] && $excerpt ) : ?><p class="pyinfo-xpev-excerpt"><?php echo esc_html( $excerpt ); ?></p><?php endif; ?>
				<a class="pyinfo-xpev-button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $settings['button_label'] ); ?> <span aria-hidden="true">→</span></a>
			</div>
		</article>
		<?php return ob_get_clean();
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'limit' => 8, 'columns' => 4, 'category' => 'all', 'layout' => 'grid', 'title' => '', 'empty_message' => 'No upcoming events are available right now.' ), $atts, 'xplore_pondy_events' );
		$args = array(
			'limit'    => min( 50, max( 1, absint( $atts['limit'] ) ) ),
			'category' => sanitize_text_field( $atts['category'] ),
		);
		$items = $this->fetch_events( $args );
		if ( is_wp_error( $items ) ) {
			if ( current_user_can( 'manage_options' ) ) { return '<p class="pyinfo-xpev-notice">' . esc_html( $items->get_error_message() ) . '</p>'; }
			return '';
		}
		$settings = $this->settings();
		$columns = min( 6, max( 1, absint( $atts['columns'] ) ) );
		$layout = in_array( $atts['layout'], array( 'grid', 'carousel' ), true ) ? $atts['layout'] : 'grid';
		wp_enqueue_style( 'pyinfo-xplore-events' );
		ob_start(); ?>
		<section class="pyinfo-xpev-wrap pyinfo-xpev-<?php echo esc_attr( $layout ); ?>" style="--pyinfo-xpev-columns:<?php echo esc_attr( $columns ); ?>">
			<?php if ( $atts['title'] ) : ?><h2 class="pyinfo-xpev-heading"><?php echo esc_html( $atts['title'] ); ?></h2><?php endif; ?>
			<?php if ( $items ) : ?><div class="pyinfo-xpev-list">
				<?php foreach ( array_slice( $items, 0, $args['limit'] ) as $item ) { if ( is_array( $item ) ) { echo $this->render_card( $item, $settings, $args ); } } ?>
			</div><?php else : ?><p class="pyinfo-xpev-empty"><?php echo esc_html( $atts['empty_message'] ); ?></p><?php endif; ?>
		</section>
		<?php return ob_get_clean();
	}
}

new PYINFO_Xplore_Events();
