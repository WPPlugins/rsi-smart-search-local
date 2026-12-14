=== RSI Smart Search for WooCommerce ===
Contributors: shacker222
Tags: search, woocommerce, ajax, product search, image search
Requires at least: 6.0
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.2.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local AJAX search for WooCommerce and WordPress, with image matching, synonyms, filters, catalog tools and analytics.

== Description ==
RSI Smart Search indexes public products, posts, pages, public custom post types and taxonomies. The local engine supports title, SKU, product codes, descriptions, attributes, terms, synonyms and visual tags. No AI provider, API key, subscription, external search service or trial period is required. The plugin runs on your WordPress installation.

* Live AJAX search, pagination, ranking weights, bounded typo correction, stock, price and category filters.
* Local image matching by perceptual fingerprint (requires PHP GD and readable local attachments). This matches visually similar images and is not object recognition.
* Local visual tagging (colors, brightness, orientation and contrast) and dictionary-based synonym suggestions with manual review.
* Similar products, guided search, search campaigns, recommendations, quizzes and SEO landing configurations.
* Optional local analytics, history, order attribution and CSV exports. Analytics and browser history require separate visitor permission. Order attribution also requires a merchant consent integration.
* Shortcodes, floating search and classic search form replacement. Test theme compatibility.


== Installation ==
1. Back up your site. Upload the ZIP via Plugins > Add New > Upload Plugin and activate it.
2. Open WooCommerce > RSI Smart Search (or Settings > RSI Smart Search without WooCommerce). Choose search sources and options.
3. Open Catalog jobs and build the index. WP-Cron also updates the index in bounded batches.
4. Insert [rsi_smart_search] using a Shortcode block or enable the floating/native search integration.
5. Optionally add [rsi_smart_search_results] to a results page and set the widget results_url attribute to its same-origin URL.
6. Test the storefront, visibility, stock, currencies, and theme integration before production deployment.

== Frequently Asked Questions ==
= Is an API key required? =
No. The plugin uses local search and local image processing only.
= Does the plugin have search or product limits? =
There is no commercial usage cap. Technical bounds and request throttling remain for performance and security.
= Can I use it without WooCommerce? =
Yes, public WordPress content and taxonomies are supported. Product-specific features require WooCommerce.
= What data is stored? =
A site-scoped local search index, settings, optional analytics and catalog metadata. Search terms may contain personal data. Browser history and analytics are off by default. Raw uploaded search images are not stored by the plugin. Optional order attribution requires consent integration. See the settings for retention.
= Can I switch editions? =
Back up and deactivate any previous edition before activating this plugin. If migrating from version 1.2.0, disable its data-deletion option before removing it. Local settings are copied once; API credentials are not copied. The search index, catalog metadata and statistics remain shared. Existing shortcodes still work. Do not run both editions at once. Visitors must confirm privacy choices again after migration.

== Privacy ==
Analytics and browser history are disabled by default. If enabled by the store administrator, visitors can separately allow or decline these features using Search privacy. Search does not require consent. The optional WP Consent API can veto statistics and preference storage. A first-party consent cookie (two yes/no choices, no visitor ID) lasts up to 180 days; history stores up to eight terms in browser storage. Visitors can clear history or change permissions at any time. Search requests use a hashed IP-derived security rate limit, retained for approximately one to two days. Optional analytics record search terms, clicks, results, date, locale, device and country if available locally. Search terms may contain personal data. Default retention is 90 days. Order attribution additionally needs the rsiss_attribution_consent filter and marketing consent when WP Consent API is available. It uses WooCommerce session data and records attributed order identifiers, totals and currency. No AI provider is contacted. Uploaded search images are processed locally and not retained by the plugin. Suggested privacy text is available in WordPress privacy settings.

== Uninstall ==
Privacy & data > Delete plugin data when uninstalling is off by default. Deactivation only stops this plugin’s cron jobs. Deleting the plugin through WordPress with the option enabled removes this plugin’s settings and attribution metadata. If another known edition is installed, shared tables, catalog metadata and legacy settings are protected, even if that edition is inactive. Otherwise the uninstall also removes the six shared search tables, shared settings, index cursor, synonyms and plugin metadata. This does not delete products, orders, pages or posts. The option is site-specific in multisite. Browser storage, consent cookies, and existing WooCommerce session data cannot be removed on visitors' devices by uninstall; clear browser history using Search privacy before removal. WooCommerce sessions expire under WooCommerce's own retention. Existing shortcodes in content are not removed. Always back up first.

== Changelog ==
= 1.2.2 =
* Help opens the bundled PDF and links to the installation notes for this edition.
* Added a single optional commercial link in the plugin Help tab.

= 1.2.1 =
* Updated the directory name, plugin identifier and translation domain.
* Uses WordPress.org language packs and retains the local search features.
* Removed promotional links and limited edition conflict notices to the Plugins screen.
* Preserves local settings migration and shared-data safeguards.

= 1.2.0 =
* Separate visitor permissions for analytics and browser history, WP Consent API checks, revocation and browser history deletion.
* Privacy policy text, authenticated analytics erasure, and opt-in uninstall with shared-data safeguards.
* Local search, image matching, catalog tools and header dropdown improvements.

== Ayuda (ES) ==
Instala el ZIP, abre RSI Smart Search, selecciona las fuentes y crea el índice en Catalog jobs. Inserta [rsi_smart_search]. La comparación local de imágenes requiere GD; no reconoce objetos. Las estadísticas e historial son opcionales. Haz copia de seguridad antes de sustituir otra edición.

== Aide (FR) ==
Installez le ZIP, ouvrez RSI Smart Search, sélectionnez les sources et créez l’index dans Catalog jobs. Insérez [rsi_smart_search]. La comparaison locale des images exige GD et ne reconnaît pas les objets. Les statistiques et l’historique sont facultatifs. Sauvegardez votre site avant de remplacer une autre édition.
