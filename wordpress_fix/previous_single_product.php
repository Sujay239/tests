<?php
/**
 * Auto Computation - Airlift Single Product Fix v3
 * WPCode PHP snippet / Auto Insert / Run Everywhere.
 * Standalone snippet for WooCommerce single product pages (does not modify any existing snippet).
 *
 * Fixes:
 * 1. Fixes hidden WooCommerce price (.woocommerce-Price-amount.amount { display: none; } in theme CSS)
 *    so the product price renders immediately in .ac-booqable-ssr without waiting for Booqable JS.
 * 2. Registers immediate local @font-face rules for EB Garamond, EBGaramond-Regular, Figtree, and
 *    Figtree-Light, and un-delays inline theme/custom CSS (<style type="bv_inline_delayed_css">) in
 *    <head> so fonts, typography, layout, forms, and footer styling render on initial load without
 *    waiting for user interaction (0 extra external network requests, preserves PageSpeed scores).
 * 3. Fast-tracks booqable_v2-js ahead of Airlift's 30+ sequential delayed scripts on first user
 *    interaction and transfers pre-hydration Add to cart clicks seamlessly.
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
     * Return local Airlift-cached WOFF2/TTF URLs and @font-face CSS covering both
     * theme font family names ("EB Garamond", "Figtree") and Airlift aliases.
     */
    function ac_sp_get_font_faces_css()
    {
        $uploads = wp_get_upload_dir();
        $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
        $basedir = trailingslashit($uploads['basedir']);
        $baseurl = trailingslashit($baseurl);

        $defs = array(
            array(
                'families' => array('EB Garamond', 'eb garamond', 'EBGaramond-Regular'),
                'weight'   => '400',
                'woff2'    => 'al_opt_content/FONT/83933db9a210aa4bd14e069669dc53a2.woff2',
                'ttf'      => 'al_opt_content/FONT/cfef53f8ebec7d1dd0ecf4b4caf6384b.ttf',
            ),
            array(
                'families' => array('Figtree', 'Figtree-Light'),
                'weight'   => '300 600',
                'woff2'    => 'al_opt_content/FONT/cf501be6239db71fe3ca52cca2873237.woff2',
                'ttf'      => 'al_opt_content/FONT/4d0b973d5fe9d48fafbc101aeb6addcc.ttf',
            ),
        );

        $preloads = array();
        $rules = array();

        foreach ($defs as $def) {
            $woff2_url = is_file($basedir . $def['woff2']) ? ($baseurl . $def['woff2']) : '';
            $ttf_url = is_file($basedir . $def['ttf']) ? ($baseurl . $def['ttf']) : '';
            if ($woff2_url === '' && $ttf_url === '') {
                continue;
            }
            if ($woff2_url !== '') {
                $preloads[] = $woff2_url;
            }

            $sources = array();
            if ($woff2_url !== '') {
                $sources[] = sprintf('url("%s") format("woff2")', esc_url_raw($woff2_url));
            }
            if ($ttf_url !== '') {
                $sources[] = sprintf('url("%s") format("truetype")', esc_url_raw($ttf_url));
            }
            $src_css = implode(',', $sources);

            foreach ($def['families'] as $family) {
                $rules[] = sprintf(
                    "@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:%s;unicode-range:U+0000-00FF,U+2000-206F,U+2190-21FF,U+25A0-25FF,U+E000-F8FF,U+1F780-1F7FF;}",
                    $family,
                    $def['weight'],
                    $src_css
                );
            }
        }

        return array(
            'preloads' => $preloads,
            'css'      => implode("\n", $rules),
        );
    }
}

if (!function_exists('ac_sp_get_booqable_catalog')) {
    /**
     * Fetch and cache Booqable product_groups metadata (slug => description & charge_label)
     * in a 7-day transient so SSR product cards include the real Booqable description at t=0ms.
     */
    function ac_sp_get_booqable_catalog()
    {
        $cache_key = 'ac_sp_bq_catalog_v1';
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $catalog = array();
        $page = 1;
        $max_pages = 3;

        while ($page <= $max_pages) {
            $endpoint = sprintf(
                'https://captivate-event-rentals.booqableshop.com/api/3/product_groups?page[size]=500&page[number]=%d',
                $page
            );
            $response = wp_remote_get(
                $endpoint,
                array(
                    'timeout'     => 2.5,
                    'redirection' => 2,
                    'headers'     => array('Accept' => 'application/json'),
                )
            );

            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                if (empty($catalog)) {
                    set_transient($cache_key, array(), 5 * MINUTE_IN_SECONDS);
                    return array();
                }
                break;
            }

            $body = json_decode((string) wp_remote_retrieve_body($response), true);
            $items = isset($body['data']) && is_array($body['data']) ? $body['data'] : array();
            if (empty($items)) {
                break;
            }

            foreach ($items as $item) {
                $attrs = isset($item['attributes']) && is_array($item['attributes']) ? $item['attributes'] : array();
                $slug = isset($attrs['slug']) ? sanitize_title((string) $attrs['slug']) : '';
                if ($slug === '') {
                    continue;
                }
                $catalog[$slug] = array(
                    'name'         => isset($attrs['name']) ? (string) $attrs['name'] : '',
                    'charge_label' => isset($attrs['charge_label']) ? (string) $attrs['charge_label'] : '',
                    'description'  => isset($attrs['description']) ? (string) $attrs['description'] : '',
                );
            }

            if (empty($body['links']['next'])) {
                break;
            }
            $page++;
        }

        if (!empty($catalog)) {
            set_transient($cache_key, $catalog, 7 * DAY_IN_SECONDS);
        } else {
            set_transient($cache_key, array(), 5 * MINUTE_IN_SECONDS);
        }

        return $catalog;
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

        if ($image_id > 0) {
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

        $thumbs_html = '';
        $thumb_ids = array_values(array_unique(array_filter(array_merge(array($image_id), array_map('intval', $gallery_ids)))));
        if (count($thumb_ids) > 1) {
            $thumb_items = array();
            foreach (array_slice($thumb_ids, 0, 6) as $tid) {
                $full_url = wp_get_attachment_image_url($tid, 'medium_large');
                $thumb_img = wp_get_attachment_image($tid, 'thumbnail', false, array('loading' => 'lazy', 'alt' => $title));
                if ($full_url && $thumb_img) {
                    $thumb_items[] = sprintf(
                        '<button type="button" class="ac-sp-thumb" data-full-src="%s" aria-label="View product image">%s</button>',
                        esc_url($full_url),
                        $thumb_img
                    );
                }
            }
            if (!empty($thumb_items)) {
                $thumbs_html = '<div class="ac-sp-thumbs">' . implode('', $thumb_items) . '</div>';
            }
        }

        $bq_meta = array();
        if ($booq_slug !== '') {
            $catalog = ac_sp_get_booqable_catalog();
            if (isset($catalog[$booq_slug])) {
                $bq_meta = $catalog[$booq_slug];
            }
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

add_action('wp_head', static function () {
    if (!ac_sp_is_single_product_context()) {
        return;
    }
    $font_pack = ac_sp_get_font_faces_css();
    foreach ($font_pack['preloads'] as $woff2_url) {
        printf(
            "<link rel=\"preload\" as=\"font\" type=\"font/woff2\" crossorigin=\"anonymous\" href=\"%s\">\n",
            esc_url($woff2_url)
        );
    }
    ?>
    <link rel="dns-prefetch" href="//2b5c3331-3009-401d-b737-c0594d56f731.assets.booqable.com">
    <link rel="dns-prefetch" href="//captivate-event-rentals.booqableshop.com">
    <link rel="dns-prefetch" href="//cdn2.booqable.com">
    <style id="ac-single-product-critical" data-ac-critical="single-product" type="text/css" bv-exclude="true" data-no-optimize="1">
        <?php echo $font_pack['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

        /* Preserve immediate single-product shell styling even before Airlift restores delayed CSS. */
        body.single-product {
            font-family: "Figtree", "Figtree-Light", Roboto, system-ui, sans-serif;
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
            font-family: "EB Garamond", "eb garamond", "EBGaramond-Regular", Georgia, serif;
            font-size: 32px;
            color: #899481;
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

        /* SSR preview layout mirroring Booqable's 2-column detail card. */
        .ac-booqable-ssr {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            padding: 30px 0;
            margin: 0;
            font-family: "Figtree", "Figtree-Light", Roboto, sans-serif;
            color: #586c76;
            min-height: 310px;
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
            margin-top: 10px;
        }

        .ac-booqable-ssr .ac-sp-thumb {
            width: 48px;
            height: 48px;
            padding: 0;
            border: 1px solid #d5dcd0;
            border-radius: 4px;
            overflow: hidden;
            background: #fff;
            cursor: pointer;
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
            font-family: "Figtree", "Figtree-Light", Roboto, sans-serif;
            font-size: 22px;
            font-weight: 500;
            line-height: 1.4;
            color: #586c76;
        }

        .ac-booqable-ssr .ac-sp-price-row {
            margin: 8px 0 22px 0;
            font-size: 22px;
            font-weight: 600;
            line-height: 1.2;
            color: #899481;
        }

        .ac-booqable-ssr .ac-sp-duration {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 400;
            color: #546972;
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
            padding: 6px 8px;
            font-size: 14px;
            color: #213b47;
            background: #ffffff;
            border: 1px solid #899481;
            border-radius: 6px;
            text-align: center;
        }

        .ac-booqable-ssr .ac-sp-add-btn {
            min-width: 175px;
            height: 43px;
            padding: 2px 18px 0;
            font-size: 14px;
            font-weight: 500;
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
            margin-top: 24px;
            font-size: 14px;
            line-height: 1.6;
            color: #586c76;
        }

        .ac-booqable-ssr .ac-sp-desc p {
            margin: 0 0 12px;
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
            function activateInlineStyles() {
                // Immediately restore inline theme/custom CSS styles (0 external network requests)
                // so typography, colors, header/footer, and forms never wait for mouse interaction.
                var delayed = document.querySelectorAll('style[type="bv_inline_delayed_css"]');
                for (var i = 0; i < delayed.length; i++) {
                    var el = delayed[i];
                    if (el.id === 'ac-critical-fonts-css' && el.textContent.trim() === '') {
                        continue;
                    }
                    el.setAttribute('type', 'text/css');
                }
            }
            activateInlineStyles();
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', activateInlineStyles, { once: true });
            }
        })();
    </script>
    <?php
}, 99);

add_action('wp_footer', static function () {
    if (!ac_sp_is_single_product_context()) {
        return;
    }
    ?>
    <script id="ac-single-product-handoff" data-cfasync="false" bv-exclude="true">
        (function () {
            var wrap = document.querySelector('.ac-sp-booqable-wrap');
            if (!wrap) {
                return;
            }

            var detail = wrap.querySelector('.booqable-product-detail');
            var ssrBtn = wrap.querySelector('.ac-sp-add-btn');
            var ssrQty = wrap.querySelector('.ac-sp-qty');
            var mainImg = wrap.querySelector('.ac-sp-img');
            var pendingAdd = false;
            var pendingQty = '1';
            var booqFastTracked = false;

            function fastTrackBooqable() {
                if (booqFastTracked || window.Booqable) {
                    return;
                }
                booqFastTracked = true;

                var booqSrc = 'https://2b5c3331-3009-401d-b737-c0594d56f731.assets.booqable.com/v2/booqable.js?ver=2.0.0';
                if (typeof scriptAttrs !== 'undefined' && Array.isArray(scriptAttrs)) {
                    for (var i = scriptAttrs.length - 1; i >= 0; i--) {
                        var attrs = scriptAttrs[i] && scriptAttrs[i].attrs;
                        if (attrs && (attrs.id === 'booqable_v2-js' || (attrs.src && attrs.src.indexOf('booqable.js') !== -1))) {
                            if (attrs.src) {
                                booqSrc = attrs.src;
                            }
                            scriptAttrs.splice(i, 1);
                        }
                    }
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

            // On the very first real user interaction, start Booqable immediately in parallel
            // instead of waiting behind 30+ sequential delayed scripts in Airlift's queue.
            var interactEvents = ['pointerdown', 'mousemove', 'touchstart', 'wheel', 'keydown'];
            function onFirstInteraction() {
                for (var i = 0; i < interactEvents.length; i++) {
                    window.removeEventListener(interactEvents[i], onFirstInteraction, true);
                }
                fastTrackBooqable();
            }
            for (var j = 0; j < interactEvents.length; j++) {
                window.addEventListener(interactEvents[j], onFirstInteraction, { capture: true, passive: true, once: true });
            }

            // Allow clicking SSR gallery thumbnails before Booqable hydrates.
            var thumbs = wrap.querySelectorAll('.ac-sp-thumb');
            for (var t = 0; t < thumbs.length; t++) {
                thumbs[t].addEventListener('click', function () {
                    var fullSrc = this.getAttribute('data-full-src');
                    if (mainImg && fullSrc) {
                        mainImg.removeAttribute('srcset');
                        mainImg.setAttribute('src', fullSrc);
                    }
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
                fastTrackBooqable();

                if (!completeHandoff()) {
                    try {
                        window.dispatchEvent(new Event('touchmove', { bubbles: true }));
                    } catch (err) {
                        /* ignore */
                    }
                } else {
                    ssrBtn.disabled = true;
                }
            }

            if (ssrBtn) {
                ssrBtn.addEventListener('pointerdown', triggerPendingAdd, true);
                ssrBtn.addEventListener('click', triggerPendingAdd, true);
            }
        })();
    </script>
    <?php
}, 99);
