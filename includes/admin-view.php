<?php
/**
 * Administration view.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
?>
<div class="wrap rsiss-admin"><h1><span class="dashicons dashicons-search rsiss-brand" aria-hidden="true"></span> RSI Smart Search</h1><small class="rsiss-version"><?php echo esc_html( RSISSLOCAL_VERSION ); ?></small>
<p><?php esc_html_e( 'Search, catalog intelligence and merchandising for WordPress and WooCommerce.', 'rsi-smart-search-local' ); ?></p>
<?php settings_errors(); ?>
<nav class="rsiss-tabs" aria-label="RSI Smart Search">
<?php
foreach ( array(
	'general'    => array( 'admin-generic', __( 'General', 'rsi-smart-search-local' ) ),
	'engine'     => array( 'search', __( 'Search engine', 'rsi-smart-search-local' ) ),
	'analytics'  => array( 'chart-bar', __( 'Analytics', 'rsi-smart-search-local' ) ),
	'enterprise' => array( 'groups', __( 'Campaigns & recommendations', 'rsi-smart-search-local' ) ),
	'visual'     => array( 'format-image', __( 'Visual tagging', 'rsi-smart-search-local' ) ),
	'synonyms'   => array( 'book', __( 'Synonyms', 'rsi-smart-search-local' ) ),
	'insights'   => array( 'lightbulb', __( 'Insights', 'rsi-smart-search-local' ) ),
	'catalog'    => array( 'database', __( 'Catalog jobs', 'rsi-smart-search-local' ) ),
	'privacy'    => array( 'privacy', __( 'Privacy & data', 'rsi-smart-search-local' ) ),
	'help'       => array( 'book-alt', __( 'Help', 'rsi-smart-search-local' ) ),

) as $rsisslocal_tab => $rsiss_item ) {
	?>
	<button type="button" data-tab="<?php echo esc_attr( $rsisslocal_tab ); ?>" class="button<?php echo 'general' === $rsisslocal_tab ? ' is-active' : ''; ?>"><span class="dashicons dashicons-<?php echo esc_attr( $rsiss_item[0] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $rsiss_item[1] ); ?></span></button><?php } ?></nav>
<form action="options.php" method="post" id="rsiss-settings">
<?php settings_fields( 'rsisslocal' ); ?>
<section data-panel="general" class="rsiss-panel"><h2><?php esc_html_e( 'Search sources', 'rsi-smart-search-local' ); ?></h2><div class="rsiss-grid">
<div><h3><?php esc_html_e( 'Content types', 'rsi-smart-search-local' ); ?></h3>
<?php
foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $rsiss_type ) {
	if ( 'attachment' === $rsiss_type->name ) {
		continue;}
	?>
	<label class="rsiss-check"><input type="checkbox" name="rsisslocal_settings[types][]" value="<?php echo esc_attr( $rsiss_type->name ); ?>" <?php checked( in_array( $rsiss_type->name, $s['types'], true ) ); ?>> <?php echo esc_html( $rsiss_type->labels->name ); ?></label><?php } ?></div>
<div><h3><?php esc_html_e( 'Taxonomies', 'rsi-smart-search-local' ); ?></h3>
<?php
foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $rsiss_tax ) {
	?>
	<label class="rsiss-check"><input type="checkbox" name="rsisslocal_settings[taxonomies][]" value="<?php echo esc_attr( $rsiss_tax->name ); ?>" <?php checked( in_array( $rsiss_tax->name, $s['taxonomies'], true ) ); ?>> <?php echo esc_html( $rsiss_tax->labels->name ); ?></label><?php } ?></div></div>
<h2><?php esc_html_e( 'Features', 'rsi-smart-search-local' ); ?></h2>
<?php
$rsiss_switches = array(
	'image'          => __( 'Image search', 'rsi-smart-search-local' ),
	'similar'        => __( 'Similar products button', 'rsi-smart-search-local' ),
	'analytics'      => __( 'Optional search analytics (visitor consent required)', 'rsi-smart-search-local' ),
	'history'        => __( 'Browser search history', 'rsi-smart-search-local' ),
	'auto_footer'    => __( 'Floating search on every page', 'rsi-smart-search-local' ),
	'replace_native' => __( 'Replace native search forms', 'rsi-smart-search-local' ),
	'attribution'    => __( 'Order attribution (requires consent integration)', 'rsi-smart-search-local' ),
);foreach ( $rsiss_switches as $rsiss_key => $rsiss_label ) {
	?>
	<label class="rsiss-check"><input type="checkbox" name="rsisslocal_settings[<?php echo esc_attr( $rsiss_key ); ?>]" value="1" <?php checked( $s[ $rsiss_key ], 1 ); ?>> <?php echo esc_html( $rsiss_label ); ?></label><?php } ?>
<p><label><?php esc_html_e( 'Accent color', 'rsi-smart-search-local' ); ?> <input type="color" name="rsisslocal_settings[color]" value="<?php echo esc_attr( $s['color'] ); ?>"></label></p>
<p><label><?php esc_html_e( 'Search widget size', 'rsi-smart-search-local' ); ?> <select name="rsisslocal_settings[search_size]"><option value="small" <?php selected( $s['search_size'] ?? 'large', 'small' ); ?>><?php esc_html_e( 'Small', 'rsi-smart-search-local' ); ?></option><option value="medium" <?php selected( $s['search_size'] ?? 'large', 'medium' ); ?>><?php esc_html_e( 'Medium', 'rsi-smart-search-local' ); ?></option><option value="large" <?php selected( $s['search_size'] ?? 'large', 'large' ); ?>><?php esc_html_e( 'Large', 'rsi-smart-search-local' ); ?></option><option value="full" <?php selected( $s['search_size'] ?? 'large', 'full' ); ?>><?php esc_html_e( 'Full width', 'rsi-smart-search-local' ); ?></option></select></label></p>
<?php
foreach ( array(
	'limit'     => __( 'Results per page', 'rsi-smart-search-local' ),
	'retention' => __( 'Analytics retention days', 'rsi-smart-search-local' ),
) as $rsiss_key => $rsiss_label ) {
	?>
	<p><label><?php echo esc_html( $rsiss_label ); ?> <input type="number" min="0" name="rsisslocal_settings[<?php echo esc_attr( $rsiss_key ); ?>]" value="<?php echo esc_attr( $s[ $rsiss_key ] ); ?>"></label></p><?php } ?></section>
<section data-panel="engine" class="rsiss-panel" hidden><h2><?php esc_html_e( 'Ranking weights', 'rsi-smart-search-local' ); ?></h2>
<?php
foreach ( array(
	'title' => __( 'Title', 'rsi-smart-search-local' ),
	'code'  => __( 'SKU / codes', 'rsi-smart-search-local' ),
	'extra' => __( 'Categories, attributes, synonyms and tags', 'rsi-smart-search-local' ),
	'body'  => __( 'Content and descriptions', 'rsi-smart-search-local' ),
) as $rsiss_key => $rsiss_label ) {
	?>
	<p><label><?php echo esc_html( $rsiss_label ); ?> <input type="number" min="0" max="100" name="rsisslocal_settings[weights][<?php echo esc_attr( $rsiss_key ); ?>]" value="<?php echo esc_attr( $s['weights'][ $rsiss_key ] ); ?>"></label></p><?php } ?>
<?php
$rsiss_fields = array(
	'engines'        => __( 'Guided search engines', 'rsi-smart-search-local' ),
	'seo'            => __( 'SEO landing configurations', 'rsi-smart-search-local' ),
	'campaigns'      => __( 'Search campaigns', 'rsi-smart-search-local' ),
	'blocks'         => __( 'Recommendation blocks', 'rsi-smart-search-local' ),
	'quizzes'        => __( 'Product quizzes', 'rsi-smart-search-local' ),
	'category_rules' => __( 'Category merchandising', 'rsi-smart-search-local' ),
);
foreach ( $rsiss_fields as $rsiss_field => $rsiss_label ) {
	if ( 'campaigns' === $rsiss_field ) {
		echo '</section><section data-panel="enterprise" class="rsiss-panel" hidden>';}
	?>
	<h3><?php echo esc_html( $rsiss_label ); ?></h3><textarea class="widefat rsiss-json" rows="7" name="rsisslocal_settings[<?php echo esc_attr( $rsiss_field ); ?>]" data-json="<?php echo esc_attr( $rsiss_field ); ?>"><?php echo esc_textarea( wp_json_encode( $s[ $rsiss_field ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea><p><button type="button" class="button rsiss-example" data-field="<?php echo esc_attr( $rsiss_field ); ?>"><?php esc_html_e( 'Insert example', 'rsi-smart-search-local' ); ?></button></p><?php } ?></section>
<section data-panel="privacy" class="rsiss-panel" hidden>
<h2><?php esc_html_e( 'Privacy & data', 'rsi-smart-search-local' ); ?></h2>
<p><?php esc_html_e( 'Analytics and browser history require separate visitor permission. The search engine works even if both are declined. WP Consent API, when installed, can also deny these categories.', 'rsi-smart-search-local' ); ?></p>
<p><?php esc_html_e( 'Order attribution additionally requires the merchant consent filter and marketing permission when a consent manager is present.', 'rsi-smart-search-local' ); ?></p>
<p><label class="rsiss-check"><input type="checkbox" name="rsisslocal_settings[delete_data]" value="1" <?php checked( $s['delete_data'], 1 ); ?>> <?php esc_html_e( 'Delete plugin data when uninstalling', 'rsi-smart-search-local' ); ?></label></p>
<p><?php esc_html_e( 'Off by default. Deactivation never deletes data. When you delete this plugin from WordPress, this setting removes settings and, if no other edition is installed, shared search tables, statistics and catalog metadata. Back up first. Shared data is preserved if another edition is installed, even if inactive.', 'rsi-smart-search-local' ); ?></p>
<p><?php esc_html_e( 'Browser history and consent cookies are stored on visitor devices; server-side uninstall cannot remove them. Visitors can clear history in Search privacy before removal.', 'rsi-smart-search-local' ); ?></p>
<h3><?php esc_html_e( 'Erase stored analytics', 'rsi-smart-search-local' ); ?></h3>
<p><?php esc_html_e( 'Permanently removes search events, aggregate statistics, product clicks and order analytics. It does not delete products or orders. Unavailable while another edition is installed.', 'rsi-smart-search-local' ); ?></p>
<?php if ( RSISSLOCAL_Lifecycle::other_plugins() ) : ?>
<p><?php esc_html_e( 'Shared data is protected while another RSI Smart Search edition is installed.', 'rsi-smart-search-local' ); ?></p>
<?php else : ?>
<label class="rsiss-check"><input form="rsisslocal-purge" type="checkbox" name="rsisslocal_confirm_purge" value="1" required> <?php esc_html_e( 'I confirm permanent analytics deletion.', 'rsi-smart-search-local' ); ?></label>
<p><button form="rsisslocal-purge" type="submit" class="button"><?php esc_html_e( 'Erase analytics', 'rsi-smart-search-local' ); ?></button></p>
<?php endif; ?>
</section>
<div id="rsiss-save"><?php submit_button(); ?></div></form>
<form id="rsisslocal-purge" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" hidden>
<input type="hidden" name="action" value="rsisslocal_purge_analytics">
<?php wp_nonce_field( 'rsisslocal_purge_analytics' ); ?>
</form>
<section data-panel="catalog" class="rsiss-panel" hidden><h2><?php esc_html_e( 'Search index', 'rsi-smart-search-local' ); ?></h2><p><?php esc_html_e( 'Build the search index after activation or after changing search sources.', 'rsi-smart-search-local' ); ?></p><?php RSISSLOCAL_Catalog::controls( 'index' ); ?></section>
<?php
RSISSLOCAL_Catalog::panel( 'visual' );
RSISSLOCAL_Catalog::panel( 'synonyms' );
RSISSLOCAL_Analytics::panel();
RSISSLOCAL_Analytics::insights();
?>
<section data-panel="help" class="rsiss-panel" hidden>
	<h2><?php esc_html_e( 'Integration', 'rsi-smart-search-local' ); ?></h2>
	<p><code>[rsi_smart_search]</code> — <?php esc_html_e( 'Search widget, in a Shortcode block or template.', 'rsi-smart-search-local' ); ?></p>
	<p><code>[rsi_smart_search_results]</code> — <?php esc_html_e( 'Dedicated results page.', 'rsi-smart-search-local' ); ?></p>
	<p><code>[rsi_smart_search_engine id="finder"]</code> / <code>[rsi_smart_search_quiz id="finder"]</code></p>
	<p><code>[rsi_smart_search_landing id="example"]</code> / <code>[rsi_smart_search_recommendations id="best"]</code> / <code>[rsi_smart_search_category]</code></p>
	<h3><?php esc_html_e( 'Documentation', 'rsi-smart-search-local' ); ?></h3>
	<p><?php esc_html_e( 'The PDF also describes features of the commercial edition, including external AI providers and voice search, which are not included in this plugin.', 'rsi-smart-search-local' ); ?></p>
	<p><a class="button" href="<?php echo esc_url( plugins_url( 'readme.pdf', RSISSLOCAL_FILE ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation (PDF)', 'rsi-smart-search-local' ); ?></a></p>
	<p><a href="<?php echo esc_url( plugins_url( 'readme.txt', RSISSLOCAL_FILE ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the installation and usage notes for this edition', 'rsi-smart-search-local' ); ?></a></p>
	<h3><?php esc_html_e( 'Commercial edition', 'rsi-smart-search-local' ); ?></h3>
	<p><?php esc_html_e( 'Optional commercial plugins are available separately from RSI Sistemas. This plugin does not require a purchase or subscription.', 'rsi-smart-search-local' ); ?></p>
	<p><a href="<?php echo esc_url( 'https://catalogo-onlinersi.net/en/111119-woocommerce-plugins' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore commercial plugins', 'rsi-smart-search-local' ); ?></a></p>
</section>
</div>
