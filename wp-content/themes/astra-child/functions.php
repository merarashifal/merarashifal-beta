<?php
// Enqueue parent and child theme styles
add_action( 'wp_enqueue_scripts', 'astra_child_enqueue_styles' );
function astra_child_enqueue_styles() {
    // Parent style
    wp_enqueue_style( 'astra-parent-style', get_template_directory_uri() . '/style.css' );

    // Child style (optional, if you want extra CSS file)
    wp_enqueue_style( 'astra-child-style', get_stylesheet_directory_uri() . '/style.css', array('astra-parent-style'), wp_get_theme()->get('Version') );
}

// Eliminate WordPress top admin bar completely on the frontend
add_filter('show_admin_bar', '__return_false');
add_action('get_header', function() {
    remove_action('wp_head', '_admin_bar_bump_cb');
});

// Load Homepage Placement & Content Manager
require_once get_stylesheet_directory() . '/inc/class-mr-homepage-manager.php';

// Load MeraRashifal Baby Name Astrological & Numerology Engine
require_once get_stylesheet_directory() . '/inc/class-mr-baby-astro-engine.php';
MR_Baby_Astro_Engine::instance();

// Load MeraRashifal Baby Name Deterministic Vedic Knowledge Base
require_once get_stylesheet_directory() . '/inc/class-mr-baby-vedic-kb.php';

// Load MeraRashifal Baby Name Gemini AI Prompt Service & Auto-Seeding Pipeline
require_once get_stylesheet_directory() . '/inc/class-mr-baby-gemini-service.php';

// Load MeraRashifal Baby Name 11-Section Template Renderer
require_once get_stylesheet_directory() . '/inc/class-mr-baby-template-renderer.php';
MR_Baby_Template_Renderer::init();

// Load MeraRashifal Baby Name Clean Religion Hubs, SEO & Sitemaps
require_once get_stylesheet_directory() . '/inc/class-mr-baby-seo-rewrites.php';
MR_Baby_SEO_Rewrites::instance();

// Ensure Reports Showcase shortcode engine is loaded
if (!class_exists('MR_Reports_Showcase') && file_exists(WP_PLUGIN_DIR . '/mr-subscription-reports/includes/class-mr-reports-showcase.php')) {
    require_once WP_PLUGIN_DIR . '/mr-subscription-reports/includes/class-mr-reports-showcase.php';
    add_action('init', ['MR_Reports_Showcase', 'init']);
}


/* ==============================================================================
   SECURITY HARDENING: REST API USER ENUMERATION & VERSION CONCEALMENT
   ============================================================================== */

// Block REST API user listing for unauthenticated requests
add_filter('rest_endpoints', function($endpoints) {
    if (!is_user_logged_in()) {
        if (isset($endpoints['/wp/v2/users'])) {
            unset($endpoints['/wp/v2/users']);
        }
        if (isset($endpoints['/wp/v2/users/(?P<id>[\d]+)'])) {
            unset($endpoints['/wp/v2/users/(?P<id>[\d]+)']);
        }
    }
    return $endpoints;
});

// Conceal WordPress Version
remove_action('wp_head', 'wp_generator');
add_filter('the_generator', '__return_empty_string');

// Block author archive page redirection and show 404 or redirect to home
add_action('template_redirect', function() {
    if (is_author()) {
        wp_safe_redirect(home_url(), 301);
        exit;
    }
});

// Suppress default WordPress "Set your password" registration email for frontend/social customer signups
add_filter('wp_new_user_notification_email', function($email, $user, $blogname) {
    if (!is_admin() || ($user && in_array('subscriber', (array) $user->roles, true))) {
        return false;
    }
    return $email;
}, 99, 3);
remove_action('register_new_user', 'wp_send_new_user_notifications');

/* ==============================================================================
   PERFORMANCE: PRECONNECT, DEFER SCRIPTS, DEQUEUE UNUSED ASSETS & ADSENSE LOADER
   ============================================================================== */

// 1. Preconnect to Font & CDN Domains in <head>
add_action('wp_head', function() {
    ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://www.googletagmanager.com" crossorigin>
    <link rel="preconnect" href="https://stats.g.doubleclick.net" crossorigin>
    <link rel="preload" as="script" href="https://www.googletagmanager.com/gtag/js?id=GT-MQ7QJH8J">
    <link rel="dns-prefetch" href="https://pagead2.googlesyndication.com">
    <?php
}, 1);

// 2. Remove unnecessary jquery-migrate on frontend (saves 11 KB, zero console impact)
add_action('wp_default_scripts', function($scripts) {
    if (!is_admin() && isset($scripts->registered['jquery'])) {
        $scripts->registered['jquery']->deps = array_diff($scripts->registered['jquery']->deps, ['jquery-migrate']);
    }
});

// 3. Defer all non-critical Elementor, Astra & Plugin scripts to eliminate TBT
add_filter('script_loader_tag', function($tag, $handle, $src) {
    if (is_admin()) return $tag;

    // Never defer jQuery core, inline configs, or navigation menu controller (smartmenus)
    if ($handle === 'jquery' || $handle === 'jquery-core' || strpos($handle, 'smartmenus') !== false || strpos($src, 'smartmenus') !== false) {
        return $tag;
    }

    $defer_handles = [
        'elementor-frontend',
        'elementor-pro-frontend',
        'elementor-pro-elements-handlers',
        'elementor-pro-webpack-pro-runtime',
        'elementor-webpack-runtime',
        'wp-bottom-menu',
        'astra-theme-js',
        'mr-reports',
        'mr-reports-js',
        'mr-account',
        'mr-cookie-consent',
        'imagesloaded',
        'flatpickr',
        'google-maps-places',
        'global-city-autocomplete',
        'razorpay-checkout',
        'razorpay-checkout-js',
        'astroallapi-chat-sdk',
        'sbi_scripts',
        'sbi-scripts',
        'niyati-chat-js'
    ];

    if (in_array($handle, $defer_handles, true) || strpos($src, 'elementor') !== false) {
        if (strpos($tag, 'defer') === false && strpos($tag, 'async') === false) {
            $tag = str_replace('<script ', '<script defer ', $tag);
        }
    }

    return $tag;
}, 20, 3);

// 3b. Load non-critical floating/modal/icon stylesheets asynchronously so they do not block First Contentful Paint
add_filter('style_loader_tag', function($html, $handle, $href, $media) {
    if (is_admin()) return $html;

    $async_styles = [
        'mr-font-awesome',
        'niyati-chat-css',
        'mr-cookie-consent',
        'mr-reports-css',
        'mr-account-css',
        'elementor-icons-fa-brands',
        'elementor-icons-fa-solid',
        'elementor-icons-fa-regular',
        'elementor-icons-shared-0',
        'font-awesome-5-all',
    ];

    if (in_array($handle, $async_styles, true) && strpos($html, "media='print'") === false && strpos($html, 'media="print"') === false) {
        $async_tag = str_replace(
            ["media='all'", 'media="all"'],
            ["media='print' onload=\"this.media='all'\"", 'media="print" onload="this.media=\'all\'"'],
            $html
        );
        if ($async_tag !== $html) {
            return $async_tag . '<noscript>' . $html . '</noscript>';
        }
    }

    return $html;
}, 20, 4);

// 4. Dequeue Unused Styles & Duplicate Font Awesome on Front Page and Baby Names Landing Pages
add_action('wp_enqueue_scripts', function() {
    $req_uri = $_SERVER['REQUEST_URI'] ?? '';
    $is_baby_names = (strpos($req_uri, '/baby-names') !== false);
    if (is_front_page() || $is_baby_names) {
        // Dequeue Instagram Feed styles (not visible above the fold)
        wp_dequeue_style('sbi_styles');
        wp_dequeue_style('sbi-tokens-local');
        wp_dequeue_style('sb-elementor-shared-style');
        // Dequeue Flatpickr CSS (only needed on Kundli/calculator pages)
        wp_dequeue_style('flatpickr');
        // Dequeue duplicate FontAwesome from WP Bottom Menu (uses main FontAwesome)
        wp_dequeue_style('font-awesome-wpbm');
        // Dequeue unused Elementor Pro blockquote widget CSS
        wp_dequeue_style('hfe-widget-blockquote');
        // Dequeue Razorpay where no direct checkout occurs (saves 212 KB JS + checkout/public call)
        wp_dequeue_script('razorpay-checkout');
        wp_dequeue_script('razorpay-checkout-js');
        wp_dequeue_script('mr-razorpay-checkout');
    }
}, 9999);

// 5. Delay Google AdSense & Third-Party Trackers Until User Interaction
// Eliminates 1,500ms+ of Total Blocking Time (TBT) on Mobile
add_action('wp_footer', function() {
    if (is_admin()) return;
    ?>
    <script>
    (function() {
        var adsLoaded = false;
        function loadAdSense() {
            if (adsLoaded) return;
            adsLoaded = true;
            window.removeEventListener('scroll', loadAdSense, {passive:true});
            window.removeEventListener('touchstart', loadAdSense, {passive:true});
            window.removeEventListener('mousemove', loadAdSense, {passive:true});
            window.removeEventListener('keydown', loadAdSense, {passive:true});
            var s = document.createElement('script');
            s.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2729656633217680';
            s.async = true;
            s.crossOrigin = 'anonymous';
            document.head.appendChild(s);
        }
        window.addEventListener('scroll', loadAdSense, {passive:true, once:true});
        window.addEventListener('touchstart', loadAdSense, {passive:true, once:true});
        window.addEventListener('mousemove', loadAdSense, {passive:true, once:true});
        window.addEventListener('keydown', loadAdSense, {passive:true, once:true});
        setTimeout(loadAdSense, 3800);
    })();
    </script>
    <?php
}, 999);

// Optimize Above-The-Fold LCP Image & Smart Lazy-Loading for Below-The-Fold
add_filter('the_content', 'mr_optimize_images_and_lcp', 99);
add_filter('widget_text', 'mr_optimize_images_and_lcp', 99);
add_filter('elementor/frontend/the_content', 'mr_optimize_images_and_lcp', 99);

function mr_optimize_images_and_lcp($content) {
    if (is_admin() || empty($content)) {
        return $content;
    }

    $first_img = true;

    $content = preg_replace_callback('/<img\b([^>]+)>/i', function($matches) use (&$first_img) {
        $attrs = $matches[1];
        $is_lcp = false;

        // 1. Rewrite heavy full-sized Zodiac cards (~100KB each) to optimized 150x150 thumbnails (~8KB each)
        if (preg_match('/src=([\'"])([^\'"]*\/([a-zA-Z]+-?[cC]ropped))\.webp\1/i', $attrs, $zm)) {
            if (stripos($zm[2], '-150x150') === false && stripos($zm[2], '-300x300') === false) {
                $attrs = str_replace($zm[0], 'src=' . $zm[1] . $zm[2] . '-150x150.webp' . $zm[1], $attrs);
                if (stripos($attrs, 'width=') === false) {
                    $attrs .= ' width="150" height="150"';
                }
            }
        }

        // 2. Rewrite heavy full-sized Muhurat cards (~100KB each) to 150x150 thumbnails (~18KB each)
        if (preg_match('/src=([\'"])([^\'"]*\/([a-zA-Z\-]+-Muhurat))\.webp\1/i', $attrs, $mm)) {
            if (stripos($mm[2], '-150x150') === false && stripos($mm[2], '-300x300') === false) {
                $attrs = str_replace($mm[0], 'src=' . $mm[1] . $mm[2] . '-150x150.webp' . $mm[1], $attrs);
                if (stripos($attrs, 'width=') === false) {
                    $attrs .= ' width="150" height="150"';
                }
            }
        }

        // 3. Rewrite header logo PNG (189KB) to WebP (51KB)
        if (stripos($attrs, 'logo_for_webstie_2_-_Cropped-removebg-preview-1.png') !== false) {
            $attrs = str_replace('logo_for_webstie_2_-_Cropped-removebg-preview-1.png', 'logo_for_webstie_2_-_Cropped-removebg-preview-1.webp', $attrs);
        }

        // Auto-inject missing width and height for common aspect ratios if missing
        if (stripos($attrs, 'width=') === false && stripos($attrs, 'height=') === false) {
            if (preg_match('/src=[\'"][^\'"]*300x300[^\'"]*[\'"]/i', $attrs)) {
                $attrs .= ' width="300" height="300"';
            } elseif (preg_match('/src=[\'"][^\'"]*150x150[^\'"]*[\'"]/i', $attrs)) {
                $attrs .= ' width="150" height="150"';
            }
        }

        // Identify the above-the-fold hero banner
        if ($first_img || stripos($attrs, 'ea-rashifal') !== false || stripos($attrs, 'final banner') !== false || stripos($attrs, 'logo') !== false) {
            $is_lcp = true;
            $first_img = false;
        }

        if ($is_lcp) {
            // LCP Hero Banner must NEVER be lazy loaded - must load eager with high priority
            $attrs = preg_replace('/\bloading=[\'"][^\'"]*[\'"]/i', '', $attrs);
            return '<img fetchpriority="high" loading="eager" decoding="async" ' . trim($attrs) . '>';
        }

        // Below-the-fold images: apply loading="lazy" if not present
        if (stripos($attrs, 'loading=') === false) {
            return '<img loading="lazy" decoding="async" ' . trim($attrs) . '>';
        }

        return '<img ' . trim($attrs) . '>';
    }, $content);

    return $content;
}

/* ==============================================================================
   ACCESSIBILITY ENHANCEMENTS (WCAG AA & LIGHTHOUSE 95+)
   ============================================================================== */

add_action('wp_footer', function() {
    if (is_admin()) return;
    ?>
    <script>
    (function(){
        function enhanceA11y(){
            // 1. Ensure primary content has main landmark
            var primary = document.getElementById('primary');
            if (primary && !primary.getAttribute('role') && !document.querySelector('main')) {
                primary.setAttribute('role', 'main');
            }
            // 2. Form Inputs aria-labels
            var dob = document.getElementById('input1') || document.querySelector('.input-dob');
            if (dob && !dob.getAttribute('aria-label')) dob.setAttribute('aria-label', 'Date of Birth');

            var tob = document.getElementById('input4') || document.querySelector('.input-tob');
            if (tob && !tob.getAttribute('aria-label')) tob.setAttribute('aria-label', 'Time of Birth');

            var city = document.querySelector('input.js-city-autocomplete, input[data-places="city"]');
            if (city && !city.getAttribute('aria-label')) city.setAttribute('aria-label', 'Birth City or Location');

            // 3. Select fields
            var selects = {
                'alphabet': 'Select Starting Alphabet',
                'gender': 'Select Gender',
                'religion': 'Select Religion',
                'rashi': 'Select Rashi or Zodiac Sign'
            };
            Object.keys(selects).forEach(function(name){
                var el = document.querySelector('select[name="' + name + '"]');
                if (el && !el.getAttribute('aria-label')) {
                    el.setAttribute('aria-label', selects[name]);
                }
            });

            // 4. Image links without discernible text
            document.querySelectorAll('a img').forEach(function(img){
                var a = img.closest('a');
                if (a && !a.getAttribute('aria-label') && !a.innerText.trim()) {
                    var alt = img.getAttribute('alt') || img.getAttribute('title') || 'Astrology Report or Service';
                    a.setAttribute('aria-label', alt);
                }
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', enhanceA11y);
        } else {
            enhanceA11y();
        }
    })();
    </script>
    <style>
    /* WCAG AA Color Contrast Adjustments for Gold/Amber Text on Light Backgrounds */
    .text-amber-500, .text-yellow-500, [class*="badge-gold"], .mr-rsc-badge-discount {
        color: #92400e !important;
    }
    </style>
    <?php
}, 99);

/* ==============================================================================
   SEO & INDEXING ENGINE: CANONICAL HARDENING & PARAMETER URL CONTROLS
   Fixes GSC Crawl Waste (274,908 URLs) & Canonical Issues (46,069 URLs)
   ============================================================================== */

// 1. Identify if current request has crawl-waste / filter query parameters
function mr_is_filter_or_parameter_request() {
    $filter_params = [
        'religion', 'rashi', 'nakshatra', 'f_year', 'f_month', 'f_lang',
        'sort', 'filter', 'gender', 'order', 'orderby', 'view'
    ];
    foreach ($filter_params as $param) {
        if (!empty($_GET[$param])) {
            return true;
        }
    }
    return false;
}

// 2. Enforce 'noindex, follow' on all filter/parameter queries
add_filter('wpseo_robots', function($robots) {
    if (mr_is_filter_or_parameter_request()) {
        return 'noindex, follow';
    }
    return $robots;
}, 9999);

add_action('wp_head', function() {
    if (mr_is_filter_or_parameter_request()) {
        if (!defined('WPSEO_VERSION')) {
            echo '<meta name="robots" content="noindex, follow" />' . "\n";
        }
    }
}, 1);

// 3. Strict Canonical URL Sanitization (Strip all parameters & ensure self-canonical)
add_filter('wpseo_canonical', 'mr_sanitize_canonical_url', 9999);
add_filter('get_canonical_url', 'mr_sanitize_canonical_url', 9999);

function mr_sanitize_canonical_url($canonical) {
    if (empty($canonical)) {
        return $canonical;
    }

    $req_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $req_path = parse_url($req_uri, PHP_URL_PATH) ?: '/';

    // If request is a clean baby names religion or gender route (e.g. /baby-names/hindu/), enforce self-referential canonical
    if (preg_match('#^/baby-names/(hindu|muslim|christian|sikh)(?:/.*)?$#i', $req_path)) {
        $clean_canonical = 'https://merarashifal.com' . rtrim($req_path, '/') . '/';
        return $clean_canonical;
    }

    // Strip query string completely
    $parsed = parse_url($canonical);
    $path = $parsed['path'] ?? '/';
    // Ensure trailing slash for directory style URLs
    if (pathinfo($path, PATHINFO_EXTENSION) === '' && substr($path, -1) !== '/') {
        $path .= '/';
    }
    // Reconstruct clean canonical with HTTPS
    $clean_canonical = 'https://merarashifal.com' . $path;
    return $clean_canonical;
}

// 4. Schema.org Structured Data (Organization, WebSite & Breadcrumbs)
add_action('wp_head', function() {
    if (is_admin()) return;

    $home_url = home_url('/');
    
    // WebSite & Organization Schema on Homepage (skip if Yoast SEO already outputs it to avoid duplicate schema)
    if (is_front_page() && !defined('WPSEO_VERSION')) {
        $org_schema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $home_url . '#organization',
                    'name' => 'MeraRashifal',
                    'url' => $home_url,
                    'logo' => [
                        '@type' => 'ImageObject',
                        '@id' => $home_url . '#logo',
                        'url' => 'https://merarashifal.com/wp-content/themes/astra-child/assets/merarashifal-logo.png',
                        'caption' => 'MeraRashifal - Authentic Vedic Astrology'
                    ]
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $home_url . '#website',
                    'url' => $home_url,
                    'name' => 'MeraRashifal',
                    'publisher' => ['@id' => $home_url . '#organization'],
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => $home_url . '?s={search_term_string}',
                        'query-input' => 'required name=search_term_string'
                    ]
                ]
            ]
        ];
        echo '<script type="application/ld+json">' . json_encode($org_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    }

    // BreadcrumbList Schema on Baby Names, Horoscope, Panchang
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uri, '/baby-names/') !== false || strpos($uri, '/horoscope/') !== false || strpos($uri, '/panchang/') !== false) {
        $clean_path = trim(parse_url($uri, PHP_URL_PATH), '/');
        if (!empty($clean_path)) {
            $parts = array_filter(explode('/', $clean_path));
            $items = [];
            $current_path = $home_url;
            $items[] = [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Home',
                'item' => $home_url
            ];
            $pos = 2;
            foreach ($parts as $part) {
                $current_path .= $part . '/';
                $items[] = [
                    '@type' => 'ListItem',
                    'position' => $pos++,
                    'name' => ucwords(str_replace(['-', '_'], ' ', urldecode($part))),
                    'item' => $current_path
                ];
            }
            $breadcrumb_schema = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => $items
            ];
            echo '<script type="application/ld+json">' . json_encode($breadcrumb_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
        }
    }
}, 20);

// 5. Dynamic Horoscope, Panchang & Core Page Title Optimization (Strictly Under 60 Chars)
add_filter('wpseo_title', 'mr_optimize_seo_titles', 99999);
add_filter('pre_get_document_title', 'mr_optimize_seo_titles', 99999);
add_filter('wpseo_opengraph_title', 'mr_optimize_seo_titles', 99999);
add_filter('wpseo_twitter_title', 'mr_optimize_seo_titles', 99999);

function mr_optimize_seo_titles($title) {
    if (is_admin()) return $title;

    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = trim(parse_url($uri, PHP_URL_PATH) ?: '', '/');
    $dt = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    $today_en = $dt->format('d M Y');

    if (is_front_page()) {
        return "Aaj Ka Rashifal ({$today_en}) | Panchang - MeraRashifal";
    }

    if (strpos($uri, '/panchang') !== false) {
        if (strpos($uri, '/tithi') !== false) {
            return "Today's Tithi ({$today_en}) | Shubh Muhurat - MeraRashifal";
        } elseif (strpos($uri, '/rahukaal') !== false) {
            return "Rahu Kaal Today ({$today_en}) | Exact Timing - MeraRashifal";
        } elseif (strpos($uri, '/nakshatra') !== false) {
            return "Today's Nakshatra ({$today_en}) | Star Timing - MeraRashifal";
        } elseif (strpos($uri, '/choghadiya') !== false) {
            return "Aaj Ka Choghadiya ({$today_en}) | Muhurat - MeraRashifal";
        } elseif (strpos($uri, '/abhijit') !== false) {
            return "Abhijit Muhurat Today ({$today_en}) | Timing - MeraRashifal";
        }
        return "Aaj Ka Panchang ({$today_en}) | Today Tithi - MeraRashifal";
    }

    $title_map = [
        'horoscope' => 'Aaj Ka Rashifal: Today Horoscope (दैनिक राशिफल) - MeraRashifal',
        'dasha' => 'Dasha Calculator: Accurate Vedic Timing | MeraRashifal',
        'compatibility-check' => 'Kundali Matchmaking: Sun Sign Matching - MeraRashifal',
        'daily-choghadiya-muhurat' => 'Aaj Ka Choghadiya: Daily Shubh Muhurat - MeraRashifal',
        'year-horoscope' => 'Yearly Horoscope: Accurate Annual Forecast - MeraRashifal',
        'yearly-horoscope-prediction' => 'Yearly Horoscope Predictions (वार्षिक राशिफल) - MeraRashifal',
        'dosh' => 'Kundali Dosh Check Free | Remedies - MeraRashifal',
        'exam' => 'Exam Astrology Hub | Study Remedies - MeraRashifal',
        'about-us' => 'About Us | Vedic Astrology Portal - MeraRashifal',
        'palm-reading' => 'AI Palm Reading & Hast Rekha Scan | MeraRashifal',
        'pricing' => 'Pricing: Vedic Reports & Niyati AI Plans | MeraRashifal',
        'reports' => 'Personalized Vedic Astrology Reports | MeraRashifal',
        'reports/janam-kundali-master-report' => 'Janam Kundali & 16 Shodashvarga Report | MeraRashifal',
        'reports/dasha-timing-report' => 'Vedic Dasha Life Timing Report | MeraRashifal',
        'reports/kundali-dosh-report' => 'Kundali Dosh & Remedial Audit Report | MeraRashifal',
        'reports/kundali-and-gun-matching-report' => 'Kundali Matching & 36 Gun Milan Report | MeraRashifal',
        'reports/numerology-report' => 'Master Numerology & Lo Shu Grid Report | MeraRashifal',
        'reports/monthly-horoscope-report' => 'Monthly Horoscope & Transit Report | MeraRashifal',
        'reports/yearly-horoscope-report' => 'Yearly Horoscope Master Report | MeraRashifal',
        'reports/yearly-horoscope-snapshot-report' => 'Yearly Horoscope Snapshot Report | MeraRashifal',
        'reports/palm-reading-report' => 'Hast Rekha & Palmistry Analysis Report | MeraRashifal',
        'ask-niyati' => 'Ask Niyati | Online Vedic AI Astrologer - MeraRashifal',
        'baby-names' => 'Baby Names Finder: 10,000+ Vedic Names | MeraRashifal',
        'vivah-muhurat-2027' => 'Vivah Muhurat 2027 | Shubh Marriage Dates - MeraRashifal',
        'griha-pravesh-muhurat-2027' => 'Griha Pravesh Muhurat 2027 | Shubh Dates - MeraRashifal',
        'vehicle-property-purchase-muhurat-2027' => 'Vehicle & Property Muhurat 2027 | Dates - MeraRashifal',
        'remedies-astrological-emotional-sociological-solutions' => 'Vedic Astrology Remedies for Love & Career | MeraRashifal',
        'muhurat-dates' => 'Shubh Muhurat Dates 2026-2027 (शुभ मुहूर्त) | MeraRashifal',
        'talk-to-astrologer' => 'Talk to Vedic Astrologers Online | MeraRashifal',
        'cookie-policy' => 'Cookie Policy | MeraRashifal',
        'refund-policy' => 'Cancellation & Refund Policy | MeraRashifal',
        'terms-and-conditions' => 'Terms & Conditions | MeraRashifal',
        'privacy-policy' => 'Privacy Policy | MeraRashifal',
    ];

    if (isset($title_map[$path])) {
        return $title_map[$path];
    }

    return $title;
}

// 6. Meta Description & Social OG Description Overrides (120-155 Chars)
add_filter('wpseo_metadesc', 'mr_optimize_seo_descriptions', 99999);
add_filter('wpseo_opengraph_desc', 'mr_optimize_seo_descriptions', 99999);
add_filter('wpseo_twitter_description', 'mr_optimize_seo_descriptions', 99999);

function mr_optimize_seo_descriptions($desc) {
    if (is_admin()) return $desc;

    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/');
    $dt = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    $today_en = $dt->format('d M Y');

    if (is_front_page()) {
        return "Check Aaj Ka Rashifal ({$today_en}), Today's Drik Ganita Panchang, Shubh Muhurat, Free Kundali Matching, Dosh Check & Baby Names on MeraRashifal.";
    }

    if (strpos($path, 'panchang') === 0) {
        if (strpos($path, 'panchang/tithi') === 0) {
            return "Check Today's Tithi ({$today_en}) with exact Paksha, start and end timings in IST, Nakshatra, and auspicious Shubh Muhurat details on MeraRashifal.";
        } elseif (strpos($path, 'panchang/rahukaal') === 0) {
            return "Check Rahu Kaal Today ({$today_en}) with exact city-wise start and end timings in IST, Gulika Kaal, Yamagandam, and Abhijit Muhurat on MeraRashifal.";
        } elseif (strpos($path, 'panchang/nakshatra') === 0) {
            return "Check Today's Nakshatra ({$today_en}) with exact start and end timings, Pada, Rashi lord, and auspicious Vedic Muhurat guidance on MeraRashifal.";
        } elseif (strpos($path, 'panchang/choghadiya') === 0) {
            return "Check Aaj Ka Choghadiya ({$today_en}) for exact Day and Night Shubh, Labh, Amrit, Char & Rahu Kaal Muhurat timings in IST on MeraRashifal.";
        } elseif (strpos($path, 'panchang/abhijit') === 0) {
            return "Check Abhijit Muhurat Today ({$today_en}) with exact auspicious midday start and end timings in IST for new beginnings and important work.";
        }
        return "Check Aaj Ka Panchang ({$today_en}) with accurate Drik Ganita Tithi, Nakshatra, Yoga, Karana, Sunrise, Sunset, Rahu Kaal & Shubh Muhurat in IST.";
    }

    $desc_map = [
        'horoscope' => "Check Aaj Ka Rashifal ({$today_en}) for all 12 zodiac signs. Accurate daily horoscope predictions, lucky colors & Vedic insights.",
        'dasha' => 'Calculate your Vimshottari Mahadasha, Antardasha & Pratyantardasha periods online free with accurate Vedic planetary timing on MeraRashifal.',
        'daily-choghadiya-muhurat' => "Check today's Choghadiya Muhurat ({$today_en}). Exact day & night Shubh, Labh, Amrit & Rahu Kaal timings in IST.",
        'year-horoscope' => 'Read accurate Yearly Horoscope predictions for all 12 zodiac signs covering career, finance, love, health & key planetary transits online.',
        'yearly-horoscope-prediction' => 'Explore detailed Yearly Horoscope (Varshik Rashifal) predictions for every Rashi with Vedic remedies, lucky months, and transit insights.',
        'dosh' => 'Check Kundali Dosh online free at MeraRashifal. Get instant analysis for Mangal Dosh, Kaal Sarp, Pitra Dosh & effective Vedic remedies.',
        'compatibility-check' => 'Check your Sun Sign and Kundali compatibility in love, friendship & marriage. Free Vedic matchmaking insights on MeraRashifal.',
        'exam' => 'Empower exam preparation with Vedic astrology guidance. Explore zodiac study strategies, focus tips & remedies on MeraRashifal.',
        'about-us' => "Learn about MeraRashifal, India's trusted Vedic astrology portal combining Drik Ganita Panchang, Swiss Ephemeris Kundali & Niyati AI tools.",
        'palm-reading' => 'Try free AI Palm Reading (Hast Rekha) online at MeraRashifal. Scan your palm lines for career, marriage, wealth & Vedic palmistry insights.',
        'baby-names' => 'Explore 10,000+ Hindu, Muslim, Sikh & Christian baby names with authentic meanings, Rashi, Nakshatra & Vedic numerology insights online.',
        'reports' => 'Explore publication-grade Vedic astrology reports with Swiss Ephemeris accuracy: Janam Kundali, Yearly Horoscope, Dasha & Palmistry.',
        'reports/janam-kundali-master-report' => '26-page Janam Kundali report decoding all 16 Shodashvarga charts, Shadbala strength, Raj Yogas, Dosha audits & karmic insights.',
        'reports/dasha-timing-report' => '26-page life timing report decoding your Vimshottari Mahadasha, Antardasha & Pratyantardasha cycles for career, marriage & wealth.',
        'reports/kundali-dosh-report' => '20-page Vedic dosha audit covering Manglik, Kaal Sarp, Pitra Rin & Shani Sade Sati with Shastric Upayas and gemstone guidance.',
        'reports/kundali-and-gun-matching-report' => '24-page marriage audit: 36 Ashtakoot Gun Milan, Manglik balance, Bhakoot & Nadi dosha check, compatibility & remedial solutions.',
        'reports/numerology-report' => '22-page Sankhya Shastra report covering Lo Shu 3x3 grid, Life Path, Destiny & Soul Urge numbers, name alignment & 90-day roadmap.',
        'reports/monthly-horoscope-report' => '13-page monthly Vedic forecast tracking planetary transits through your natal Bhavas, auspicious dates & monthly remedies.',
        'reports/yearly-horoscope-report' => 'Get your personalized Yearly Horoscope Master Report with month-by-month transit forecasts, Dasha timelines, career, love & Vedic remedies.',
        'reports/yearly-horoscope-snapshot-report' => 'Order your concise Yearly Horoscope Snapshot Report covering key annual transits, lucky periods, challenges, and personalized Vedic Upay.',
        'reports/palm-reading-report' => '26-page Palmistry report with hand topography maps, Mount potency metrics, career velocity insights & authentic Vedic Upay.',
        'ask-niyati' => 'Consult Niyati, your 24/7 Vedic AI Astrologer. Get instant Kundli analysis, career predictions, marriage matching & satvik remedies.',
        'pricing' => 'Transparent pricing for MeraRashifal Vedic astrology reports from ₹99, bundle packs from ₹192 & Niyati AI chat tokens from ₹40.',
        'vivah-muhurat-2027' => 'Vivah Muhurat 2027: Find all auspicious Hindu marriage dates, Shubh Lagna, Tithi & Nakshatra timings for 2027 as per Drik Ganita Panchang.',
        'griha-pravesh-muhurat-2027' => 'Griha Pravesh Muhurat 2027: Discover all auspicious dates, Nakshatra, Tithi & Vedic puja timings for housewarming in 2027 on MeraRashifal.',
        'vehicle-property-purchase-muhurat-2027' => 'Vehicle & Property Muhurat 2027: Check the best auspicious dates, Nakshatra & Shubh timings to buy a new car, bike, home, or plot in 2027.',
        'remedies-astrological-emotional-sociological-solutions' => 'Discover authentic Vedic astrology remedies (Upay) for love, marriage, career, health & planetary doshas curated by experts on MeraRashifal.',
        'muhurat-dates' => 'Find auspicious Shubh Muhurat dates for 2026-2027 including Vivah, Griha Pravesh, Namkaran, Vehicle & Property purchase on MeraRashifal.',
        'talk-to-astrologer' => 'Consult verified Vedic astrologers online at MeraRashifal. Get personalized Kundli, career, marriage & Dasha guidance anytime.',
        'cookie-policy' => 'Learn how MeraRashifal uses cookies and similar technologies to enhance your browsing experience, analyze site traffic, and personalize astrology services.',
        'refund-policy' => 'Review the official cancellation and refund policy for personalized horoscope dossiers, astrology reports, and digital consultations on MeraRashifal.',
        'terms-and-conditions' => 'Read the terms and conditions governing the use of MeraRashifal.com services, astrological consultations, horoscope reports, and online tools.',
        'privacy-policy' => 'Discover how MeraRashifal collects, protects, and handles your personal information, birth details, and astrological data under the DPDP Act.',
    ];

    if (isset($desc_map[$path])) {
        return $desc_map[$path];
    }

    return $desc;
}

// 7. 301 Permanent Redirects for Zombie, Draft & Duplicate URLs (Consolidates Link Equity)
add_action('template_redirect', function() {
    if (is_admin()) return;

    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = parse_url($uri, PHP_URL_PATH) ?: '';
    $trimmed_path = rtrim($path, '/');

    // 1. Redirect /newhomepage/ to main homepage
    if ($trimmed_path === '/newhomepage') {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }

    // 2. Redirect /reports/landingpage/ to /reports/yearly-horoscope-report/
    if ($trimmed_path === '/reports/landingpage') {
        wp_safe_redirect(home_url('/reports/yearly-horoscope-report/'), 301);
        exit;
    }

    // 3. Consolidate compatibility: /matchmaking-compatibility-check/ -> /compatibility-check/
    if ($trimmed_path === '/matchmaking-compatibility-check') {
        wp_safe_redirect(home_url('/compatibility-check/'), 301);
        exit;
    }

    // 4. Consolidate refund policy: /cancellation-and-refund/ -> /refund-policy/
    if ($trimmed_path === '/cancellation-and-refund') {
        wp_safe_redirect(home_url('/refund-policy/'), 301);
        exit;
    }

    // 5. Consolidate yearly horoscope snapshot report: /yearly-horoscope-short-report/ -> /reports/yearly-horoscope-snapshot-report/
    if ($trimmed_path === '/yearly-horoscope-short-report') {
        wp_safe_redirect(home_url('/reports/yearly-horoscope-snapshot-report/'), 301);
        exit;
    }
}, 1);

// 8. Semantic Heading Normalizer: Guarantees Exactly One H1 Tag per Page
add_filter('the_content', 'mr_normalize_page_headings', 100);
add_filter('elementor/frontend/the_content', 'mr_normalize_page_headings', 100);

function mr_normalize_page_headings($content) {
    if (is_admin() || empty($content)) return $content;

    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/');

    // On /panchang/, convert secondary H1 ('📅 Daily Panchang') to H2
    if ($path === 'panchang') {
        $content = preg_replace('/<h1\b([^>]*)>(\s*(?:📅\s*)?Daily\s+Panchang\s*)<\/h1>/iu', '<h2$1>$2</h2>', $content);
    }

    // On /dasha/, convert secondary H1 ('Kundali Dasha Check') to H2
    if ($path === 'dasha') {
        $content = preg_replace('/<h1\b([^>]*)>(\s*Kundali\s+Dasha\s+Check\s*)<\/h1>/iu', '<h2$1>$2</h2>', $content);
    }

    // On remedies page, convert secondary Hindi H1 to H2
    if (strpos($path, 'remedies') !== false) {
        $content = preg_replace('/<h1\b([^>]*)>(\s*समस्त\s+जीवन\s+समस्याओं\s+के\s+अचूक\s+समाधान\s*)<\/h1>/iu', '<h2$1>$2</h2>', $content);
    }

    // On pages with duplicate H1s, keep only the first H1 and convert subsequent H1s to H2
    if (in_array($path, ['refund-policy', 'cookie-policy', 'talk-to-astrologer', 'remedies-astrological-emotional-sociological-solutions'], true)) {
        $count = 0;
        $content = preg_replace_callback('/<h1\b([^>]*)>(.*?)<\/h1>/is', function($m) use (&$count) {
            $count++;
            if ($count > 1) {
                return '<h2' . $m[1] . '>' . $m[2] . '</h2>';
            }
            return $m[0];
        }, $content);
    }

    // On legal pages missing an H1, promote the first H2 (or prepend a clean H1)
    if (in_array($path, ['privacy-policy', 'terms-and-conditions'], true) && stripos($content, '<h1') === false) {
        if (preg_match('/<h2\b([^>]*)>(.*?)<\/h2>/is', $content)) {
            $content = preg_replace('/<h2\b([^>]*)>(.*?)<\/h2>/is', '<h1$1>$2</h1>', $content, 1);
        } else {
            $h1_title = ($path === 'privacy-policy') ? 'Privacy Policy' : 'Terms & Conditions';
            $content = '<h1>' . esc_html($h1_title) . '</h1>' . $content;
        }
    }

    return $content;
}

// 9. Contextual Internal Linking CTA Boxes (Step 2 Off-Page/Internal Authority Boost)
add_filter('the_content', 'mr_inject_contextual_ctas', 110);
add_filter('elementor/frontend/the_content', 'mr_inject_contextual_ctas', 110);

/**
 * Appends a contextual related-tools callout box to core astrology tool pages
 * so internal link equity flows from high-traffic daily pages to key tools and reports.
 */
function mr_inject_contextual_ctas($content) {
    if (is_admin() || empty($content) || strpos($content, 'mr-contextual-cta') !== false) {
        return $content;
    }

    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/');
    $cta_data = null;

    if ($path === 'horoscope' || strpos($path, 'rashifal') !== false) {
        $cta_data = [
            'heading' => 'Explore Deeper Vedic Insights',
            'desc'    => 'Go beyond daily sun signs with your exact planetary periods and compatibility analysis.',
            'links'   => [
                ['url' => '/dasha/', 'label' => 'Check Vimshottari Dasha →'],
                ['url' => '/compatibility-check/', 'label' => 'Free Matchmaking Check →'],
            ],
        ];
    } elseif ($path === 'panchang' || strpos($path, 'panchang/') === 0) {
        $cta_data = [
            'heading' => 'Plan Your Auspicious Timings',
            'desc'    => 'Check today\'s hour-by-hour Choghadiya slots or browse upcoming auspicious dates for 2027.',
            'links'   => [
                ['url' => '/daily-choghadiya-muhurat/', 'label' => 'Today\'s Choghadiya Muhurat →'],
                ['url' => '/muhurat-dates/', 'label' => '2027 Shubh Muhurat Calendar →'],
            ],
        ];
    } elseif ($path === 'compatibility-check') {
        $cta_data = [
            'heading' => 'Want a Complete Year-Ahead Forecast?',
            'desc'    => 'Pair your compatibility check with a personalized yearly horoscope report and planetary Dasha timeline.',
            'links'   => [
                ['url' => '/reports/yearly-horoscope-report/', 'label' => 'Yearly Horoscope Report →'],
                ['url' => '/dasha/', 'label' => 'Check Dasha Periods →'],
            ],
        ];
    }

    if (!$cta_data) {
        return $content;
    }

    $buttons_html = '';
    foreach ($cta_data['links'] as $link) {
        $buttons_html .= sprintf(
            '<a href="%s" style="display:inline-block;padding:10px 18px;background:#b45309;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;font-size:14px;">%s</a>',
            esc_url(home_url($link['url'])),
            esc_html($link['label'])
        );
    }

    $box_html = sprintf(
        '<div class="mr-contextual-cta" style="margin:28px 0 12px;padding:20px 24px;background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:8px;">'
        . '<p style="margin:0 0 6px;font-size:17px;font-weight:700;color:#78350f;">%s</p>'
        . '<p style="margin:0 0 14px;font-size:14px;color:#451a03;line-height:1.5;">%s</p>'
        . '<div style="display:flex;flex-wrap:wrap;gap:10px;">%s</div>'
        . '</div>',
        esc_html($cta_data['heading']),
        esc_html($cta_data['desc']),
        $buttons_html
    );

    return $content . $box_html;
}

/* ==============================================================================
   SOCIAL MEDIA OPEN GRAPH & TWITTER CARD PREVIEW ENGINE
   Guarantees crisp, rich link previews on WhatsApp, Facebook, LinkedIn, X, Telegram
   ============================================================================== */

function mr_get_contextual_og_image() {
    $theme_og_base = 'https://merarashifal.com/wp-content/themes/astra-child/assets/og-images/';
    $uri = $_SERVER['REQUEST_URI'] ?? '';

    // 1. Homepage
    if (is_front_page()) {
        return $theme_og_base . 'og-default-main.jpg?v=2';
    }

    // 2. Horoscope / Sun Sign pages (/horoscope/, /aaj-ka-rashifal/, /zodiac/)
    if (strpos($uri, '/horoscope') !== false || strpos($uri, '/rashifal') !== false) {
        return $theme_og_base . 'og-horoscope-main.jpg?v=2';
    }

    // 3. Panchang & Muhurat pages (/panchang/, /choghadiya/, /tithi/, /rahukaal/, /muhurat/)
    if (strpos($uri, '/panchang') !== false || strpos($uri, '/choghadiya') !== false || strpos($uri, '/muhurat') !== false || strpos($uri, '/tithi') !== false || strpos($uri, '/rahukaal') !== false) {
        return $theme_og_base . 'og-panchang-main.jpg?v=2';
    }

    // 4. Kundali, Gun Milan, Dasha & Dosh pages (/kundli/, /dasha/, /dosh/, /matching/)
    if (strpos($uri, '/kundli') !== false || strpos($uri, '/dasha') !== false || strpos($uri, '/dosh') !== false || strpos($uri, '/matching') !== false) {
        return $theme_og_base . 'og-kundli-dasha.jpg?v=2';
    }

    // 5. Baby Names (/baby-names/)
    if (strpos($uri, '/baby-names') !== false) {
        return $theme_og_base . 'og-baby-names.jpg?v=2';
    }

    // 6. Reports Store / Pricing (/reports/, /pricing/, /horoscope-report/)
    if (strpos($uri, '/reports') !== false || strpos($uri, '/pricing') !== false || strpos($uri, '/horoscope-report') !== false) {
        return $theme_og_base . 'og-reports-store.jpg?v=2';
    }

    // 7. Single Post: Use featured image ONLY if it is a valid JPEG/PNG
    if (is_singular('post')) {
        $thumb_id = get_post_thumbnail_id();
        if ($thumb_id) {
            $img_url = wp_get_attachment_url($thumb_id);
            if ($img_url && preg_match('/\.(jpe?g|png)$/i', $img_url)) {
                return $img_url;
            }
        }
    }

    // 8. Global Fallback
    return $theme_og_base . 'og-default-main.jpg?v=2';
}

// Override Yoast Open Graph Image with contextual 1.91:1 JPEG
add_filter('wpseo_opengraph_image', 'mr_get_contextual_og_image', 9999);
add_filter('wpseo_twitter_image', 'mr_get_contextual_og_image', 9999);

// Enforce image/jpeg mime type so WhatsApp/FB never read image/webp
add_filter('wpseo_opengraph_image_type', function() {
    return 'image/jpeg';
}, 9999);

// Enforce correct dimensions for 1024x536 card
add_filter('wpseo_opengraph_image_width', function() {
    return 1024;
}, 9999);

add_filter('wpseo_opengraph_image_height', function() {
    return 536;
}, 9999);

// Set social locale to Hindi/India for high priority on Indian WhatsApp/FB clients
add_filter('wpseo_locale', function() {
    return 'hi_IN';
}, 9999);

// Ensure og:image:secure_url is present in the first 1 KB of <head> for WhatsApp mobile
add_action('wp_head', function() {
    if (is_admin()) return;
    $og_img = mr_get_contextual_og_image();
    echo '<meta property="og:image:secure_url" content="' . esc_url($og_img) . '" />' . "\n";
}, 2);

/**
 * Safari & Mobile WebKit Navigation Helper:
 * Ensures dropdown menus open properly on touch/iPad/iPhone without prematurely triggering link navigation.
 */
add_action('wp_footer', function() {
    if (is_admin()) return;
    ?>
    <script id="mrf-safari-nav-helper">
    (function() {
        var isTouchDevice = ('ontouchstart' in window) || (navigator.maxTouchPoints > 0) || (window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        if (!isTouchDevice) return;

        document.addEventListener('DOMContentLoaded', function() {
            var parentItems = document.querySelectorAll('.elementor-nav-menu--main li.menu-item-has-children > a');
            
            parentItems.forEach(function(anchor) {
                var parentLi = anchor.parentElement;
                
                anchor.addEventListener('click', function(e) {
                    // Check if sub-menu is already visible/open
                    var isExpanded = parentLi.classList.contains('mrf-touch-open') || 
                                     anchor.getAttribute('aria-expanded') === 'true' ||
                                     parentLi.classList.contains('highlighted');

                    if (!isExpanded) {
                        e.preventDefault();
                        e.stopPropagation();

                        // Close sibling open menus
                        var siblings = parentLi.parentElement.querySelectorAll('li.mrf-touch-open');
                        siblings.forEach(function(sib) {
                            if (sib !== parentLi) {
                                sib.classList.remove('mrf-touch-open');
                                var sibSub = sib.querySelector('ul.sub-menu');
                                if (sibSub) sibSub.style.display = '';
                            }
                        });

                        parentLi.classList.add('mrf-touch-open');
                        anchor.setAttribute('aria-expanded', 'true');
                        
                        var subMenu = parentLi.querySelector('ul.sub-menu');
                        if (subMenu) {
                            subMenu.style.display = 'block';
                            subMenu.style.visibility = 'visible';
                            subMenu.style.opacity = '1';
                        }
                    }
                });
            });

            // Tap anywhere outside to close dropdowns
            document.addEventListener('click', function(e) {
                if (!e.target.closest('.menu-item-has-children')) {
                    document.querySelectorAll('li.mrf-touch-open').forEach(function(li) {
                        li.classList.remove('mrf-touch-open');
                        var sub = li.querySelector('ul.sub-menu');
                        if (sub && !li.classList.contains('highlighted')) {
                            sub.style.display = '';
                            sub.style.visibility = '';
                            sub.style.opacity = '';
                        }
                        var a = li.querySelector('a');
                        if (a) a.setAttribute('aria-expanded', 'false');
                    });
                }
            });

            // Universal Date & Time Picker Tap Trigger for Safari & WebKit
            // Allows tapping ANY part of the date/time input to open the native picker immediately
            document.addEventListener('click', function(e) {
                var target = e.target;
                if (target && target.matches && target.matches('input[type="date"], input[type="time"], input[type="datetime-local"]')) {
                    if (typeof target.showPicker === 'function') {
                        try {
                            target.showPicker();
                        } catch (err) {}
                    }
                }
            });

            // Set sensible birthdate limits if missing on DOB fields
            var dobInputs = document.querySelectorAll('input[type="date"][name*="dob"], input[type="date"][id*="dob"]');
            var todayStr = new Date().toISOString().split('T')[0];
            dobInputs.forEach(function(inp) {
                if (!inp.getAttribute('max')) {
                    inp.setAttribute('max', todayStr);
                }
                if (!inp.getAttribute('min')) {
                    inp.setAttribute('min', '1920-01-01');
                }
            });
            // Normalize any positive tabindex (> 0) injected by third-party datepickers (e.g. flatpickr-mobile)
            function normalizePositiveTabindex() {
                document.querySelectorAll('[tabindex]').forEach(function(el) {
                    var ti = parseInt(el.getAttribute('tabindex'), 10);
                    if (ti > 0) {
                        el.setAttribute('tabindex', '0');
                    }
                });
            }
            normalizePositiveTabindex();
            setTimeout(normalizePositiveTabindex, 500);
        });
    })();
    </script>
    <?php
}, 998);

// 10. Phase 1 Performance & Accessibility Stabilization (CLS, Logo Aspect Ratio, Emoji Sizing, Main Landmark)
add_action('wp_head', 'mr_phase1_critical_cls_and_a11y_css', 1);

/**
 * Outputs critical inline CSS early in <head> to prevent header/logo layout shifts,
 * enforce natural logo aspect ratio (539x252), and size WordPress emoji SVGs.
 */
function mr_phase1_critical_cls_and_a11y_css() {
    if (is_admin()) return;
    ?>
    <style id="mr-phase1-critical-css">
        #mr-global-loader { display: none !important; visibility: hidden !important; opacity: 0 !important; pointer-events: none !important; }
        header#masthead, header.hfe-site-header { min-height: 76px; }
        .hfe-retina-img { aspect-ratio: 539 / 252; height: auto !important; }
        img.emoji, img.wp-smiley { width: 1em !important; height: 1em !important; }
        header .elementor-nav-menu--main ul.sub-menu { display: none; }
        .af-super-grid { contain: layout style; }
        /* Put interactive Baby Names Finder above the 3-paragraph SEO intro on mobile/desktop */
        .page-id-3600 .elementor-element-21e3040 { display: flex; flex-direction: column; }
        .page-id-3600 .elementor-element-5901b7f { order: -1; }
        /* Keep floating chat launcher above #wp-bottom-menu on mobile */
        @media (max-width: 767px) {
            #astroallapi-chat-launcher, .astroallapi-floating-btn, [id*="astro-chat"][style*="position: fixed"] {
                bottom: 64px !important;
            }
        }
    </style>
    <?php
}

add_action('template_redirect', 'mr_phase1_start_html_buffer', 20);

/**
 * Starts a lightweight output buffer on public HTML pages to add missing <main> landmark,
 * explicit logo width/height attributes, and clean invalid ARIA listitem roles.
 */
function mr_phase1_start_html_buffer() {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_robots()) {
        return;
    }
    ob_start('mr_phase1_process_html_output');
}

function mr_phase1_process_html_output($html) {
    if (empty($html) || stripos($html, '<html') === false) {
        return $html;
    }

    // 0. Remove blocking full-screen preloader so First Contentful Paint is immediate
    $html = preg_replace('/<div\b[^>]*\bid=["\']?mr-global-loader["\']?[^>]*>.*?<\/div>/is', '', $html);

    // 0b. Hoist Google Tag (gtag.js + config) to the top of <head> so GA4 fires before heavy CSS/JS
    if (preg_match('/(<script\b[^>]*\bid=["\']?google_gtagjs-js["\']?[^>]*><\/script>\s*(?:<script\b[^>]*\bid=["\']?google_gtagjs-js-after["\']?[^>]*>.*?<\/script>)?)/is', $html, $gtag_match)) {
        $gtag_block = $gtag_match[1];
        $html = str_replace($gtag_block, '', $html);
        $html = preg_replace('/(<head\b[^>]*>)/i', '$1' . "\n" . $gtag_block, $html, 1);
    }

    // 0c. Defer synchronous Google Maps Places script so it never blocks HTML parsing
    $html = preg_replace('/<script(?![^>]*(?:\bdefer\b|\basync\b))([^>]*\bsrc=["\'][^"\']*maps\.googleapis\.com\/maps\/api\/js[^"\']*["\'][^>]*)>/i', '<script defer$1>', $html);

    // 1. Guarantee a main landmark if the active template lacks <main>
    if (stripos($html, '<main') === false && strpos($html, 'id="content"') !== false) {
        $html = preg_replace('/<div\s+id="content"\s+class="site-content"/i', '<div id="content" class="site-content" role="main"', $html, 1);
    } elseif (stripos($html, '<main') === false && strpos($html, 'id=content') !== false) {
        $html = preg_replace('/<div\s+id=content\s+class=site-content/i', '<div id=content class=site-content role="main"', $html, 1);
    }

    // 2. Ensure header retina logo has explicit intrinsic dimensions (539x252) to prevent CLS
    $html = preg_replace_callback('/<img\b[^>]*class="[^"]*hfe-retina-img[^"]*"[^>]*>/i', function($m) {
        $tag = $m[0];
        if (stripos($tag, 'width=') === false && stripos($tag, 'height=') === false) {
            $tag = preg_replace('/<img\b/i', '<img width="539" height="252"', $tag, 1);
        }
        return $tag;
    }, $html);

    // 3. Remove mismatched role="list" / role="listitem" on Elementor post grids (<article> inside <div>)
    $html = preg_replace('/(<div\b[^>]*class=["\']?[^"\'>]*elementor-posts[^"\'>]*["\']?[^>]*)\s+role=["\']?list["\']?/i', '$1', $html);
    $html = preg_replace('/(<article\b[^>]*class=["\']?[^"\'>]*elementor-post[^"\'>]*["\']?[^>]*)\s+role=["\']?listitem["\']?/i', '$1', $html);

    // 4. Guarantee exactly 1 H1 on legal pages where multiple Elementor blocks promoted H2s
    $req_path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/');
    if (in_array($req_path, ['privacy-policy', 'terms-and-conditions'], true)) {
        $h1_i = 0;
        $html = preg_replace_callback('/<h1\b([^>]*)>(.*?)<\/h1>/is', function($m) use (&$h1_i) {
            $h1_i++;
            return ($h1_i > 1) ? ('<h2' . $m[1] . '>' . $m[2] . '</h2>') : $m[0];
        }, $html);
    }

    return $html;
}

// 11. Enrich Yoast Organization Schema sameAs with verified social & authority profiles
add_filter('wpseo_schema_organization', 'mr_enrich_organization_sameas_schema', 20);

/**
 * Merges verified brand profile URLs into Yoast SEO's Organization sameAs schema
 * for Google Knowledge Graph and AI search entity recognition.
 */
function mr_enrich_organization_sameas_schema($data) {
    $extra_profiles = [
        'https://www.instagram.com/merarashifal/',
        'https://www.youtube.com/@mera_rashifal',
    ];
    $existing = (isset($data['sameAs']) && is_array($data['sameAs'])) ? $data['sameAs'] : [];
    $data['sameAs'] = array_values(array_unique(array_merge($existing, $extra_profiles)));
    return $data;
}

// 5. Production Security Hardening (Disable XML-RPC, WP Version Meta, and Public User Enumeration)
add_filter('xmlrpc_enabled', '__return_false');
remove_action('wp_head', 'wp_generator');
add_filter('rest_endpoints', function($endpoints) {
    if (!current_user_can('list_users')) {
        unset($endpoints['/wp/v2/users']);
        unset($endpoints['/wp/v2/users/(?P<id>[\\d]+)']);
    }
    return $endpoints;
});


