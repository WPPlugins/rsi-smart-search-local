<?php
/**
 * Plugin Name: RSI Smart Search for WooCommerce
 * Description: Local AJAX search for products, posts, pages and taxonomies with image matching and catalog tools.
 * Version: 1.2.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: RSI Sistemas
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rsi-smart-search-local
 * WC requires at least: 7.0
 *
 * Copyright (c) 2026 RSI
 *
 * @package RSISmartSearch
 * @copyright 2026 RSI Sistemas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
require_once __DIR__ . '/includes/class-rsisslocal-lifecycle.php';

register_activation_hook( __FILE__, array( 'RSISSLOCAL_Lifecycle', 'check_activation' ) );
register_deactivation_hook( __FILE__, array( 'RSISSLOCAL_Lifecycle', 'deactivate' ) );

if ( RSISSLOCAL_Lifecycle::other_active() ) {
	add_action( 'admin_notices', array( 'RSISSLOCAL_Lifecycle', 'notice' ) );
	add_action( 'network_admin_notices', array( 'RSISSLOCAL_Lifecycle', 'notice' ) );
	return;
}

define( 'RSISSLOCAL_VERSION', '1.2.2' );
define( 'RSISSLOCAL_FILE', __FILE__ );
require_once __DIR__ . '/includes/class-rsisslocal-core.php';
require_once __DIR__ . '/includes/class-rsisslocal-engine.php';
require_once __DIR__ . '/includes/class-rsisslocal-image.php';
require_once __DIR__ . '/includes/class-rsisslocal-local.php';
require_once __DIR__ . '/includes/class-rsisslocal-catalog.php';
require_once __DIR__ . '/includes/class-rsisslocal-analytics.php';
require_once __DIR__ . '/includes/class-rsisslocal-privacy.php';
require_once __DIR__ . '/includes/class-rsisslocal-admin.php';
require_once __DIR__ . '/includes/class-rsisslocal-front.php';
register_activation_hook( __FILE__, array( 'RSISSLOCAL_Core', 'activate' ) );
add_action( 'plugins_loaded', array( 'RSISSLOCAL_Core', 'init' ) );
