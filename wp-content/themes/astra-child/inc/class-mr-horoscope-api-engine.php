<?php
/**
 * MeraRashifal In-House Astrology API Horoscope Engine
 * Slug: /horoscope-api/
 * Shortcode: [dynamic_horoscope_api]
 * API Backend: http://127.0.0.1:8000
 * Strictly Local - Live Match Mode
 */

if (!defined('ABSPATH')) exit;

class MR_Horoscope_API_Engine {

    const API_BASE = 'https://api.astroallapi.com';
    const API_KEY  = 'ask_727c5e4c9fdb43b1b7a63d007ec8c356';
    const PAGE_SLUG = 'horoscope-api';

    private static $instance = null;

    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('init', [$this, 'register_rewrites']);
        add_filter('query_vars', [$this, 'register_query_vars']);
        add_shortcode('dynamic_horoscope_api', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_elementor_styles'], 999);
    }

    public function register_rewrites() {
        add_rewrite_rule(
            '^' . self::PAGE_SLUG . '/([^/]+)/([^/]+)/?$',
            'index.php?pagename=' . self::PAGE_SLUG . '&mr_path=$matches[1]/$matches[2]',
            'top'
        );
        add_rewrite_rule(
            '^' . self::PAGE_SLUG . '/([^/]+)/?$',
            'index.php?pagename=' . self::PAGE_SLUG . '&mr_path=$matches[1]',
            'top'
        );
    }

    public function register_query_vars($vars) {
        if (!in_array('mr_path', $vars)) {
            $vars[] = 'mr_path';
        }
        return $vars;
    }

    public function enqueue_elementor_styles() {
        $req_uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($req_uri, self::PAGE_SLUG) !== false) {
            $css_path = WP_CONTENT_DIR . '/uploads/elementor/css/post-7451.css';
            if (file_exists($css_path)) {
                $upload_dir = wp_upload_dir();
                $css_url = $upload_dir['baseurl'] . '/elementor/css/post-7451.css';
                wp_enqueue_style('elementor-post-7451-css', $css_url, ['elementor-frontend'], filemtime($css_path));
            }
        }
    }

    /**
     * Map zodiac sign name to numeric ID (1-12)
     */
    public static function get_zodiac_id($sign) {
        $map = [
            'aries' => 1, 'taurus' => 2, 'gemini' => 3, 'cancer' => 4,
            'leo' => 5, 'virgo' => 6, 'libra' => 7, 'scorpio' => 8,
            'sagittarius' => 9, 'capricorn' => 10, 'aquarius' => 11, 'pisces' => 12
        ];
        return $map[strtolower(trim($sign))] ?? 1;
    }

    /**
     * Fetch Daily Horoscope from Local API (http://127.0.0.1:8000)
     */
    public static function fetch_daily_from_api($zodiac_id, $date_ymd, $lang = 'en') {
        $api_date = date('d/m/Y', strtotime($date_ymd));
        $cache_key = "mr_api_dh_" . md5("{$zodiac_id}_{$date_ymd}_{$lang}");
        
        $bypass_cache = isset($_GET['nocache']);
        if (!$bypass_cache) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        $url = add_query_arg([
            'zodiac'  => $zodiac_id,
            'date'    => $api_date,
            'lang'    => $lang,
            'split'   => 'true',
            'type'    => 'big',
            'api_key' => self::API_KEY
        ], self::API_BASE . '/v1/prediction/daily-sun');

        $t_start = microtime(true);
        $response = wp_remote_get($url, [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/json']
        ]);
        $duration_ms = round((microtime(true) - $t_start) * 1000, 1);

        if (is_wp_error($response)) {
            return [
                'success'     => false,
                'error'       => $response->get_error_message(),
                'duration_ms' => $duration_ms,
                'data'        => null
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        if ($code !== 200 || empty($json['response'])) {
            return [
                'success'     => false,
                'error'       => "HTTP {$code}: " . substr($body, 0, 120),
                'duration_ms' => $duration_ms,
                'data'        => null
            ];
        }

        $res = $json['response'];
        $bot = isset($res['bot_response']) && is_array($res['bot_response']) ? $res['bot_response'] : [];

        $get_score = function($k) use ($bot, $res) {
            if (isset($bot[$k]['score'])) return $bot[$k]['score'];
            if (isset($res[$k . '_score'])) return $res[$k . '_score'];
            return $res[$k] ?? '';
        };
        $get_text = function($k) use ($bot, $res) {
            if (isset($bot[$k]['split_response'])) return $bot[$k]['split_response'];
            if (isset($res[$k . '_response'])) return $res[$k . '_response'];
            return '';
        };

        $obj = (object)[
            'lucky_color'           => $res['lucky_color'] ?? '',
            'lucky_color_code'      => $res['lucky_color_code'] ?? '',
            'lucky_number_1'        => $res['lucky_number'][0] ?? '',
            'lucky_number_2'        => $res['lucky_number'][1] ?? '',
            'total_score'           => $get_score('total_score'),
            'total_response'        => $get_text('total_score') ?: ($res['total_response'] ?? ''),
            'physique_score'        => $get_score('physique'),
            'physique_response'     => $get_text('physique'),
            'status_score'          => $get_score('status'),
            'status_response'       => $get_text('status'),
            'finances_score'        => $get_score('finances'),
            'finances_response'     => $get_text('finances'),
            'relationship_score'    => $get_score('relationship'),
            'relationship_response' => $get_text('relationship'),
            'career_score'          => $get_score('career'),
            'career_response'       => $get_text('career'),
            'travel_score'          => $get_score('travel'),
            'travel_response'       => $get_text('travel'),
            'family_score'          => $get_score('family'),
            'family_response'       => $get_text('family'),
            'friends_score'         => $get_score('friends'),
            'friends_response'      => $get_text('friends'),
            'health_score'          => $get_score('health'),
            'health_response'       => $get_text('health'),
        ];

        $result = [
            'success'     => true,
            'duration_ms' => $duration_ms,
            'data'        => $obj,
            'from_cache'  => false
        ];

        set_transient($cache_key, $result, 300);
        return $result;
    }

    /**
     * Fetch Weekly Horoscope from Local API (http://127.0.0.1:8000)
     */
    public static function fetch_weekly_from_api($zodiac_id, $lang = 'en') {
        $cache_key = "mr_api_wh_" . md5("{$zodiac_id}_{$lang}");
        
        $bypass_cache = isset($_GET['nocache']);
        if (!$bypass_cache) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        $url = add_query_arg([
            'zodiac'  => $zodiac_id,
            'week'    => 'thisweek',
            'lang'    => $lang,
            'api_key' => self::API_KEY
        ], self::API_BASE . '/v1/prediction/weekly-sun');

        $t_start = microtime(true);
        $response = wp_remote_get($url, [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/json']
        ]);
        $duration_ms = round((microtime(true) - $t_start) * 1000, 1);

        if (is_wp_error($response)) {
            return [
                'success'     => false,
                'error'       => $response->get_error_message(),
                'duration_ms' => $duration_ms,
                'data'        => null
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        if ($code !== 200 || empty($json['response'])) {
            return [
                'success'     => false,
                'error'       => "HTTP {$code}: " . substr($body, 0, 120),
                'duration_ms' => $duration_ms,
                'data'        => null
            ];
        }

        $res = $json['response'];
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $week_end   = date('Y-m-d', strtotime('sunday this week'));

        $obj = (object)[
            'week_start_date'       => $week_start,
            'week_end_date'         => $week_end,
            'lucky_color'           => $res['lucky_color'] ?? '',
            'lucky_color_code'      => $res['lucky_color_code'] ?? '',
            'lucky_number_1'        => $res['lucky_number'][0] ?? '',
            'lucky_number_2'        => $res['lucky_number'][1] ?? '',
            'total_score'           => $res['total_score'] ?? '',
            'total_text'            => $res['total_text'] ?? ($res['bot_response'] ?? ''),
            'status_score'          => $res['status_score'] ?? ($res['status']['score'] ?? ''),
            'status_text'           => $res['status_text'] ?? ($res['status']['prediction'] ?? ''),
            'finances_score'        => $res['finances_score'] ?? ($res['finances']['score'] ?? ''),
            'finances_text'         => $res['finances_text'] ?? ($res['finances']['prediction'] ?? ''),
            'relationship_score'    => $res['relationship_score'] ?? ($res['relationship']['score'] ?? ''),
            'relationship_text'     => $res['relationship_text'] ?? ($res['relationship']['prediction'] ?? ''),
            'career_score'          => $res['career_score'] ?? ($res['career']['score'] ?? ''),
            'career_text'           => $res['career_text'] ?? ($res['career']['prediction'] ?? ''),
            'travel_score'          => $res['travel_score'] ?? ($res['travel']['score'] ?? ''),
            'travel_text'           => $res['travel_text'] ?? ($res['travel']['prediction'] ?? ''),
            'family_score'          => $res['family_score'] ?? ($res['family']['score'] ?? ''),
            'family_text'           => $res['family_text'] ?? ($res['family']['prediction'] ?? ''),
            'friends_score'         => $res['friends_score'] ?? ($res['friends']['score'] ?? ''),
            'friends_text'          => $res['friends_text'] ?? ($res['friends']['prediction'] ?? ''),
            'health_score'          => $res['health_score'] ?? ($res['health']['score'] ?? ''),
            'health_text'           => $res['health_text'] ?? ($res['health']['prediction'] ?? ''),
        ];

        $result = [
            'success'     => true,
            'duration_ms' => $duration_ms,
            'data'        => $obj,
            'from_cache'  => false
        ];

        set_transient($cache_key, $result, 300);
        return $result;
    }

    /**
     * Main Shortcode Handler
     */
    public function render_shortcode() {
        global $wpdb;

        $path_str = get_query_var('mr_path');
        if (empty($path_str)) {
            $req_uri = $_SERVER['REQUEST_URI'] ?? '';
            $pos = strpos($req_uri, self::PAGE_SLUG . '/');
            if ($pos !== false) {
                $path_str = trim(substr($req_uri, $pos + strlen(self::PAGE_SLUG . '/')), '/');
                $qpos = strpos($path_str, '?');
                if ($qpos !== false) {
                    $path_str = substr($path_str, 0, $qpos);
                }
            }
        }

        $parts = !empty($path_str) ? explode('/', trim($path_str, '/')) : [];
        $first_part = !empty($parts[0]) ? sanitize_key($parts[0]) : '';

        // Zodiac detail helper check
        if ($first_part === 'zodiac_sign' || $first_part === 'zodia_sign') {
            $sub_sign = !empty($parts[1]) ? sanitize_key($parts[1]) : '';
            if ($sub_sign && function_exists('mr_render_zodiac_detail')) {
                return mr_render_zodiac_detail($sub_sign);
            }
        }

        $allowed = [
            'aries','taurus','gemini','cancer','leo','virgo',
            'libra','scorpio','sagittarius','capricorn','aquarius','pisces'
        ];

        // If no sign in path, check query param ?sign= or default to 'aries' so data is NEVER empty!
        $sign = $first_part;
        if (empty($sign) || !in_array($sign, $allowed, true)) {
            $query_sign = isset($_GET['sign']) ? sanitize_key($_GET['sign']) : '';
            if (!empty($query_sign) && in_array($query_sign, $allowed, true)) {
                $sign = $query_sign;
            } else {
                $sign = 'aries'; // Seamless default: Always show data!
            }
        }

        $mode = 'daily';
        $selected_date = current_time('Y-m-d');

        if (!empty($parts[1])) {
            if ($parts[1] === 'weekly-horoscope') {
                $mode = 'weekly';
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[1])) {
                $selected_date = $parts[1];
            }
        }

        $today = current_time('Y-m-d');
        $yesterday_date = date('Y-m-d', strtotime($today . ' -1 day'));
        $tomorrow_date  = date('Y-m-d', strtotime($today . ' +1 day'));

        $is_today_active     = ($mode !== 'weekly' && ($selected_date === $today || empty($parts[1])));
        $is_yesterday_active = ($mode !== 'weekly' && $selected_date === $yesterday_date);
        $is_tomorrow_active  = ($mode !== 'weekly' && $selected_date === $tomorrow_date);
        $is_weekly_active    = ($mode === 'weekly');

        $zodiac_id = self::get_zodiac_id($sign);

        // Fetch live data directly from local API server (http://127.0.0.1:8000)
        if ($mode === 'weekly') {
            $api_en = self::fetch_weekly_from_api($zodiac_id, 'en');
            $api_hi = self::fetch_weekly_from_api($zodiac_id, 'hi');
            $weekly = $api_en['data'];
            $weekly_hi = $api_hi['data'] ?: $weekly;
            $daily = null;
            $daily_hi = null;
        } else {
            $api_en = self::fetch_daily_from_api($zodiac_id, $selected_date, 'en');
            $api_hi = self::fetch_daily_from_api($zodiac_id, $selected_date, 'hi');
            $daily = $api_en['data'];
            $daily_hi = $api_hi['data'] ?: $daily;
            $weekly = null;
            $weekly_hi = null;
        }

        $active_latency = $mode === 'weekly' ? $api_en['duration_ms'] : $api_en['duration_ms'];
        $from_cache = $mode === 'weekly' ? ($api_en['from_cache'] ?? false) : ($api_en['from_cache'] ?? false);
        $has_api_error = ($mode === 'weekly' ? !$api_en['success'] : !$api_en['success']);
        $api_error_msg = $mode === 'weekly' ? ($api_en['error'] ?? '') : ($api_en['error'] ?? '');

        // Fetch static Zodiac Base Details (traits, ruling lord etc.) from DB for footer section
        $cache_base_en = "mr_zb_base_en_" . md5($sign);
        $base_en = get_transient($cache_base_en);
        if ($base_en === false) {
            $base_en = $wpdb->get_row($wpdb->prepare("SELECT * FROM af_zodiac_base WHERE LOWER(sun_sign)=LOWER(%s) AND lang='en' LIMIT 1", $sign));
            if (!$base_en) {
                $base_en = $wpdb->get_row($wpdb->prepare("SELECT * FROM af_zodiac_base WHERE LOWER(sun_sign)=LOWER(%s) LIMIT 1", $sign));
            }
            if ($base_en) set_transient($cache_base_en, $base_en, 12 * HOUR_IN_SECONDS);
        }

        $base_hi = null;
        if ($base_en && !empty($base_en->zodiac_id)) {
            $cache_base_hi = "mr_zb_base_hi_" . md5((string)$base_en->zodiac_id);
            $base_hi = get_transient($cache_base_hi);
            if ($base_hi === false) {
                $base_hi = $wpdb->get_row($wpdb->prepare("SELECT * FROM af_zodiac_base WHERE zodiac_id=%d AND lang='hi' LIMIT 1", $base_en->zodiac_id));
                if ($base_hi) set_transient($cache_base_hi, $base_hi, 12 * HOUR_IN_SECONDS);
            }
        }

        // Zodiac Maps
        $zodiac_en_map = [
            'aries' => 'Aries', 'taurus' => 'Taurus', 'gemini' => 'Gemini', 'cancer' => 'Cancer',
            'leo' => 'Leo', 'virgo' => 'Virgo', 'libra' => 'Libra', 'scorpio' => 'Scorpio',
            'sagittarius' => 'Sagittarius', 'capricorn' => 'Capricorn', 'aquarius' => 'Aquarius', 'pisces' => 'Pisces'
        ];
        $zodiac_hi_map = [
            'aries' => 'मेष', 'taurus' => 'वृषभ', 'gemini' => 'मिथुन', 'cancer' => 'कर्क',
            'leo' => 'सिंह', 'virgo' => 'कन्या', 'libra' => 'तुला', 'scorpio' => 'वृश्चिक',
            'sagittarius' => 'धनु', 'capricorn' => 'मकर', 'aquarius' => 'कुंभ', 'pisces' => 'मीन'
        ];
        $zodiac_symbols = [
            'aries' => '♈', 'taurus' => '♉', 'gemini' => '♊', 'cancer' => '♋',
            'leo' => '♌', 'virgo' => '♍', 'libra' => '♎', 'scorpio' => '♏',
            'sagittarius' => '♐', 'capricorn' => '♑', 'aquarius' => '♒', 'pisces' => '♓'
        ];
        $zodiac_dates_en = [
            'aries' => 'March 21 - April 19', 'taurus' => 'April 20 - May 20', 'gemini' => 'May 21 - June 20',
            'cancer' => 'June 21 - July 22', 'leo' => 'July 23 - August 22', 'virgo' => 'August 23 - September 22',
            'libra' => 'September 23 - October 22', 'scorpio' => 'October 23 - November 21', 'sagittarius' => 'November 22 - December 21',
            'capricorn' => 'December 22 - January 19', 'aquarius' => 'January 20 - February 18', 'pisces' => 'February 19 - March 20'
        ];
        $zodiac_dates_hi = [
            'aries' => '21 मार्च - 19 अप्रैल', 'taurus' => '20 अप्रैल - 20 मई', 'gemini' => '21 मई - 20 जून',
            'cancer' => '21 जून - 22 जुलाई', 'leo' => '23 जुलाई - 22 अगस्त', 'virgo' => '23 अगस्त - 22 सितम्बर',
            'libra' => '23 सितम्बर - 22 अक्टूबर', 'scorpio' => '23 अक्टूबर - 21 नवम्बर', 'sagittarius' => '22 नवम्बर - 21 दिसम्बर',
            'capricorn' => '22 दिसम्बर - 19 जनवरी', 'aquarius' => '20 जनवरी - 18 फ़रवरी', 'pisces' => '19 फ़रवरी - 20 मार्च'
        ];

        $sign_name_en = $zodiac_en_map[$sign] ?? ucfirst($sign);
        $sign_name_hi = $zodiac_hi_map[$sign] ?? $sign_name_en;
        $date_range_en = $zodiac_dates_en[$sign] ?? '';
        $date_range_hi = $zodiac_dates_hi[$sign] ?? $date_range_en;

        $sector_defs = [
            'career'       => ['en' => 'Career',        'hi' => 'करियर',         'icon' => '💼'],
            'finances'     => ['en' => 'Finance',       'hi' => 'वित्त एवं धन',   'icon' => '💰'],
            'relationship' => ['en' => 'Love',          'hi' => 'प्रेम व संबंध', 'icon' => '❤️'],
            'health'       => ['en' => 'Health',        'hi' => 'स्वास्थ्य',      'icon' => '🌿'],
            'status'       => ['en' => 'Status & Mind', 'hi' => 'स्थिति व मन',   'icon' => '🌟'],
            'travel'       => ['en' => 'Travel',        'hi' => 'यात्रा',         'icon' => '✈️'],
            'family'       => ['en' => 'Family',        'hi' => 'परिवार',         'icon' => '🏡'],
            'friends'      => ['en' => 'Friends',       'hi' => 'मित्र',          'icon' => '🤝']
        ];

        $original_url = "/merarashifal/horoscope/{$sign}" . ($mode === 'weekly' ? '/weekly-horoscope' : ($selected_date !== $today ? "/{$selected_date}" : ''));

        ob_start();
        ?>

        <!-- INLINE ESSENTIAL CSS FIXES FOR ELEMENTOR LAYOUT -->
        <style>
        /* Force Elementor 12-sign grid to render properly */
        .elementor-7451 .elementor-element-ed5668a,
        .elementor-7451 .elementor-element-5e59bbd {
            display: flex !important;
            background-color: #FFFBEB !important;
        }
        .elementor-7451 .elementor-element-fe559ab {
            display: grid !important;
            grid-template-columns: repeat(6, 1fr) !important;
            grid-template-rows: repeat(2, 1fr) !important;
            gap: 12px 6px !important;
            margin: 15px auto !important;
            max-width: 960px !important;
            justify-items: center !important;
            width: 100% !important;
        }
        @media (max-width: 767px) {
            .elementor-7451 .elementor-element-fe559ab {
                grid-template-columns: repeat(4, 1fr) !important;
                grid-template-rows: repeat(3, 1fr) !important;
                gap: 8px 4px !important;
            }
        }
        .elementor-7451 .elementor-element-fe559ab img {
            width: 100% !important;
            max-width: 65px !important;
            height: 60px !important;
            object-fit: contain !important;
            border-radius: 20px !important;
            display: block !important;
            margin: 0 auto !important;
        }
        .elementor-7451 .elementor-element-fe559ab .widget-image-caption {
            text-align: center !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            color: #2D2926 !important;
            margin-top: 4px !important;
        }
        /* Promo cards row */
        .elementor-7451 .elementor-element-69cb4b2 {
            display: grid !important;
            grid-template-columns: repeat(5, 1fr) !important;
            gap: 12px !important;
            max-width: 960px !important;
            margin: 20px auto !important;
            justify-items: center !important;
            align-items: center !important;
            width: 100% !important;
        }
        @media (max-width: 767px) {
            .elementor-7451 .elementor-element-69cb4b2 {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 8px !important;
            }
        }
        .elementor-7451 .elementor-element-69cb4b2 img {
            width: 100% !important;
            max-width: 140px !important;
            height: auto !important;
            border-radius: 12px !important;
        }

        /* 12-SIGN SWITCHER TABS */
        .mr-zodiac-tabs-wrap {
            margin-bottom: 18px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding-bottom: 4px;
        }
        .mr-zodiac-tabs {
            display: flex;
            gap: 6px;
            align-items: center;
            min-width: max-content;
        }
        .mr-z-tab {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 20px;
            text-decoration: none;
            color: #78350F !important;
            font-size: 13px;
            font-weight: 700;
            transition: all 0.2s ease;
            white-space: nowrap;
        }
        .mr-z-tab:hover {
            background: #FEF3C7;
            border-color: #F59E0B;
            transform: translateY(-1px);
        }
        .mr-z-tab.active {
            background: #B45309;
            color: #FFFFFF !important;
            border-color: #B45309;
            box-shadow: 0 2px 6px rgba(180, 83, 9, 0.3);
        }
        .mr-z-tab .mr-z-hi {
            font-size: 11px;
            opacity: 0.85;
        }

        /* MAIN CARD WRAP */
        .mr-api-horoscope-wrap {
            background-color: #FFFBEB !important;
            font-family: 'Noto Sans', 'Noto Sans Devanagari', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1E293B;
            border-radius: 16px;
            border: 2px solid #F59E0B;
            padding: 16px;
            box-shadow: 0 4px 20px rgba(180, 83, 9, 0.08);
            margin: 0 auto 30px auto;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box;
        }
        @media (min-width: 768px) {
            .mr-api-horoscope-wrap {
                padding: 24px 28px;
            }
        }

        /* LIVE MATCH COMPARISON BAR */
        .mr-live-match-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: linear-gradient(135deg, #78350F 0%, #B45309 100%);
            color: #FFFFFF;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            box-shadow: 0 2px 8px rgba(120, 53, 15, 0.25);
        }
        .mr-match-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #16A34A;
            color: #FFFFFF;
            font-size: 11px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .mr-match-badge.error {
            background: #DC2626;
        }
        .mr-match-info {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .mr-match-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .mr-match-btn {
            background: #FFFFFF;
            color: #78350F !important;
            padding: 6px 14px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 12px;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .mr-match-btn:hover {
            background: #FEF3C7;
            transform: translateY(-1px);
        }

        /* Header Area */
        .mr-top-bar {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 16px;
            padding-bottom: 16px;
            border-bottom: 1px dashed #FCD34D;
        }
        @media (min-width: 768px) {
            .mr-top-bar {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }

        .mr-title-block h1 {
            font-size: 24px !important;
            font-weight: 800 !important;
            color: #B45309 !important;
            margin: 0 !important;
            line-height: 1.25 !important;
            letter-spacing: -0.3px;
        }
        @media (min-width: 768px) {
            .mr-title-block h1 {
                font-size: 30px !important;
            }
        }

        .mr-zodiac-dates {
            display: inline-block;
            color: #D97706 !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            margin-left: 6px;
        }
        @media (min-width: 768px) {
            .mr-zodiac-dates {
                font-size: 17px !important;
            }
        }

        /* Navigation & Controls Bar */
        .mr-controls-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #FEF3C7;
            padding: 8px 12px;
            border-radius: 12px;
            border: 1px solid #FDE68A;
            margin-bottom: 18px;
            box-sizing: border-box;
        }

        .mr-nav-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            flex: 1 1 auto;
        }

        .mr-controls-secondary {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-left: auto;
        }

        .mr-pill-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 14px;
            background: #FFFFFF;
            color: #78350F !important;
            border: 1px solid #FDE68A;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            box-sizing: border-box;
        }
        .mr-pill-btn:hover {
            background: #FEF3C7;
            color: #B45309 !important;
            border-color: #F59E0B;
        }
        .mr-pill-btn.active {
            background: #B45309;
            color: #FFFFFF !important;
            border-color: #B45309;
            box-shadow: 0 2px 6px rgba(180, 83, 9, 0.25);
        }

        .mr-date-picker-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 8px;
            padding: 3px 6px 3px 8px;
            box-sizing: border-box;
        }
        .mr-date-picker-wrap input[type="date"] {
            border: none;
            background: transparent;
            font-size: 13px;
            color: #1E293B;
            font-family: inherit;
            outline: none;
            padding: 4px 0;
        }
        .mr-date-picker-wrap button {
            background: #B45309;
            color: #fff;
            border: none;
            padding: 5px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }

        .mr-lang-switcher {
            display: inline-flex;
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 8px;
            padding: 2px;
        }
        .mr-lang-toggle-btn {
            background: transparent;
            border: none;
            padding: 5px 10px;
            font-size: 12px;
            font-weight: 700;
            color: #78350F;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .mr-lang-toggle-btn.active {
            background: #B45309;
            color: #FFFFFF;
        }

        /* Lucky Indicators Ribbon */
        .mr-lucky-ribbon {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 18px;
            box-shadow: 0 2px 6px rgba(180, 83, 9, 0.04);
        }
        .mr-lucky-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13.5px;
            color: #475569;
        }
        .mr-lucky-item strong {
            color: #78350F;
        }
        .mr-color-chip {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            display: inline-block;
            border: 1px solid #CBD5E1;
            vertical-align: middle;
        }
        .mr-num-badge {
            background: #FEF3C7;
            color: #B45309;
            font-weight: 800;
            font-size: 12px;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid #FDE68A;
        }

        /* 2-Column Responsive Sector Grid */
        .mr-sectors-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
            margin-bottom: 18px;
        }
        @media (min-width: 680px) {
            .mr-sectors-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 14px;
            }
        }

        .mr-sector-card {
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 12px;
            padding: 14px 16px;
            box-shadow: 0 2px 8px rgba(180, 83, 9, 0.03);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .mr-sector-card:hover {
            box-shadow: 0 4px 14px rgba(180, 83, 9, 0.08);
            border-color: #F59E0B;
        }

        .mr-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
            padding-bottom: 8px;
            border-bottom: 1px solid #FEF3C7;
        }
        .mr-card-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 15px;
            font-weight: 700;
            color: #1E293B;
        }
        .mr-card-icon {
            font-size: 16px;
        }

        .mr-score-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }
        .mr-mini-bar {
            width: 38px;
            height: 5px;
            background: rgba(0,0,0,0.08);
            border-radius: 3px;
            overflow: hidden;
        }
        .mr-mini-bar-fill {
            height: 100%;
            border-radius: 3px;
        }
        .mr-card-body {
            font-size: 14px;
            line-height: 1.6;
            color: #334155;
            margin: 0;
        }

        /* Summary Box */
        .mr-summary-box {
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-left: 5px solid #D97706;
            border-radius: 10px;
            padding: 14px 18px;
            margin-bottom: 22px;
            box-shadow: 0 2px 8px rgba(180, 83, 9, 0.04);
        }
        .mr-summary-title {
            font-size: 14px;
            font-weight: 800;
            color: #B45309;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .mr-summary-text {
            font-size: 14.5px;
            line-height: 1.7;
            color: #1E293B;
            margin: 0;
        }

        /* Traits Grid */
        .mr-about-section {
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 12px;
            padding: 18px 20px;
            margin-top: 10px;
            box-sizing: border-box;
        }
        .mr-about-header {
            font-size: 18px;
            font-weight: 800;
            color: #78350F;
            margin: 0 0 10px 0;
            padding-bottom: 8px;
            border-bottom: 1px solid #FEF3C7;
        }
        .mr-about-desc {
            font-size: 14px;
            line-height: 1.65;
            color: #475569;
            margin-bottom: 14px;
        }
        .mr-traits-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
            list-style: none;
            padding: 0;
            margin: 0;
        }
        @media (min-width: 640px) {
            .mr-traits-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        .mr-trait-chip {
            background: #FEF3C7;
            border: 1px solid #FDE68A;
            border-radius: 8px;
            padding: 8px 10px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .mr-trait-key {
            font-size: 11px;
            font-weight: 700;
            color: #B45309;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 2px;
        }
        .mr-trait-val {
            font-size: 13.5px;
            font-weight: 700;
            color: #1E293B;
        }

        /* Language Switching */
        .mr-api-lang-hi { display: none !important; }
        body.mr-active-lang-hi .mr-api-lang-hi { display: block !important; }
        body.mr-active-lang-hi .mr-api-lang-hi.mr-inline { display: inline !important; }
        body.mr-active-lang-hi .mr-api-lang-hi.mr-flex { display: flex !important; }
        body.mr-active-lang-hi .mr-api-lang-hi.mr-grid { display: grid !important; }
        body.mr-active-lang-hi .mr-api-lang-en { display: none !important; }
        </style>

        <div class="mr-api-horoscope-wrap" id="mr-horoscope-content">

            <!-- 12-ZODIAC QUICK SWITCHER TABS -->
            <div class="mr-zodiac-tabs-wrap">
                <div class="mr-zodiac-tabs">
                    <?php foreach ($allowed as $s_item): 
                        $is_s_active = ($s_item === $sign);
                        $sym = $zodiac_symbols[$s_item] ?? '';
                        $en_n = $zodiac_en_map[$s_item] ?? ucfirst($s_item);
                        $hi_n = $zodiac_hi_map[$s_item] ?? $en_n;
                        $link_url = "/merarashifal/" . self::PAGE_SLUG . "/{$s_item}" . ($mode === 'weekly' ? '/weekly-horoscope' : ($selected_date !== $today ? "/{$selected_date}" : ''));
                    ?>
                    <a href="<?php echo esc_url($link_url); ?>" class="mr-z-tab <?php echo $is_s_active ? 'active' : ''; ?>">
                        <span><?php echo $sym; ?></span>
                        <span><?php echo esc_html($en_n); ?></span>
                        <span class="mr-z-hi">(<?php echo esc_html($hi_n); ?>)</span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Live Match Banner removed for production security -->

            <!-- Top Header: Title & Dates -->
            <div class="mr-top-bar">
                <div class="mr-title-block">
                    <!-- English Title -->
                    <h1 class="mr-api-lang-en">
                        <?php echo esc_html($sign_name_en); ?> Horoscope
                        <?php if ($date_range_en): ?>
                            <span class="mr-zodiac-dates">(<?php echo esc_html($date_range_en); ?>)</span>
                        <?php endif; ?>
                    </h1>
                    <!-- Hindi Title -->
                    <h1 class="mr-api-lang-hi">
                        <?php echo esc_html($sign_name_hi); ?> राशिफल
                        <?php if ($date_range_hi): ?>
                            <span class="mr-zodiac-dates">(<?php echo esc_html($date_range_hi); ?>)</span>
                        <?php endif; ?>
                    </h1>
                </div>
            </div>

            <!-- Controls Bar: Navigation, Date Picker, Language Toggle -->
            <div class="mr-controls-bar">
                <div class="mr-nav-group">
                    <!-- Yesterday -->
                    <a class="mr-pill-btn <?php echo $is_yesterday_active ? 'active' : ''; ?>" id="mr-btn-yesterday" href="/merarashifal/<?php echo self::PAGE_SLUG; ?>/<?php echo esc_attr($sign); ?>/<?php echo esc_attr($yesterday_date); ?>">
                        <span class="mr-api-lang-en">Yesterday</span>
                        <span class="mr-api-lang-hi mr-inline">कल (बीता)</span>
                    </a>
                    <!-- Today -->
                    <a class="mr-pill-btn <?php echo $is_today_active ? 'active' : ''; ?>" id="mr-btn-today" href="/merarashifal/<?php echo self::PAGE_SLUG; ?>/<?php echo esc_attr($sign); ?>">
                        <span class="mr-api-lang-en">Today</span>
                        <span class="mr-api-lang-hi mr-inline">आज</span>
                    </a>
                    <!-- Tomorrow -->
                    <a class="mr-pill-btn <?php echo $is_tomorrow_active ? 'active' : ''; ?>" id="mr-btn-tomorrow" href="/merarashifal/<?php echo self::PAGE_SLUG; ?>/<?php echo esc_attr($sign); ?>/<?php echo esc_attr($tomorrow_date); ?>">
                        <span class="mr-api-lang-en">Tomorrow</span>
                        <span class="mr-api-lang-hi mr-inline">कल (आने वाला)</span>
                    </a>
                    <!-- This Week -->
                    <a class="mr-pill-btn <?php echo $is_weekly_active ? 'active' : ''; ?>" href="/merarashifal/<?php echo self::PAGE_SLUG; ?>/<?php echo esc_attr($sign); ?>/weekly-horoscope">
                        <span class="mr-api-lang-en">This Week</span>
                        <span class="mr-api-lang-hi mr-inline">इस सप्ताह</span>
                    </a>
                </div>

                <div class="mr-controls-secondary">
                    <?php if ($mode !== 'weekly'): ?>
                    <div class="mr-date-picker-wrap">
                        <input type="date" id="mrApiDate" value="<?php echo esc_attr($selected_date); ?>">
                        <button type="button" onclick="mrLoadApiDate('<?php echo esc_js($sign); ?>')">
                            <span class="mr-api-lang-en">Check</span>
                            <span class="mr-api-lang-hi mr-inline">देखें</span>
                        </button>
                    </div>
                    <?php endif; ?>

                    <!-- Language Switcher -->
                    <div class="mr-lang-switcher">
                        <button type="button" class="mr-lang-toggle-btn active" data-lang="en">EN</button>
                        <button type="button" class="mr-lang-toggle-btn" data-lang="hi">हिन्दी</button>
                    </div>
                </div>
            </div>

            <?php
            // Helper closure to render content block
            $render_content_block = function($data, $lang_mode, $is_weekly, $fields, $selected_date, $today, $error_msg) {
                if (empty($data)) {
                    $msg = ($lang_mode === 'hi') 
                        ? 'डेटा लोड नहीं हो सका। कृपया कुछ समय बाद पुनः प्रयास करें।' 
                        : 'Unable to load horoscope data right now. Please try again shortly.';
                    if ($error_msg) {
                        $msg .= ' <br><small style="color:#666;">(' . esc_html($error_msg) . ')</small>';
                    }
                    return "<div style='background:#fff;padding:24px;border-radius:10px;border:2px dashed #EF4444;text-align:center;color:#991B1B;'><p style='font-size:16px;font-weight:700;'>{$msg}</p></div>";
                }

                $is_hi = ($lang_mode === 'hi');
                $lucky_color = $data->lucky_color ?? '';
                $lucky_color_code = $data->lucky_color_code ?? '';
                $lucky_num1 = $data->lucky_number_1 ?? '';
                $lucky_num2 = $data->lucky_number_2 ?? '';
                $overall_summary = $is_weekly ? ($data->total_text ?? '') : ($data->total_response ?? '');

                ob_start();
                ?>

                <!-- Date / Mode Subheading -->
                <div style="margin-bottom: 12px; font-size: 15px; font-weight: 700; color: #78350F; display:flex; align-items:center; justify-content:space-between;">
                    <div>
                        <?php if ($is_weekly): ?>
                            <span><?php echo $is_hi ? 'साप्ताहिक राशिफल' : "This Week's Horoscope"; ?>: </span>
                            <span style="color:#B45309; font-weight:600;">
                                <?php echo esc_html(date_i18n('d M', strtotime($data->week_start_date))); ?> - <?php echo esc_html(date_i18n('d M, Y', strtotime($data->week_end_date))); ?>
                            </span>
                        <?php else: ?>
                            <span><?php echo $is_hi ? 'दैनिक राशिफल' : 'Daily Horoscope'; ?>: </span>
                            <span style="color:#B45309; font-weight:600;">
                                <?php 
                                if ($is_hi && function_exists('mr_format_date_hindi')) {
                                    echo esc_html(mr_format_date_hindi($selected_date));
                                } else {
                                    echo esc_html(date_i18n('d F Y', strtotime($selected_date)));
                                }
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Lucky Indicators Ribbon -->
                <?php if (!empty($lucky_color) || !empty($lucky_num1)): ?>
                <div class="mr-lucky-ribbon">
                    <div class="mr-lucky-item">
                        <span style="font-size:16px;">🍀</span>
                        <strong><?php echo $is_hi ? 'शुभ संकेत:' : 'Lucky Indicators:'; ?></strong>
                    </div>
                    <?php if (!empty($lucky_color)): ?>
                    <div class="mr-lucky-item">
                        <strong><?php echo $is_hi ? 'शुभ रंग:' : 'Lucky Color:'; ?></strong>
                        <span><?php echo esc_html($lucky_color); ?></span>
                        <?php if (!empty($lucky_color_code)): ?>
                            <span class="mr-color-chip" style="background-color: <?php echo esc_attr($lucky_color_code); ?>;"></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($lucky_num1)): ?>
                    <div class="mr-lucky-item">
                        <strong><?php echo $is_hi ? 'शुभ अंक:' : 'Lucky Numbers:'; ?></strong>
                        <span class="mr-num-badge"><?php echo esc_html($lucky_num1); ?></span>
                        <?php if (!empty($lucky_num2)): ?>
                            <span class="mr-num-badge"><?php echo esc_html($lucky_num2); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- 2-Column Responsive Sector Grid -->
                <div class="mr-sectors-grid">
                    <?php foreach ($fields as $field_key => $f_info):
                        $score = $data->{$field_key.'_score'} ?? '';
                        $text  = $is_weekly ? ($data->{$field_key.'_text'} ?? '') : ($data->{$field_key.'_response'} ?? '');
                        if (!$score && !$text) continue;

                        $s_num = is_numeric($score) ? (int)$score : 0;
                        if ($s_num <= 25) {
                            $b_color = '#DC2626'; $b_bg = '#FEE2E2';
                        } elseif ($s_num <= 49) {
                            $b_color = '#D97706'; $b_bg = '#FEF3C7';
                        } elseif ($s_num <= 74) {
                            $b_color = '#B45309'; $b_bg = '#FEF9C3';
                        } else {
                            $b_color = '#16A34A'; $b_bg = '#DCFCE7';
                        }
                        $field_label = $is_hi ? $f_info['hi'] : $f_info['en'];
                    ?>
                    <div class="mr-sector-card">
                        <div>
                            <div class="mr-card-header">
                                <div class="mr-card-title">
                                    <span class="mr-card-icon"><?php echo $f_info['icon']; ?></span>
                                    <span><?php echo esc_html($field_label); ?></span>
                                </div>
                                <?php if ($score !== ''): ?>
                                <div class="mr-score-pill" style="color: <?php echo esc_attr($b_color); ?>; background: <?php echo esc_attr($b_bg); ?>;">
                                    <div class="mr-mini-bar">
                                        <div class="mr-mini-bar-fill" style="width: <?php echo esc_attr(min(100, max(5, $s_num))); ?>%; background: <?php echo esc_attr($b_color); ?>;"></div>
                                    </div>
                                    <span><?php echo esc_html($score); ?>/100</span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <p class="mr-card-body"><?php echo esc_html($text); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Overall Summary Box -->
                <?php if (!empty($overall_summary)): ?>
                <div class="mr-summary-box">
                    <div class="mr-summary-title">
                        <span>✨</span>
                        <span><?php echo $is_hi ? ($is_weekly ? 'साप्ताहिक सारांश' : 'दैनिक सारांश') : ($is_weekly ? 'Weekly Summary' : 'Daily Summary'); ?></span>
                    </div>
                    <p class="mr-summary-text"><?php echo esc_html($overall_summary); ?></p>
                </div>
                <?php endif; ?>

                <?php
                return ob_get_clean();
            };
            ?>

            <!-- ENGLISH PREDICTION CONTENT -->
            <div class="mr-api-lang-en">
                <?php echo $render_content_block($mode === 'weekly' ? $weekly : $daily, 'en', $mode === 'weekly', $sector_defs, $selected_date, $today, $api_error_msg); ?>
            </div>

            <!-- HINDI PREDICTION CONTENT -->
            <div class="mr-api-lang-hi">
                <?php 
                $target_hi_data = ($mode === 'weekly') ? ($weekly_hi ?: $weekly) : ($daily_hi ?: $daily);
                echo $render_content_block($target_hi_data, 'hi', $mode === 'weekly', $sector_defs, $selected_date, $today, $api_error_msg); 
                ?>
            </div>

            <!-- ABOUT ZODIAC SECTION -->
            <?php if ($base_en): ?>
            <div class="mr-about-section mr-api-lang-en">
                <h2 class="mr-about-header">About <?php echo esc_html($sign_name_en); ?></h2>
                <?php if (!empty($base_en->description)): ?>
                    <p class="mr-about-desc"><?php echo esc_html($base_en->description); ?></p>
                <?php endif; ?>
                <ul class="mr-traits-grid">
                    <?php for($i=1;$i<=13;$i++):
                        $v="value_$i"; $t="value_".$i."_text";
                        if(!empty($base_en->$v) || !empty($base_en->$t)): ?>
                        <li class="mr-trait-chip">
                            <span class="mr-trait-key"><?php echo esc_html($base_en->$v ?? ''); ?></span>
                            <span class="mr-trait-val"><?php echo esc_html($base_en->$t ?? ''); ?></span>
                        </li>
                    <?php endif; endfor; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if ($base_hi || $base_en): 
                $active_hi_base = $base_hi ?: $base_en;
            ?>
            <div class="mr-about-section mr-api-lang-hi">
                <h2 class="mr-about-header"><?php echo esc_html($sign_name_hi); ?> राशि के बारे में</h2>
                <?php if (!empty($active_hi_base->description)): ?>
                    <p class="mr-about-desc"><?php echo esc_html($active_hi_base->description); ?></p>
                <?php endif; ?>
                <ul class="mr-traits-grid">
                    <?php for($i=1;$i<=13;$i++):
                        $v="value_$i"; $t="value_".$i."_text";
                        if(!empty($active_hi_base->$v) || !empty($active_hi_base->$t)): ?>
                        <li class="mr-trait-chip">
                            <span class="mr-trait-key"><?php echo esc_html($active_hi_base->$v ?? ''); ?></span>
                            <span class="mr-trait-val"><?php echo esc_html($active_hi_base->$t ?? ''); ?></span>
                        </li>
                    <?php endif; endfor; ?>
                </ul>
            </div>
            <?php endif; ?>

        </div>

        <script>
        function mrLoadApiDate(sign) {
            var d = document.getElementById('mrApiDate').value;
            if (d) { 
                var url = new URL(window.location.origin + '/merarashifal/<?php echo self::PAGE_SLUG; ?>/' + sign + '/' + d);
                var currentLang = (document.body.classList.contains('mr-active-lang-hi') ? 'hi' : 'en');
                if (currentLang === 'hi') {
                    url.searchParams.set('lang', 'hi');
                }
                window.location = url.pathname + url.search;
            }
        }

        document.addEventListener("DOMContentLoaded", function() {
            var sign = "<?php echo esc_js($sign); ?>";
            var langBtns = document.querySelectorAll('.mr-lang-toggle-btn');
            function applyApiLanguage(lang) {
                if (lang === 'hi') {
                    document.body.classList.add('mr-active-lang-hi');
                } else {
                    document.body.classList.remove('mr-active-lang-hi');
                }
                langBtns.forEach(function(b) {
                    b.classList.toggle('active', b.getAttribute('data-lang') === lang);
                });

                document.querySelectorAll('.mr-pill-btn').forEach(function(btn) {
                    var href = btn.getAttribute('href');
                    if (href) {
                        var urlObj = new URL(href, window.location.origin);
                        if (lang === 'hi') {
                            urlObj.searchParams.set('lang', 'hi');
                        } else {
                            urlObj.searchParams.delete('lang');
                        }
                        btn.setAttribute('href', urlObj.pathname + urlObj.search);
                    }
                });
            }

            var urlParams = new URLSearchParams(window.location.search);
            var initLang = urlParams.get('lang') || 'en';
            applyApiLanguage(initLang);

            langBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var lang = this.getAttribute('data-lang');
                    applyApiLanguage(lang);
                    var newUrl = new URL(window.location.href);
                    if (lang === 'hi') {
                        newUrl.searchParams.set('lang', 'hi');
                    } else {
                        newUrl.searchParams.delete('lang');
                    }
                    window.history.replaceState({}, '', newUrl);
                });
            });

            // Also rewrite the grid links below to point to /horoscope-api/
            const allowedSigns = ['aries','taurus','gemini','cancer','leo','virgo','libra','scorpio','sagittarius','capricorn','aquarius','pisces'];
            const links = document.querySelectorAll('.elementor-widget-image a, .elementor-image a');
            links.forEach(link => {
                const href = link.getAttribute('href');
                if (href) {
                    const parts = href.replace(/\/$/, '').split('/');
                    const lastPart = parts.pop().toLowerCase();
                    if (allowedSigns.includes(lastPart)) {
                        link.setAttribute('href', '/merarashifal/<?php echo self::PAGE_SLUG; ?>/' + lastPart + '/');
                    }
                }
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }
}

// Auto-boot engine
MR_Horoscope_API_Engine::instance();
