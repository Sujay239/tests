<?php
/**
 * Auto Computation - Airlift Single Product Fix v5
 * WPCode PHP snippet / Auto Insert / Run Everywhere.
 * Standalone snippet for WooCommerce single product pages (does not modify any existing snippet).
 *
 * Fixes:
 * 1. Prevents unstyled-content-then-snap flash (FOUC) with zero MutationObserver overhead:
 *    #ac-single-product-guard activates head delayed <style> tags synchronously before <body>
 *    begins painting, and a lightweight wp_footer sweep activates body delayed styles cleanly.
 * 2. Matches Elementor Global Fonts immediately without loading 561KB raw TTF fallbacks:
 *    - Headings (h1.product_title, related h2): EBGaramond-Regular / EB Garamond, weight 300,
 *      uppercase, line-height 1.3em (via 57KB WOFF2).
 *    - Body, product card & descriptions: Figtree-Light / Figtree, weight 300, 18px,
 *      line-height 1.6em (via 10KB WOFF2).
 * 3. Non-blocking Booqable catalog SSR cache: serves stale option backup in 0ms and refreshes
 *    asynchronously via WP-Cron so front-end TTFB never stalls waiting on external API calls.
 * 4. Safe Booqable hydration handoff: executes delayed booqableOptions config BEFORE fast-tracking
 *    booqable_v2-js on real interaction (prevents /undefined/api/3/ 404 failures & hung buttons).
 */
if (!defined('ABSPATH')) {
    return;
}

if (!function_exists('ac_sp_is_single_product_context')) {
    /**
     * Return true only on front-end WooCommerce single product pages.
     */
    function ac_sp_is_single_product_context()
    {
        return !is_admin() && function_exists('is_product') && is_product();
    }
}

if (!function_exists('ac_sp_get_font_faces_css')) {
    /**
     * Return local Airlift-cached WOFF2 @font-face CSS (only falling back to TTF when WOFF2
     * is missing on disk so heavy 560KB+ TTF files never download when WOFF2 is present).
     */
    function ac_sp_get_font_faces_css()
    {
        $uploads = wp_get_upload_dir();
        $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
        $basedir = trailingslashit($uploads['basedir']);
        $baseurl = trailingslashit($baseurl);

        $defs = array(
            array(
                'families' => array('EBGaramond-Regular', 'EB Garamond', 'eb garamond'),
                'weight'   => '300 500',
                'woff2'    => 'al_opt_content/FONT/83933db9a210aa4bd14e069669dc53a2.woff2',
                'ttf'      => 'al_opt_content/FONT/cfef53f8ebec7d1dd0ecf4b4caf6384b.ttf',
            ),
            array(
                'families' => array('Figtree-Light', 'Figtree'),
                'weight'   => '300 600',
                'woff2'    => 'al_opt_content/FONT/cf501be6239db71fe3ca52cca2873237.woff2',
                'ttf'      => 'al_opt_content/FONT/4d0b973d5fe9d48fafbc101aeb6addcc.ttf',
            ),
        );

        $rules = array();

        foreach ($defs as $def) {
            $woff2_url = is_file($basedir . $def['woff2']) ? ($baseurl . $def['woff2']) : '';
            $ttf_url = ($woff2_url === '' && is_file($basedir . $def['ttf'])) ? ($baseurl . $def['ttf']) : '';
            if ($woff2_url === '' && $ttf_url === '') {
                continue;
            }

            $src_css = ($woff2_url !== '')
                ? sprintf('url("%s") format("woff2")', esc_url_raw($woff2_url))
                : sprintf('url("%s") format("truetype")', esc_url_raw($ttf_url));

            foreach ($def['families'] as $family) {
                $rules[] = sprintf(
                    "@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:%s;unicode-range:U+0000-00FF,U+2000-206F,U+2190-21FF,U+25A0-25FF,U+E000-F8FF,U+1F780-1F7FF;}",
                    $family,
                    $def['weight'],
                    $src_css
                );
            }
        }

        return implode("\n", $rules);
    }
}

if (!function_exists('ac_sp_fetch_booqable_catalog_remote')) {
    /**
     * Fetch Booqable product_groups pages and store in both transient and option backup.
     */
    function ac_sp_fetch_booqable_catalog_remote($max_pages = 3, $timeout = 2.0)
    {
        $catalog = array();
        $page = 1;

        while ($page <= $max_pages) {
            $endpoint = sprintf(
                'https://captivate-event-rentals.booqableshop.com/api/3/product_groups?page[size]=500&page[number]=%d&include=photo',
                $page
            );
            $response = wp_remote_get(
                $endpoint,
                array(
                    'timeout'     => $timeout,
                    'redirection' => 2,
                    'user-agent'  => 'Mozilla/5.0 (compatible; CaptivateCatalogSync/1.0)',
                    'headers'     => array('Accept' => 'application/json'),
                )
            );

            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                break;
            }

            $body = json_decode((string) wp_remote_retrieve_body($response), true);
            $items = isset($body['data']) && is_array($body['data']) ? $body['data'] : array();
            if (empty($items)) {
                break;
            }

            $photos_by_id = array();
            if (!empty($body['included']) && is_array($body['included'])) {
                foreach ($body['included'] as $inc) {
                    if (
                        isset($inc['type'], $inc['id']) &&
                        $inc['type'] === 'photo' &&
                        !empty($inc['attributes']) &&
                        is_array($inc['attributes'])
                    ) {
                        $pa = $inc['attributes'];
                        $photo_url = !empty($pa['large_url'])
                            ? (string) $pa['large_url']
                            : (!empty($pa['original_url']) ? (string) $pa['original_url'] : '');
                        if ($photo_url !== '') {
                            $photos_by_id[(string) $inc['id']] = $photo_url;
                        }
                    }
                }
            }

            foreach ($items as $item) {
                $attrs = isset($item['attributes']) && is_array($item['attributes']) ? $item['attributes'] : array();
                $slug = isset($attrs['slug']) ? sanitize_title((string) $attrs['slug']) : '';
                if ($slug === '') {
                    continue;
                }
                $photo_id = isset($attrs['photo_id']) ? (string) $attrs['photo_id'] : '';
                $catalog[$slug] = array(
                    'name'         => isset($attrs['name']) ? (string) $attrs['name'] : '',
                    'charge_label' => isset($attrs['charge_label']) ? (string) $attrs['charge_label'] : '',
                    'description'  => isset($attrs['description']) ? (string) $attrs['description'] : '',
                    'photo_url'    => ($photo_id !== '' && isset($photos_by_id[$photo_id])) ? $photos_by_id[$photo_id] : '',
                );
            }

            if (empty($body['links']['next'])) {
                break;
            }
            $page++;
        }

        if (!empty($catalog)) {
            set_transient('ac_sp_bq_catalog_v3', $catalog, 12 * HOUR_IN_SECONDS);
            update_option('ac_sp_bq_catalog_backup', $catalog, false);
        }

        return $catalog;
    }
}

add_action('ac_sp_bq_refresh_event', static function () {
    ac_sp_fetch_booqable_catalog_remote(3, 4.0);
});

if (!function_exists('ac_sp_get_booqable_catalog')) {
    /**
     * Return cached Booqable catalog in 0ms; refresh stale data asynchronously in background
     * so front-end product pages never stall on external API calls.
     */
    function ac_sp_get_booqable_catalog()
    {
        $cached = get_transient('ac_sp_bq_catalog_v3');
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $backup = get_option('ac_sp_bq_catalog_backup', null);
        if (!is_array($backup) || empty($backup)) {
            $legacy = get_transient('ac_sp_bq_catalog_v2');
            if (is_array($legacy) && !empty($legacy)) {
                $backup = $legacy;
                update_option('ac_sp_bq_catalog_backup', $backup, false);
            }
        }

        if (!get_transient('ac_sp_bq_refresh_lock')) {
            set_transient('ac_sp_bq_refresh_lock', 1, 10 * MINUTE_IN_SECONDS);
            if (is_array($backup) && !empty($backup)) {
                if (!wp_next_scheduled('ac_sp_bq_refresh_event')) {
                    wp_schedule_single_event(time(), 'ac_sp_bq_refresh_event');
                }
                return $backup;
            }
            // Cold boot only: single fast 1.2s lookup for page 1, schedule full sync in cron.
            $cold = ac_sp_fetch_booqable_catalog_remote(1, 1.2);
            if (!empty($cold)) {
                if (!wp_next_scheduled('ac_sp_bq_refresh_event')) {
                    wp_schedule_single_event(time() + 5, 'ac_sp_bq_refresh_event');
                }
                return $cold;
            }
            return array();
        }

        return (is_array($backup)) ? $backup : array();
    }
}

if (!function_exists('ac_sp_extract_booqable_slug')) {
    /**
     * Extract data-id slug from the Booqable product detail container markup.
     */
    function ac_sp_extract_booqable_slug($html)
    {
        if (preg_match('/class=["\'][^"\']*\bbooqable-product-detail\b[^"\']*["\'][^>]*\bdata-id=["\']([^"\']+)["\']/i', $html, $m)) {
            return sanitize_title($m[1]);
        }
        if (preg_match('/\bdata-id=["\']([^"\']+)["\'][^>]*class=["\'][^"\']*\bbooqable-product-detail\b/i', $html, $m)) {
            return sanitize_title($m[1]);
        }
        return '';
    }
}

if (!function_exists('ac_sp_render_ssr_preview')) {
    /**
     * Build a zero-JS server-side product preview matching the Booqable detail card layout.
     */
    function ac_sp_render_ssr_preview($product, $booq_slug = '')
    {
        if (!$product || !is_object($product)) {
            return '';
        }

        $title = $product->get_name();
        $price_html = $product->get_price_html();
        $plain_price = trim(html_entity_decode(wp_strip_all_tags((string) $price_html), ENT_QUOTES, 'UTF-8'));
        $image_id = (int) $product->get_image_id();
        $gallery_ids = method_exists($product, 'get_gallery_image_ids') ? (array) $product->get_gallery_image_ids() : array();

        $bq_meta = array();
        if ($booq_slug !== '') {
            $catalog = ac_sp_get_booqable_catalog();
            if (isset($catalog[$booq_slug])) {
                $bq_meta = $catalog[$booq_slug];
            }
        }

        $bq_photo_url = !empty($bq_meta['photo_url']) ? (string) $bq_meta['photo_url'] : '';
        $wp_main_url = $image_id > 0 ? (string) wp_get_attachment_image_url($image_id, 'medium_large') : '';

        if ($bq_photo_url !== '') {
            $img_html = sprintf(
                '<img class="ac-sp-img wp-post-image" src="%s" alt="%s" decoding="sync" fetchpriority="high" loading="eager" width="500" height="500">',
                esc_url($bq_photo_url),
                esc_attr($title)
            );
        } elseif ($image_id > 0) {
            $img_html = wp_get_attachment_image(
                $image_id,
                'medium_large',
                false,
                array(
                    'class'         => 'ac-sp-img wp-post-image',
                    'alt'           => $title,
                    'decoding'      => 'sync',
                    'fetchpriority' => 'high',
                    'loading'       => 'eager',
                )
            );
        } elseif (function_exists('wc_placeholder_img_src')) {
            $img_html = sprintf(
                '<img class="ac-sp-img wp-post-image" src="%s" alt="%s" decoding="sync" fetchpriority="high" loading="eager" width="500" height="500">',
                esc_url(wc_placeholder_img_src('medium_large')),
                esc_attr($title)
            );
        } else {
            $img_html = '';
        }

        // Combine Booqable primary photo + WordPress featured/gallery photos into interactive thumbnails.
        $thumb_sources = array();
        $seen_urls = array();
        if ($bq_photo_url !== '') {
            $seen_urls[$bq_photo_url] = true;
            $thumb_sources[] = array('full' => $bq_photo_url, 'thumb' => $bq_photo_url);
        }
        $wp_ids = array_values(array_unique(array_filter(array_merge(array($image_id), array_map('intval', $gallery_ids)))));
        foreach ($wp_ids as $tid) {
            $full = (string) wp_get_attachment_image_url($tid, 'medium_large');
            $thumb = (string) wp_get_attachment_image_url($tid, 'thumbnail');
            if ($full !== '' && !isset($seen_urls[$full])) {
                // Skip exact duplicate filename when both Booqable and WP host the same image.
                if ($bq_photo_url !== '' && wp_basename(parse_url($bq_photo_url, PHP_URL_PATH)) === wp_basename(parse_url($full, PHP_URL_PATH))) {
                    continue;
                }
                $seen_urls[$full] = true;
                $thumb_sources[] = array('full' => $full, 'thumb' => $thumb !== '' ? $thumb : $full);
            }
        }

        $thumbs_html = '';
        if (count($thumb_sources) > 1) {
            $thumb_items = array();
            foreach (array_slice($thumb_sources, 0, 6) as $idx => $ts) {
                $active_cls = ($idx === 0) ? ' is-active' : '';
                $thumb_items[] = sprintf(
                    '<button type="button" class="ac-sp-thumb%s" data-full-src="%s" aria-label="View product image"><img src="%s" alt="%s" loading="lazy"></button>',
                    $active_cls,
                    esc_url($ts['full']),
                    esc_url($ts['thumb']),
                    esc_attr($title)
                );
            }
            $thumbs_html = '<div class="ac-sp-thumbs">' . implode('', $thumb_items) . '</div>';
        }

        $duration_label = !empty($bq_meta['charge_label']) ? $bq_meta['charge_label'] : '1 day';
        $duration_block = '<span class="ac-sp-duration">' . esc_html($duration_label) . '</span>';

        $desc_raw = $product->get_description();
        if ((!is_string($desc_raw) || trim(wp_strip_all_tags($desc_raw)) === '') && !empty($bq_meta['description'])) {
            $desc_raw = $bq_meta['description'];
        }

        $desc_html = '';
        if (is_string($desc_raw) && trim(wp_strip_all_tags($desc_raw)) !== '') {
            $desc_html = '<div class="ac-sp-desc">' . wp_kses_post(wpautop($desc_raw)) . '</div>';
        }

        // Use a dedicated .ac-sp-price-val span instead of .woocommerce-Price-amount.amount so the
        // theme's global ".woocommerce-Price-amount.amount { display: none; }" rule never hides it.
        $price_block = $plain_price !== ''
            ? '<div class="ac-sp-price-row">' . $duration_block . '<span class="ac-sp-price-val">' . esc_html($plain_price) . '</span></div>'
            : '<div class="ac-sp-price-row">' . $duration_block . '</div>';

        return sprintf(
            '<div class="ac-booqable-ssr" data-ac-sp-ssr="1">'
            . '<div class="ac-sp-media">%s%s</div>'
            . '<div class="ac-sp-content">'
            . '<h3 class="ac-sp-name">%s</h3>'
            . '%s'
            . '<button type="button" class="ac-sp-avail-link">Check availability</button>'
            . '<div class="ac-sp-controls">'
            . '<input class="ac-sp-qty" type="number" min="1" step="1" value="1" aria-label="Quantity">'
            . '<button type="button" class="ac-sp-add-btn">Add to cart</button>'
            . '</div>'
            . '%s'
            . '</div>'
            . '</div>',
            $img_html,
            $thumbs_html,
            esc_html($title),
            $price_block,
            $desc_html
        );
    }
}

add_filter('woocommerce_short_description', static function ($short_description) {
    if (!ac_sp_is_single_product_context() || !is_string($short_description) || $short_description === '') {
        return $short_description;
    }

    if (
        strpos($short_description, 'booqable-product-detail') === false ||
        strpos($short_description, 'ac-sp-booqable-wrap') !== false
    ) {
        return $short_description;
    }

    global $product;
    $target_product = ($product instanceof WC_Product) ? $product : wc_get_product(get_the_ID());
    $booq_slug = ac_sp_extract_booqable_slug($short_description);
    if ($booq_slug === '' && $target_product && method_exists($target_product, 'get_slug')) {
        $booq_slug = sanitize_title($target_product->get_slug());
    }

    $ssr_html = ac_sp_render_ssr_preview($target_product, $booq_slug);
    if ($ssr_html === '') {
        return $short_description;
    }

    return '<div class="ac-sp-booqable-wrap">' . $ssr_html . $short_description . '</div>';
}, 25);

// Priority 9999 places our critical CSS & guard script AFTER wp-custom-css (priority 101)
// so all head styles activate synchronously BEFORE <body> starts painting (eliminates FOUC).
add_action('wp_head', static function () {
    if (!ac_sp_is_single_product_context()) {
        return;
    }
    $font_css = ac_sp_get_font_faces_css();
    ?>
    <link rel="dns-prefetch" href="//2b5c3331-3009-401d-b737-c0594d56f731.assets.booqable.com">
    <link rel="dns-prefetch" href="//captivate-event-rentals.booqableshop.com">
    <link rel="dns-prefetch" href="//cdn2.booqable.com">
    <style id="ac-single-product-critical" data-ac-critical="single-product" type="text/css" bv-exclude="true" data-no-optimize="1">
        /* Match Elementor Global Fonts & single-product shell styling immediately before body paint. */
        body.single-product {
            --e-global-typography-primary-font-family: "EBGaramond-Regular";
            --e-global-typography-secondary-font-family: "EBGaramond-Regular";
            --e-global-typography-text-font-family: "Figtree-Light";
            --e-global-typography-accent-font-family: "Figtree-Light";
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-weight: 300;
        }

        body.single-product .no-banner,
        body.single-product footer {
            background: #899481 !important;
        }

        body.single-product .summary {
            float: unset !important;
            width: 70% !important;
            max-width: 858px;
            margin: 40px auto !important;
        }

        body.single-product .summary.entry-summary h1.product_title {
            font-family: "EBGaramond-Regular", "EB Garamond", Georgia, serif !important;
            font-size: 32px;
            font-weight: 300 !important;
            line-height: 1.3em !important;
            text-transform: uppercase;
            color: #899481;
        }

        body.single-product section.related.products > h2 {
            font-family: "EBGaramond-Regular", "EB Garamond", Georgia, serif;
            font-weight: 300;
            line-height: 1.3em;
            text-transform: uppercase;
        }

        body.single-product .related ul li a h2 {
            font-family: "EBGaramond-Regular", "EB Garamond", Georgia, serif !important;
            font-weight: 300;
            text-transform: uppercase !important;
        }

        body.single-product .product_meta {
            font-family: "Figtree-Light", "Figtree", sans-serif !important;
            font-size: 18px;
            font-weight: 300;
            line-height: 1.6em;
        }

        @media (max-width: 991px) {
            body.single-product .summary {
                width: 92% !important;
                margin: 24px auto !important;
            }
        }

        /* Avoid duplicate price flash above the Booqable card before interaction. */
        body.single-product .summary.entry-summary:has(.ac-sp-booqable-wrap) > p.price {
            display: none !important;
        }

        /* Ensure any fallback WooCommerce price inside our SSR card is always visible. */
        .ac-booqable-ssr .ac-sp-price-row .ac-sp-price-val,
        .ac-booqable-ssr .ac-sp-price-row .woocommerce-Price-amount.amount {
            display: inline !important;
            visibility: visible !important;
            opacity: 1 !important;
            color: #899481 !important;
            font-size: 22px !important;
            font-weight: 600 !important;
        }

        /* If a product uses standard WooCommerce gallery without Booqable, never trap it at opacity: 0. */
        body.single-product .product:not(:has(.booqable-product-detail)) .woocommerce-product-gallery {
            display: block !important;
            opacity: 1 !important;
        }

        body.single-product section.related.products {
            opacity: 1 !important;
        }

        /* Seamless handoff: hide SSR preview as soon as live Booqable mounts. */
        .ac-sp-booqable-wrap:has(.booqable-product-detail .booqable-product-detail-wrapper) > .ac-booqable-ssr,
        .ac-sp-booqable-wrap.ac-sp-hydrated > .ac-booqable-ssr {
            display: none !important;
        }

        /* SSR preview layout mirroring Booqable's 2-column detail card in Figtree-Light. */
        .ac-booqable-ssr {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            padding: 30px;
            margin: 0;
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-size: 18px;
            font-weight: 300;
            line-height: 1.6em;
            color: #586c76;
            min-height: 363px;
        }

        .ac-booqable-ssr .ac-sp-media {
            flex: 0 0 250px;
            width: 250px;
            max-width: 100%;
        }

        .ac-booqable-ssr .ac-sp-img {
            display: block;
            width: 100%;
            height: 250px;
            object-fit: contain;
            object-position: center center;
            border-radius: 6px;
        }

        .ac-booqable-ssr .ac-sp-thumbs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 12px;
        }

        .ac-booqable-ssr .ac-sp-thumb {
            width: 52px;
            height: 52px;
            padding: 2px;
            border: 1px solid #d5dcd0;
            border-radius: 4px;
            overflow: hidden;
            background: #fff;
            cursor: pointer;
        }

        .ac-booqable-ssr .ac-sp-thumb.is-active {
            border: 2px solid #899481;
        }

        .ac-booqable-ssr .ac-sp-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .ac-booqable-ssr .ac-sp-content {
            flex: 1 1 auto;
            min-width: 0;
            padding: 0 0 0 50px;
        }

        .ac-booqable-ssr .ac-sp-name {
            margin: 0 0 10px 0;
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-size: 22px;
            font-weight: 400;
            line-height: 33px;
            color: #586c76;
        }

        .ac-booqable-ssr .ac-sp-price-row {
            margin: 0 5px 14px 0;
            font-size: 22px;
            font-weight: 500;
            line-height: 25.3px;
            color: #899481;
        }

        .ac-booqable-ssr .ac-sp-price-row .ac-sp-price-val,
        .ac-booqable-ssr .ac-sp-price-row .woocommerce-Price-amount.amount {
            font-weight: 500 !important;
        }

        .ac-booqable-ssr .ac-sp-duration {
            display: block;
            margin: 0 0 8px 0;
            font-size: 12px;
            font-weight: 400;
            line-height: 13.8px;
            color: #546972;
        }

        .ac-booqable-ssr .ac-sp-avail-link {
            display: inline-block;
            margin: 0 0 16px 0;
            padding: 0;
            border: 0;
            background: transparent;
            font-family: inherit;
            font-size: 13px;
            font-weight: 400;
            color: #546972;
            text-decoration: underline;
            cursor: pointer;
        }

        .ac-booqable-ssr .ac-sp-avail-link:hover {
            color: #899481;
        }

        .ac-booqable-ssr .ac-sp-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .ac-booqable-ssr .ac-sp-qty {
            width: 70px;
            height: 36px;
            padding: 11px 5px 9px 10px;
            font-size: 14px;
            font-weight: 400;
            color: #213b47;
            background: #ffffff;
            border: 1px solid #899481;
            border-radius: 6px;
            text-align: center;
            box-sizing: border-box;
        }

        .ac-booqable-ssr .ac-sp-add-btn {
            width: 175px;
            height: 43px;
            padding: 2px 12px 0;
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-size: 14px;
            font-weight: 400;
            line-height: 36px;
            color: #1a1919;
            background: #efe9e1;
            border: 1px solid #899481;
            border-radius: 30px;
            cursor: pointer;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .ac-booqable-ssr .ac-sp-add-btn:hover {
            background: #899481;
            color: #ffffff;
        }

        .ac-booqable-ssr .ac-sp-add-btn:disabled {
            opacity: 0.7;
            cursor: wait;
        }

        .ac-booqable-ssr .ac-sp-desc {
            margin-top: 30px;
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-size: 18px;
            font-weight: 300;
            line-height: 1.6em;
            color: #586c76;
        }

        .ac-booqable-ssr .ac-sp-desc p,
        .ac-sp-booqable-wrap .booqable-product-detail-wrapper p {
            margin: 0 0 12px;
            font-family: "Figtree-Light", "Figtree", sans-serif;
            font-size: 18px;
            font-weight: 300;
            line-height: 1.6em;
        }

        @media (max-width: 767px) {
            .ac-booqable-ssr {
                flex-direction: column;
                padding: 16px 0;
                min-height: 0;
            }

            .ac-booqable-ssr .ac-sp-media {
                flex: 0 0 auto;
                width: 100%;
                max-width: 320px;
                margin: 0 auto 20px;
            }

            .ac-booqable-ssr .ac-sp-img {
                height: auto;
                max-height: 280px;
            }

            .ac-booqable-ssr .ac-sp-content {
                width: 100%;
                padding: 0;
            }
        }
    </style>
    <script id="ac-single-product-guard" data-cfasync="false" bv-exclude="true">
        (function () {
            // Inject local WOFF2 @font-face rules from inside bv-exclude="true" so Airlift
            // cannot strip them out of <style> tags or delay webfont rendering until window.load.
            var fontCss = <?php echo wp_json_encode($font_css); ?>;
            if (fontCss && !document.getElementById('ac-sp-fontfaces')) {
                var fStyle = document.createElement('style');
                fStyle.id = 'ac-sp-fontfaces';
                fStyle.type = 'text/css';
                fStyle.textContent = fontCss;
                document.head.appendChild(fStyle);
            }

            function activateAllDelayedStyles() {
                var list = document.querySelectorAll('style[type="bv_inline_delayed_css"]');
                for (var i = 0; i < list.length; i++) {
                    var el = list[i];
                    if (el.id === 'ac-critical-fonts-css' && el.textContent.trim() === '') {
                        continue;
                    }
                    el.setAttribute('type', 'text/css');
                }
            }

            window.acSpActivateDelayedStyles = activateAllDelayedStyles;
            // Activate head delayed styles synchronously before <body> starts painting (zero MutationObserver overhead).
            activateAllDelayedStyles();
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', activateAllDelayedStyles, { once: true });
            }
        })();
    </script>
    <?php
}, 9999);

add_action('wp_footer', static function () {
    if (!ac_sp_is_single_product_context()) {
        return;
    }
    ?>
    <script id="ac-single-product-style-sweep" data-cfasync="false" bv-exclude="true">
        if (typeof window.acSpActivateDelayedStyles === 'function') {
            window.acSpActivateDelayedStyles();
        }
    </script>
    <?php
}, 1);

add_action('wp_footer', static function () {
    if (!ac_sp_is_single_product_context()) {
        return;
    }
    ?>
    <script id="ac-single-product-handoff" data-cfasync="false" bv-exclude="true">
        (function () {
            if (typeof window.acSpActivateDelayedStyles === 'function') {
                window.acSpActivateDelayedStyles();
            }

            var wrap = document.querySelector('.ac-sp-booqable-wrap');
            if (!wrap) {
                return;
            }

            var detail = wrap.querySelector('.booqable-product-detail');
            var ssrBtn = wrap.querySelector('.ac-sp-add-btn');
            var availBtn = wrap.querySelector('.ac-sp-avail-link');
            var ssrQty = wrap.querySelector('.ac-sp-qty');
            var mainImg = wrap.querySelector('.ac-sp-img');
            var pendingAdd = false;
            var pendingTimer = null;
            var pendingQty = '1';
            var booqFastTracked = false;

            function removeFromScriptAttrs(matcher) {
                if (typeof scriptAttrs === 'undefined' || !Array.isArray(scriptAttrs)) {
                    return null;
                }
                var found = null;
                for (var i = scriptAttrs.length - 1; i >= 0; i--) {
                    var item = scriptAttrs[i];
                    if (matcher(item)) {
                        found = item;
                        scriptAttrs.splice(i, 1);
                    }
                }
                return found;
            }

            // Ensure window.booqableOptions (company UUID) runs BEFORE booqable.js so Booqable
            // never hits /undefined/api/3/... (404) and fails to initialize.
            function ensureBooqableConfig() {
                if (window.booqableOptions && window.booqableOptions.company) {
                    return;
                }
                var delayed = document.querySelectorAll('script[type="bv_inline_delayed_js"]');
                for (var i = 0; i < delayed.length; i++) {
                    var node = delayed[i];
                    if (node.textContent && node.textContent.indexOf('booqableOptions') !== -1) {
                        var uid = node.getAttribute('bv_unique_id');
                        if (uid) {
                            removeFromScriptAttrs(function (it) {
                                return it && it.bv_unique_id === uid;
                            });
                        }
                        var inlineRun = document.createElement('script');
                        inlineRun.text = node.textContent;
                        document.head.appendChild(inlineRun);
                        if (inlineRun.parentNode) {
                            inlineRun.parentNode.removeChild(inlineRun);
                        }
                        break;
                    }
                }
                if (!window.booqableOptions || !window.booqableOptions.company) {
                    window.booqableOptions = {
                        company: '2b5c3331-3009-401d-b737-c0594d56f731',
                        storeProvider: 'wordpress'
                    };
                }
            }

            function fastTrackBooqable() {
                if (booqFastTracked || window.Booqable) {
                    return;
                }
                booqFastTracked = true;

                ensureBooqableConfig();

                var booqSrc = 'https://2b5c3331-3009-401d-b737-c0594d56f731.assets.booqable.com/v2/booqable.js?ver=2.0.0';
                var matched = removeFromScriptAttrs(function (it) {
                    var attrs = it && it.attrs;
                    return attrs && (attrs.id === 'booqable_v2-js' || (attrs.src && attrs.src.indexOf('booqable.js') !== -1));
                });
                if (matched && matched.attrs && matched.attrs.src) {
                    booqSrc = matched.attrs.src;
                }

                if (!document.querySelector('script[src*="booqable.js"]')) {
                    var s = document.createElement('script');
                    s.id = 'booqable_v2-js-fasttrack';
                    s.src = booqSrc;
                    s.async = true;
                    s.setAttribute('bv-exclude', 'true');
                    document.head.appendChild(s);
                }
            }

            // Trigger Booqable only on deliberate user interaction (not accidental 1px mousemove),
            // leaving initial load lightweight while ensuring fast hydration on click/tap/scroll/keys.
            var interactEvents = ['pointerdown', 'touchstart', 'keydown', 'wheel'];
            function onFirstInteraction() {
                for (var i = 0; i < interactEvents.length; i++) {
                    window.removeEventListener(interactEvents[i], onFirstInteraction, true);
                }
                fastTrackBooqable();
            }
            for (var j = 0; j < interactEvents.length; j++) {
                window.addEventListener(interactEvents[j], onFirstInteraction, { capture: true, passive: true, once: true });
            }

            var thumbs = wrap.querySelectorAll('.ac-sp-thumb');
            for (var t = 0; t < thumbs.length; t++) {
                thumbs[t].addEventListener('click', function () {
                    var fullSrc = this.getAttribute('data-full-src');
                    if (mainImg && fullSrc) {
                        mainImg.removeAttribute('srcset');
                        mainImg.setAttribute('src', fullSrc);
                    }
                    for (var k = 0; k < thumbs.length; k++) {
                        thumbs[k].classList.remove('is-active');
                    }
                    this.classList.add('is-active');
                });
            }

            function completeHandoff() {
                if (!detail) {
                    return false;
                }
                var liveWrapper = detail.querySelector('.booqable-product-detail-wrapper');
                var liveBtn = detail.querySelector('.bq-button');
                if (!liveWrapper) {
                    return false;
                }

                wrap.classList.add('ac-sp-hydrated');

                if (pendingAdd) {
                    if (!liveBtn) {
                        return false;
                    }
                    pendingAdd = false;
                    if (pendingTimer) {
                        clearTimeout(pendingTimer);
                        pendingTimer = null;
                    }
                    var liveQty = detail.querySelector('input.bq-quantity');
                    if (liveQty && pendingQty) {
                        var setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value');
                        if (setter && setter.set) {
                            setter.set.call(liveQty, pendingQty);
                        } else {
                            liveQty.value = pendingQty;
                        }
                        liveQty.dispatchEvent(new Event('input', { bubbles: true }));
                        liveQty.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    liveBtn.click();
                }
                return true;
            }

            if (detail && !completeHandoff() && typeof MutationObserver === 'function') {
                var observer = new MutationObserver(function () {
                    if (completeHandoff()) {
                        observer.disconnect();
                    }
                });
                observer.observe(detail, { childList: true, subtree: true });
            }

            function triggerPendingAdd() {
                pendingAdd = true;
                pendingQty = (ssrQty && ssrQty.value) ? String(ssrQty.value) : '1';
                ssrBtn.textContent = 'Adding...';
                if (pendingTimer) {
                    clearTimeout(pendingTimer);
                }
                pendingTimer = setTimeout(function () {
                    if (pendingAdd) {
                        pendingAdd = false;
                        ssrBtn.disabled = false;
                        ssrBtn.textContent = 'Add to cart';
                    }
                }, 12000);

                fastTrackBooqable();
                if (completeHandoff()) {
                    ssrBtn.disabled = true;
                }
            }

            if (availBtn) {
                availBtn.addEventListener('pointerdown', function () {
                    availBtn.textContent = 'Loading availability...';
                    fastTrackBooqable();
                    setTimeout(function () {
                        if (!wrap.classList.contains('ac-sp-hydrated')) {
                            availBtn.textContent = 'Check availability';
                        }
                    }, 12000);
                }, true);
            }

            if (ssrBtn) {
                ssrBtn.addEventListener('pointerdown', triggerPendingAdd, true);
                ssrBtn.addEventListener('click', triggerPendingAdd, true);
            }
        })();
    </script>
    <?php
}, 99);
