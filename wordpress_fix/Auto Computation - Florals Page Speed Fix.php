<?php
/**
 * Auto Computation - Florals Page Speed Fix v1
 * WPCode PHP snippet / Auto Insert / Run Everywhere.
 * Strictly scoped to https://captivateeventrentals.com/florals/ (page slug "florals" / ID 10001).
 * On every other page/post/archive, returns immediately without modifying anything.
 */
if (!defined('ABSPATH')) {
    return;
}

if (!function_exists('ac_florals_is_target_page')) {
    /**
     * Return true only on front-end public views of the /florals/ page.
     */
    function ac_florals_is_target_page()
    {
        if (
            is_admin() ||
            wp_doing_ajax() ||
            wp_doing_cron() ||
            is_feed() ||
            is_preview() ||
            is_customize_preview() ||
            !empty($_GET['elementor-preview']) ||
            !empty($_GET['fl_builder'])
        ) {
            return false;
        }

        if (function_exists('is_page') && is_page(array('florals', 10001))) {
            return true;
        }

        if (isset($_SERVER['REQUEST_URI'])) {
            $path = trim((string) wp_parse_url((string) wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH), '/');
            if ($path === 'florals') {
                return true;
            }
        }

        return false;
    }
}

/**
 * 1. Dequeue plugins and assets not needed on /florals/.
 */
add_action('wp_enqueue_scripts', static function () {
    if (!ac_florals_is_target_page()) {
        return;
    }

    $dead_scripts = array(
        'booqable_v2',
        'bdp-services',
        'wc-add-to-cart',
        'woocommerce',
        'wc-jquery-blockui',
        'wc-js-cookie',
        'wc-cart-fragments',
        'sourcebuster-js',
        'wc-order-attribution',
        'mailchimp-woocommerce',
        'wt-woocommerce-related-products',
        'wt-owl-js',
        'brb-public-main-js',
        'popup-maker-i18n',
        'popup-maker-site',
        'rank-math',
        'font-awesome-4-shim',
    );
    foreach ($dead_scripts as $handle) {
        wp_dequeue_script($handle);
        wp_deregister_script($handle);
    }

    $dead_styles = array(
        'woocommerce-layout',
        'woocommerce-smallscreen',
        'woocommerce-general',
        'woocommerce-inline',
        'brb-public-main-css',
        'rank-math',
        'font-awesome-5-all',
        'font-awesome-4-shim',
        'elementor-icons',
        'wp-block-library',
    );
    foreach ($dead_styles as $handle) {
        wp_dequeue_style($handle);
        wp_deregister_style($handle);
    }

    // Also strip WP emoji bloat on /florals/.
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
}, 9999);

/**
 * Remove Business Reviews Bundle <link rel="preload"> & theme inline assets only on /florals/.
 */
add_action('wp', static function () {
    if (!ac_florals_is_target_page()) {
        return;
    }

    // Start HTML buffer right before template output to handle hardcoded theme/GTM/chat scripts & blocking CSS.
    add_action('template_redirect', static function () {
        if (!ac_florals_is_target_page()) {
            return;
        }
        ob_start('ac_florals_optimize_html_buffer');
    }, 1);
});

if (!function_exists('ac_florals_get_critical_css')) {
    /**
     * Compact inline critical CSS for /florals/ above-the-fold header, hero banner,
     * Elementor text/images, footer, hidden modal/offcanvas states, and local WOFF2 fonts.
     */
    function ac_florals_get_critical_css()
    {
        $uploads = wp_get_upload_dir();
        $baseurl = is_ssl() ? set_url_scheme($uploads['baseurl'], 'https') : $uploads['baseurl'];
        $basedir = trailingslashit($uploads['basedir']);
        $baseurl = trailingslashit($baseurl);

        $font_rules = array();
        $fonts = array(
            array(
                'families' => array('EBGaramond-Regular', 'EB Garamond', 'eb garamond'),
                'weight'   => '300 500',
                'woff2'    => 'al_opt_content/FONT/83933db9a210aa4bd14e069669dc53a2.woff2',
            ),
            array(
                'families' => array('Figtree-Light', 'Figtree'),
                'weight'   => '300 600',
                'woff2'    => 'al_opt_content/FONT/cf501be6239db71fe3ca52cca2873237.woff2',
            ),
        );
        foreach ($fonts as $f) {
            if (is_file($basedir . $f['woff2'])) {
                $url = esc_url_raw($baseurl . $f['woff2']);
                foreach ($f['families'] as $family) {
                    $font_rules[] = sprintf(
                        "@font-face{font-family:'%s';font-style:normal;font-weight:%s;font-display:swap;src:url('%s') format('woff2');unicode-range:U+0000-00FF,U+2000-206F,U+2190-21FF,U+25A0-25FF,U+E000-F8FF,U+1F780-1F7FF;}",
                        $family,
                        $f['weight'],
                        $url
                    );
                }
            }
        }

        $critical = implode("\n", $font_rules) . <<<'CSS'
*,::after,::before{box-sizing:border-box}
body{margin:0;font-family:"Figtree-Light","Figtree",sans-serif;font-weight:300;font-size:18px;line-height:1.6em;color:#586c76;-webkit-font-smoothing:antialiased}
h1,h2,h3,h4,h5,h6,p,ul,ol{margin:0;padding:0}
ul,ol,li{list-style:none;position:relative}
a{text-decoration:none}
img{max-width:100%;height:auto}
.modal:not(.show){display:none}
.offcanvas:not(.show){visibility:hidden;position:fixed;top:0;right:0;bottom:0;width:400px;max-width:100%;transform:translateX(100%);pointer-events:none}
.dgwt-wcas-search-form{display:none}
.container{width:95%;max-width:1250px;margin-left:auto;margin-right:auto;padding-left:12px;padding-right:12px}
.row{display:flex;flex-wrap:wrap;margin-left:-12px;margin-right:-12px}
.row>*{max-width:100%;padding-left:12px;padding-right:12px}
.d-flex{display:flex}
.align-items-center{align-items:center}
.justify-content-between{justify-content:space-between}
.justify-content-end{justify-content:flex-end}
.col-md-2{flex:0 0 auto;width:16.666667%}
.col-md-5{flex:0 0 auto;width:41.666667%}
header{position:absolute;top:0;left:0;right:0;z-index:99999;display:flex;align-items:center;background:transparent;padding-top:20px;height:123px}
header .logo{height:103px}
.logo a{display:block}
.logo a img{width:100%;filter:brightness(0) invert(1)}
.header-wrap{display:flex;align-items:center;width:100%}
.header-wrap .row{width:100%;align-items:center}
.menu{display:flex;align-items:center}
.menu li a{font-size:16px;color:#fff;text-transform:uppercase;display:block;font-family:"EB Garamond","EBGaramond-Regular",serif;font-weight:300;letter-spacing:1px}
.menuLink .menu{padding-left:44px}
.menu li a{white-space:nowrap}
.right-div{position:relative;display:flex;align-items:center;justify-content:flex-end}
.right_icons_wrap{width:150px;display:flex;align-items:center;justify-content:flex-end}
.right_icons_wrap .icon_div{margin-left:20px;width:52px}
.right_icons_wrap .icon_div:first-child{margin-left:0}
.icon_div .dgwt-wcas-search-icon{display:flex;align-items:center;justify-content:center;border:1px solid #fff;width:51px;height:51px;border-radius:50%;min-width:51px;color:transparent}
.dgwt-wcas-ico-magnifier-handler{width:19px;height:19px;color:transparent}
.burger{display:none}
.dgwt-wcas-search-wrapp{display:inline-flex;align-items:center}
.banner_wrap{position:relative;background:#899481}
.banner_wrap.sub_banners .banner_content{padding-top:128px;min-height:460px;padding-bottom:30px;display:flex;align-items:center;text-align:center}
.banner_description{position:relative;z-index:666;width:100%}
.banner_description h1{color:#fff;font-size:56px;text-transform:uppercase;margin-bottom:10px;font-family:"EB Garamond","EBGaramond-Regular",serif;letter-spacing:3px;font-weight:300;line-height:1.3em}
.blog_post_wrap{padding:60px 0 80px;position:relative;overflow:hidden}
.default_content{padding-right:30px}
.e-con{--container-max-width:1140px}
.e-con-inner{width:100%;max-width:var(--container-max-width);margin:0 auto;padding:10px 0}
.elementor-widget-text-editor p{margin-bottom:1.15em}
.popup-btn{position:fixed;left:20px;bottom:20px;z-index:999;display:flex;align-items:center;gap:10px;height:46px;padding:0 18px;background:#899481;color:#fff;border-radius:6px;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.15)}
.popup-btn img{width:22px;height:22px}
.popup-btn p{color:#fff;font-size:15px;font-family:"Figtree-Light","Figtree",sans-serif;margin:0}
footer{background:#899481;color:#fff;padding:50px 0 30px}
@media(max-width:1200px){
  .header-wrap .row{width:87%}
  .header-wrap .col-md-5{display:none}
  .header-wrap .col-md-2{width:100%;padding:0}
  header .logo{height:auto}
  .logo{width:200px;min-width:200px;max-width:200px}
  .right_icons_wrap{width:auto;margin-right:20px}
  .burger{display:block;width:30px;cursor:pointer}
  .burger span{display:block;height:2px;background:#fff;margin:6px 0}
}
@media(max-width:850px){
  .banner_description h1{font-size:30px;letter-spacing:1px}
}
@media(max-width:600px){
  .default_content{padding-right:0}
}
@media(max-width:575px){
  .logo{width:140px;min-width:140px;max-width:140px}
  .right_icons_wrap .icon_div{width:30px}
  .banner_wrap.sub_banners .banner_content{padding-top:100px;padding-bottom:20px;min-height:300px}
  .popup-btn{padding:0 14px}
}
CSS;

        return $critical;
    }
}

if (!function_exists('ac_florals_optimize_html_buffer')) {
    /**
     * Optimize /florals/ HTML output:
     * 1. Strip dead WooCommerce/Booqable/Reviews/PopupMaker/RankMath/Emoji tags.
     * 2. Defer heavy interactive & third-party scripts until first user interaction (0ms TBT on load).
     * 3. Inject critical CSS and convert blocking stylesheets (bootstrap, theme, elementor, gforms)
     *    to non-render-blocking async loads (keeping Gravity Forms CSS deferred until interaction).
     * 4. Add missing explicit width/height and lazy loading on below-the-fold images.
     */
    function ac_florals_optimize_html_buffer($html)
    {
        if (!is_string($html) || strlen($html) < 500 || stripos($html, '<html') === false) {
            return $html;
        }

        // Respect admin bar views: skip stripping wpadminbar assets if admin bar is rendered.
        $has_admin_bar = strpos($html, 'id="wpadminbar"') !== false || strpos($html, "id='wpadminbar'") !== false;

        // 1. Remove dead <link> preloads & blocking WooCommerce / Booqable / Reviews / BunnyFonts stylesheets.
        $html = preg_replace(
            '#<link\b[^>]*\bhref=["\'][^"\']*(?:business-reviews-bundle|woocommerce|rank-math|font-awesome|fonts\.bunny\.net|cdn2\.booqable\.com|wp-includes/css/dist/block-library)[^"\']*["\'][^>]*/?>\s*#i',
            '',
            $html
        );

        // 2. Remove dead inline <style> blocks (emoji, block library, woocommerce inline) unless empty.
        $html = preg_replace(
            '#<style\b[^>]*\bid=["\'](?:wp-emoji-styles-inline-css|woocommerce-inline-inline-css)["\'][^>]*>.*?</style>\s*#is',
            '',
            $html
        );

        // 3. Defer Gravity Forms stylesheets until interaction; convert remaining blocking stylesheets to non-blocking async load.
        $deferred_css = array();
        $html = preg_replace_callback(
            '#<link\b[^>]*\brel=["\']stylesheet["\'][^>]*>#i',
            static function ($m) use (&$deferred_css, $has_admin_bar) {
                $tag = $m[0];
                if ($has_admin_bar && (strpos($tag, 'admin-bar') !== false || strpos($tag, 'dashicons') !== false || strpos($tag, 'wpcode-admin-bar') !== false)) {
                    return $tag;
                }
                if (preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $hm)) {
                    $href = html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8');
                    $id = '';
                    if (preg_match('/\bid=["\']([^"\']+)["\']/i', $tag, $im)) {
                        $id = $im[1];
                    }
                    // Gravity Forms CSS is 578KB+ and only used inside the hidden "Consult Our Experts" modal.
                    if (strpos($href, 'gravityforms') !== false || strpos($id, 'gravity_forms') !== false) {
                        $deferred_css[] = array('id' => $id, 'href' => $href);
                        return '';
                    }
                    // Already async.
                    if (strpos($tag, 'media="print"') !== false || strpos($tag, "media='print'") !== false) {
                        return $tag;
                    }
                    $async_tag = preg_replace('/\bmedia=(["\']).*?\1/i', '', $tag);
                    $async_tag = rtrim(substr($async_tag, 0, -1), '/') . ' media="print" onload="this.media=\'all\'">';
                    return $async_tag . '<noscript>' . $tag . '</noscript>';
                }
                return $tag;
            },
            $html
        );

        // 4. Process <script> tags: completely block dead plugin/Booqable/Emoji scripts, and delay interactive/tracking scripts.
        $delayed_scripts = array();
        $html = preg_replace_callback(
            '#<script\b([^>]*)>(.*?)</script>#is',
            static function ($m) use (&$delayed_scripts, $has_admin_bar) {
                $full = $m[0];
                $attrs = $m[1];
                $body = $m[2];

                // Never touch ld+json schema, template scripts, or ac-critical-fonts-guard.
                if (
                    stripos($attrs, 'application/ld+json') !== false ||
                    stripos($attrs, 'application/json') !== false ||
                    stripos($attrs, 'text/template') !== false ||
                    stripos($attrs, 'ac-critical-fonts-guard') !== false ||
                    stripos($attrs, 'bv-exclude') !== false
                ) {
                    return $full;
                }

                $id = '';
                if (preg_match('/\bid=["\']([^"\']+)["\']/i', $attrs, $im)) {
                    $id = $im[1];
                }
                $src = '';
                if (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $attrs, $sm)) {
                    $src = html_entity_decode($sm[1], ENT_QUOTES, 'UTF-8');
                }

                if ($has_admin_bar && (
                    strpos($id, 'admin-bar') !== false ||
                    strpos($src, 'admin-bar') !== false ||
                    strpos($id, 'wpcode-admin-bar') !== false ||
                    strpos($id, 'elementor-admin-bar') !== false ||
                    strpos($body, 'wpcode_admin_bar_info') !== false
                )) {
                    return $full;
                }

                // Keep tiny inline header no-banner removal and Elementor lazy background observer intact immediately.
                if ($src === '' && (
                    strpos($body, "querySelector('header').classList.remove('no-banner')") !== false ||
                    strpos($body, 'lazyloadRunObserver') !== false ||
                    strpos($body, 'home_page_url') !== false
                )) {
                    return $full;
                }

                // A. Block completely unnecessary scripts on /florals/.
                $dead_src_patterns = array(
                    'booqable.com',
                    'booqable-delivery-plugin',
                    '/woocommerce/',
                    'mailchimp-for-woocommerce',
                    'business-reviews-bundle',
                    'popup-maker',
                    '/pum/',
                    'seo-by-rank-math',
                    'v4-shims',
                    'wp-emoji-release',
                );
                foreach ($dead_src_patterns as $pat) {
                    if ($src !== '' && strpos($src, $pat) !== false) {
                        return '';
                    }
                }
                $dead_id_list = array(
                    'wc-no-js',
                    'wc-add-to-cart-js-extra',
                    'woocommerce-js-extra',
                    'brb-public-main-js-js-extra',
                    'popup-maker-site-js-extra',
                    'popup-maker-global-vars',
                    'pum-notifications-marker-bootstrap',
                    'mailchimp-woocommerce-js-extra',
                    'wc-order-attribution-js-extra',
                    'rank-math-json',
                    'wp-emoji-settings',
                );
                if ($id !== '' && in_array($id, $dead_id_list, true)) {
                    return '';
                }
                if ($src === '' && (
                    strpos($body, 'booqableOptions') !== false ||
                    strpos($body, 'bq-unavailable') !== false ||
                    strpos($body, 'wt-related-products') !== false ||
                    strpos($body, 'wp-emoji-settings') !== false ||
                    strpos($body, 'woocommerce-no-js') !== false ||
                    strpos($body, 'Booqable wording overrides') !== false
                )) {
                    return '';
                }

                $type = '';
                if (preg_match('/\btype=["\']([^"\']+)["\']/i', $attrs, $tm)) {
                    $type = $tm[1];
                }
                // B. Defer all remaining heavy scripts (Gravity Forms, reCAPTCHA, LeadConnector chat,
                // GTM/Clarity/OAIQ/CallRail, Bootstrap bundle, jQuery, Elementor frontend, FiboSearch, custom.js)
                // until first real user interaction so TBT = 0ms on initial PageSpeed load.
                $delayed_scripts[] = array(
                    'id'   => $id,
                    'src'  => $src,
                    'type' => $type,
                    'body' => $src === '' ? $body : '',
                );
                return '';
            },
            $html
        );

        // 5. Fix missing image dimensions & lazy-load below-the-fold images.
        $dim_map = array(
            'logo.svg'                    => 'width="304" height="170"',
            'search-icon.svg'             => 'width="19" height="19"',
            'White-e1748923482882.png'    => 'width="303" height="170" loading="lazy"',
            'facebook.svg'                => 'width="26" height="26" loading="lazy"',
            'instagram.svg'               => 'width="26" height="26" loading="lazy"',
            'phone-icon.svg'              => 'width="44" height="44" loading="lazy"',
            'Earth-icon.svg'              => 'width="44" height="44" loading="lazy"',
            'msg-icon.svg'                => 'width="22" height="22"',
            'cross-icon.svg'              => 'width="22" height="22"',
            'apng-to-avif-converter-2.avif' => 'loading="lazy" decoding="async"',
            'apng-to-avif-converter-3.avif' => 'loading="lazy" decoding="async"',
        );
        $html = preg_replace_callback(
            '#<img\b[^>]*>#i',
            static function ($m) use ($dim_map) {
                $img = $m[0];
                foreach ($dim_map as $needle => $extra) {
                    if (strpos($img, $needle) !== false) {
                        $attrs_to_add = '';
                        if (strpos($extra, 'width=') !== false && stripos($img, 'width=') === false) {
                            if (preg_match('/width="(\d+)"\s+height="(\d+)"/', $extra, $dm)) {
                                $attrs_to_add .= ' width="' . $dm[1] . '" height="' . $dm[2] . '"';
                            }
                        }
                        if (strpos($extra, 'loading="lazy"') !== false && stripos($img, 'loading=') === false) {
                            $attrs_to_add .= ' loading="lazy"';
                        }
                        if (strpos($extra, 'decoding=') !== false && stripos($img, 'decoding=') === false) {
                            $attrs_to_add .= ' decoding="async"';
                        }
                        if ($attrs_to_add !== '') {
                            return rtrim(substr($img, 0, -1), '/') . $attrs_to_add . '>';
                        }
                    }
                }
                return $img;
            },
            $html
        );

        // 6. Inject critical inline CSS right after <head> so theme stylesheets keep higher cascade order once loaded.
        $critical_css = ac_florals_get_critical_css();
        $head_style = '<style id="ac-florals-critical" type="text/css" bv-exclude="true">' . $critical_css . '</style>';
        if (preg_match('#<head\b[^>]*>#i', $html)) {
            $html = preg_replace('#(<head\b[^>]*>)#i', "$1\n" . $head_style, $html, 1);
        } elseif (stripos($html, '</head>') !== false) {
            $html = preg_replace('#</head>#i', $head_style . "\n</head>", $html, 1);
        }

        // 7. Inject compact interaction-based loader before </body> to run delayed CSS/JS seamlessly
        // when a human interacts (tap, scroll, key, mousemove, or clicking modal/menu/search).
        if (!empty($delayed_scripts) || !empty($deferred_css)) {
            $payload = wp_json_encode(array(
                'css'     => $deferred_css,
                'scripts' => $delayed_scripts,
            ));
            $loader = <<<HTML
<script id="ac-florals-delay-loader" data-cfasync="false" bv-exclude="true">
(function () {
    var payload = {$payload};
    var started = false;
    var pendingTarget = null;
    var events = ['pointerdown', 'touchstart', 'keydown', 'wheel', 'scroll', 'mousemove'];

    function loadScriptItem(item, done) {
        var s = document.createElement('script');
        if (item.id) { s.id = item.id; }
        if (item.type) { s.type = item.type; }
        if (item.src) {
            s.src = item.src;
            s.async = false;
            s.onload = done;
            s.onerror = done;
            document.body.appendChild(s);
        } else {
            var code = item.body || '';
            try {
                // Validate classic inline script syntax before appending so malformed theme tags do not halt the queue.
                if (!item.type || item.type.toLowerCase().indexOf('javascript') !== -1) {
                    new Function(code);
                }
                s.text = code;
                document.body.appendChild(s);
            } catch (e) {}
            done();
        }
    }

    function runAllDelayed() {
        if (started) { return; }
        started = true;
        for (var i = 0; i < events.length; i++) {
            window.removeEventListener(events[i], onInteract, true);
        }

        // Load deferred Gravity Forms / modal stylesheets.
        if (payload.css && payload.css.length) {
            for (var c = 0; c < payload.css.length; c++) {
                var link = document.createElement('link');
                link.rel = 'stylesheet';
                if (payload.css[c].id) { link.id = payload.css[c].id; }
                link.href = payload.css[c].href;
                document.head.appendChild(link);
            }
        }

        var queue = (payload.scripts || []).slice();
        var idx = 0;
        function next() {
            if (idx >= queue.length) {
                try {
                    document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true }));
                    window.dispatchEvent(new Event('load'));
                } catch (err) {}
                if (pendingTarget && typeof pendingTarget.click === 'function') {
                    var target = pendingTarget;
                    pendingTarget = null;
                    setTimeout(function () {
                        target.click();
                    }, 50);
                }
                return;
            }
            var current = queue[idx++];
            loadScriptItem(current, next);
        }
        next();
    }

    function onInteract(e) {
        if (e && (e.type === 'pointerdown' || e.type === 'touchstart') && e.target && e.target.closest) {
            var interactive = e.target.closest('.popup-btn, .burger, [data-bs-toggle], .dgwt-wcas-search-wrapp');
            if (interactive) {
                pendingTarget = interactive;
            }
        }
        runAllDelayed();
    }

    for (var j = 0; j < events.length; j++) {
        window.addEventListener(events[j], onInteract, { capture: true, passive: true, once: true });
    }
})();
</script>
HTML;
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('#</body>#i', $loader . "\n</body>", $html, 1);
            } else {
                $html .= $loader;
            }
        }

        return $html;
    }
}
