<?php
/**
 * Auto Computation - Category & Shop Archive Critical Layout v6
 * WPCode PHP snippet / Auto Insert / Run Everywhere.
 * Applies to WooCommerce shop (/our-collection/) and all product category archives
 * regardless of Elementor template ID.
 * Remove the previous output-buffer archive fix first.
 */
if (!defined('ABSPATH')) {
    return;
}

if (!function_exists('ac_is_product_archive_context')) {
    /**
     * Return true on WooCommerce shop (/our-collection/) and product category archive pages.
     */
    function ac_is_product_archive_context()
    {
        return !is_admin() && (
            is_tax('product_cat') ||
            is_post_type_archive('product') ||
            (function_exists('is_shop') && is_shop())
        );
    }
}

if (!function_exists('ac_get_category_banner_urls')) {
    /**
     * Return clean desktop and mobile banner URLs without pre-wrapping Airlift's
     * al_opt_content path (avoids double-rewriting by Airlift's HTML optimizer).
     */
    function ac_get_category_banner_urls()
    {
        $uploads = wp_get_upload_dir();
        $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
        $basedir = trailingslashit($uploads['basedir']);
        $baseurl = trailingslashit($baseurl);

        $original = '2024/03/Our-Collection-banner.png';
        $mobile_original = '2024/03/Our-Collection-banner-1536.png';

        $desktop = $baseurl . $original;
        $mobile = is_file($basedir . $mobile_original) ? ($baseurl . $mobile_original) : $desktop;

        return array(
            'desktop' => $desktop,
            'mobile'  => $mobile,
        );
    }
}

add_filter('elementor/frontend/the_content', static function ($content) {
    if (!ac_is_product_archive_context() || !is_string($content) || $content === '') {
        return $content;
    }

    if (
        strpos($content, 'data-elementor-type="product-archive"') === false &&
        strpos($content, 'elementor-location-archive') === false
    ) {
        return $content;
    }

    if (strpos($content, 'ac-hero-banner-img') !== false) {
        return $content;
    }

    $banners = ac_get_category_banner_urls();
    $img_html = sprintf(
        '<img class="ac-hero-banner-img" src="%s" alt="" decoding="sync" fetchpriority="high" loading="eager" aria-hidden="true" style="position:absolute;inset:0;width:100%%;height:100%%;max-width:none;object-fit:cover;object-position:center center;z-index:0;pointer-events:none;margin:0;padding:0;border:0;display:block;">',
        esc_url($banners['desktop'])
    );

    // Inject the eager hero <img> inside the first e-con e-parent container so Airlift's
    // bvRestoreStyles() cannot flash a data:image/svg+xml placeholder on user interaction.
    $updated = preg_replace(
        '/(<div\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*\bclass="[^"]*\be-con\b[^"]*\be-parent\b[^"]*"(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>)/i',
        '$1' . $img_html,
        $content,
        1
    );

    return is_string($updated) ? $updated : $content;
}, 20);

add_action('wp_head', static function () {
    if (!ac_is_product_archive_context()) {
        return;
    }

    $banners = ac_get_category_banner_urls();
    $desktop = $banners['desktop'];
    $mobile = $banners['mobile'];
    ?>
    <style id="ac-category-critical-v4" data-ac-critical="category" type="text/css" bv-exclude="true" data-no-optimize="1">
        body.archive .elementor-location-archive[data-elementor-type="product-archive"] {
            --ac-category-banner: url("<?php echo esc_url($desktop); ?>");
        }

        @media (max-width: 480px) {
            body.archive .elementor-location-archive[data-elementor-type="product-archive"] {
                --ac-category-banner: url("<?php echo esc_url($mobile); ?>");
            }
        }

        /* Critical geometry shared across all product-archive Elementor templates. */
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type {
            --display: flex;
            --min-height: 455px;
            --flex-direction: column;
            --container-widget-width: 100%;
            --container-widget-height: initial;
            --container-widget-flex-grow: 0;
            --container-widget-align-self: initial;
            --flex-wrap-mobile: wrap;
            --justify-content: center;
            --overlay-opacity: 0.5;
            overflow: hidden;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:has(>.ac-hero-banner-img) {
            background-color: var(--e-global-color-primary);
            background-image: none !important;
            transition: none !important;
            animation: none !important;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:has(>.ac-hero-banner-img)>.elementor-motion-effects-container>.elementor-motion-effects-layer {
            background-image: none !important;
            transition: none !important;
            animation: none !important;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:has(>.ac-hero-banner-img)>.elementor-motion-effects-container>.elementor-motion-effects-layer::before {
            content: none !important;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.ac-hero-banner-img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            max-width: none;
            object-fit: cover;
            object-position: center center;
            z-index: 0;
            pointer-events: none;
            margin: 0;
            padding: 0;
            border: 0;
            display: block;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:has(>.ac-hero-banner-img)::before {
            z-index: 1;
            pointer-events: none;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:has(>.ac-hero-banner-img)>.e-con-inner {
            position: relative;
            z-index: 2;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:not(:has(>.ac-hero-banner-img)):not(.elementor-motion-effects-element-type-background),
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:not(:has(>.ac-hero-banner-img))>.elementor-motion-effects-container>.elementor-motion-effects-layer {
            background-image: var(--ac-category-banner-live, var(--ac-category-banner));
            background-position: center center;
            background-repeat: no-repeat;
            background-size: cover;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type::before,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-background-video-container::before,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.e-con-inner>.elementor-background-video-container::before,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-background-slideshow::before,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.e-con-inner>.elementor-background-slideshow::before,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-motion-effects-container>.elementor-motion-effects-layer::before {
            background-color: var(--e-global-color-primary);
            --background-overlay: "";
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title {
            text-align: center;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title .elementor-heading-title {
            font-size: 56px;
            font-weight: 300;
            text-transform: uppercase;
            line-height: 1.3em;
            color: #FFFFFF;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2) {
            --display: flex;
            --flex-direction: column;
            --container-widget-width: 100%;
            --container-widget-height: initial;
            --container-widget-flex-grow: 0;
            --container-widget-align-self: initial;
            --flex-wrap-mobile: wrap;
            --padding-top: 100px;
            --padding-bottom: 100px;
            --padding-left: 10px;
            --padding-right: 10px;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading {
            text-align: center;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading .elementor-heading-title {
            font-size: 36px;
            font-weight: 400;
            text-transform: uppercase;
            line-height: 1.3em;
            color: var(--e-global-color-primary);
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-wc-archive-products~.elementor-widget-heading>.elementor-widget-container {
            margin: 0px 0px 20px 0px;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-text-editor {
            width: var(--container-widget-width, 940px);
            max-width: min(940px, 100%);
            --container-widget-width: 940px;
            --container-widget-flex-grow: 0;
            --align-self: center;
            text-align: center;
            font-family: var(--e-global-typography-text-font-family), Sans-serif;
            font-size: var(--e-global-typography-text-font-size);
            font-weight: var(--e-global-typography-text-font-weight);
            line-height: var(--e-global-typography-text-line-height);
            color: var(--e-global-color-text);
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products>.elementor-widget-container {
            padding: 50px 0px 50px 0px;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
            grid-column-gap: 20px;
            grid-row-gap: 20px;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product .woocommerce-loop-product__title,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product .woocommerce-loop-category__title {
            color: #FFFFFF;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product span.onsale {
            display: block;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.product-archive-style .elementor-widget-container .woocommerce ul li a h2 .count {
            display: none;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion {
            --n-accordion-title-font-size: 16px;
            width: var(--container-widget-width, 780px);
            max-width: min(780px, 100%);
            --container-widget-width: 780px;
            --container-widget-flex-grow: 0;
            --n-accordion-title-justify-content: space-between;
            --n-accordion-title-flex-grow: 1;
            --n-accordion-title-icon-order: initial;
            --n-accordion-item-title-space-between: 15px;
            --n-accordion-item-title-distance-from-content: 0px;
            --n-accordion-border-radius: 30px 30px 30px 30px;
            --n-accordion-title-normal-color: #1A1919;
            --n-accordion-icon-size: 15px;
            --n-accordion-padding: 15px 40px 15px 40px;
            --align-self: center;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title {
            background-color: #EFE9E1;
            border-style: solid;
            border-width: 1px 1px 1px 1px;
            border-color: var(--e-global-color-primary);
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item[open]>.e-n-accordion-item-title,
        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title:hover {
            background-color: #FFFFFF;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title>.e-n-accordion-item-title-header>.e-n-accordion-item-title-text {
            font-family: "EBGaramond-Regular", Sans-serif;
            font-weight: 400;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item[open] .e-n-accordion-item-title {
            border-bottom-left-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
            border-bottom: 0 !important;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item>.e-con {
            --display: flex;
            border-style: solid;
            --border-style: solid;
            border-width: 0px 1px 1px 1px;
            --border-top-width: 0px;
            --border-right-width: 1px;
            --border-bottom-width: 1px;
            --border-left-width: 1px;
            border-color: var(--e-global-color-primary);
            --border-color: var(--e-global-color-primary);
            --border-radius: 0px 0px 29px 29px;
            --padding-top: 20px;
            --padding-bottom: 20px;
            --padding-left: 20px;
            --padding-right: 20px;
            background-color: #FFFFFF;
        }

        body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item>.e-con .elementor-widget-text-editor {
            text-align: start;
            font-family: var(--e-global-typography-text-font-family), Sans-serif;
            font-size: var(--e-global-typography-text-font-size);
            font-weight: var(--e-global-typography-text-font-weight);
            line-height: var(--e-global-typography-text-line-height);
            color: var(--e-global-color-text);
        }

        @media (min-width: 768px) {
            body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type,
            body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2) {
                --content-width: 1200px;
            }
        }

        @media (max-width: 1700px) {
            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }
        }

        @media (max-width: 1024px) {
            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
                grid-column-gap: 20px;
                grid-row-gap: 40px;
            }
        }

        @media (max-width: 767px) {
            body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type {
                --min-height: 300px;
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title .elementor-heading-title {
                font-size: 30px;
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading .elementor-heading-title {
                font-size: 25px;
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
                grid-column-gap: 20px;
                grid-row-gap: 40px;
            }

            body.archive .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion {
                --n-accordion-title-font-size: 18px;
            }
        }
    </style>
    <script id="ac-category-critical-v4-guard" data-cfasync="false" bv-exclude="true">
        (function () {
            var delayedStyles = document.querySelectorAll('style[id="ac-category-critical-v4"][type="bv_inline_delayed_css"], style[data-ac-critical="category"][type="bv_inline_delayed_css"]');
            for (var i = 0; i < delayedStyles.length; i++) {
                delayedStyles[i].setAttribute('type', 'text/css');
            }
            var desktopUrl = <?php echo wp_json_encode(esc_url_raw($desktop)); ?>;
            var mobileUrl = <?php echo wp_json_encode(esc_url_raw($mobile)); ?>;
            var mq = window.matchMedia && window.matchMedia('(max-width: 480px)');
            var applyBanner = function () {
                var activeUrl = (mq && mq.matches) ? mobileUrl : desktopUrl;
                document.documentElement.style.setProperty(
                    '--ac-category-banner-live',
                    'url("' + activeUrl + '")'
                );
                var heroImg = document.querySelector('.elementor-location-archive[data-elementor-type="product-archive"] > .e-con.e-parent:first-of-type > .ac-hero-banner-img');
                if (heroImg) {
                    var currentSrc = heroImg.getAttribute('src') || '';
                    if (currentSrc !== activeUrl && currentSrc.indexOf('.bv.') === -1) {
                        heroImg.setAttribute('src', activeUrl);
                    }
                }
            };
            applyBanner();
            if (mq && mq.addEventListener) {
                mq.addEventListener('change', applyBanner);
            }
        })();
    </script>
    <?php
}, 99);

if (!function_exists('ac_is_contact_us_page')) {
    /**
     * Check whether the current request is the Contact Us page.
     */
    function ac_is_contact_us_page()
    {
        return !is_admin() && is_page(array('contact-us', 5504));
    }
}

if (!function_exists('ac_find_elementor_bg_url')) {
    /**
     * Recursively find the classic background image URL for a target Elementor element ID.
     */
    function ac_find_elementor_bg_url($elements, $target_id)
    {
        if (!is_array($elements)) {
            return '';
        }

        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }

            if (
                isset($element['id']) &&
                $element['id'] === $target_id &&
                !empty($element['settings']['background_image']['url'])
            ) {
                return (string) $element['settings']['background_image']['url'];
            }

            if (!empty($element['elements']) && is_array($element['elements'])) {
                $found = ac_find_elementor_bg_url($element['elements'], $target_id);
                if ($found !== '') {
                    return $found;
                }
            }
        }

        return '';
    }
}

if (!function_exists('ac_get_contact_banner_url')) {
    /**
     * Return the clean Contact Us hero banner image URL without Airlift placeholder wrapping.
     */
    function ac_get_contact_banner_url()
    {
        $url = '';
        $page_id = get_queried_object_id();

        if ($page_id) {
            $raw_data = get_post_meta($page_id, '_elementor_data', true);
            if (is_string($raw_data) && $raw_data !== '') {
                $decoded = json_decode($raw_data, true);
                if (is_array($decoded)) {
                    $url = ac_find_elementor_bg_url($decoded, 'be608cc');
                }
            }
        }

        if ($url === '') {
            $uploads = wp_get_upload_dir();
            $url = trailingslashit($uploads['baseurl']) . '2026/12/ezgif.com-webp-to-avif-converter-5.avif';
        }

        return is_ssl() ? set_url_scheme($url, 'https') : $url;
    }
}

add_filter('elementor/frontend/the_content', static function ($content) {
    if (!ac_is_contact_us_page() || !is_string($content) || $content === '') {
        return $content;
    }

    if (
        strpos($content, 'elementor-element-be608cc') === false ||
        strpos($content, 'ac-hero-banner-img') !== false
    ) {
        return $content;
    }

    $banner_url = ac_get_contact_banner_url();
    if ($banner_url === '') {
        return $content;
    }

    $img_html = sprintf(
        '<img class="ac-hero-banner-img" src="%s" alt="" decoding="sync" fetchpriority="high" loading="eager" aria-hidden="true" style="position:absolute;inset:0;width:100%%;height:100%%;max-width:none;object-fit:cover;object-position:center center;z-index:0;pointer-events:none;margin:0;padding:0;border:0;display:block;">',
        esc_url($banner_url)
    );

    // Replace CSS background painting on the Contact Us hero container with an eager <img>
    // so Airlift's delayed elementor-frontend-inline-css SVG placeholder and Motion FX cannot flicker it.
    $updated = preg_replace(
        '/(<div\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*\bclass="[^"]*\belementor-element-be608cc\b[^"]*"(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>)/i',
        '$1' . $img_html,
        $content,
        1
    );

    return is_string($updated) ? $updated : $content;
}, 20);

add_action('wp_head', static function () {
    if (!ac_is_contact_us_page()) {
        return;
    }
    ?>
    <style id="ac-contact-banner-critical" data-ac-critical="contact" type="text/css" bv-exclude="true" data-no-optimize="1">
        body .elementor .elementor-element.elementor-element-be608cc:has(>.ac-hero-banner-img),
        body .elementor .elementor-element.elementor-element-be608cc:has(>.ac-hero-banner-img)>.elementor-motion-effects-container>.elementor-motion-effects-layer {
            background-color: #89948154;
            background-image: none !important;
            transition: none !important;
        }

        body .elementor .elementor-element.elementor-element-be608cc>.ac-hero-banner-img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            max-width: none;
            object-fit: cover;
            object-position: center center;
            z-index: 0;
            pointer-events: none;
            margin: 0;
            padding: 0;
            border: 0;
            display: block;
        }

        body .elementor .elementor-element.elementor-element-be608cc:has(>.ac-hero-banner-img)::before {
            z-index: 1;
            pointer-events: none;
        }

        body .elementor .elementor-element.elementor-element-be608cc:has(>.ac-hero-banner-img)>.elementor-motion-effects-container>.elementor-motion-effects-layer::before {
            content: none !important;
        }

        body .elementor .elementor-element.elementor-element-be608cc:has(>.ac-hero-banner-img)>.e-con-inner {
            position: relative;
            z-index: 2;
        }
    </style>
    <script id="ac-contact-banner-guard" data-cfasync="false" bv-exclude="true">
        (function () {
            var delayedStyles = document.querySelectorAll('style[id="ac-contact-banner-critical"][type="bv_inline_delayed_css"], style[data-ac-critical="contact"][type="bv_inline_delayed_css"]');
            for (var i = 0; i < delayedStyles.length; i++) {
                delayedStyles[i].setAttribute('type', 'text/css');
            }
        })();
    </script>
    <?php
}, 99);

if (!function_exists('ac_get_critical_fonts')) {
    /**
     * Return local optimized font URLs for immediate head preloading and @font-face registration
     * so typography does not wait until Airlift's window.load bv_font_url enqueue.
     */
    function ac_get_critical_fonts()
    {
        $uploads = wp_get_upload_dir();
        $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
        $basedir = trailingslashit($uploads['basedir']);
        $baseurl = trailingslashit($baseurl);

        $candidates = array(
            array(
                'family' => 'EBGaramond-Regular',
                'weight' => '400',
                'woff2'  => 'al_opt_content/FONT/83933db9a210aa4bd14e069669dc53a2.woff2',
                'ttf'    => 'al_opt_content/FONT/cfef53f8ebec7d1dd0ecf4b4caf6384b.ttf',
            ),
            array(
                'family' => 'Figtree-Light',
                'weight' => '300',
                'woff2'  => 'al_opt_content/FONT/cf501be6239db71fe3ca52cca2873237.woff2',
                'ttf'    => 'al_opt_content/FONT/4d0b973d5fe9d48fafbc101aeb6addcc.ttf',
            ),
        );

        $fonts = array();
        foreach ($candidates as $font) {
            $woff2_url = is_file($basedir . $font['woff2']) ? ($baseurl . $font['woff2']) : '';
            $ttf_url = is_file($basedir . $font['ttf']) ? ($baseurl . $font['ttf']) : '';
            if ($woff2_url === '' && $ttf_url === '') {
                continue;
            }
            $fonts[] = array(
                'family' => $font['family'],
                'weight' => $font['weight'],
                'woff2'  => $woff2_url,
                'ttf'    => $ttf_url,
            );
        }

        return $fonts;
    }
}

add_action('wp_head', static function () {
    if (is_admin()) {
        return;
    }

    $fonts = ac_get_critical_fonts();
    if (empty($fonts)) {
        return;
    }

    $css_rules = '';
    foreach ($fonts as $font) {
        if ($font['woff2'] !== '') {
            printf(
                "<link rel=\"preload\" as=\"font\" type=\"font/woff2\" crossorigin=\"anonymous\" href=\"%s\" data-bv-balanced-font-preload=\"true\">\n",
                esc_url($font['woff2'])
            );
        }

        $sources = array();
        if ($font['woff2'] !== '') {
            $sources[] = sprintf('url("%s") format("woff2")', esc_url_raw($font['woff2']));
        }
        if ($font['ttf'] !== '') {
            $sources[] = sprintf('url("%s") format("truetype")', esc_url_raw($font['ttf']));
        }
        if (empty($sources)) {
            continue;
        }

        $css_rules .= sprintf(
            "@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:%s;unicode-range:U+0000-00FF,U+2000-206F,U+2190-21FF,U+25A0-25FF,U+E000-F8FF,U+1F780-1F7FF;}\n",
            $font['family'],
            $font['weight'],
            implode(',', $sources)
        );
    }

    if ($css_rules === '') {
        return;
    }
    ?>
    <style id="ac-critical-fonts-css" data-ac-critical="fonts" data-bv-balanced-font="true" type="text/css" bv-exclude="true" data-no-optimize="1">
        <?php echo $css_rules; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </style>
    <script id="ac-critical-fonts-guard" data-cfasync="false" bv-exclude="true">
        (function () {
            var delayedStyles = document.querySelectorAll('style[id="ac-critical-fonts-css"][type="bv_inline_delayed_css"], style[data-ac-critical="fonts"][type="bv_inline_delayed_css"]');
            for (var i = 0; i < delayedStyles.length; i++) {
                delayedStyles[i].setAttribute('type', 'text/css');
            }
            var fallbackCss = <?php echo wp_json_encode($css_rules); ?>;
            var neededFamily = <?php echo wp_json_encode($fonts[0]['family']); ?>;
            var fontStyles = document.querySelectorAll('style[data-ac-critical="fonts"], style#ac-critical-fonts-css');
            var hasActiveFontFace = false;
            for (var j = 0; j < fontStyles.length; j++) {
                if (fontStyles[j].getAttribute('type') !== 'bv_inline_delayed_css' && fontStyles[j].textContent.indexOf(neededFamily) !== -1) {
                    hasActiveFontFace = true;
                    break;
                }
            }
            if (!hasActiveFontFace) {
                var injected = document.createElement('style');
                injected.id = 'ac-critical-fonts-fallback';
                injected.type = 'text/css';
                injected.textContent = fallbackCss;
                document.head.appendChild(injected);
            }
        })();
    </script>
    <?php
}, 1);


