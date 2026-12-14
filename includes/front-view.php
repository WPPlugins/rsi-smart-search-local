<?php
/**
 * Public search view.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
?>
<section class="rsiss-widget rsiss-size-<?php echo esc_attr( $size ); ?>" id="<?php echo esc_attr( $uid ); ?>" style="--rsiss-accent:<?php echo esc_attr( $s['color'] ); ?>" data-initial-filters="<?php echo esc_attr( $atts['filters'] ); ?>" data-results-url="<?php echo esc_url( $results_url ); ?>">
<form class="rsiss-form" role="search"><div class="rsiss-input-row"><input class="rsiss-query" type="search" value="<?php echo esc_attr( $atts['query'] ); ?>" placeholder="<?php esc_attr_e( 'Search products, posts, pages…', 'rsi-smart-search-local' ); ?>" aria-label="<?php esc_attr_e( 'Search', 'rsi-smart-search-local' ); ?>" autocomplete="off"><button type="submit" class="rsiss-primary" aria-label="<?php esc_attr_e( 'Search', 'rsi-smart-search-local' ); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg><span class="rsiss-search-label"><?php esc_html_e( 'Search', 'rsi-smart-search-local' ); ?></span></button>
<?php
if ( $s['image'] ) {
	?>
	<button type="button" class="rsiss-image" aria-label="<?php esc_attr_e( 'Search by image', 'rsi-smart-search-local' ); ?>" title="<?php esc_attr_e( 'Search by image', 'rsi-smart-search-local' ); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 15l5-5 5 5 3-3 5 5"/><circle cx="16" cy="9" r="1"/></svg></button><input class="rsiss-file" type="file" accept="image/jpeg,image/png,image/webp" hidden><?php } ?>
</div></form>
<button type="button" class="rsiss-privacy-toggle" aria-expanded="false"><?php esc_html_e( 'Search privacy', 'rsi-smart-search-local' ); ?></button>
<div class="rsiss-privacy-panel" hidden>
<p><?php esc_html_e( 'Optional. Search works without these permissions. You can change your choices at any time.', 'rsi-smart-search-local' ); ?></p>
<label><input type="checkbox" data-consent="analytics" <?php disabled( empty( $s['analytics'] ) ); ?>> <?php esc_html_e( 'Allow search analytics', 'rsi-smart-search-local' ); ?></label>
<label><input type="checkbox" data-consent="history" <?php disabled( empty( $s['history'] ) ); ?>> <?php esc_html_e( 'Remember searches on this browser', 'rsi-smart-search-local' ); ?></label>
<button type="button" data-privacy-save><?php esc_html_e( 'Save privacy choices', 'rsi-smart-search-local' ); ?></button>
<button type="button" data-privacy-clear><?php esc_html_e( 'Clear history', 'rsi-smart-search-local' ); ?></button>
</div>
<div class="rsiss-history" hidden></div><div class="rsiss-output" hidden><div class="rsiss-banner" hidden></div><details class="rsiss-filters"><summary><?php esc_html_e( 'Filter and sort', 'rsi-smart-search-local' ); ?></summary><div class="rsiss-filter-grid"><label><?php esc_html_e( 'Content type', 'rsi-smart-search-local' ); ?><select data-filter="kind"><option value=""><?php esc_html_e( 'All content', 'rsi-smart-search-local' ); ?></option>
<?php
foreach ( $s['types'] as $rsiss_type ) {
	$rsiss_obj = get_post_type_object( $rsiss_type );
	if ( ! $rsiss_obj ) {
		continue;}
	?>
	<option value="<?php echo esc_attr( $rsiss_type ); ?>"><?php echo esc_html( $rsiss_obj->labels->name ); ?></option><?php } ?></select></label>
	<?php
	if ( taxonomy_exists( 'product_cat' ) ) {
		?>
	<label><?php esc_html_e( 'Product category', 'rsi-smart-search-local' ); ?><select data-filter="category"><option value="0"><?php esc_html_e( 'All categories', 'rsi-smart-search-local' ); ?></option>
		<?php
		$rsiss_terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => 100,
			)
		);if ( ! is_wp_error( $rsiss_terms ) ) {
			foreach ( $rsiss_terms as $rsiss_term ) {
				?>
	<option value="<?php echo esc_attr( $rsiss_term->term_id ); ?>"><?php echo esc_html( $rsiss_term->name ); ?></option>
				<?php
			}
		}
		?>
	</select></label><?php } ?><label><?php esc_html_e( 'Min price', 'rsi-smart-search-local' ); ?><input type="number" min="0" step="0.01" data-filter="min"></label><label><?php esc_html_e( 'Max price', 'rsi-smart-search-local' ); ?><input type="number" min="0" step="0.01" data-filter="max"></label><label><?php esc_html_e( 'Sort by', 'rsi-smart-search-local' ); ?><select data-filter="sort"><option value="relevance"><?php esc_html_e( 'Relevance', 'rsi-smart-search-local' ); ?></option><option value="price_asc"><?php esc_html_e( 'Price: low to high', 'rsi-smart-search-local' ); ?></option><option value="price_desc"><?php esc_html_e( 'Price: high to low', 'rsi-smart-search-local' ); ?></option><option value="new"><?php esc_html_e( 'Newest', 'rsi-smart-search-local' ); ?></option><option value="sales"><?php esc_html_e( 'Best sellers', 'rsi-smart-search-local' ); ?></option><option value="name"><?php esc_html_e( 'Name', 'rsi-smart-search-local' ); ?></option></select></label><label><input type="checkbox" data-filter="stock"> <?php esc_html_e( 'In stock only', 'rsi-smart-search-local' ); ?></label></div></details><p class="rsiss-status" role="status" aria-live="polite"></p><div class="rsiss-cards"></div><div class="rsiss-pagination"></div>
	<?php
	if ( $results_url ) {
		?>
	<a class="rsiss-all" hidden href="<?php echo esc_url( $results_url ); ?>"><?php esc_html_e( 'View all results', 'rsi-smart-search-local' ); ?></a><?php } ?></div></section>
