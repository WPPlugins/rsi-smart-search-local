<?php
/**
 * Anonymous search reports and local insights.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Implement RSISS Analytics functionality.
 */
class RSISSLOCAL_Analytics {
	/**
	 * Install additive event schema.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();dbDelta(
			"CREATE TABLE {$wpdb->prefix}rsiss_events (
        event_id char(36) NOT NULL,
        day date NOT NULL,
        term varchar(160) NOT NULL,
        mode varchar(20) NOT NULL,
        language varchar(20) NOT NULL,
        device varchar(12) NOT NULL,
        country char(2) NOT NULL DEFAULT '',
        results int unsigned NOT NULL DEFAULT 0,
        clicks int unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (event_id),
        KEY day (day),
        KEY term (term)
    ) $collate;"
		);}
	/**
	 * Prepare signed anonymous search context; record only committed searches.
	 *
	 * @since 1.1.0
	 * @param string $term   Search term.
	 * @param string $mode   Search or analysis mode.
	 * @param int    $total  Number of results.
	 * @param bool   $commit Whether to record a confirmed search.
	 * @param string $locale Request locale.
	 * @return string
	 */
	public static function token( $term, $mode, $total, $commit, $locale = '' ) {
		if ( ! RSISSLOCAL_Privacy::analytics_allowed() ) {
			return '';
		}$term = RSISSLOCAL_Core::norm( $term );
		if ( preg_match( '/@|\d{5,}|https?:/i', $term ) ) {
			return '';
		}if ( '' === $term && ! in_array( $mode, array( 'image', 'similar' ), true ) ) {
			return '';
		}$term = function_exists( 'mb_substr' ) ? mb_substr( $term, 0, 120 ) : substr( $term, 0, 120 );
		$data  = array(
			'id'       => wp_generate_uuid4(),
			'day'      => gmdate( 'Y-m-d' ),
			'term'     => $term,
			'mode'     => $mode,
			'language' => preg_match( '/^[a-zA-Z]{2,3}(?:[-_][a-zA-Z0-9]{2,8}){0,2}$/D', $locale ) ? sanitize_key( str_replace( '-', '_', $locale ) ) : sanitize_key( get_locale() ),
			'device'   => wp_is_mobile() ? 'mobile' : 'desktop',
			'results'  => max( 0, (int) $total ),
			'time'     => time(),
			'epoch'    => (string) get_option( 'rsisslocal_analytics_epoch', '0' ),
		);
		if ( $commit ) {
			self::record( $data, false );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Signed, short-lived event payload encoding; never executable code.
		$payload = base64_encode( wp_json_encode( $data ) );
		return $payload . '.' . hash_hmac( 'sha256', $payload, wp_salt( 'nonce' ) );}
	/**
	 * Validate context before recording click; no cookies or visitor IDs.
	 *
	 * @since 1.1.0
	 * @param string $token Signed search event token.
	 * @return void
	 */
	public static function click( $token ) {
		if ( ! RSISSLOCAL_Privacy::analytics_allowed() || strlen( $token ) > 2000 ) {
			return;
		}$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) ), $parts[1] ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Signed, short-lived event payload encoding; never executable code.
		$data = json_decode( base64_decode( $parts[0], true ), true );
		if ( ! is_array( $data ) || (string) ( $data['epoch'] ?? '' ) !== (string) get_option( 'rsisslocal_analytics_epoch', '0' ) || empty( $data['time'] ) || time() - (int) $data['time'] > DAY_IN_SECONDS ) {
			return;
		}self::record( $data, true );}
	/**
	 * Insert once, counting clicks on the same search context.
	 *
	 * @since 1.1.0
	 * @param array $d     Validated event data.
	 * @param bool  $click Whether this is a click.
	 * @return void
	 */
	private static function record( $d, $click ) {
		global $wpdb;
		$country = '';
		if ( class_exists( 'WC_Geolocation' ) ) {
			$geo  = WC_Geolocation::geolocate_ip( '', false, false );
			$code = strtoupper( (string) ( $geo['country'] ?? '' ) );
			if ( preg_match( '/^[A-Z]{2}$/D', $code ) ) {
				$country = $code;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}rsiss_events (event_id,day,term,mode,language,device,country,results,clicks) VALUES (%s,%s,%s,%s,%s,%s,%s,%d,%d) ON DUPLICATE KEY UPDATE clicks=clicks+VALUES(clicks)", $d['id'], $d['day'], $d['term'], $d['mode'], $d['language'], $d['device'], $country, $d['results'], $click ? 1 : 0 ) );}
	/**
	 * Read report fields with bounded defaults.
	 *
	 * @since 1.1.0
	 * @param string $key Request field name.
	 * @return string
	 */
	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report navigation; export has its own nonce and capability check.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';}
	/**
	 * Report filters.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	private static function filters() {
		$f = array(
			'from'     => self::field( 'from' ),
			'to'       => self::field( 'to' ),
			'query'    => self::field( 'query' ),
			'mode'     => self::field( 'mode' ),
			'language' => self::field( 'language' ),
			'device'   => self::field( 'device' ),
			'country'  => self::field( 'country' ),
		);
		foreach ( array(
			'from' => gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ),
			'to'   => gmdate( 'Y-m-d' ),
		) as $key => $default ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $f[ $key ] ) ) {
				$f[ $key ] = $default;
			}
		}if ( $f['from'] > $f['to'] ) {
			list($f['from'], $f['to']) = array( $f['to'], $f['from'] );
		}$f['country'] = strtoupper( $f['country'] );
		return $f;}
	/**
	 * Build bound filter arguments shared by dashboard and exports.
	 *
	 * @since 1.1.0
	 * @param array $f Validated report filters.
	 * @return array
	 */
	private static function filter_args( $f ) {
		global $wpdb;
		return array( $f['from'], $f['to'], '%' . $wpdb->esc_like( RSISSLOCAL_Core::norm( $f['query'] ) ) . '%', $f['mode'], $f['mode'], $f['language'], $f['language'], $f['device'], $f['device'], $f['country'], $f['country'] );
	}

	/**
	 * Read aggregate report rows.
	 *
	 * @since 1.1.0
	 * @param array  $f     Validated report filters.
	 * @param string $group Report grouping column.
	 * @param int    $limit Maximum number of records.
	 * @param bool   $fresh Bypass report caching for CSV exports.
	 * @return array
	 */
	private static function rows( $f, $group = 'term', $limit = 50, $fresh = false ) {
		global $wpdb;
		if ( ! in_array( $group, array( 'day', 'term', 'mode', 'language', 'device', 'country' ), true ) ) {
			return array();
		}
		$args      = array_merge( array( $group ), self::filter_args( $f ), array( $group, absint( $limit ) ) );
		$cache_key = 'group_' . hash( 'sha256', wp_json_encode( $args ) );
		$rows      = $fresh ? false : wp_cache_get( $cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT CASE %s WHEN 'day' THEN CAST(day AS CHAR) WHEN 'term' THEN term WHEN 'mode' THEN mode WHEN 'language' THEN language WHEN 'device' THEN device ELSE country END AS label,COUNT(*) AS searches,SUM(results=0) AS zeroes,SUM(clicks>0) AS clicked,SUM(clicks) AS clicks,AVG(results) AS average FROM {$wpdb->prefix}rsiss_events WHERE day BETWEEN %s AND %s AND term LIKE %s AND (%s = '' OR mode = %s) AND (%s = '' OR language = %s) AND (%s = '' OR device = %s) AND (%s = '' OR country = %s) GROUP BY label ORDER BY CASE WHEN %s = 'day' THEN label ELSE '' END ASC, searches DESC LIMIT %d",
					$args[0],
					$args[1],
					$args[2],
					$args[3],
					$args[4],
					$args[5],
					$args[6],
					$args[7],
					$args[8],
					$args[9],
					$args[10],
					$args[11],
					$args[12],
					$args[13]
				),
				ARRAY_A
			);
			if ( ! $fresh && is_array( $rows ) ) {
				wp_cache_set( $cache_key, $rows, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Simple report bar visualization.
	 *
	 * @since 1.1.0
	 * @param string $title Report heading.
	 * @param array  $rows  Report rows.
	 * @return void
	 */
	private static function bars( $title, $rows ) {
		$max = max(
			array_merge(
				array( 1 ),
				array_map(
					function ( $r ) {
						return (int) $r['searches'];
					},
					$rows
				)
			)
		);?><div class="rsiss-chart"><h3><?php echo esc_html( $title ); ?></h3>
		<?php
		foreach ( $rows as $r ) {
			?>
	<div class="rsiss-bar-row"><span><?php echo esc_html( '' === $r['label'] ? __( 'Unknown', 'rsi-smart-search-local' ) : $r['label'] ); ?></span><div class="rsiss-bar-track"><span style="width:<?php echo esc_attr( round( 100 * $r['searches'] / $max ) ); ?>%"></span></div><strong><?php echo esc_html( $r['searches'] ); ?></strong></div>
			<?php
		}if ( ! $rows ) {
			esc_html_e( 'No matching records.', 'rsi-smart-search-local' );}
		?>
</div>
		<?php
	}
	/**
	 * Render term table.
	 *
	 * @since 1.1.0
	 * @param array $rows Report rows.
	 * @return void
	 */
	private static function table( $rows ) {
		?>
	<table class="widefat striped"><thead><tr>
		<?php
		foreach ( array( __( 'Search term', 'rsi-smart-search-local' ), __( 'Searches', 'rsi-smart-search-local' ), __( 'No results', 'rsi-smart-search-local' ), __( 'Clicks', 'rsi-smart-search-local' ), __( 'Search CTR', 'rsi-smart-search-local' ), __( 'Average results', 'rsi-smart-search-local' ) ) as $label ) {
			?>
		<th><?php echo esc_html( $label ); ?></th><?php } ?></tr></thead><tbody>
		<?php
		foreach ( $rows as $r ) {
			?>
		<tr><td><?php echo esc_html( '' === $r['label'] ? __( 'Unknown', 'rsi-smart-search-local' ) : $r['label'] ); ?></td><td><?php echo esc_html( $r['searches'] ); ?></td><td><?php echo esc_html( $r['zeroes'] ); ?></td><td><?php echo esc_html( $r['clicks'] ); ?></td><td><?php echo esc_html( number_format_i18n( 100 * $r['clicked'] / max( 1, $r['searches'] ), 1 ) . '%' ); ?></td><td><?php echo esc_html( number_format_i18n( (float) $r['average'], 1 ) ); ?></td></tr><?php } ?></tbody></table>
		<?php
	}
	/**
	 * Render analytics tab.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public static function panel() {
		global $wpdb;
		$f           = self::filters();
		$filter_args = self::filter_args( $f );
		$r_cache_key = 'summary_' . hash( 'sha256', wp_json_encode( $filter_args ) );
		$r           = wp_cache_get( $r_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $r ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$r = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) searches,COUNT(DISTINCT NULLIF(term,'')) unique_terms,SUM(results=0) zeroes,SUM(clicks>0) clicked,SUM(clicks) clicks,AVG(results) average FROM {$wpdb->prefix}rsiss_events WHERE day BETWEEN %s AND %s AND term LIKE %s AND (%s = '' OR mode = %s) AND (%s = '' OR language = %s) AND (%s = '' OR device = %s) AND (%s = '' OR country = %s)",
					$filter_args[0],
					$filter_args[1],
					$filter_args[2],
					$filter_args[3],
					$filter_args[4],
					$filter_args[5],
					$filter_args[6],
					$filter_args[7],
					$filter_args[8],
					$filter_args[9],
					$filter_args[10]
				),
				ARRAY_A
			);
			if ( is_array( $r ) ) {
				wp_cache_set( $r_cache_key, $r, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		$r   = array_merge(
			array(
				'searches'     => 0,
				'unique_terms' => 0,
				'zeroes'       => 0,
				'clicked'      => 0,
				'clicks'       => 0,
				'average'      => 0,
			),
			is_array( $r ) ? $r : array()
		);
		$n   = max( 1, (int) $r['searches'] );
		$url = admin_url( ( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' ) );
		?>
	<section data-panel="analytics" class="rsiss-panel" 
		<?php
		if ( 'analytics' !== self::field( 'tab' ) ) {
			echo 'hidden';}
		?>
	><h2><?php esc_html_e( 'RSI Search Analytics', 'rsi-smart-search-local' ); ?></h2><p><?php esc_html_e( 'Confirmed searches and searches with clicks. Keystrokes are not counted. New detailed metrics begin with version 1.1.0. No visitor identifiers are collected.', 'rsi-smart-search-local' ); ?></p>
		<?php
		if ( empty( RSISSLOCAL_Core::settings()['analytics'] ) ) {
			?>
		<p class="notice notice-warning inline"><?php esc_html_e( 'Analytics is disabled. Enable it in General.', 'rsi-smart-search-local' ); ?></p><?php } ?><form method="get" action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="page" value="rsisslocal"><input type="hidden" name="tab" value="analytics"><div class="rsiss-filters">
		<?php
		foreach ( array(
			'from'    => __( 'From', 'rsi-smart-search-local' ),
			'to'      => __( 'To', 'rsi-smart-search-local' ),
			'query'   => __( 'Query contains', 'rsi-smart-search-local' ),
			'country' => __( 'Country ISO code', 'rsi-smart-search-local' ),
		) as $key => $label ) {
			?>
	<label><?php echo esc_html( $label ); ?><input type="<?php echo esc_attr( in_array( $key, array( 'query', 'country' ), true ) ? 'search' : 'date' ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $f[ $key ] ); ?>"></label>
			<?php
		}
		$languages = wp_cache_get( 'languages', RSISSLOCAL_Privacy::report_group() );
		if ( false === $languages ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned report data with short-lived object cache.
			$languages = $wpdb->get_col( "SELECT DISTINCT language FROM {$wpdb->prefix}rsiss_events ORDER BY language" );
			if ( is_array( $languages ) ) {
				wp_cache_set( 'languages', $languages, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		foreach ( array(
			'mode'     => array( __( 'Search type', 'rsi-smart-search-local' ), array( 'text', 'image', 'similar' ) ),
			'device'   => array( __( 'Device', 'rsi-smart-search-local' ), array( 'desktop', 'mobile' ) ),
			'language' => array( __( 'Language', 'rsi-smart-search-local' ), (array) $languages ),
		) as $key => $item ) {
			?>
	<label><?php echo esc_html( $item[0] ); ?><select name="<?php echo esc_attr( $key ); ?>"><option value=""><?php esc_html_e( 'All', 'rsi-smart-search-local' ); ?></option>
			<?php
			foreach ( $item[1] as $value ) {
				?>
	<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $f[ $key ], $value ); ?>><?php echo esc_html( $value ); ?></option><?php } ?></select></label><?php } ?></div><p><button class="button button-primary"><?php esc_html_e( 'Apply filters', 'rsi-smart-search-local' ); ?></button> 
		<?php
		foreach ( array(
			'queries'  => __( 'Export queries CSV', 'rsi-smart-search-local' ),
			'history'  => __( 'Export history CSV', 'rsi-smart-search-local' ),
			'segments' => __( 'Export segments CSV', 'rsi-smart-search-local' ),
			'legacy'   => __( 'Export legacy CSV', 'rsi-smart-search-local' ),
		) as $key => $label ) {
			?>
	<a class="button" href="
			<?php
			echo esc_url(
				wp_nonce_url(
					add_query_arg(
						array_merge(
							$f,
							array(
								'action' => 'rsisslocal_export',
								'report' => $key,
							)
						),
						admin_url( 'admin-post.php' )
					),
					'rsisslocal_export'
				)
			);
			?>
"><?php echo esc_html( $label ); ?></a> <?php } ?></p></form><div class="rsiss-kpis">
		<?php
		foreach ( array(
			__( 'Searches', 'rsi-smart-search-local' )   => $r['searches'],
			__( 'Unique queries', 'rsi-smart-search-local' ) => $r['unique_terms'],
			__( 'No results', 'rsi-smart-search-local' ) => number_format_i18n( 100 * $r['zeroes'] / $n, 1 ) . '%',
			__( 'Search CTR', 'rsi-smart-search-local' ) => number_format_i18n( 100 * $r['clicked'] / $n, 1 ) . '%',
			__( 'Clicks', 'rsi-smart-search-local' )     => (int) $r['clicks'],
			__( 'Average results', 'rsi-smart-search-local' ) => number_format_i18n( (float) $r['average'], 1 ),
		) as $label => $value ) {
			?>
	<div><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( $value ); ?></strong></div><?php } ?></div><div class="rsiss-charts">
		<?php
		self::bars( __( 'Daily trends', 'rsi-smart-search-local' ), self::rows( $f, 'day', 365 ) );
		self::bars( __( 'Search types', 'rsi-smart-search-local' ), self::rows( $f, 'mode' ) );
		self::bars( __( 'Country (where geolocation is available)', 'rsi-smart-search-local' ), self::rows( $f, 'country' ) );
		self::bars( __( 'Devices', 'rsi-smart-search-local' ), self::rows( $f, 'device' ) );
		self::bars( __( 'Languages', 'rsi-smart-search-local' ), self::rows( $f, 'language' ) );
		?>
</div><h3><?php esc_html_e( 'Top searches', 'rsi-smart-search-local' ); ?></h3><?php self::table( self::rows( $f ) ); ?><h3><?php esc_html_e( 'Searches without results', 'rsi-smart-search-local' ); ?></h3>
		<?php
		$zero_cache_key = 'zero_' . hash( 'sha256', wp_json_encode( $filter_args ) );
		$zero           = wp_cache_get( $zero_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $zero ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$zero = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT term AS label,COUNT(*) searches,SUM(results=0) zeroes,SUM(clicks>0) clicked,SUM(clicks) clicks,AVG(results) average FROM {$wpdb->prefix}rsiss_events WHERE day BETWEEN %s AND %s AND term LIKE %s AND (%s = '' OR mode = %s) AND (%s = '' OR language = %s) AND (%s = '' OR device = %s) AND (%s = '' OR country = %s) GROUP BY term HAVING zeroes>0 ORDER BY zeroes DESC LIMIT 50",
					$filter_args[0],
					$filter_args[1],
					$filter_args[2],
					$filter_args[3],
					$filter_args[4],
					$filter_args[5],
					$filter_args[6],
					$filter_args[7],
					$filter_args[8],
					$filter_args[9],
					$filter_args[10]
				),
				ARRAY_A
			);
			if ( is_array( $zero ) ) {
				wp_cache_set( $zero_cache_key, $zero, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		self::table( $zero ? $zero : array() );
		?>
<h3><?php esc_html_e( 'Most clicked products (date filter only)', 'rsi-smart-search-local' ); ?></h3>
		<?php
		$hits_cache_key = 'hits_' . hash( 'sha256', wp_json_encode( array( $f['from'], $f['to'] ) ) );
		$hits           = wp_cache_get( $hits_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $hits ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$hits = $wpdb->get_results( $wpdb->prepare( "SELECT product_id,SUM(hits) hits FROM {$wpdb->prefix}rsiss_product_hits WHERE day BETWEEN %s AND %s GROUP BY product_id ORDER BY hits DESC LIMIT 30", $f['from'], $f['to'] ), ARRAY_A );
			if ( is_array( $hits ) ) {
				wp_cache_set( $hits_cache_key, $hits, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		?>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Product', 'rsi-smart-search-local' ); ?></th><th><?php esc_html_e( 'Clicks', 'rsi-smart-search-local' ); ?></th></tr></thead><tbody>
		<?php
		foreach ( (array) $hits as $hit ) {
			?>
	<tr><td><?php echo esc_html( get_the_title( $hit['product_id'] ) . ' (#' . $hit['product_id'] . ')' ); ?></td><td><?php echo esc_html( $hit['hits'] ); ?></td></tr><?php } ?></tbody></table><h3><?php esc_html_e( 'Paid attributed orders', 'rsi-smart-search-local' ); ?></h3>
		<?php
		$orders_cache_key = 'orders_' . hash( 'sha256', wp_json_encode( array( $f['from'], $f['to'] ) ) );
		$orders           = wp_cache_get( $orders_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $orders ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$orders = $wpdb->get_results( $wpdb->prepare( "SELECT currency,COUNT(*) orders,SUM(amount) revenue FROM {$wpdb->prefix}rsiss_orders WHERE day BETWEEN %s AND %s GROUP BY currency", $f['from'], $f['to'] ), ARRAY_A );
			if ( is_array( $orders ) ) {
				wp_cache_set( $orders_cache_key, $orders, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		foreach ( (array) $orders as $order ) {
			?>
	<p><?php echo esc_html( $order['currency'] . ' · ' . $order['orders'] . ' · ' . $order['revenue'] ); ?></p><?php } ?><p><?php esc_html_e( 'Orders use only the date filter and require the attribution consent integration. Totals are not refund-adjusted.', 'rsi-smart-search-local' ); ?></p><h3><?php esc_html_e( 'Legacy aggregate history (version 1.0)', 'rsi-smart-search-local' ); ?></h3>
		<?php
		$legacy_cache_key = 'legacy_' . hash( 'sha256', wp_json_encode( array( $f['from'], $f['to'] ) ) );
		$legacy           = wp_cache_get( $legacy_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $legacy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$legacy = $wpdb->get_results( $wpdb->prepare( "SELECT term,SUM(searches) searches,SUM(zeroes) zeroes,SUM(clicks) clicks FROM {$wpdb->prefix}rsiss_stats WHERE day BETWEEN %s AND %s GROUP BY term ORDER BY searches DESC LIMIT 50", $f['from'], $f['to'] ), ARRAY_A );
			if ( is_array( $legacy ) ) {
				wp_cache_set( $legacy_cache_key, $legacy, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		?>
		<table class="widefat striped"><tbody>
		<?php
		foreach ( (array) $legacy as $row ) {
			?>
	<tr>
			<?php
			foreach ( $row as $value ) {
				?>
	<td><?php echo esc_html( $value ); ?></td><?php } ?></tr><?php } ?></tbody></table></section>
		<?php
	}
	/**
	 * Identify local opportunities without remote calls.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	private static function opportunities() {
		global $wpdb;
		$from      = gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS );
		$cache_key = 'opportunities_' . $from;
		$rows      = wp_cache_get( $cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term,language,COUNT(*) searches,SUM(results=0) zeroes,SUM(clicks>0) clicked,AVG(results) average FROM {$wpdb->prefix}rsiss_events WHERE day>=%s AND term<>'' GROUP BY term,language ORDER BY searches DESC LIMIT 100", $from ), ARRAY_A );
			if ( is_array( $rows ) ) {
				wp_cache_set( $cache_key, $rows, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		return is_array( $rows ) ? $rows : array();}
	/**
	 * Render local insights.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public static function insights() {
		?>
	<section class="rsiss-panel" data-panel="insights" hidden><h2><?php esc_html_e( 'Insights: local / 30 days', 'rsi-smart-search-local' ); ?></h2><p><?php esc_html_e( 'Recommendations are based on actual anonymous search activity.', 'rsi-smart-search-local' ); ?></p><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Search term', 'rsi-smart-search-local' ); ?></th><th><?php esc_html_e( 'Language', 'rsi-smart-search-local' ); ?></th><th><?php esc_html_e( 'Searches', 'rsi-smart-search-local' ); ?></th><th><?php esc_html_e( 'Opportunity', 'rsi-smart-search-local' ); ?></th></tr></thead><tbody>
		<?php
		$count = 0;
		foreach ( self::opportunities() as $r ) {
			$message = '';
			if ( $r['zeroes'] > 0 && $r['zeroes'] / $r['searches'] >= 0.3 ) {
				$message = __( 'Review synonyms, product titles or missing catalog content.', 'rsi-smart-search-local' );
			} elseif ( $r['searches'] >= 3 && $r['clicked'] / $r['searches'] < 0.2 ) {
				$message = __( 'Low CTR: review result relevance and merchandising.', 'rsi-smart-search-local' );
			} elseif ( $r['searches'] >= 3 && $r['average'] > 20 ) {
				$message = __( 'Broad query: consider filters or a guided search.', 'rsi-smart-search-local' );
			}if ( ! $message ) {
				continue;
			}$suggestions = RSISSLOCAL_Local::synonyms( $r['term'], substr( $r['language'], 0, 2 ) );
			if ( '' !== $suggestions ) {
				$message .= ' ' . __( 'Suggested synonyms', 'rsi-smart-search-local' ) . ': ' . $suggestions;
			}++$count;
			?>
	<tr><td><?php echo esc_html( $r['term'] ); ?></td><td><?php echo esc_html( $r['language'] ); ?></td><td><?php echo esc_html( $r['searches'] ); ?></td><td><?php echo esc_html( $message ); ?></td></tr>
			<?php
		}global $wpdb;
		$legacy_cache_key = 'legacy_opportunities_' . gmdate( 'Y-m-d' );
		$legacy           = wp_cache_get( $legacy_cache_key, RSISSLOCAL_Privacy::report_group() );
		if ( false === $legacy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded report on a plugin-owned table; cached for 30 seconds unless exporting.
			$legacy = $wpdb->get_results( $wpdb->prepare( "SELECT term,SUM(searches) searches,SUM(zeroes) zeroes FROM {$wpdb->prefix}rsiss_stats WHERE day>=%s GROUP BY term HAVING zeroes>0 ORDER BY zeroes DESC LIMIT 30", gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) ), ARRAY_A );
			if ( is_array( $legacy ) ) {
				wp_cache_set( $legacy_cache_key, $legacy, RSISSLOCAL_Privacy::report_group(), 30 );
			}
		}
		foreach ( (array) $legacy as $r ) {
			++$count;
			?>
	<tr><td><?php echo esc_html( $r['term'] ); ?></td><td><?php esc_html_e( 'Legacy / unknown', 'rsi-smart-search-local' ); ?></td><td><?php echo esc_html( $r['searches'] ); ?></td><td><?php esc_html_e( 'Review synonyms, product titles or missing catalog content.', 'rsi-smart-search-local' ); ?></td></tr>
			<?php
		}if ( ! $count ) {
			?>
	<tr><td colspan="4"><?php esc_html_e( 'No actionable opportunities yet.', 'rsi-smart-search-local' ); ?></td></tr><?php } ?></tbody></table></section>
		<?php
	}
	/**
	 * Export filtered reports.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public static function export() {
		global $wpdb;
		$f           = self::filters();
		$filter_args = self::filter_args( $f );
		$report      = self::field( 'report' );
		if ( 'history' === $report ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live aggregate or export from plugin-owned analytics tables; no native WP query API; current counts required.
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT day,term,mode,language,device,country,results,clicks FROM {$wpdb->prefix}rsiss_events WHERE day BETWEEN %s AND %s AND term LIKE %s AND (%s = '' OR mode = %s) AND (%s = '' OR language = %s) AND (%s = '' OR device = %s) AND (%s = '' OR country = %s) ORDER BY day DESC LIMIT 20000",
					$filter_args[0],
					$filter_args[1],
					$filter_args[2],
					$filter_args[3],
					$filter_args[4],
					$filter_args[5],
					$filter_args[6],
					$filter_args[7],
					$filter_args[8],
					$filter_args[9],
					$filter_args[10]
				),
				ARRAY_A
			);
			$headers = array( 'day', 'term', 'mode', 'language', 'device', 'country', 'results', 'clicks' );
		} elseif ( 'segments' === $report ) {
			$rows = array();
			foreach ( array( 'mode', 'language', 'device', 'country', 'day' ) as $group ) {
				foreach ( self::rows( $f, $group, 365, true ) as $r ) {
						$rows[] = array_merge( array( 'segment' => $group ), $r );
				}
			}$headers = array( 'segment', 'label', 'searches', 'zeroes', 'clicked', 'clicks', 'average' );
		} elseif ( 'legacy' === $report ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live aggregate or export from plugin-owned analytics tables; no native WP query API; current counts required.
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT day,term,mode,searches,zeroes,clicks FROM {$wpdb->prefix}rsiss_stats WHERE day BETWEEN %s AND %s ORDER BY day DESC LIMIT 20000", $f['from'], $f['to'] ), ARRAY_A );
			$headers = array( 'day', 'term', 'mode', 'searches', 'zeroes', 'clicks' );
		} else {
			$rows    = self::rows( $f, 'term', 20000, true );
			$headers = array( 'label', 'searches', 'zeroes', 'clicked', 'clicks', 'average' );
		}nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rsi-search-analytics.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $headers, ',', '"', '' );
		foreach ( (array) $rows as $row ) {
			foreach ( $row as &$value ) {
				if ( is_string( $value ) && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
					$value = "'" . $value;
				}
			}unset( $value );
			fputcsv( $out, $row, ',', '"', '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the HTTP response stream, not a filesystem file.
		fclose( $out );
		exit;}
}
