<?php
/**
 * Auto Computation - Category Critical Layout v4
 * WPCode PHP snippet / Auto Insert / Run Everywhere.
 * Applies to all WooCommerce product category archives regardless of Elementor template ID.
 * Remove the previous output-buffer archive fix first.
 */
if (!defined('ABSPATH')) {
    return;
}

add_action('wp_head', static function () {
    if (is_admin() || !is_tax('product_cat')) {
        return;
    }

    // Reuse Airlift's existing optimized images when present on disk, falling back to the original banner.
    $uploads = wp_get_upload_dir();
    $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
    $host = wp_parse_url($baseurl, PHP_URL_HOST);
    $original = '2024/03/Our-Collection-banner.png';
    $mobile_original = '2024/03/Our-Collection-banner-1536.png';
    $prefix = 'al_opt_content/IMAGE/' . $host . '/wp-content/uploads/';
    $choose = static function ($relative, $fallback) use ($uploads, $baseurl, $prefix, $host) {
        $optimized = $prefix . $relative . '.bv.webp';
        if ($host && is_file(trailingslashit($uploads['basedir']) . $optimized)) {
            return trailingslashit($baseurl) . $optimized;
        }
        return trailingslashit($baseurl) . $fallback;
    };
    $desktop = $choose($original, $original);
    $mobile = $choose(
        $mobile_original,
        is_file(trailingslashit($uploads['basedir']) . $mobile_original) ? $mobile_original : $original
    );
    ?>
    <style id="ac-category-critical-v4" type="text/css" bv-exclude="true" data-no-optimize="1">
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] {
            --ac-category-banner: url("<?php echo esc_url($desktop); ?>");
        }

        @media (max-width: 480px) {
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] {
                --ac-category-banner: url("<?php echo esc_url($mobile); ?>");
            }
        }

        /* Critical geometry shared across all product-archive Elementor templates. */
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type {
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
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type:not(.elementor-motion-effects-element-type-background),
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-motion-effects-container>.elementor-motion-effects-layer {
            background-image: var(--ac-category-banner-live, var(--ac-category-banner));
            background-position: center center;
            background-repeat: no-repeat;
            background-size: cover;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type::before,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-background-video-container::before,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.e-con-inner>.elementor-background-video-container::before,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-background-slideshow::before,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.e-con-inner>.elementor-background-slideshow::before,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type>.elementor-motion-effects-container>.elementor-motion-effects-layer::before {
            background-color: var(--e-global-color-primary);
            --background-overlay: "";
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title {
            text-align: center;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title .elementor-heading-title {
            font-size: 56px;
            font-weight: 300;
            text-transform: uppercase;
            line-height: 1.3em;
            color: #FFFFFF;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2) {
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

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading {
            text-align: center;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading .elementor-heading-title {
            font-size: 36px;
            font-weight: 400;
            text-transform: uppercase;
            line-height: 1.3em;
            color: var(--e-global-color-primary);
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-wc-archive-products~.elementor-widget-heading>.elementor-widget-container {
            margin: 0px 0px 20px 0px;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-text-editor {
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

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products>.elementor-widget-container {
            padding: 50px 0px 50px 0px;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
            grid-column-gap: 20px;
            grid-row-gap: 20px;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product .woocommerce-loop-product__title,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product .woocommerce-loop-category__title {
            color: #FFFFFF;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products li.product span.onsale {
            display: block;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.product-archive-style .elementor-widget-container .woocommerce ul li a h2 .count {
            display: none;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion {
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

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title {
            background-color: #EFE9E1;
            border-style: solid;
            border-width: 1px 1px 1px 1px;
            border-color: var(--e-global-color-primary);
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item[open]>.e-n-accordion-item-title,
        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title:hover {
            background-color: #FFFFFF;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion>.elementor-widget-container>.e-n-accordion>.e-n-accordion-item>.e-n-accordion-item-title>.e-n-accordion-item-title-header>.e-n-accordion-item-title-text {
            font-family: "EBGaramond-Regular", Sans-serif;
            font-weight: 400;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item[open] .e-n-accordion-item-title {
            border-bottom-left-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
            border-bottom: 0 !important;
        }

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item>.e-con {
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

        body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion .e-n-accordion-item>.e-con .elementor-widget-text-editor {
            text-align: start;
            font-family: var(--e-global-typography-text-font-family), Sans-serif;
            font-size: var(--e-global-typography-text-font-size);
            font-weight: var(--e-global-typography-text-font-weight);
            line-height: var(--e-global-typography-text-line-height);
            color: var(--e-global-color-text);
        }

        @media (min-width: 768px) {
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type,
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2) {
                --content-width: 1200px;
            }
        }

        @media (max-width: 1700px) {
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }
        }

        @media (max-width: 1024px) {
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
                grid-column-gap: 20px;
                grid-row-gap: 40px;
            }
        }

        @media (max-width: 767px) {
            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:first-of-type {
                --min-height: 300px;
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-theme-archive-title .elementor-heading-title {
                font-size: 30px;
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"]>.e-con.e-parent:nth-of-type(2)>.e-con-inner>.elementor-widget-heading .elementor-heading-title {
                font-size: 25px;
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-text-editor {
                font-size: var(--e-global-typography-text-font-size);
                line-height: var(--e-global-typography-text-line-height);
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-wc-archive-products.elementor-wc-products ul.products {
                grid-column-gap: 20px;
                grid-row-gap: 40px;
            }

            body.tax-product_cat .elementor-location-archive[data-elementor-type="product-archive"] .elementor-widget-n-accordion {
                --n-accordion-title-font-size: 18px;
            }
        }
    </style>
    <script id="ac-category-critical-v4-guard" data-cfasync="false" bv-exclude="true">
        (function () {
            var styleEl = document.getElementById('ac-category-critical-v4');
            if (styleEl && styleEl.getAttribute('type') === 'bv_inline_delayed_css') {
                styleEl.setAttribute('type', 'text/css');
            }
            var desktopUrl = <?php echo wp_json_encode(esc_url_raw($desktop)); ?>;
            var mobileUrl = <?php echo wp_json_encode(esc_url_raw($mobile)); ?>;
            var mq = window.matchMedia && window.matchMedia('(max-width: 480px)');
            var applyBanner = function () {
                document.documentElement.style.setProperty(
                    '--ac-category-banner-live',
                    'url("' + ((mq && mq.matches) ? mobileUrl : desktopUrl) + '")'
                );
            };
            applyBanner();
            if (mq && mq.addEventListener) {
                mq.addEventListener('change', applyBanner);
            }
        })();
    </script>
    <?php
}, 99);

