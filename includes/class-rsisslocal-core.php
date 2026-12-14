<?php
/**
 * Core configuration and lifecycle.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Site-scoped settings and lifecycle.
 *
 * @since 1.0.0
 */
class RSISSLOCAL_Core {
	/**
	 * Return default settings.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function defaults() {
		return array(
			'types'          => array( 'product', 'post', 'page' ),
			'taxonomies'     => array( 'product_cat', 'product_tag', 'category', 'post_tag' ),
			'image'          => 1,
			'similar'        => 1,
			'analytics'      => 0,
			'history'        => 0,
			'retention'      => 90,
			'delete_data'    => 0,
			'auto_footer'    => 0,
			'replace_native' => 0,
			'attribution'    => 0,
			'limit'          => 12,
			'color'          => '#17365d',
			'search_size'    => 'large',
			'weights'        => array(
				'title' => 10,
				'code'  => 12,
				'extra' => 5,
				'body'  => 2,
			),
			'synonyms'       => array(),
			'campaigns'      => array(),
			'engines'        => array(),
			'seo'            => array(),
			'blocks'         => array(),
			'quizzes'        => array(),
			'category_rules' => array(),
		);
	}
	/**
	 * Get settings.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function settings() {
		$settings = array_intersect_key( wp_parse_args( get_option( 'rsisslocal_settings', array() ), self::defaults() ), self::defaults() );
		$global   = get_option( 'rsiss_global_synonyms', null );
		if ( is_array( $global ) ) {
			$settings['synonyms'] = $global;
		}return $settings; }
	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		RSISSLOCAL_Privacy::hooks();
		if ( get_option( 'rsisslocal_schema' ) !== RSISSLOCAL_VERSION ) {
			self::install(); }
		RSISSLOCAL_Engine::hooks();
		RSISSLOCAL_Admin::hooks();
		RSISSLOCAL_Front::hooks();
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'attach_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'attach_order' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'paid_order' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'paid_order' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'paid_order' ) );
		add_action( 'rsisslocal_index_tick', array( 'RSISSLOCAL_Engine', 'cron' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Add background interval.
	 *
	 * @since 1.0.0
	 * @param array $s Schedules.
	 * @return array
	 */
	public static function schedules( $s ) {
		$s['rsisslocal_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every fifteen minutes (RSI)', 'rsi-smart-search-local' ),
		);
		return $s; }
	/**
	 * Schedule bounded jobs.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function schedule() {
		$event = wp_get_scheduled_event( 'rsisslocal_index_tick' );
		if ( $event && 'rsisslocal_fifteen_minutes' !== $event->schedule ) {
			wp_clear_scheduled_hook( 'rsisslocal_index_tick' );
		}
		if ( ! wp_next_scheduled( 'rsisslocal_index_tick' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'rsisslocal_fifteen_minutes', 'rsisslocal_index_tick' );
		}
	}
	/**
	 * Activation; multisite sites initialize independently.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function activate() {
		self::install(); }
	/**
	 * Clear scheduled tasks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'rsisslocal_index_tick' ); }
	/**
	 * Create schema.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		if ( false === get_option( 'rsisslocal_settings', false ) ) {
			$legacy = get_option( 'rsissfree_settings', false );
			if ( ! is_array( $legacy ) ) {
				$legacy = get_option( 'rsiss_settings', array() );
			}
			$local                = is_array( $legacy ) ? array_intersect_key( $legacy, self::defaults() ) : array();
			$local['delete_data'] = 0;
			add_option( 'rsisslocal_settings', $local, '', false );
		}
		// Clear the retired schedule; the new edition registers its own hook.
		wp_clear_scheduled_hook( 'rsissfree_index_tick' );
		add_option( 'rsisslocal_analytics_epoch', wp_generate_uuid4(), '', false );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_index (
            post_id bigint(20) unsigned NOT NULL,
            kind varchar(32) NOT NULL,
            title text NOT NULL,
            code text NOT NULL,
            extra longtext NOT NULL,
            body longtext NOT NULL,
            fingerprint varchar(16) NOT NULL DEFAULT '',
            PRIMARY KEY  (post_id),
            KEY kind (kind)
        ) $collate;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_counts (
            bucket varchar(64) NOT NULL,
            day date NOT NULL,
            hits bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (bucket,day)
        ) $collate;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_stats (
            day date NOT NULL,
            term varchar(160) NOT NULL,
            mode varchar(20) NOT NULL,
            searches bigint(20) unsigned NOT NULL DEFAULT 0,
            zeroes bigint(20) unsigned NOT NULL DEFAULT 0,
            clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (day,term,mode)
        ) $collate;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_product_hits (
            day date NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            hits bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (day,product_id)
        ) $collate;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_orders (
            order_id bigint(20) unsigned NOT NULL,
            day date NOT NULL,
            currency varchar(8) NOT NULL,
            amount decimal(20,6) NOT NULL,
            PRIMARY KEY  (order_id),
            KEY day (day)
        ) $collate;"
		);
		RSISSLOCAL_Analytics::install();
		update_option( 'rsisslocal_schema', RSISSLOCAL_VERSION, false );
	}
	/**
	 * Atomic fixed-window request limit.
	 *
	 * @since 1.0.0
	 * @param string $bucket Scope.
	 * @param int    $limit  Maximum.
	 * @param string $window Window key.
	 * @return bool
	 */
	public static function quota( $bucket, $limit, $window = 'day' ) {
		global $wpdb;
		if ( $limit < 1 ) {
			return false; }
		$day    = gmdate( 'Y-m-d' );
		$bucket = hash( 'sha256', $bucket . ( 'minute' === $window ? gmdate( 'Hi' ) : '' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}rsiss_counts (bucket,day,hits) VALUES (%s,%s,0)", $bucket, $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rsiss_counts SET hits=hits+1 WHERE bucket=%s AND day=%s AND hits<%d", $bucket, $day, $limit ) );
	}
	/**
	 * Normalize text for searching.
	 *
	 * @since 1.0.0
	 * @param string $value Text.
	 * @return string
	 */
	public static function norm( $value ) {
		$value = remove_accents( wp_strip_all_tags( (string) $value ) );
		return trim( preg_replace( '/\s+/u', ' ', function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value ) ) ); }
	/**
	 * Public, non-password-protected post.
	 *
	 * @since 1.0.0
	 * @param int $id ID.
	 * @return bool
	 */
	public static function visible( $id ) {
		$p = get_post( $id );
		if ( ! $p || 'publish' !== $p->post_status || '' !== $p->post_password || ! is_post_type_viewable( $p->post_type ) || ! in_array( $p->post_type, self::settings()['types'], true ) ) {
			return false; }
		if ( 'product' === $p->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! in_array( $product->get_catalog_visibility(), array( 'visible', 'search' ), true ) || ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) ) {
				return false; }
		}
		if ( function_exists( 'pll_get_post_language' ) && function_exists( 'pll_current_language' ) ) {
			$lang    = pll_get_post_language( $id );
			$current = pll_current_language();
			if ( $lang && $current && $lang !== $current ) {
				return false; }
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
		$current = apply_filters( 'wpml_current_language', null );
		if ( $current ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
			$details = apply_filters( 'wpml_post_language_details', null, $id );
			if ( is_array( $details ) && ! empty( $details['language_code'] ) && $current !== $details['language_code'] ) {
				return false; }
		}
		return (bool) apply_filters( 'rsiss_post_visible', true, $id );
	}
	/**
	 * Record a product result click without visitor identifiers.
	 *
	 * @since 1.0.0
	 * @param int $id Product ID.
	 * @return void
	 */
	public static function product_hit( $id ) {
		if ( ! RSISSLOCAL_Privacy::analytics_allowed() || 'product' !== get_post_type( $id ) || ! self::visible( $id ) ) {
			return;
		}global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}rsiss_product_hits (day,product_id,hits) VALUES (%s,%d,1) ON DUPLICATE KEY UPDATE hits=hits+1", gmdate( 'Y-m-d' ), $id ) );
		if ( ! empty( self::settings()['attribution'] ) && RSISSLOCAL_Privacy::attribution_allowed() && function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set(
				'rsisslocal_last_click',
				array(
					'id'    => $id,
					'time'  => time(),
					'epoch' => (string) get_option( 'rsisslocal_analytics_epoch', '0' ),
				)
			);}
	}
	/**
	 * Attach consented last-click attribution to an order via WooCommerce CRUD.
	 *
	 * @since 1.0.0
	 * @param object $order Order.
	 * @return void
	 */
	public static function attach_order( $order ) {
		if ( empty( self::settings()['attribution'] ) || ! RSISSLOCAL_Privacy::attribution_allowed() || ! function_exists( 'WC' ) || ! WC()->session || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}$click = WC()->session->get( 'rsisslocal_last_click' );
		if ( ! is_array( $click ) || empty( $click['time'] ) || (string) ( $click['epoch'] ?? '' ) !== (string) get_option( 'rsisslocal_analytics_epoch', '0' ) || time() - (int) $click['time'] > DAY_IN_SECONDS ) {
			return;
		}$order->update_meta_data( '_rsisslocal_attributed', (string) get_option( 'rsisslocal_analytics_epoch', '0' ) );
		WC()->session->__unset( 'rsisslocal_last_click' );
	}
	/**
	 * Count paid attributed orders once, by original currency.
	 *
	 * @since 1.0.0
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function paid_order( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) || empty( self::settings()['attribution'] ) || empty( self::settings()['analytics'] ) ) {
			return;
		}$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() || (string) $order->get_meta( '_rsisslocal_attributed' ) !== (string) get_option( 'rsisslocal_analytics_epoch', '0' ) ) {
			return;
		}global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}rsiss_orders (order_id,day,currency,amount) VALUES (%d,%s,%s,%s)", $order_id, gmdate( 'Y-m-d' ), $order->get_currency(), $order->get_total() ) );}
	/**
	 * Record anonymized aggregate.
	 *
	 * @since 1.0.0
	 * @param string $term  Query.
	 * @param string $mode  Mode.
	 * @param bool   $zero  No results.
	 * @param bool   $click Click.
	 * @return void
	 */
	public static function stat( $term, $mode, $zero = false, $click = false ) {
		if ( ! RSISSLOCAL_Privacy::analytics_allowed() ) {
			return; }
		$term = self::norm( $term );
		if ( '' === $term || preg_match( '/@|\d{5,}|https?:/i', $term ) ) {
			return; }
		$term = function_exists( 'mb_substr' ) ? mb_substr( $term, 0, 120 ) : substr( $term, 0, 120 );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}rsiss_stats (day,term,mode,searches,zeroes,clicks) VALUES (%s,%s,%s,%d,%d,%d) ON DUPLICATE KEY UPDATE searches=searches+VALUES(searches),zeroes=zeroes+VALUES(zeroes),clicks=clicks+VALUES(clicks)", gmdate( 'Y-m-d' ), $term, $mode, $click ? 0 : 1, $zero ? 1 : 0, $click ? 1 : 0 ) );
	}
}
