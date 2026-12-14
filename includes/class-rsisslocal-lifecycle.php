<?php
/**
 * Edition isolation and data lifecycle.
 *
 * @package RSISmartSearch
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Manage edition conflicts and shared data safely. */
class RSISSLOCAL_Lifecycle {
	/**
	 * Identify installed legacy or commercial packages, including renamed directories.
	 *
	 * @return array Plugin basenames.
	 */
	public static function other_plugins() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$others = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( plugin_basename( dirname( __DIR__ ) . '/rsi-smart-search-local.php' ) === $file ) {
				continue;
			}
			if ( in_array( basename( $file ), array( 'rsi-smart-search.php', 'rsi-smart-search-free.php' ), true ) || in_array( ( $data['TextDomain'] ?? '' ), array( 'rsi-smart-search', 'rsi-smart-search-free' ), true ) ) {
				$others[] = $file;
			}
		}
		return $others;
	}

	/**
	 * Check active edition without scanning installed files on storefront requests.
	 *
	 * @return bool
	 */
	public static function other_active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $file ) {
			if ( in_array( basename( $file ), array( 'rsi-smart-search.php', 'rsi-smart-search-free.php' ), true ) ) {
				return true;
			}
		}
		return class_exists( 'RSISS_Core', false ) || class_exists( 'RSISSFREE_Core', false );
	}

	/**
	 * Stop activation if the other edition is active.
	 *
	 * @param bool $network_wide Network activation.
	 * @return void
	 */
	public static function check_activation( $network_wide = false ) {
		$blocked = self::other_active();
		if ( ! $blocked && $network_wide && is_multisite() ) {
			self::each_site(
				static function () use ( &$blocked ) {
					$blocked = $blocked || self::other_active();
				}
			);
		}
		if ( $blocked ) {
			wp_die( esc_html__( 'Deactivate the previous RSI Smart Search edition before activating this plugin.', 'rsi-smart-search-local' ), '', array( 'back_link' => true ) );
		}
	}

	/** Show a conflict notice without registering competing search hooks. */
	public static function notice() {
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_network_plugins' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->base, array( 'plugins', 'plugins-network' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'RSI Smart Search is paused because another edition is active. Deactivate one edition to continue.', 'rsi-smart-search-local' ) . '</p></div>';
	}

	/**
	 * Run a callback for each site in bounded batches.
	 *
	 * @param callable $callback Site operation.
	 * @return void
	 */
	public static function each_site( $callback ) {
		if ( ! is_multisite() ) {
			$callback();
			return;
		}
		$offset = 0;
		do {
			$sites = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				try {
					$callback();
				} finally {
					restore_current_blog();
				}
			}
			$offset += count( $sites );
		} while ( 100 === count( $sites ) );
	}

	/**
	 * Stop this edition’s jobs only, even if it was paused due to an edition conflict.
	 *
	 * @param bool $network_wide Network deactivation.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		$clear = static function () {
			wp_clear_scheduled_hook( 'rsisslocal_index_tick' );
		};
		if ( $network_wide && is_multisite() ) {
			self::each_site( $clear );
		} else {
			$clear();
		}
	}
}
