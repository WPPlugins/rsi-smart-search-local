<?php
/**
 * Administration and catalog tools.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Administration.
 *
 * @since 1.0.0
 */
class RSISSLOCAL_Admin {
	/**
	 * Registered menu hook.
	 *
	 * @var string
	 */
	private static $screen_hook = '';
	/**
	 * Register administration hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_rsisslocal_job', array( __CLASS__, 'job' ) );
		add_action( 'admin_post_rsisslocal_export', array( __CLASS__, 'export' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RSISSLOCAL_FILE ), array( __CLASS__, 'links' ) );}
	/**
	 * Settings link.
	 *
	 * @since 1.0.0
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( ( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' ) . '?page=rsisslocal' ) ) . '">' . esc_html__( 'Settings', 'rsi-smart-search-local' ) . '</a>' );
		return $links;}
	/**
	 * Add menu.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function menu() {
		if ( class_exists( 'WooCommerce' ) ) {
			self::$screen_hook = add_submenu_page( 'woocommerce', 'RSI Smart Search', 'RSI Smart Search', 'manage_options', 'rsisslocal', array( __CLASS__, 'page' ) );
		} else {
			self::$screen_hook = add_options_page( 'RSI Smart Search', 'RSI Smart Search', 'manage_options', 'rsisslocal', array( __CLASS__, 'page' ) );}}
	/**
	 * Register settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register() {
		register_setting( 'rsisslocal', 'rsisslocal_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );}
	/**
	 * Sanitize nested JSON data.
	 *
	 * @since 1.0.0
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	private static function clean( $value, $depth = 0 ) {
		if ( $depth > 8 ) {
			return null;
		}if ( is_array( $value ) ) {
			$out = array();
			foreach ( array_slice( $value, 0, 500, true ) as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_text_field( $k ) ] = self::clean( $v, $depth + 1 );
			}return $out;
		}if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}return is_scalar( $value ) ? $value : null;}
	/**
	 * Validate local search settings.
	 *
	 * @since 1.0.0
	 * @param mixed $raw Input.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$old = RSISSLOCAL_Core::settings();
		if ( ! is_array( $raw ) || ! current_user_can( 'manage_options' ) ) {
			return $old;
		}$out = $old;
		foreach ( array( 'types', 'taxonomies' ) as $field ) {
			$out[ $field ] = array_values( array_unique( array_map( 'sanitize_key', array_filter( (array) ( $raw[ $field ] ?? array() ), 'is_string' ) ) ) );}
		foreach ( array( 'image', 'similar', 'analytics', 'history', 'auto_footer', 'replace_native', 'attribution', 'delete_data' ) as $field ) {
			$out[ $field ] = empty( $raw[ $field ] ) ? 0 : 1;}
		$out['search_size'] = in_array( ( $raw['search_size'] ?? '' ), array( 'small', 'medium', 'large', 'full' ), true ) ? $raw['search_size'] : $old['search_size'];
		foreach ( array(
			'retention' => 365,
			'limit'     => 30,
		) as $field => $max ) {
			$out[ $field ] = max( in_array( $field, array( 'retention', 'limit' ), true ) ? 1 : 0, min( $max, absint( $raw[ $field ] ?? $old[ $field ] ) ) );}
		$color        = sanitize_hex_color( $raw['color'] ?? '' );
		$out['color'] = $color ? $color : $old['color'];
		foreach ( array( 'title', 'code', 'extra', 'body' ) as $field ) {
			$out['weights'][ $field ] = min( 100, absint( $raw['weights'][ $field ] ?? $old['weights'][ $field ] ) );}
		foreach ( array( 'synonyms', 'campaigns', 'engines', 'seo', 'blocks', 'quizzes', 'category_rules' ) as $field ) {
			if ( ! isset( $raw[ $field ] ) ) {
				continue;
			}$text = $raw[ $field ];
			if ( ! is_string( $text ) || strlen( $text ) > 150000 ) {
				continue;
			}$decoded = json_decode( $text, true );
			if ( '' === trim( $text ) ) {
				$decoded = array();
			}if ( ! is_array( $decoded ) ) {
				/* translators: %s: settings field. */add_settings_error( 'rsisslocal', 'rsiss_json', sprintf( __( 'Invalid JSON: %s. Previous value retained.', 'rsi-smart-search-local' ), $field ) );
				continue;
			}$out[ $field ] = self::clean( $decoded );}
		if ( $old['types'] !== $out['types'] ) {
			update_option( 'rsiss_cursor', 0, false );
		}return $out;
	}
	/**
	 * Load admin assets.
	 *
	 * @since 1.0.0
	 * @param string $hook Screen.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$screen_hook && ! in_array( $hook, array( 'settings_page_rsisslocal', 'woocommerce_page_rsisslocal' ), true ) ) {
			return;
		}wp_enqueue_style( 'rsiss-admin', plugins_url( 'assets/admin.css', RSISSLOCAL_FILE ), array(), RSISSLOCAL_VERSION );
		wp_enqueue_script( 'rsiss-admin', plugins_url( 'assets/admin.js', RSISSLOCAL_FILE ), array(), RSISSLOCAL_VERSION, true );
		wp_localize_script(
			'rsiss-admin',
			'rsissAdmin',
			array(
				'url'           => admin_url( 'admin-ajax.php' ),
				'site'          => get_current_blog_id(),
				'nonce'         => wp_create_nonce( 'rsisslocal_job' ),
				'failed'        => __( 'Request failed. Resume to retry.', 'rsi-smart-search-local' ),
				'approve'       => __( 'Approve / save', 'rsi-smart-search-local' ),
				'saved'         => __( 'Saved', 'rsi-smart-search-local' ),
				'exists'        => __( 'Example already exists.', 'rsi-smart-search-local' ),
				'complete'      => __( 'Complete', 'rsi-smart-search-local' ),
				'empty'         => __( 'No matching records.', 'rsi-smart-search-local' ),
				'processed'     => __( 'Processed', 'rsi-smart-search-local' ),
				'skipped'       => __( 'Skipped', 'rsi-smart-search-local' ),
				'select'        => __( 'Select at least one category or the entire catalog.', 'rsi-smart-search-local' ),
				'paused'        => __( 'Paused', 'rsi-smart-search-local' ),
				'noSuggestions' => __( 'No matching dictionary synonyms.', 'rsi-smart-search-local' ),
				'confirm'       => __( 'Start a new job? The previous cursor will be replaced.', 'rsi-smart-search-local' ),
			)
		);}
	/**
	 * Render settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = RSISSLOCAL_Core::settings();
		require dirname( __DIR__ ) . '/includes/admin-view.php';}
	/**
	 * Catalog operations with capability and CSRF checks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function job() {
		check_ajax_referer( 'rsisslocal_job', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Access denied.', 'rsi-smart-search-local' ), 403 );
		} $op = RSISSLOCAL_Catalog::field( 'op' );
		if ( 'index' === $op ) {
			wp_send_json_success( RSISSLOCAL_Engine::batch( absint( RSISSLOCAL_Catalog::field( 'cursor' ) ) ) );}
		RSISSLOCAL_Catalog::dispatch( $op );
	}
	/**
	 * Export aggregate analytics as safe CSV.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'rsi-smart-search-local' ) );
		}check_admin_referer( 'rsisslocal_export' );
		RSISSLOCAL_Analytics::export();}
}
