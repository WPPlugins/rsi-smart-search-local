<?php
/**
 * Catalog job controls and stored enrichment.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Implement RSISS Catalog functionality.
 */
class RSISSLOCAL_Catalog {
	/**
	 * Read a scalar request field.
	 *
	 * @since 1.1.0
	 * @param string $key Request field name.
	 * @return string
	 */
	public static function field( $key ) {
		check_ajax_referer( 'rsisslocal_job', 'nonce' );
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';}
	/**
	 * Available catalog languages.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public static function languages() {
		$langs = array(
			'en' => 'English',
			'es' => 'Español',
			'fr' => 'Français',
			'it' => 'Italiano',
		);
		foreach ( array_merge( array( get_locale() ), get_available_languages() ) as $locale ) {
			$code = strtolower( substr( $locale, 0, 2 ) );
			if ( ! isset( $langs[ $code ] ) ) {
				$langs[ $code ] = $locale;
			}
		}return $langs;}
	/**
	 * Resolve selected language.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	private static function language() {
		$lang = sanitize_key( self::field( 'lang' ) );
		return isset( self::languages()[ $lang ] ) ? $lang : substr( get_locale(), 0, 2 ); }
	/**
	 * Product categories with nesting.
	 *
	 * @since 1.1.0
	 * @param array $by_parent Terms grouped by parent ID.
	 * @param int   $parent_id Parent term ID.
	 * @param int   $depth     Current recursion depth.
	 * @return void
	 */
	private static function tree( $by_parent, $parent_id = 0, $depth = 0 ) {
		if ( $depth > 30 || empty( $by_parent[ $parent_id ] ) ) {
			return;}foreach ( $by_parent[ $parent_id ] as $term ) {
			?><div class="rsiss-tree-node"><label class="rsiss-check"><input type="checkbox" data-category value="<?php echo esc_attr( $term->term_id ); ?>"> <?php echo esc_html( $term->name . ' (#' . $term->term_id . ')' ); ?></label><?php self::tree( $by_parent, $term->term_id, $depth + 1 ); ?></div>
			<?php
			}}
	/**
	 * Render batch controls.
	 *
	 * @since 1.1.0
	 * @param string $op Catalog operation.
	 * @return void
	 */
	public static function controls( $op ) {
		?>
	<div class="rsiss-job" data-job-panel="<?php echo esc_attr( $op ); ?>">
		<?php
		if ( 'index' !== $op ) {
			?>
			<p><label><?php esc_html_e( 'Catalog language', 'rsi-smart-search-local' ); ?> <select data-lang>
			<?php
			foreach ( self::languages() as $key => $label ) {
				?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( substr( get_locale(), 0, 2 ), $key ); ?>><?php echo esc_html( $label ); ?></option><?php } ?></select></label></p>
	<div class="rsiss-switch-row"><label class="rsiss-check"><input type="checkbox" data-entire checked> <?php esc_html_e( 'Entire catalog', 'rsi-smart-search-local' ); ?></label><label class="rsiss-check"><input type="checkbox" data-children checked> <?php esc_html_e( 'Include subcategories', 'rsi-smart-search-local' ); ?></label><label class="rsiss-check"><input type="checkbox" data-force> <?php esc_html_e( 'Reanalyze unchanged items', 'rsi-smart-search-local' ); ?></label></div>
	<div class="rsiss-tree" data-tree>
			<?php
			$terms                                 = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
				)
			);
										$by_parent = array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
											$by_parent[ $term->parent ][] = $term;
				}self::tree( $by_parent );}
			?>
										</div>
	<p><label><?php esc_html_e( 'Product ID (optional single analysis)', 'rsi-smart-search-local' ); ?> <input type="number" data-product min="1"></label> <button type="button" class="button" data-single><?php esc_html_e( 'Analyze product', 'rsi-smart-search-local' ); ?></button></p><?php } ?>
	<p><button type="button" class="button button-primary" data-start><?php echo esc_html( 'index' === $op ? __( 'Build search index', 'rsi-smart-search-local' ) : ( 'visual' === $op ? __( 'Analyze product images', 'rsi-smart-search-local' ) : __( 'Generate synonyms', 'rsi-smart-search-local' ) ) ); ?></button> <button type="button" class="button" data-pause><?php esc_html_e( 'Pause', 'rsi-smart-search-local' ); ?></button> <button type="button" class="button" data-resume><?php esc_html_e( 'Resume', 'rsi-smart-search-local' ); ?></button></p><progress data-progress hidden></progress><p data-status role="status" aria-live="polite"></p><div data-review></div>
		<?php
		if ( 'index' !== $op ) {
			?>
			<h3><?php esc_html_e( 'Saved results and pending review', 'rsi-smart-search-local' ); ?></h3><p><input type="search" data-filter-text placeholder="<?php esc_attr_e( 'ID, name or tag', 'rsi-smart-search-local' ); ?>"> <button type="button" class="button" data-list><?php esc_html_e( 'View / refresh saved results', 'rsi-smart-search-local' ); ?></button> <button type="button" class="button" data-next hidden><?php esc_html_e( 'Next', 'rsi-smart-search-local' ); ?></button></p><div data-saved></div><?php } ?></div>
		<?php
	}
	/**
	 * Render dedicated tab.
	 *
	 * @since 1.1.0
	 * @param string $op Catalog operation.
	 * @return void
	 */
	public static function panel( $op ) {
		?>
	<section class="rsiss-panel" data-panel="<?php echo esc_attr( $op ); ?>" hidden><h2><?php echo esc_html( 'visual' === $op ? __( 'Visual tagging', 'rsi-smart-search-local' ) : __( 'Synonyms', 'rsi-smart-search-local' ) ); ?></h2>
		<?php
		if ( 'synonyms' === $op ) {
			?>
		<p><?php esc_html_e( 'Local generation uses an offline language dictionary and your global synonyms. Review suggestions before applying. Unknown words may have no match.', 'rsi-smart-search-local' ); ?></p><div class="rsiss-global"><h3><?php esc_html_e( 'Global synonym', 'rsi-smart-search-local' ); ?></h3><select data-global-lang>
			<?php
			foreach ( self::languages() as $key => $label ) {
				?>
		<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option><?php } ?></select> <input data-global-term placeholder="<?php esc_attr_e( 'Search term', 'rsi-smart-search-local' ); ?>"> <input data-global-terms placeholder="<?php esc_attr_e( 'Synonyms separated by commas', 'rsi-smart-search-local' ); ?>"> <button type="button" class="button" data-global-save><?php esc_html_e( 'Save synonym', 'rsi-smart-search-local' ); ?></button><div data-global-list></div></div>
			<?php
		} else {
			?>
	<p><?php esc_html_e( 'Local analysis extracts dominant colors, orientation, brightness, contrast and background from the first two images. It does not identify objects. GD and locally readable images are required.', 'rsi-smart-search-local' ); ?></p><?php }self::controls( $op ); ?></section>
		<?php
	}
	/**
	 * Selected taxonomy scope.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	private static function scope() {
		if ( '1' === self::field( 'entire' ) ) {
			return array();
		}$ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', self::field( 'categories' ) ) ) ) ) );
		if ( ! $ids || count( $ids ) > 500 ) {
			wp_send_json_error( __( 'Select at least one category or the entire catalog.', 'rsi-smart-search-local' ), 400 );
		}return array(
			array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => $ids,
				'include_children' => '1' === self::field( 'children' ),
			),
		);}
	/**
	 * Query public product IDs with keyset pagination.
	 *
	 * @since 1.1.0
	 * @param int   $cursor Last processed product ID.
	 * @param int   $limit  Maximum number of records.
	 * @param array $scope  Taxonomy query constraints.
	 * @return array
	 */
	private static function ids( $cursor, $limit, $scope ) {
		$where = function ( $sql, $query ) use ( $cursor ) {
			global $wpdb;
			if ( $query->get( 'rsiss_keyset' ) ) {
				$sql .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $cursor );
			}return $sql;
		};
		$args  = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'has_password'     => false,
			'fields'           => 'ids',
			'posts_per_page'   => $limit,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'rsiss_keyset'     => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required category scope; keyset pagination and bounded ID-only batches.
			'tax_query'        => $scope,
			'lang'             => self::language(),
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
		$previous = apply_filters( 'wpml_current_language', null );
		if ( $previous ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
			do_action( 'wpml_switch_language', self::language() );
		}add_filter( 'posts_where', $where, 10, 2 );
		try {
			$query = new WP_Query( $args );
		} finally {
			remove_filter( 'posts_where', $where, 10 );
			if ( $previous ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
				do_action( 'wpml_switch_language', $previous );
			}
		}return array_map( 'absint', $query->posts );
	}
	/**
	 * Ensure public product content.
	 *
	 * @since 1.1.0
	 * @param int $id Product or post ID.
	 * @return WP_Post|null
	 */
	private static function product( $id ) {
		$post = get_post( $id );
		return $post && 'product' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password ? $post : null;}
	/**
	 * Normalize editable comma-separated terms.
	 *
	 * @since 1.1.0
	 * @param string $text Input text.
	 * @return string
	 */
	private static function terms( $text ) {
		return implode( ', ', array_slice( array_values( array_unique( array_filter( array_map( 'trim', explode( ',', wp_check_invalid_utf8( substr( sanitize_textarea_field( $text ), 0, 8000 ), true ) ) ) ) ) ), 0, 80 ) );}
	/**
	 * Build a saved review row.
	 *
	 * @since 1.1.0
	 * @param int    $id   Product or post ID.
	 * @param string $op   Catalog operation.
	 * @param string $lang Catalog language code.
	 * @return array
	 */
	private static function row( $id, $op, $lang ) {
		$key    = 'visual' === $op ? '_rsiss_visual_' : '_rsiss_pending_';
		$record = get_post_meta( $id, $key . $lang, true );
		if ( ! is_array( $record ) ) {
			$legacy_key = 'visual' === $op ? '_rsiss_visual_local' : '_rsiss_pending_local';
			$legacy     = (string) get_post_meta( $id, $legacy_key, true );
			if ( 'visual' === $op ) {
				$legacy = trim( $legacy . ', ' . (string) get_post_meta( $id, '_rsiss_visual_ai', true ), ', ' );
			}if ( 'synonyms' === $op && '' === $legacy ) {
				$legacy = (string) get_post_meta( $id, '_rsiss_synonyms', true );
			}$record = array(
				'text'    => $legacy,
				'source'  => 'legacy',
				'updated' => '',
			);
		}return array(
			'id'       => $id,
			'title'    => get_the_title( $id ),
			'text'     => $record['text'] ?? '',
			'source'   => $record['source'] ?? '',
			'updated'  => $record['updated'] ?? '',
			'approved' => (string) ( metadata_exists( 'post', $id, '_rsiss_approved_' . $lang ) ? get_post_meta( $id, '_rsiss_approved_' . $lang, true ) : get_post_meta( $id, '_rsiss_synonyms', true ) ),
			'image'    => (string) get_the_post_thumbnail_url( $id, 'thumbnail' ),
		);}
	/**
	 * Process a single product.
	 *
	 * @since 1.1.0
	 * @param int    $id   Product or post ID.
	 * @param string $op   Catalog operation.
	 * @param string $lang Catalog language code.
	 * @param string $mode Search or analysis mode.
	 * @return array
	 */
	private static function analyze( $id, $op, $lang, $mode ) {
		$post = self::product( $id );
		if ( ! $post ) {
			return array( 'skipped' => 1 );
		}if ( function_exists( 'pll_get_post_language' ) ) {
			$actual = pll_get_post_language( $id );
			if ( $actual && $actual !== $lang ) {
				return array( 'skipped' => 1 );
			}
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- External WPML compatibility hook; its name must not change.
		$details = apply_filters( 'wpml_post_language_details', null, $id );
		if ( is_array( $details ) && ! empty( $details['language_code'] ) && $details['language_code'] !== $lang ) {
			return array( 'skipped' => 1 );
		}$text = $post->post_title . ' ' . wp_trim_words( wp_strip_all_tags( $post->post_excerpt . ' ' . $post->post_content ), 200 );
		$terms = wp_get_post_terms( $id, array( 'product_cat', 'product_tag' ), array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $terms ) ) {
			$text .= ' ' . implode( ' ', $terms );
		}$images = array();
		$key     = ( 'visual' === $op ? '_rsiss_visual_' : '_rsiss_pending_' ) . $lang;
		if ( 'visual' === $op ) {
			if ( ! function_exists( 'imagecreatefromstring' ) ) {
				wp_send_json_error( __( 'GD is required for visual tagging.', 'rsi-smart-search-local' ), 400 );
			}$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			$attachments = array_merge( array( get_post_thumbnail_id( $id ) ), $product ? $product->get_gallery_image_ids() : array() );
			foreach ( array_slice( array_unique( array_filter( $attachments ) ), 0, 2 ) as $att ) {
				$bytes = RSISSLOCAL_Engine::image_bytes( $att );
				if ( $bytes ) {
					$images[] = $bytes;
				}
			}if ( ! $images ) {
				return array(
					'skipped' => 1,
					'reason'  => __( 'No readable image.', 'rsi-smart-search-local' ),
				);}
		}
		$settings = RSISSLOCAL_Core::settings();
		$global   = $settings['synonyms'][ $lang ] ?? $settings['synonyms'];
		$digest   = hash(
			'sha256',
			wp_json_encode(
				array(
					'1.1.0',
					$lang,
					$mode,

					'visual' === $op ? array_map(
						function ( $im ) {
							return hash( 'sha256', $im );
						},
						$images
					) : array(
						$text,
						$global,
					),
				)
			)
		);
		$record   = get_post_meta( $id, $key, true );
		if ( '1' !== self::field( 'force' ) && is_array( $record ) && ( $record['digest'] ?? '' ) === $digest ) {
			return array(
				'skipped' => 1,
				'row'     => self::row( $id, $op, $lang ),
			);}
		$local  = 'visual' === $op ? implode(
			', ',
			array_unique(
				array_merge(
					...array_map(
						function ( $im ) use ( $lang ) {
							return RSISSLOCAL_Local::tags( $im, $lang );
						},
						$images
					)
				)
			)
		) : RSISSLOCAL_Local::synonyms( $text, $lang, $global );
		$result = $local;
		$source = 'local';
		$result = self::terms( $result );
		update_post_meta(
			$id,
			$key,
			array(
				'text'    => $result,
				'source'  => $source,
				'digest'  => $digest,
				'updated' => current_time( 'mysql', true ),
			)
		);
		if ( 'visual' === $op ) {
			self::sync( $id, 'visual' );
		}return array(
			'row'   => self::row( $id, $op, $lang ),
			'count' => 1,
		);
	}
	/**
	 * Update indexed legacy-compatible metadata from language records.
	 *
	 * @since 1.1.0
	 * @param int    $id Product or post ID.
	 * @param string $op Catalog operation.
	 * @return void
	 */
	private static function sync( $id, $op ) {
		$all = array();
		foreach ( self::languages() as $lang => $label ) {
			if ( 'visual' === $op ) {
				$r = get_post_meta( $id, '_rsiss_visual_' . $lang, true );
				if ( is_array( $r ) ) {
					$all[] = $r['text'] ?? '';
				}
			} else {
				$all[] = (string) get_post_meta( $id, '_rsiss_approved_' . $lang, true );
			}
		}$meta  = 'visual' === $op ? '_rsiss_visual_local' : '_rsiss_synonyms';
		$backup = $meta . '_legacy';
		if ( ! metadata_exists( 'post', $id, $backup ) ) {
			update_post_meta( $id, $backup, (string) get_post_meta( $id, $meta, true ) );
		}
		// Do not remove existing commercial AI tags when switching editions.
		update_post_meta( $id, $meta, self::terms( implode( ', ', $all ) ) );
		RSISSLOCAL_Engine::index( $id );}
	/**
	 * Handle authenticated catalog actions.
	 *
	 * @since 1.1.0
	 * @param string $op Catalog operation.
	 * @return void
	 */
	public static function dispatch( $op ) {
		$id   = absint( self::field( 'id' ) );
		$lang = self::language();
		$kind = self::field( 'kind' );
		if ( ! in_array( $kind, array( 'visual', 'synonyms' ), true ) ) {
			$kind = 'synonyms';}
		if ( in_array( $op, array( 'global_save', 'global_list' ), true ) ) {
			$s   = RSISSLOCAL_Core::settings();
			$map = $s['synonyms'][ $lang ] ?? array();
			if ( 'global_save' === $op ) {
				$term  = RSISSLOCAL_Core::norm( wp_check_invalid_utf8( substr( self::field( 'term' ), 0, 160 ), true ) );
				$terms = self::terms( self::field( 'terms' ) );
				if ( '' === $term ) {
					wp_send_json_error( __( 'Search term is required.', 'rsi-smart-search-local' ), 400 );
				}if ( '' === $terms ) {
					unset( $map[ $term ] );
				} else {
					$map[ $term ] = explode( ', ', $terms );
				}$s['synonyms'][ $lang ] = $map;
				update_option( 'rsiss_global_synonyms', $s['synonyms'], false );
			}wp_send_json_success( $map );}
		if ( 'save_review' === $op ) {
			if ( ! self::product( $id ) ) {
				wp_send_json_error( __( 'Invalid product.', 'rsi-smart-search-local' ), 400 );
			}$text = self::terms( self::field( 'terms' ) );
			if ( 'visual' === $kind ) {
				$key          = '_rsiss_visual_' . $lang;
				$r            = get_post_meta( $id, $key, true );
				$r            = is_array( $r ) ? $r : array();
				$r['text']    = $text;
				$r['source']  = 'manual';
				$r['updated'] = current_time( 'mysql', true );
				update_post_meta( $id, $key, $r );
			} else {
				update_post_meta( $id, '_rsiss_approved_' . $lang, $text );
			}self::sync( $id, $kind );
			wp_send_json_success( self::row( $id, $kind, $lang ) );}
		if ( 'list' === $op ) {
			$cursor = absint( self::field( 'cursor' ) );
			$scope  = self::scope();
			$rows   = array();
			$q      = RSISSLOCAL_Core::norm( self::field( 'filter' ) );
			$key    = ( 'visual' === $kind ? '_rsiss_visual_' : '_rsiss_pending_' ) . $lang;
			$ids    = self::ids( $cursor, 100, $scope );
			foreach ( $ids as $pid ) {
				$cursor = $pid;
				$row    = self::row( $pid, $kind, $lang );
				if ( ! metadata_exists( 'post', $pid, $key ) && '' === $row['text'] && '' === $row['approved'] ) {
					continue;
				}if ( '' !== $q && false === strpos( RSISSLOCAL_Core::norm( $row['title'] . ' ' . $row['text'] . ' ' . $row['approved'] . ' ' . $pid ), $q ) ) {
					continue;
				}$rows[] = $row;
				if ( count( $rows ) >= 20 ) {
					break;
				}
			}wp_send_json_success(
				array(
					'rows'   => $rows,
					'cursor' => $cursor,
					'done'   => count( $ids ) < 100 && ( ! $ids || end( $ids ) === $cursor ),
				)
			);}
		if ( ! in_array( $op, array( 'visual', 'synonyms' ), true ) ) {
			wp_send_json_error( __( 'Unknown operation.', 'rsi-smart-search-local' ), 400 );
		}
		$mode   = 'local';
		$cursor = absint( self::field( 'cursor' ) );
		if ( ! $id ) {
			$ids = self::ids( $cursor, 1, self::scope() );
			if ( ! $ids ) {
				wp_send_json_success(
					array(
						'cursor' => $cursor,
						'done'   => true,
						'count'  => 0,
					)
				);
			}$id = $ids[0];
		}if ( ! self::product( $id ) ) {
			wp_send_json_error( __( 'Invalid product.', 'rsi-smart-search-local' ), 400 );
		}$data = self::analyze( $id, $op, $lang, $mode );
		wp_send_json_success(
			array_merge(
				array(
					'cursor'  => $id,
					'done'    => false,
					'count'   => 0,
					'skipped' => 0,
				),
				$data
			)
		);
	}
}
