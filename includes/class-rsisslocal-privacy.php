<?php
/**
 * Optional search consent and analytics controls.
 *
 * @package RSISmartSearch
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Privacy controls; search is available regardless of consent. */
class RSISSLOCAL_Privacy {
	/** @var bool Explicit permission on the current search request. */
	private static $request_consent = false;

	/** Register privacy integration and authenticated deletion. */
	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		add_action( 'admin_notices', array( __CLASS__, 'purge_notice' ) );
		add_action( 'admin_post_rsisslocal_purge_analytics', array( __CLASS__, 'purge' ) );
		add_filter( 'wp_consent_api_registered_' . plugin_basename( RSISSLOCAL_FILE ), '__return_true' );
	}

	/**
	 * Set permission after nonce validation in the AJAX endpoint.
	 *
	 * @param bool $allowed Visitor choice.
	 * @return void
	 */
	public static function set_request_consent( $allowed ) {
		self::$request_consent = (bool) $allowed;
	}

	/**
	 * Require explicit local permission and respect a consent manager's veto.
	 *
	 * @return bool
	 */
	public static function analytics_allowed() {
		return ! empty( RSISSLOCAL_Core::settings()['analytics'] ) && self::$request_consent && self::browser_analytics() && ( ! function_exists( 'wp_has_consent' ) || wp_has_consent( 'statistics' ) );
	}

	/**
	 * Read the explicit first-party privacy preference; it contains no identifier.
	 *
	 * @return bool
	 */
	private static function browser_analytics() {
		$key = 'rsisslocal_consent_' . get_current_blog_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only visitor consent cookie; no privileged action.
		$value = isset( $_COOKIE[ $key ] ) && is_string( $_COOKIE[ $key ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $key ] ) ) : '';
		return in_array( $value, array( '10', '11' ), true );
	}

	/**
	 * Attribution additionally requires a merchant consent integration.
	 *
	 * @return bool
	 */
	public static function attribution_allowed() {
		return self::browser_analytics() && ! empty( RSISSLOCAL_Core::settings()['analytics'] ) && ( ! function_exists( 'wp_has_consent' ) || wp_has_consent( 'marketing' ) ) && (bool) apply_filters( 'rsiss_attribution_consent', false );
	}

	/**
	 * Versioned cache group prevents old reports appearing after deletion.
	 *
	 * @return string
	 */
	public static function report_group() {
		return 'rsisslocal_reports_' . (string) get_option( 'rsisslocal_analytics_epoch', '0' );
	}

	/** Register suggested privacy policy text. */
	public static function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'RSI Smart Search', esc_html__( 'The search index contains public catalog content. Search requests use a short-lived hashed IP-based rate limit for security. Optional search analytics record search terms, result counts, clicks, date, language, device and approximate country when available locally. Search terms may contain personal information. Optional browser history stores up to eight searches locally. Privacy choices are stored in a first-party cookie for up to 180 days and can be changed using Search privacy. Optional order attribution requires a separate merchant consent integration and records order identifiers, currency and totals. Analytics are retained for the configured period. The administrator can erase analytics. Search images are processed locally and not retained by this plugin. No external AI provider is contacted.', 'rsi-smart-search-local' ) );
		}
	}

	/** Show completion after the authenticated purge redirect. */
	public static function purge_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'settings_page_rsisslocal', 'woocommerce_page_rsisslocal' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice, not a deletion action.
		if ( isset( $_GET['rsisslocal_purged'] ) && is_string( $_GET['rsisslocal_purged'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['rsisslocal_purged'] ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Stored analytics erased.', 'rsi-smart-search-local' ) . '</p></div>';
		}
	}

	/** Delete analytics only on explicit authorized POST. */
	public static function purge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'rsi-smart-search-local' ) );
		}
		check_admin_referer( 'rsisslocal_purge_analytics' );
		if ( ! isset( $_POST['rsisslocal_confirm_purge'] ) || ! is_string( $_POST['rsisslocal_confirm_purge'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['rsisslocal_confirm_purge'] ) ) ) {
			wp_die( esc_html__( 'Confirm analytics deletion first.', 'rsi-smart-search-local' ) );
		}
		if ( RSISSLOCAL_Lifecycle::other_plugins() ) {
			wp_die( esc_html__( 'Shared data is protected while another RSI Smart Search edition is installed.', 'rsi-smart-search-local' ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit deletion of plugin-owned analytics tables; no native API.
		$a = $wpdb->query( "DELETE FROM {$wpdb->prefix}rsiss_events" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit deletion of plugin-owned analytics tables.
		$b = $wpdb->query( "DELETE FROM {$wpdb->prefix}rsiss_stats" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit deletion of plugin-owned analytics tables.
		$c = $wpdb->query( "DELETE FROM {$wpdb->prefix}rsiss_product_hits" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit deletion of plugin-owned analytics tables.
		$d = $wpdb->query( "DELETE FROM {$wpdb->prefix}rsiss_orders" );
		update_option( 'rsisslocal_analytics_epoch', wp_generate_uuid4(), false );
		if ( in_array( false, array( $a, $b, $c, $d ), true ) ) {
			wp_die( esc_html__( 'Some analytics could not be deleted. Check the database and try again.', 'rsi-smart-search-local' ) );
		}
		wp_safe_redirect( admin_url( ( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' ) . '?page=rsisslocal&tab=privacy&rsisslocal_purged=1' ) );
		exit;
	}
}
