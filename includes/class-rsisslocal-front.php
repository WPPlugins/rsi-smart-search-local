<?php
/**
 * Storefront integration and AJAX endpoints.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Storefront.
 *
 * @since 1.0.0
 */
class RSISSLOCAL_Front {
	/**
	 * Register public hooks and shortcodes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'body_class', array( __CLASS__, 'storefront_body_class' ) );
		add_filter( 'get_search_form', array( __CLASS__, 'native_form' ), 20, 1 );
		add_filter( 'get_product_search_form', array( __CLASS__, 'native_form' ), 20, 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_rsisslocal_search', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_rsisslocal_search', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'similar_button' ), 35 );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'product_blocks' ), 25 );
		add_action( 'woocommerce_after_cart', array( __CLASS__, 'cart_blocks' ) );
		add_action( 'woocommerce_after_shop_loop', array( __CLASS__, 'category_block' ) );
		foreach ( array(
			'rsi_smart_search'                 => 'widget',
			'rsi_smart_search_results'         => 'results',
			'rsi_smart_search_engine'          => 'guided',
			'rsi_smart_search_quiz'            => 'quiz',
			'rsi_smart_search_landing'         => 'landing',
			'rsi_smart_search_recommendations' => 'recommendations',
			'rsi_smart_search_category'        => 'category',
		) as $tag => $callback ) {
			add_shortcode( $tag, array( __CLASS__, $callback ) );}
	}
	/** Identify Storefront and its child themes for scoped header compatibility.
	 *
	 * @since 1.1.3
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function storefront_body_class( $classes ) {
		if ( 'storefront' === get_template() ) {
			$classes[] = 'rsiss-storefront';
		}
		return $classes;
	}
	/**
	 * Replace classic search form only if requested.
	 *
	 * @since 1.0.0
	 * @param string $form Form HTML.
	 * @return string
	 */
	public static function native_form( $form ) {
		return ! is_admin() && ! empty( RSISSLOCAL_Core::settings()['replace_native'] ) ? self::widget() : $form;}
	/**
	 * Exclude dedicated internal results from indexing.
	 *
	 * @since 1.0.0
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		$post = get_queried_object();
		if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'rsi_smart_search_results' ) ) {
			$robots['noindex'] = true;
		}return $robots;}
	/**
	 * Load light frontend assets, including in block themes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function assets() {
		wp_enqueue_style( 'rsiss-front', plugins_url( 'assets/front.css', RSISSLOCAL_FILE ), array(), RSISSLOCAL_VERSION );
		wp_enqueue_script( 'rsiss-front', plugins_url( 'assets/front.js', RSISSLOCAL_FILE ), array(), RSISSLOCAL_VERSION, true );
		$s = RSISSLOCAL_Core::settings();
		wp_localize_script(
			'rsiss-front',
			'rsissFront',
			array(
				'url'        => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'rsisslocal_search' ),
				'locale'     => str_replace( '_', '-', get_locale() ),
				'limit'      => (int) $s['limit'],
				'history'    => (bool) $s['history'],
				'analytics'  => (bool) $s['analytics'],
				'consentApi' => function_exists( 'wp_has_consent' ),
				'site'       => get_current_blog_id(),
				'strings'    => array(
					'error'            => __( 'Search failed. Please retry.', 'rsi-smart-search-local' ),
					'empty'            => __( 'No results found.', 'rsi-smart-search-local' ),
					'loading'          => __( 'Searching…', 'rsi-smart-search-local' ),
					'image'            => __( 'Choose a valid image.', 'rsi-smart-search-local' ),
					'results'          => __( 'Results', 'rsi-smart-search-local' ),
					'previous'         => __( 'Previous', 'rsi-smart-search-local' ),
					'next'             => __( 'Next', 'rsi-smart-search-local' ),
					'recent'           => __( 'Recent searches', 'rsi-smart-search-local' ),
					'clear'            => __( 'Clear history', 'rsi-smart-search-local' ),
					'privacy'          => __( 'Search privacy', 'rsi-smart-search-local' ),
					'consentAnalytics' => __( 'Allow search analytics', 'rsi-smart-search-local' ),
					'consentHistory'   => __( 'Remember searches on this browser', 'rsi-smart-search-local' ),
					'savePrivacy'      => __( 'Save privacy choices', 'rsi-smart-search-local' ),
					'privacyHint'      => __( 'Optional. Search works without these permissions. You can change your choices at any time.', 'rsi-smart-search-local' ),
				),
			)
		);}
	/**
	 * Read sanitized request text.
	 *
	 * @since 1.0.0
	 * @param string $key Request field.
	 * @return string
	 */
	private static function field( $key ) {
		check_ajax_referer( 'rsisslocal_search', 'nonce' );
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';}
	/**
	 * Public search endpoint.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function ajax() {
		check_ajax_referer( 'rsisslocal_search', 'nonce' );
		RSISSLOCAL_Privacy::set_request_consent( '1' === self::field( 'analytics_consent' ) );
		$s    = RSISSLOCAL_Core::settings();
		$mode = self::field( 'mode' );
		if ( ! in_array( $mode, array( 'text', 'image', 'similar', 'click' ), true ) ) {
			wp_send_json_error( __( 'Unsupported search mode.', 'rsi-smart-search-local' ), 400 );}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! RSISSLOCAL_Core::quota( 'public:' . wp_hash( $ip ) . ':' . $mode, 'image' === $mode ? 4 : 60, 'minute' ) ) {
			wp_send_json_error( __( 'Too many requests. Please retry shortly.', 'rsi-smart-search-local' ), 429 );}
		$q       = self::field( 'q' );
		$q       = function_exists( 'mb_substr' ) ? mb_substr( $q, 0, 160 ) : substr( $q, 0, 160 );
		$commit  = '1' === self::field( 'commit' );
		$page    = max( 1, min( 100, absint( self::field( 'page' ) ) ) );
		$id      = absint( self::field( 'id' ) );
		$filters = array(
			'kind'       => sanitize_key( self::field( 'kind' ) ),
			'category'   => absint( self::field( 'category' ) ),
			'stock'      => '1' === self::field( 'stock' ),
			'min'        => '',
			'max'        => '',
			'sort'       => sanitize_key( self::field( 'sort' ) ),
			'facet_tax'  => sanitize_key( self::field( 'facet_tax' ) ),
			'facet_term' => absint( self::field( 'facet_term' ) ),
		);
		foreach ( array( 'min', 'max' ) as $key ) {
			$v = self::field( $key );
			if ( '' !== $v && is_numeric( $v ) ) {
				$filters[ $key ] = max( 0, (float) $v );}
		}
		if ( 'click' === $mode ) {
			$source = self::field( 'source' );
			if ( ! in_array( $source, array( 'text', 'image', 'similar' ), true ) ) {
				$source = 'text';
			}RSISSLOCAL_Analytics::click( self::field( 'event' ) );
			if ( 'product' === self::field( 'kind' ) ) {
				RSISSLOCAL_Core::product_hit( $id );
			}wp_send_json_success();}
		$result = array(
			'cards'    => array(),
			'banner'   => '',
			'redirect' => '',
		);
		if ( 'similar' === $mode && ! empty( $s['similar'] ) ) {
			$result['cards'] = array_values(
				array_filter(
					RSISSLOCAL_Engine::similar( $id ),
					function ( $c ) use ( $filters ) {
						return RSISSLOCAL_Engine::matches( $c, $filters );
					}
				)
			);
		} elseif ( 'image' === $mode && ! empty( $s['image'] ) ) {
			$bytes = RSISSLOCAL_Image::decode( self::field( 'image' ) );
			if ( ! $bytes ) {
				wp_send_json_error( __( 'Invalid or oversized image.', 'rsi-smart-search-local' ), 400 );
			}
			$result['cards'] = RSISSLOCAL_Engine::visual( $bytes );
			$result['cards'] = array_values(
				array_filter(
					$result['cards'],
					function ( $c ) use ( $filters ) {
						return RSISSLOCAL_Engine::matches( $c, $filters );
					}
				)
			);
		} elseif ( 'text' === $mode && '' !== $q ) {
			$result = RSISSLOCAL_Engine::search( $q, $filters );
		}
		$total           = count( $result['cards'] );
		$result['event'] = RSISSLOCAL_Analytics::token( $q, $mode, $total, $commit && 1 === $page, self::field( 'locale' ) );
		$limit           = (int) $s['limit'];
		$result['cards'] = array_slice( $result['cards'], ( $page - 1 ) * $limit, $limit );
		$result['total'] = $total;
		$result['page']  = $page;
		$result['pages'] = max( 1, (int) ceil( $total / $limit ) );
		$result['query'] = $q;
		if ( ! $commit ) {
			$result['redirect'] = '';
		}wp_send_json_success( $result );
	}
	/**
	 * Search form and results container.
	 *
	 * @since 1.0.0
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function widget( $atts = array() ) {
		ob_start();
		self::render_widget( $atts );
		return ob_get_clean();
	}

	/**
	 * Render the search template with contextually escaped fields.
	 *
	 * @since 1.1.4
	 * @param array|string $atts Shortcode attributes.
	 * @return void
	 */
	private static function render_widget( $atts = array() ) {
		$atts        = shortcode_atts(
			array(
				'query'       => '',
				'results_url' => '',
				'filters'     => '',
				'compact'     => '0',
				'size'        => '',
			),
			(array) $atts,
			'rsi_smart_search'
		);
		$s           = RSISSLOCAL_Core::settings();
		$uid         = wp_unique_id( 'rsiss-' );
		$results_url = '';
		$size        = in_array( $atts['size'], array( 'small', 'medium', 'large', 'full' ), true ) ? $atts['size'] : ( ! empty( $atts['compact'] ) && '1' === (string) $atts['compact'] ? 'medium' : ( $s['search_size'] ?? 'large' ) );
		if ( $atts['results_url'] ) {
			$candidate = wp_validate_redirect( $atts['results_url'], '' );
			if ( $candidate && wp_parse_url( home_url(), PHP_URL_HOST ) === wp_parse_url( $candidate, PHP_URL_HOST ) ) {
				$results_url = $candidate;}
		}
		require __DIR__ . '/front-view.php';
	}
	/**
	 * Dedicated results shortcode.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function results() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only search URL; no mutation.
		$query = isset( $_GET['rsiss_q'] ) && is_string( $_GET['rsiss_q'] ) ? sanitize_text_field( wp_unslash( $_GET['rsiss_q'] ) ) : '';
		return self::widget( array( 'query' => $query ) ); }
	/**
	 * Optional floating widget.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function footer() {
		if ( ! empty( RSISSLOCAL_Core::settings()['auto_footer'] ) ) {
			echo '<div class="rsiss-floating">';

			self::render_widget( array( 'compact' => '1' ) );
			echo '</div>';
		}if ( is_front_page() ) {
			self::render_location( 'home' );
		}self::render_location( 'footer' );}
	/**
	 * Product-specific trigger.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function similar_button() {
		if ( empty( RSISSLOCAL_Core::settings()['similar'] ) ) {
			return;
		}$id = get_the_ID();
		if ( ! $id ) {
			return;}?><div class="rsiss-similar"><button type="button" class="rsiss-similar-button" data-product="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Find similar products', 'rsi-smart-search-local' ); ?></button><div class="rsiss-similar-results" hidden><?php self::render_widget(); ?></div></div>
		<?php
	}
	/**
	 * Configured guided form.
	 *
	 * @since 1.0.0
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function guided( $atts ) {
		return self::guided_render( $atts, 'engines', 'steps' );}
	/**
	 * Configured quiz.
	 *
	 * @since 1.0.0
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function quiz( $atts ) {
		return self::guided_render( $atts, 'quizzes', 'questions' );}
	/**
	 * Render guided choices with configured filters.
	 *
	 * @since 1.0.0
	 * @param array  $atts  Attributes.
	 * @param string $field Config.
	 * @param string $steps Steps key.
	 * @return string
	 */
	private static function guided_render( $atts, $field, $steps ) {
		$atts   = shortcode_atts( array( 'id' => '' ), (array) $atts );
		$config = RSISSLOCAL_Core::settings()[ $field ];
		$rule   = $config[ sanitize_key( $atts['id'] ) ] ?? null;
		if ( ! is_array( $rule ) ) {
			return '';
		}$uid = wp_unique_id( 'rsiss-guide-' );
		ob_start();
		?>
	<section class="rsiss-guided" id="<?php echo esc_attr( $uid ); ?>"><h3><?php echo esc_html( $rule['title'] ?? __( 'Find a product', 'rsi-smart-search-local' ) ); ?></h3><div class="rsiss-guided-choices">
		<?php
		foreach ( (array) ( $rule[ $steps ] ?? array() ) as $step ) {
			if ( ! is_array( $step ) ) {
				continue;}
			?>
		<label><?php echo esc_html( $step['title'] ?? $step['label'] ?? '' ); ?><select class="rsiss-guided-step"><option value=""><?php esc_html_e( 'Choose an option', 'rsi-smart-search-local' ); ?></option>
			<?php
			foreach ( (array) ( $step['options'] ?? array() ) as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}$payload = $option['filters'] ?? array();
				if ( ! is_array( $payload ) ) {
					$payload = array();
				}if ( ! empty( $option['term'] ) ) {
					$payload['q'] = $option['term'];}
				?>
	<option value="<?php echo esc_attr( wp_json_encode( $payload ) ); ?>"><?php echo esc_html( $option['label'] ?? '' ); ?></option><?php } ?></select></label><?php } ?></div>
		<?php

		self::render_widget(
			array(
				'query'   => sanitize_text_field( $rule['query'] ?? '' ),
				'filters' => wp_json_encode( $rule['filters'] ?? array() ),
			)
		);
		?>
</section>
		<?php
		return ob_get_clean();}
	/**
	 * Render server-side cards.
	 *
	 * @since 1.0.0
	 * @param array $cards Public cards.
	 * @return string
	 */
	private static function cards_html( $cards ) {
		ob_start();
		?>
	<div class="rsiss-cards">
		<?php
		foreach ( $cards as $c ) {
			?>
		<a class="rsiss-card" href="<?php echo esc_url( $c['url'] ); ?>">
			<?php
			if ( $c['image'] ) {
				?>
		<img loading="lazy" src="<?php echo esc_url( $c['image'] ); ?>" alt=""><?php } ?><span><small><?php echo esc_html( $c['label'] ); ?></small><strong><?php echo esc_html( $c['title'] ); ?></strong><span class="rsiss-price"><?php echo esc_html( $c['price'] ); ?></span></span></a><?php } ?></div>
		<?php
		return ob_get_clean();}
	/**
	 * SEO landing content; use a native WordPress page for its URL and metadata.
	 *
	 * @since 1.0.0
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function landing( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), (array) $atts );
		$rule = RSISSLOCAL_Core::settings()['seo'][ sanitize_key( $atts['id'] ) ] ?? null;
		if ( ! is_array( $rule ) ) {
			return '';
		}$q      = sanitize_text_field( $rule['query'] ?? '' );
		$filters = is_array( $rule['filters'] ?? null ) ? $rule['filters'] : array();
		$r       = RSISSLOCAL_Engine::search( $q, $filters );
		return '<section class="rsiss-landing"><h2>' . esc_html( $rule['title'] ?? $q ) . '</h2><p>' . esc_html( $rule['description'] ?? '' ) . '</p>' . self::cards_html( array_slice( $r['cards'], 0, 24 ) ) . self::widget(
			array(
				'query'   => $q,
				'filters' => wp_json_encode( $filters ),
			)
		) . '</section>';}
	/**
	 * Get recommendations using WC APIs.
	 *
	 * @since 1.0.0
	 * @param array $rule Block.
	 * @return array
	 */
	private static function block_cards( $rule ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}$type = $rule['type'] ?? 'best';
		$limit = max( 1, min( 24, absint( $rule['limit'] ?? 6 ) ) );
		$id    = is_product() ? get_queried_object_id() : 0;
		$cards = array();
		if ( 'visual' === $type && $id ) {
			$bytes = RSISSLOCAL_Engine::image_bytes( get_post_thumbnail_id( $id ) );
			if ( $bytes ) {
				return array_slice(
					array_values(
						array_filter(
							RSISSLOCAL_Engine::visual( $bytes ),
							function ( $card ) use ( $id ) {
								return $id !== $card['id'];
							}
						)
					),
					0,
					$limit
				);
			}
		}if ( 'similar' === $type && $id ) {
			return array_slice( RSISSLOCAL_Engine::similar( $id ), 0, $limit );
		}$args = array(
			'status'  => 'publish',
			'limit'   => min( 60, $limit * 3 ),
			'return'  => 'ids',
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		if ( 'best' === $type ) {
			$args['orderby'] = 'date';
			$args['limit']   = min( 400, max( 100, $limit * 10 ) );
		} elseif ( 'offer' === $type ) {
			$args['include'] = wc_get_product_ids_on_sale();
			if ( ! $args['include'] ) {
				return array();
			}
		} elseif ( 'together' === $type && $id ) {
			$p               = wc_get_product( $id );
			$args['include'] = $p ? array_merge( $p->get_cross_sell_ids(), $p->get_upsell_ids() ) : array();
			if ( ! $args['include'] ) {
				return array_slice( RSISSLOCAL_Engine::similar( $id ), 0, $limit );
			}
		} elseif ( in_array( $type, array( 'popular', 'trending' ), true ) ) {
			global $wpdb;
			$day       = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS * ( 'trending' === $type ? 7 : 30 ) );
			$cache_key = 'popular_' . hash( 'sha256', $day . ':' . $limit );
			$popular   = wp_cache_get( $cache_key, RSISSLOCAL_Privacy::report_group() );
			if ( false === $popular ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned ranking table; bounded result cached via the WordPress object cache.
				$popular = $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$wpdb->prefix}rsiss_product_hits WHERE day>=%s GROUP BY product_id ORDER BY SUM(hits) DESC LIMIT %d", $day, $limit * 3 ) );
				if ( is_array( $popular ) ) {
					wp_cache_set( $cache_key, $popular, RSISSLOCAL_Privacy::report_group(), 60 );
				}
			}
			$args['include'] = array_map( 'absint', (array) $popular );
			if ( ! $args['include'] ) {
				return array();
			}$args['orderby'] = 'include';
		} elseif ( 'recent' === $type ) {
			return array();
		} elseif ( ! in_array( $type, array( 'new', 'best', 'offer', 'together' ), true ) ) {
			return array();
		}if ( ! empty( $rule['category'] ) ) {
			$term = get_term( absint( $rule['category'] ), 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		}foreach ( wc_get_products( $args ) as $pid ) {
			$card = RSISSLOCAL_Engine::card( $pid );
			if ( $card ) {
				$cards[] = $card;
			}if ( 'best' !== $type && count( $cards ) >= $limit ) {
				break;
			}
		}if ( 'best' === $type ) {
			usort(
				$cards,
				function ( $a, $b ) {
					return $b['sales'] <=> $a['sales'];
				}
			);
		}return array_slice( $cards, 0, $limit );}
	/**
	 * Recommendation shortcode.
	 *
	 * @since 1.0.0
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function recommendations( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), (array) $atts );
		$rule = RSISSLOCAL_Core::settings()['blocks'][ sanitize_key( $atts['id'] ) ] ?? null;
		if ( ! is_array( $rule ) || empty( $rule['enabled'] ) ) {
			return '';
		}$cards = self::block_cards( $rule );
		return $cards ? '<section class="rsiss-recommendations"><h3>' . esc_html( $rule['title'] ?? __( 'Recommended products', 'rsi-smart-search-local' ) ) . '</h3>' . self::cards_html( $cards ) . '</section>' : '';}
	/**
	 * Render configured location.
	 *
	 * @since 1.0.0
	 * @param string $location Location.
	 * @return void
	 */
	private static function render_location( $location ) {
		foreach ( RSISSLOCAL_Core::settings()['blocks'] as $key => $rule ) {
			if ( is_array( $rule ) && ( $rule['location'] ?? '' ) === $location ) {
				echo wp_kses_post( self::recommendations( array( 'id' => $key ) ) );}
		}}
	/**
	 * Product recommendation hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function product_blocks() {
		self::render_location( 'product' );}
	/**
	 * Cart recommendation hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function cart_blocks() {
		self::render_location( 'cart' );}
	/**
	 * Category merchandising shortcode.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function category() {
		if ( ! function_exists( 'is_product_category' ) || ! is_product_category() ) {
			return '';
		}$id  = get_queried_object_id();
		$rule = RSISSLOCAL_Core::settings()['category_rules'][ $id ] ?? null;
		if ( ! is_array( $rule ) ) {
			return '';
		}$rule['category'] = $id;
		$rule['type']      = 'sales' === ( $rule['sort'] ?? '' ) ? 'best' : 'new';
		$cards             = self::block_cards( $rule );
		return $cards ? '<section class="rsiss-recommendations"><h3>' . esc_html( $rule['title'] ?? __( 'Featured products', 'rsi-smart-search-local' ) ) . '</h3>' . self::cards_html( $cards ) . '</section>' : '';}
	/**
	 * Category merchandising hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function category_block() {
		echo wp_kses_post( self::category() );}
}
