<?php
/**
 * Index, ranking and catalog enrichment.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Search engine.
 *
 * @since 1.0.0
 */
class RSISSLOCAL_Engine {
	/**
	 * Register index invalidation.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function hooks() {
		add_action( 'save_post', array( __CLASS__, 'index' ), 30, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'remove' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'index' ), 30, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'index' ), 30, 1 );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'index' ), 30, 1 );
	}
	/**
	 * Remove a row.
	 *
	 * @since 1.0.0
	 * @param int $id Post ID.
	 * @return void
	 */
	public static function remove( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->delete( $wpdb->prefix . 'rsiss_index', array( 'post_id' => absint( $id ) ), array( '%d' ) );
		wp_cache_delete( 'generation', 'rsiss_index' );
	}
	/**
	 * Index public content and catalog metadata.
	 *
	 * @since 1.0.0
	 * @param int $id Post ID.
	 * @return void
	 */
	public static function index( $id ) {
		global $wpdb;
		$p = get_post( $id );
		$s = RSISSLOCAL_Core::settings();
		if ( ! $p || 'publish' !== $p->post_status || '' !== $p->post_password || ! in_array( $p->post_type, $s['types'], true ) || ! is_post_type_viewable( $p->post_type ) ) {
			self::remove( $id );
			return; }
		$extra = array();
		$code  = '';
		foreach ( get_object_taxonomies( $p->post_type, 'objects' ) as $tax ) {
			if ( ! $tax->public ) {
				continue;
			} $terms = get_the_terms( $id, $tax->name );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$extra[] = $term->name; }
			}
		}
		if ( 'product' === $p->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				self::remove( $id );
				return; }
			$code = $product->get_sku();
			if ( is_callable( array( $product, 'get_global_unique_id' ) ) ) {
				$code .= ' ' . $product->get_global_unique_id(); }
			foreach ( $product->get_attributes() as $attr ) {
				if ( ! $attr->is_taxonomy() ) {
					$extra = array_merge( $extra, $attr->get_options() ); }
			}
		}
		foreach ( array( '_rsiss_synonyms', '_rsiss_visual_local', '_rsiss_visual_ai' ) as $key ) {
			$extra[] = (string) get_post_meta( $id, $key, true ); }
		$fp = '';
		if ( ! empty( $s['image'] ) && 'product' === $p->post_type ) {
			$bytes = self::image_bytes( get_post_thumbnail_id( $id ) );
			if ( $bytes ) {
				$fp = self::fingerprint( $bytes ); }
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->replace(
			$wpdb->prefix . 'rsiss_index',
			array(
				'post_id'     => $id,
				'kind'        => $p->post_type,
				'title'       => RSISSLOCAL_Core::norm( $p->post_title ),
				'code'        => RSISSLOCAL_Core::norm( $code ),
				'extra'       => RSISSLOCAL_Core::norm( implode( ' ', $extra ) ),
				'body'        => RSISSLOCAL_Core::norm( substr( $p->post_excerpt . ' ' . $p->post_content, 0, 250000 ) ),
				'fingerprint' => $fp,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		wp_cache_delete( 'generation', 'rsiss_index' );
	}
	/**
	 * Read a bounded local attachment; no network fetch.
	 *
	 * @since 1.0.0
	 * @param int $id Attachment.
	 * @return string
	 */
	public static function image_bytes( $id ) {
		$path    = get_attached_file( $id );
		$uploads = wp_get_upload_dir();
		if ( ! $path || ! is_string( $path ) ) {
			return ''; }
		$real = realpath( $path );
		$base = realpath( $uploads['basedir'] );
		if ( ! $real || ! $base || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_readable( $real ) || filesize( $real ) > 8 * 1024 * 1024 ) {
			return ''; }
		$info = wp_getimagesize( $real );
		if ( ! $info || $info[0] * $info[1] > 16000000 || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return ''; }
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Validated local attachment path under uploads; no remote URL or filesystem credentials.
		return (string) file_get_contents( $real );
	}
	/**
	 * Compute 64-bit perceptual difference hash.
	 *
	 * @since 1.0.0
	 * @param string $bytes Image.
	 * @return string
	 */
	public static function fingerprint( $bytes ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		} $im = RSISSLOCAL_Image::open_image( $bytes );
		if ( ! $im ) {
			return ''; }
		$small = imagecreatetruecolor( 9, 8 );
		imagecopyresampled( $small, $im, 0, 0, 0, 0, 9, 8, imagesx( $im ), imagesy( $im ) );
		$bits = '';
		for ( $y = 0;$y < 8;$y++ ) {
			for ( $x = 0;$x < 8;$x++ ) {
				$a     = imagecolorat( $small, $x, $y );
				$b     = imagecolorat( $small, $x + 1, $y );
				$gray  = function ( $c ) {
					return 299 * ( ( $c >> 16 ) & 255 ) + 587 * ( ( $c >> 8 ) & 255 ) + 114 * ( $c & 255 );
				};
				$bits .= $gray( $a ) > $gray( $b ) ? '1' : '0'; }
		}
		unset( $small );
		unset( $im );
		if ( substr_count( $bits, '1' ) < 5 || substr_count( $bits, '0' ) < 5 ) {
			return '';
		} $hex = '';
		foreach ( str_split( $bits, 4 ) as $part ) {
			$hex .= dechex( bindec( $part ) );
		} return $hex;
	}
	/**
	 * Compare hashes.
	 *
	 * @since 1.0.0
	 * @param string $a First.
	 * @param string $b Second.
	 * @return int
	 */
	public static function distance( $a, $b ) {
		if ( 16 !== strlen( $a ) || 16 !== strlen( $b ) ) {
			return 65;
		} $n = 0; for ( $i = 0;$i < 16;$i++ ) {
			$n += substr_count( decbin( hexdec( $a[ $i ] ) ^ hexdec( $b[ $i ] ) ), '1' );
		} return $n; }
	/**
	 * Index next batch in ID order.
	 *
	 * @since 1.0.0
	 * @param int $cursor Last ID.
	 * @param int $limit  Batch.
	 * @return array
	 */
	public static function batch( $cursor, $limit = 30 ) {
		global $wpdb;
		$types = array_values( array_filter( RSISSLOCAL_Core::settings()['types'], 'post_type_exists' ) );
		if ( ! $types ) {
			return array(
				'cursor' => $cursor,
				'done'   => true,
				'count'  => 0,
			); }
		$ids = array();
		foreach ( $types as $post_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset cursor over published posts; bounded ID-only read must reflect live catalog.
			$batch_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish' AND ID>%d ORDER BY ID ASC LIMIT %d", $post_type, $cursor, $limit ) );
			$ids       = array_merge( $ids, $batch_ids );
		}
		sort( $ids, SORT_NUMERIC );
		$ids = array_slice( $ids, 0, $limit );
		foreach ( $ids as $id ) {
			self::index( (int) $id );
		} return array(
			'cursor' => $ids ? (int) end( $ids ) : $cursor,
			'done'   => count( $ids ) < $limit,
			'count'  => count( $ids ),
		);
	}
	/**
	 * Background rebuild and retention.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function cron() {
		global $wpdb;
		$result = self::batch( (int) get_option( 'rsiss_cursor', 0 ) );
		update_option( 'rsiss_cursor', $result['done'] ? 0 : $result['cursor'], false );
		$day = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS * max( 1, (int) RSISSLOCAL_Core::settings()['retention'] ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rsiss_stats WHERE day<%s", $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rsiss_events WHERE day<%s", $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rsiss_product_hits WHERE day<%s", $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rsiss_orders WHERE day<%s", $day ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write to plugin-owned table; result must not be cached.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rsiss_counts WHERE day<%s", gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ) );
	}
	/**
	 * Expand language-aware exact synonyms.
	 *
	 * @since 1.0.0
	 * @param string $q Query.
	 * @return array
	 */
	public static function variants( $q ) {
		$q      = RSISSLOCAL_Core::norm( $q );
		$dict   = RSISSLOCAL_Core::settings()['synonyms'];
		$locale = substr( get_locale(), 0, 2 );
		$map    = isset( $dict[ $locale ] ) && is_array( $dict[ $locale ] ) ? $dict[ $locale ] : $dict;
		$out    = array( $q );
		foreach ( $map as $term => $variants ) {
			if ( ! is_array( $variants ) ) {
				continue;
			} $group = array_map( array( 'RSISSLOCAL_Core', 'norm' ), array_merge( array( $term ), array_filter( $variants, 'is_string' ) ) );
			if ( in_array( $q, $group, true ) ) {
				$out = array_merge( $out, $group ); }
		}
		return array_slice( array_values( array_unique( array_filter( $out ) ) ), 0, 8 );
	}
	/**
	 * Build a public result card.
	 *
	 * @since 1.0.0
	 * @param int $id Post ID.
	 * @return array|null
	 */
	public static function card( $id ) {
		if ( ! RSISSLOCAL_Core::visible( $id ) ) {
			return null;
		} $p  = get_post( $id );
		$obj  = get_post_type_object( $p->post_type );
		$card = array(
			'id'      => (int) $id,
			'kind'    => $p->post_type,
			'label'   => $obj ? $obj->labels->singular_name : $p->post_type,
			'title'   => get_the_title( $id ),
			'url'     => get_permalink( $id ),
			'image'   => (string) get_the_post_thumbnail_url( $id, 'thumbnail' ),
			'excerpt' => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_excerpt ? $p->post_excerpt : $p->post_content ) ), 20 ),
			'price'   => '',
			'number'  => null,
			'stock'   => true,
			'sales'   => 0,
		);
		if ( 'product' === $p->post_type && function_exists( 'wc_get_product' ) ) {
			$product        = wc_get_product( $id );
			$card['price']  = wp_strip_all_tags( html_entity_decode( $product->get_price_html(), ENT_QUOTES, 'UTF-8' ) );
			$card['number'] = '' !== $product->get_price() ? (float) wc_get_price_to_display( $product ) : null;
			$card['stock']  = $product->is_in_stock();
			$card['sales']  = $product->get_total_sales(); }
		return $card;
	}
	/**
	 * Get the index cache generation; indexing invalidates this value.
	 *
	 * @since 1.1.9
	 * @return string
	 */
	private static function index_generation() {
		$generation = wp_cache_get( 'generation', 'rsiss_index' );
		if ( false === $generation ) {
			$generation = wp_generate_uuid4();
			wp_cache_add( 'generation', $generation, 'rsiss_index', DAY_IN_SECONDS );
			$stored = wp_cache_get( 'generation', 'rsiss_index' );
			if ( false !== $stored ) {
				$generation = $stored;
			}
		}
		return $generation;
	}
	/**
	 * Find local image matches.
	 *
	 * @since 1.0.0
	 * @param string $bytes Image.
	 * @return array
	 */
	public static function visual( $bytes ) {
		global $wpdb;
		$fp = self::fingerprint( $bytes );
		if ( ! $fp ) {
			return array();
		}
		$cache_key = 'visual_' . hash( 'sha256', self::index_generation() . ':' . $fp );
		$ids       = wp_cache_get( $cache_key, 'rsiss_index' );
		if ( false === $ids ) {
			$scores   = array();
			$cursor   = 0;
			$complete = true;
			for ( $batch = 0; $batch < 20; ++$batch ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned image index; final matching IDs are cached, not raw image data.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,fingerprint FROM {$wpdb->prefix}rsiss_index WHERE kind='product' AND fingerprint<>'' AND post_id>%d ORDER BY post_id LIMIT 500", $cursor ), ARRAY_A );
				if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
					$complete = false;
					break;
				}
				if ( ! $rows ) {
					break;
				}
				foreach ( $rows as $r ) {
					$cursor = (int) $r['post_id'];
					$d      = self::distance( $fp, $r['fingerprint'] );
					if ( $d <= 5 ) {
						$scores[ $cursor ] = $d;
					}
				}
			}
			asort( $scores );
			$ids = array_slice( array_keys( $scores ), 0, 60 );
			if ( $complete ) {
				wp_cache_set( $cache_key, $ids, 'rsiss_index', 60 );
			}
		}
		$cards = array();
		foreach ( (array) $ids as $id ) {
			$card = self::card( $id );
			if ( $card ) {
				$cards[] = $card;
			}
		} return $cards;
	}
	/**
	 * Search weighted fields, taxonomy names and optional filters.
	 *
	 * @since 1.0.0
	 * @param string $q       Query.
	 * @param array  $filters Filters.
	 * @return array
	 */
	public static function search( $q, $filters = array() ) {
		global $wpdb;
		$s        = RSISSLOCAL_Core::settings();
		$variants = self::variants( $q );
		$types    = array_values( array_filter( $s['types'], 'post_type_exists' ) );
		$kind     = isset( $filters['kind'] ) ? $filters['kind'] : '';
		if ( in_array( $kind, $types, true ) ) {
			$types = array( $kind ); }
		$cards    = array();
		$scores   = array();
		$banner   = '';
		$redirect = '';
		$hide     = array();
		if ( $types && $variants ) {
			$params    = array();
			$rank_args = array();
			// Eight slots match the bounded synonym expansion. Duplicate padding uses zero weight.
			for ( $slot = 0; $slot < 8; ++$slot ) {
				$active = isset( $variants[ $slot ] );
				$like   = '%' . $wpdb->esc_like( $active ? $variants[ $slot ] : $variants[0] ) . '%';
				foreach ( array( 'title', 'code', 'extra', 'body' ) as $field ) {
					$params[]    = $like;
					$rank_args[] = $like;
					$rank_args[] = $active ? ( isset( $s['weights'][ $field ] ) ? max( 0, min( 100, (int) $s['weights'][ $field ] ) ) : 2 ) : 0;
				}
			}
			$args       = array_merge( $rank_args, array( implode( ',', $types ) ), $params );
			$generation = self::index_generation();
			$cache_key  = 'rank_' . hash( 'sha256', wp_json_encode( array( $generation, $variants, $types, $s['weights'] ) ) );
			$rows       = wp_cache_get( $cache_key, 'rsiss_index' );
			if ( false === $rows ) {
				if ( 1 === count( $variants ) ) {
					$single_args = array_merge( array_slice( $rank_args, 0, 8 ), array( implode( ',', $types ) ), array_slice( $params, 0, 4 ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned ranking table; bounded result cached via the WordPress object cache.
					$rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT post_id, (CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END) AS score FROM {$wpdb->prefix}rsiss_index WHERE FIND_IN_SET(kind, %s) > 0 AND (title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s) ORDER BY score DESC,post_id DESC LIMIT 400",
							$single_args[0],
							$single_args[1],
							$single_args[2],
							$single_args[3],
							$single_args[4],
							$single_args[5],
							$single_args[6],
							$single_args[7],
							$single_args[8],
							$single_args[9],
							$single_args[10],
							$single_args[11],
							$single_args[12]
						),
						ARRAY_A
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned ranking table; bounded result cached via the WordPress object cache.
					$rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT post_id, (CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END + CASE WHEN title LIKE %s THEN %d ELSE 0 END + CASE WHEN code LIKE %s THEN %d ELSE 0 END + CASE WHEN extra LIKE %s THEN %d ELSE 0 END + CASE WHEN body LIKE %s THEN %d ELSE 0 END) AS score FROM {$wpdb->prefix}rsiss_index WHERE FIND_IN_SET(kind, %s) > 0 AND (title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s OR title LIKE %s OR code LIKE %s OR extra LIKE %s OR body LIKE %s) ORDER BY score DESC,post_id DESC LIMIT 400",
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
							$args[13],
							$args[14],
							$args[15],
							$args[16],
							$args[17],
							$args[18],
							$args[19],
							$args[20],
							$args[21],
							$args[22],
							$args[23],
							$args[24],
							$args[25],
							$args[26],
							$args[27],
							$args[28],
							$args[29],
							$args[30],
							$args[31],
							$args[32],
							$args[33],
							$args[34],
							$args[35],
							$args[36],
							$args[37],
							$args[38],
							$args[39],
							$args[40],
							$args[41],
							$args[42],
							$args[43],
							$args[44],
							$args[45],
							$args[46],
							$args[47],
							$args[48],
							$args[49],
							$args[50],
							$args[51],
							$args[52],
							$args[53],
							$args[54],
							$args[55],
							$args[56],
							$args[57],
							$args[58],
							$args[59],
							$args[60],
							$args[61],
							$args[62],
							$args[63],
							$args[64],
							$args[65],
							$args[66],
							$args[67],
							$args[68],
							$args[69],
							$args[70],
							$args[71],
							$args[72],
							$args[73],
							$args[74],
							$args[75],
							$args[76],
							$args[77],
							$args[78],
							$args[79],
							$args[80],
							$args[81],
							$args[82],
							$args[83],
							$args[84],
							$args[85],
							$args[86],
							$args[87],
							$args[88],
							$args[89],
							$args[90],
							$args[91],
							$args[92],
							$args[93],
							$args[94],
							$args[95],
							$args[96]
						),
						ARRAY_A
					);
				}
				if ( is_array( $rows ) ) {
					wp_cache_set( $cache_key, $rows, 'rsiss_index', 60 );
				}
			}
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$scores[ (int) $row['post_id'] ] = (int) $row['score'];}
			if ( ! $scores ) {
				foreach ( $variants as $v ) {
					$native = new WP_Query(
						array(
							's'              => $v,
							'post_type'      => $types,
							'post_status'    => 'publish',
							'has_password'   => false,
							'posts_per_page' => 60,
							'fields'         => 'ids',
							'no_found_rows'  => true,
						)
					);
					foreach ( $native->posts as $id ) {
						$scores[ $id ] = 1;}
				}
			}
		}
		foreach ( $s['campaigns'] as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['enabled'] ) || RSISSLOCAL_Core::norm( $rule['term'] ?? '' ) !== RSISSLOCAL_Core::norm( $q ) ) {
				continue;
			} $today = wp_date( 'Y-m-d' );
			if ( ( ! empty( $rule['from'] ) && $rule['from'] > $today ) || ( ! empty( $rule['to'] ) && $rule['to'] < $today ) ) {
				continue;
			} $action = $rule['action'] ?? '';
			$ids      = array_map( 'absint', (array) ( $rule['products'] ?? array() ) );
			if ( 'banner' === $action ) {
				$banner = sanitize_text_field( $rule['title'] ?? '' );
			} elseif ( 'hide' === $action ) {
				$hide = array_merge( $hide, $ids );
			} elseif ( 'redirect' === $action ) {
				$path = $rule['url'] ?? '';
				if ( is_string( $path ) && preg_match( '~^/(?![/\\\\])[^\\\\\r\n]*$~', $path ) ) {
					$redirect = home_url( $path );
				}
			} elseif ( in_array( $action, array( 'pin', 'boost' ), true ) ) {
				foreach ( $ids as $id ) {
					if ( isset( $scores[ $id ] ) ) {
						$scores[ $id ] += 'pin' === $action ? 10000 : min( 1000, absint( $rule['weight'] ?? 30 ) );}
				}
			}
		}
		arsort( $scores );
		foreach ( array_keys( $scores ) as $id ) {
			if ( in_array( $id, $hide, true ) ) {
				continue;
			} $card = self::card( $id );
			if ( ! $card ) {
				continue;
			} if ( ! self::matches( $card, $filters ) ) {
				continue;
			} $cards[] = $card; }
		if ( ! $kind && $variants && empty( $filters['category'] ) && empty( $filters['facet_term'] ) && empty( $filters['stock'] ) && ( '' === ( $filters['min'] ?? '' ) ) && ( '' === ( $filters['max'] ?? '' ) ) ) {
			foreach ( $s['taxonomies'] as $tax ) {
				$obj = get_taxonomy( $tax );
				if ( ! $obj || ! $obj->public ) {
					continue;
				} foreach ( $variants as $v ) {
					$terms = get_terms(
						array(
							'taxonomy'   => $tax,
							'hide_empty' => true,
							'search'     => $v,
							'number'     => 12,
						)
					);
					if ( is_wp_error( $terms ) ) {
						continue;
					} foreach ( $terms as $term ) {
						$url = get_term_link( $term );
						if ( is_wp_error( $url ) ) {
							continue;
						} $key         = $tax . ':' . $term->term_id;
						$cards[ $key ] = array(
							'id'      => (int) $term->term_id,
							'kind'    => $tax,
							'label'   => $obj->labels->singular_name,
							'title'   => $term->name,
							'url'     => $url,
							'image'   => '',
							'excerpt' => wp_trim_words( wp_strip_all_tags( $term->description ), 20 ),
							'price'   => '',
							'number'  => null,
							'stock'   => true,
							'sales'   => 0,
						);}
				}
			}
		}
		$cards      = array_values( $cards );
		$correction = '';
		if ( ! $cards && empty( $filters['no_typo'] ) && count( $variants ) === 1 && preg_match( '/^[a-z0-9]{4,30}$/D', $variants[0] ) ) {
			$word   = $variants[0];
			$prefix = substr( $word, 0, 2 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded live read of plugin-owned search index; no native WP query API; avoids stale cursor/index data.
			$titles = $wpdb->get_col( $wpdb->prepare( "SELECT title FROM {$wpdb->prefix}rsiss_index WHERE title LIKE %s LIMIT 150", '%' . $wpdb->esc_like( $prefix ) . '%' ) );
			$best   = 3;
			foreach ( $titles as $title ) {
				foreach ( preg_split( '/[^a-z0-9]+/', $title ) as $candidate ) {
					if ( strlen( $candidate ) < 4 || abs( strlen( $candidate ) - strlen( $word ) ) > 2 ) {
						continue;
					}$d = levenshtein( $word, $candidate );
					if ( $d > 0 && $d < $best ) {
						$best       = $d;
						$correction = $candidate;}
				}
			}
			if ( $correction ) {
				$filters['no_typo'] = true;
				$corrected          = self::search( $correction, $filters );
				if ( $corrected['cards'] ) {
					$cards = $corrected['cards'];
				} else {
					$correction = '';}
			}
		}
		$sort = $filters['sort'] ?? 'relevance';
		if ( in_array( $sort, array( 'price_asc', 'price_desc', 'new', 'sales', 'name' ), true ) ) {
			usort(
				$cards,
				function ( $a, $b ) use ( $sort ) {
					if ( 'name' === $sort ) {
						return strcasecmp( $a['title'], $b['title'] );
					} if ( 'new' === $sort ) {
						return $b['id'] <=> $a['id'];
					} if ( 'sales' === $sort ) {
						return $b['sales'] <=> $a['sales'];
					} if ( null === $a['number'] || null === $b['number'] ) {
						return ( null === $a['number'] ) <=> ( null === $b['number'] );
					} return 'price_asc' === $sort ? $a['number'] <=> $b['number'] : $b['number'] <=> $a['number'];
				}
			);}
		return array(
			'cards'      => $cards,
			'banner'     => $banner,
			'redirect'   => $redirect,
			'correction' => $correction,
		);
	}
	/**
	 * Check public product filters.
	 *
	 * @since 1.0.0
	 * @param array $card Card.
	 * @param array $f    Filters.
	 * @return bool
	 */
	public static function matches( $card, $f ) {
		if ( ! empty( $f['category'] ) && ( 'product' !== $card['kind'] || ! has_term( absint( $f['category'] ), 'product_cat', $card['id'] ) ) ) {
			return false;
		} if ( ! empty( $f['facet_tax'] ) && ! empty( $f['facet_term'] ) ) {
			$tax = get_taxonomy( $f['facet_tax'] );
			if ( ! $tax || ! $tax->public || ! in_array( 'product', $tax->object_type, true ) || 'product' !== $card['kind'] || ! has_term( absint( $f['facet_term'] ), $tax->name, $card['id'] ) ) {
				return false;
			}
		} if ( ! empty( $f['stock'] ) && ( 'product' !== $card['kind'] || ! $card['stock'] ) ) {
			return false;
		} if ( isset( $f['min'] ) && '' !== $f['min'] && ( null === $card['number'] || $card['number'] < (float) $f['min'] ) ) {
			return false;
		} if ( isset( $f['max'] ) && '' !== $f['max'] && ( null === $card['number'] || $card['number'] > (float) $f['max'] ) ) {
			return false;
		} return true; }
	/**
	 * Local similar products based on indexed terms.
	 *
	 * @since 1.0.0
	 * @param int $id Product ID.
	 * @return array
	 */
	public static function similar( $id ) {
		if ( ! RSISSLOCAL_Core::visible( $id ) || 'product' !== get_post_type( $id ) ) {
			return array();
		} $words = preg_split( '/[^\pL\pN]+/u', RSISSLOCAL_Core::norm( get_the_title( $id ) ) );
		$words   = array_slice(
			array_values(
				array_filter(
					$words,
					function ( $w ) {
						return strlen( $w ) > 3 && ! ctype_digit( $w );
					}
				)
			),
			0,
			5
		);
		$scores  = array();
		$cards   = array();
		foreach ( $words as $word ) {
			$r = self::search( $word, array( 'kind' => 'product' ) );
			foreach ( array_slice( $r['cards'], 0, 60 ) as $card ) {
				if ( $id === $card['id'] ) {
					continue;
				}$cards[ $card['id'] ] = $card;
				$scores[ $card['id'] ] = ( $scores[ $card['id'] ] ?? 0 ) + 1;
			}
		}arsort( $scores );
		$out = array();
		foreach ( array_keys( $scores ) as $key ) {
			$out[] = $cards[ $key ];
		}return array_slice( $out, 0, 60 ); }
}
