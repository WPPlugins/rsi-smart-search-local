<?php
/**
 * Remove opt-in plugin data without damaging another edition.
 *
 * @package RSISmartSearch
 * @since 1.2.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/includes/class-rsisslocal-lifecycle.php';

// The database and catalog metadata are shared with other editions.
// Do not touch them if any known other edition remains installed.
$rsisslocal_protected = ! empty( RSISSLOCAL_Lifecycle::other_plugins() );
RSISSLOCAL_Lifecycle::each_site(
	static function () use ( $rsisslocal_protected ) {
		global $wpdb;
		wp_clear_scheduled_hook( 'rsisslocal_index_tick' );
		$settings = get_option( 'rsisslocal_settings', array() );
		if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
			return;
		}
		// Always remove only this edition's own configuration first.
		delete_option( 'rsisslocal_settings' );
		delete_option( 'rsisslocal_schema' );
		delete_option( 'rsisslocal_analytics_epoch' );
		delete_post_meta_by_key( '_rsisslocal_attributed' );

		// Remove edition-specific HPOS attribution metadata, if the WooCommerce table exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check optional HPOS table during uninstall.
		$hpos = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wc_orders_meta' ) ) );
		if ( $wpdb->prefix . 'wc_orders_meta' === $hpos ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this plugin's exact metadata key, not orders.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s", '_rsisslocal_attributed' ) );
		}
		if ( $rsisslocal_protected ) {
			return;
		}
		wp_clear_scheduled_hook( 'rsiss_index_tick' );
		// Explicit, fixed list of plugin-owned tables. No wildcard table deletion.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Drop plugin-owned tables after explicit uninstall opt-in.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rsiss_index, {$wpdb->prefix}rsiss_counts, {$wpdb->prefix}rsiss_stats, {$wpdb->prefix}rsiss_product_hits, {$wpdb->prefix}rsiss_orders, {$wpdb->prefix}rsiss_events" );
		foreach ( array( 'rsiss_settings', 'rsiss_schema', 'rsiss_cursor', 'rsiss_global_synonyms' ) as $option ) {
			delete_option( $option );
		}
		// Catalog metadata includes language-specific keys. Select only this plugin's prefix.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Discover keys belonging to this plugin for the WP metadata API.
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_rsiss_' ) . '%' ) );
		foreach ( $keys as $key ) {
			if ( 0 === strpos( $key, '_rsiss_' ) ) {
				delete_post_meta_by_key( $key );
			}
		}
		if ( $wpdb->prefix . 'wc_orders_meta' === $hpos ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove legacy attribution key only after confirming no other edition is installed.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s", '_rsiss_attributed' ) );
		}
		wp_cache_delete( 'generation', 'rsiss_index' );
	}
);
