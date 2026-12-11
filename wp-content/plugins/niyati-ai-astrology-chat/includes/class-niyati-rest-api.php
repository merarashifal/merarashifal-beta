<?php
/**
 * REST API Endpoints for Niyati Astrology Chat
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_REST_API {

    const NAMESPACE = 'niyati/v1';

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_filter('rest_authentication_errors', [__CLASS__, 'handle_rest_auth_errors'], 101);
    }

    /**
     * Intercept stale nonce errors for Niyati endpoints.
     * Prevents 403 rest_cookie_invalid_nonce lockouts when page cache, social login redirects (NSL),
     * or stale browser tabs are used.
     */
    public static function handle_rest_auth_errors($errors) {
        if (is_wp_error($errors) && $errors->get_error_code() === 'rest_cookie_invalid_nonce') {
            $rest_route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
            if (empty($rest_route) && isset($_SERVER['REQUEST_URI'])) {
                $rest_route = $_SERVER['REQUEST_URI'];
            }
            if (strpos($rest_route, 'niyati/v1') !== false) {
                // If user has a valid login auth cookie, authenticate them directly
                $cookie_user = wp_validate_auth_cookie('', 'logged_in');
                if ($cookie_user) {
                    wp_set_current_user($cookie_user);
                    return true;
                }
                // If guest, set current user to 0 and allow through to endpoint
                wp_set_current_user(0);
                return true;
            }
        }
        return $errors;
    }

    public static function register_routes() {
        // Init Config & Quota info
        register_rest_route(self::NAMESPACE, '/init', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_init'],
            'permission_callback' => '__return_true',
        ]);

        // Compute Chart & Start Session
        register_rest_route(self::NAMESPACE, '/compute-chart', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_compute_chart'],
            'permission_callback' => '__return_true',
        ]);

        // Chat Message
        register_rest_route(self::NAMESPACE, '/chat', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_chat'],
            'permission_callback' => '__return_true',
        ]);

        // Chat Message (Streaming Server-Sent Events)
        register_rest_route(self::NAMESPACE, '/chat-stream', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_chat_stream'],
            'permission_callback' => '__return_true',
        ]);

        // Create Payment Order for Credits
        register_rest_route(self::NAMESPACE, '/create-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_create_order'],
            'permission_callback' => '__return_true',
        ]);

        // Verify Payment & Credit Wallet
        register_rest_route(self::NAMESPACE, '/verify-payment', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_verify_payment'],
            'permission_callback' => '__return_true',
        ]);

        // Record Payment Failure or Drop-off
        register_rest_route(self::NAMESPACE, '/fail-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_fail_order'],
            'permission_callback' => '__return_true',
        ]);

        // City Search
        register_rest_route(self::NAMESPACE, '/cities', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_city_search'],
            'permission_callback' => '__return_true',
        ]);

        // Reset & Archive Chat Session
        register_rest_route(self::NAMESPACE, '/reset-chat', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_reset_chat'],
            'permission_callback' => '__return_true',
        ]);

        // Get Past Chat Consultations History
        register_rest_route(self::NAMESPACE, '/chat-history', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_get_chat_history'],
            'permission_callback' => '__return_true',
        ]);

        // Get Specific Past Consultation Transcript
        register_rest_route(self::NAMESPACE, '/chat-archive-session', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_get_archive_session'],
            'permission_callback' => '__return_true',
        ]);

        // Request Elaborated / Deep-Dive Astrological Reading
        register_rest_route(self::NAMESPACE, '/elaborate', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_elaborate'],
            'permission_callback' => '__return_true',
        ]);

        // Voice Consultation Endpoint (15s input -> 30s Niyati output, burns 5 credits)
        register_rest_route(self::NAMESPACE, '/voice-chat', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_voice_chat'],
            'permission_callback' => '__return_true',
        ]);

        // Secure Voice Media Streaming Endpoint (20 days caching)
        register_rest_route(self::NAMESPACE, '/voice-media', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_stream_voice_media'],
            'permission_callback' => '__return_true',
        ]);

        // Switch active astrologer persona and load separate thread (reusing saved Kundli)
        register_rest_route(self::NAMESPACE, '/switch-astrologer', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_switch_astrologer'],
            'permission_callback' => '__return_true',
        ]);

        // On-demand TTS Read-Aloud for a text reply (deducts tts_read_credits_cost)
        register_rest_route(self::NAMESPACE, '/tts-read', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_tts_read'],
            'permission_callback' => '__return_true',
        ]);

        // Public cached voice sample endpoint for Astrologers Directory cards
        register_rest_route(self::NAMESPACE, '/astrologer-sample', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_astrologer_sample'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Get default settings with fallbacks
     */
    public static function get_settings() {
        $defaults = [
            'bot_name'              => 'Niyati',
            'bot_title'             => 'Vedic Astrologer (वैदिक ज्योतिषी)',
            'floating_enabled'      => '1',
            'theme_color'           => '#D97706',
            'free_limit_new_user'   => 3,
            'free_limit_old_user'   => 1,
            'limit_reset_period'    => 'daily',
            'welcome_msg_hi'        => "नमस्ते! मैं नियति हूँ, आपकी व्यक्तिगत वैदिक ज्योतिषी। आपकी जन्म कुंडली का अध्ययन कर मैं आपके जीवन, करियर, प्रेम और भाग्य के प्रश्नों का समाधान कर सकती हूँ।",
            'welcome_msg_en'        => "Namaste! I am Niyati, your personal Vedic Astrologer. By analyzing your authentic birth chart, I will guide you with accurate planetary insights, career prospects, and remedies.",
            'welcome_msg_hinglish'  => "Namaste! Main Niyati hoon, aapki personal Vedic Astrologer. Aapki kundli ke grah-nakshatra dekh kar main aapke career, shaadi aur life ke sawaalon ka sahi margdarshan karungi.",
            'questions_hi'          => "मेरी शादी कब तक होगी और वैवाहिक जीवन कैसा रहेगा?\nकरियर में प्रमोशन या नई नौकरी का सही समय कब है?\nक्या मुझ पर शनि की साढ़ेसाती या मंगल दोष का प्रभाव है?\nमेरी आर्थिक स्थिति कब सुधरेगी?\nमेरे जीवन के संकट दूर करने के लिए कौन सा सरल उपाय करें?",
            'questions_en'          => "When will I get married and how will my partner be?\nWhen is the ideal time for career advancement or job change?\nAm I undergoing Sade Sati or affected by Mangal Dosha?\nWhat does my chart say about financial prosperity?\nWhich Vedic remedies or mantras will bring me peace and success?",
            'questions_hinglish'    => "Meri shaadi kab tak hogi aur life partner kaisa hoga?\nJob change ya promotion ke liye favorable time kab aa raha hai?\nKya meri kundli mein Shani ki Sade Sati ya Manglik dosh hai?\nFinance aur income improve hone ke yoga kab hain?\nMeri current dasha ke liye sabse best upay kya hai?",
            'razorpay_key_id'       => '',
            'razorpay_key_secret'   => '',
            'razorpay_test_mode'    => '1',
            'archive_retention_days'=> 90,
            'elaborate_credits_cost'=> 1,
        ];

        $saved = get_option('niyati_chat_settings', []);
        return wp_parse_args($saved, $defaults);
    }

    /**
     * Get active Razorpay Key ID (prioritizes Central MR_Razorpay gateway)
     */
    public static function get_razorpay_key_id() {
        if (defined('Razorpay_Live_API_Key') && !empty(Razorpay_Live_API_Key)) {
            return trim(Razorpay_Live_API_Key);
        }
        if (defined('MR_RAZORPAY_LIVE_KEY_ID') && !empty(MR_RAZORPAY_LIVE_KEY_ID)) {
            return trim(MR_RAZORPAY_LIVE_KEY_ID);
        }
        return '';
    }

    /**
     * Get active Razorpay Key Secret (strictly from wp-config.php)
     */
    public static function get_razorpay_key_secret() {
        if (defined('Razorpay_Live_Secret_Key') && !empty(Razorpay_Live_Secret_Key)) {
            return trim(Razorpay_Live_Secret_Key);
        }
        if (defined('MR_RAZORPAY_LIVE_KEY_SECRET') && !empty(MR_RAZORPAY_LIVE_KEY_SECRET)) {
            return trim(MR_RAZORPAY_LIVE_KEY_SECRET);
        }
        return '';
    }

    /**
     * Get active Razorpay Gateway Mode ('test' or 'live')
     */
    public static function get_razorpay_mode() {
        if (class_exists('MR_Razorpay')) {
            return MR_Razorpay::get_mode();
        }
        $settings = self::get_settings();
        return (!empty($settings['razorpay_test_mode']) && $settings['razorpay_test_mode'] === '1') ? 'test' : 'live';
    }

    /**
     * Handle Init: returns bot data, current user quota & wallet balance
     */
    public static function handle_init($request) {
        $settings = self::get_settings();
        $visitor_id = Niyati_Limits::get_visitor_id();
        $user_id = get_current_user_id();
        if (!$user_id) {
            $cookie_user = wp_validate_auth_cookie('', 'logged_in');
            if ($cookie_user) {
                $user_id = $cookie_user;
                wp_set_current_user($user_id);
            }
        }
        $is_logged_in = ($user_id > 0) && is_user_logged_in();

        $quota = Niyati_Limits::check_quota($visitor_id);
        $paid_credits = Niyati_Wallet::get_balance($visitor_id, $user_id);

        $questions_by_lang = [
            'hi'       => array_filter(array_map('trim', explode("\n", $settings['questions_hi']))),
            'en'       => array_filter(array_map('trim', explode("\n", $settings['questions_en']))),
            'hinglish' => array_filter(array_map('trim', explode("\n", $settings['questions_hinglish']))),
        ];

        $packs = array_values(Niyati_Wallet::get_packs(true));

        $requested_astro = sanitize_key($request->get_param('astrologer_id') ?? '');
        $active_astro = self::resolve_astrologer($requested_astro);
        $astro_id = $active_astro['id'];

        $chat_history = [];
        $saved_profiles = [];
        $active_chart_token = '';
        if ($is_logged_in && class_exists('Niyati_Storage')) {
            $active_chat = Niyati_Storage::get_active_chat($user_id, $astro_id);
            if (!empty($active_chat['messages'])) {
                $chat_history = $active_chat['messages'];
            }
            if (!empty($active_chat['chart_token'])) {
                $active_chart_token = $active_chat['chart_token'];
            }
            $saved_kundlis = Niyati_Storage::get_saved_kundlis($user_id);
            if (!empty($saved_kundlis)) {
                $saved_profiles = array_values($saved_kundlis);
            }
        }

        $astrologers_public = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_public_list() : [];
        $active_public = null;
        foreach ($astrologers_public as $ap) {
            if ($ap['id'] === $astro_id) {
                $active_public = $ap;
                break;
            }
        }
        $tts_configured = (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured());

        return rest_ensure_response([
            'success'               => true,
            'bot_name'              => $active_astro['name'] ?? $settings['bot_name'],
            'bot_title'             => $active_astro['title'] ?? $settings['bot_title'],
            'avatar_url'            => !empty($active_astro['icon_url']) ? $active_astro['icon_url'] : (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg'),
            'default_astrologer_id' => 'niyati',
            'active_astrologer_id'  => $astro_id,
            'active_astrologer'     => $active_public,
            'astrologers'           => $astrologers_public,
            'tts_configured'        => $tts_configured,
            'theme'                 => $settings['theme_color'],
            'welcome'               => [
                'hi'       => $settings['welcome_msg_hi'],
                'en'       => $settings['welcome_msg_en'],
                'hinglish' => $settings['welcome_msg_hinglish'],
            ],
            'questions'             => $questions_by_lang,
            'quota'                 => $quota,
            'paid_credits'          => $paid_credits,
            'validity'              => Niyati_Wallet::get_validity_info($visitor_id, $user_id),
            'packs'                 => $packs,
            'razorpay_key_id'       => self::get_razorpay_key_id(),
            'razorpay_test_mode'    => self::get_razorpay_mode() === 'test',
            'visitor_id'            => $visitor_id,
            'nonce'                 => wp_create_nonce('wp_rest'),
            'is_logged_in'          => $is_logged_in,
            'login_url'             => wp_login_url(wp_get_referer() ?: home_url()),
            'nudge'                 => class_exists('Niyati_Nudge') ? Niyati_Nudge::get_active_nudge() : ['enabled' => false],
            'chat_history'          => $chat_history,
            'saved_profiles'        => $saved_profiles,
            'active_chart_token'    => $active_chart_token,
            'checkout_url'          => class_exists('MR_Checkout') ? MR_Checkout::get_checkout_url() : home_url('/checkout/'),
            'voice_enabled'         => defined('NIYATI_VOICE_ENABLED') && NIYATI_VOICE_ENABLED === true,
        ]);
    }

    /**
     * Handle Chart Computation and Welcome Greeting
     */
    public static function handle_compute_chart($request) {
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        $user_id = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }

        $lang = sanitize_text_field($params['lang'] ?? 'en');

        // Non-logged in user will not get service till logged in
        if (!$user_id) {
            $login_err = ($lang === 'hi') 
                ? 'नियति ज्योतिष सेवा का उपयोग करने के लिए कृपया पहले अपने खाते में लॉगिन करें।' 
                : 'Please log in to your account first to access Niyati astrology consultations.';
            return new WP_Error('login_required', $login_err, [
                'status'    => 401,
                'login_url' => wp_login_url(wp_get_referer() ?: home_url())
            ]);
        }

        $name = sanitize_text_field($params['name'] ?? 'Friend');
        $gender = sanitize_key($params['gender'] ?? 'male');
        if (!in_array($gender, ['male', 'female'], true)) {
            $gender = 'male';
        }
        $dob  = sanitize_text_field($params['dob'] ?? '');
        // Standardize DOB to ISO format (YYYY-MM-DD)
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', trim($dob), $m)) {
            $dob = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        }
        $tob  = sanitize_text_field($params['tob'] ?? '12:00');
        $lat  = floatval($params['lat'] ?? 28.6139);
        $lon  = floatval($params['lon'] ?? 77.2090);
        $pob  = sanitize_text_field($params['pob'] ?? 'Delhi, India');
        $tz   = floatval($params['tz'] ?? 5.5);

        if (empty($dob)) {
            $dob_err = ($lang === 'hi') ? 'कृपया जन्म तिथि दर्ज करें।' : 'Please provide your Date of Birth.';
            return new WP_Error('missing_dob', $dob_err, ['status' => 400]);
        }

        $birth_input = [
            'name'   => $name,
            'gender' => $gender,
            'dob'    => $dob,
            'tob'    => $tob,
            'pob'    => $pob,
            'lat'    => $lat,
            'lon'    => $lon,
            'tz'     => $tz,
            'lang'   => $lang,
        ];

        $profile = null;
        $profile_hash = '';

        // 1. Check if user already entered this family member before (0 AstroAllAPI cost!)
        if (class_exists('Niyati_Storage') && $user_id > 0) {
            $profile_hash = Niyati_Storage::get_profile_hash($birth_input);
            $saved = Niyati_Storage::find_saved_kundli($user_id, $birth_input);
            if ($saved && is_array($saved)) {
                $profile = $saved;
                $profile['name'] = $name;
                $profile['gender'] = $gender;
            }
        }

        // 2. If not already saved in user's family Kundli file, call AstroAllAPI once & save to disk
        if (!$profile) {
            $profile = Niyati_Vedic_API::get_kundli_profile($birth_input);
            if (is_array($profile)) {
                $profile['gender'] = $gender;
            }
            if (class_exists('Niyati_Storage') && $user_id > 0 && !empty($profile)) {
                Niyati_Storage::save_kundli_profile($user_id, $birth_input, $profile);
            }
        } else {
            $profile['gender'] = $gender;
        }

        // Generate session chart token (cached for 30 days)
        $chart_token = 'chk_' . md5($name . '_' . $dob . '_' . $tob . '_' . $user_id);
        set_transient('niyati_sess_' . $chart_token, $profile, 30 * DAY_IN_SECONDS);

        // Resolve requested astrologer persona (defaults to Prime Niyati)
        $astrologer = self::resolve_astrologer(sanitize_key($params['astrologer_id'] ?? ''));
        $astro_id   = $astrologer['id'];
        $astro_name = $astrologer['name'] ?? 'Niyati';

        $client_time_greeting = !empty($params['time_greeting']) ? sanitize_text_field($params['time_greeting']) : '';
        $greeting = self::build_chart_greeting($astrologer, $profile, $lang, $client_time_greeting);

        // Initialize active chat session on disk for cross-device synchronization (separate per astrologer)
        if (class_exists('Niyati_Storage') && $user_id > 0) {
            Niyati_Storage::set_active_chat_session($user_id, $chart_token, $profile_hash, $name, $greeting, $astro_id, $astro_name);
        }

        return rest_ensure_response([
            'success'       => true,
            'astrologer_id' => $astro_id,
            'chart_token'   => $chart_token,
            'greeting'      => $greeting,
            'profile'       => [
                'name'      => $profile['name'],
                'gender'    => $gender,
                'dob'       => $dob,
                'ascendant' => $profile['ascendant'],
                'moon_sign' => $profile['moon_sign'],
                'dasha'     => $profile['current_dasha'] ?? null,
                'doshas'    => $profile['doshas'] ?? null,
            ]
        ]);
    }

    /**
     * Defense-in-depth: Block automated bots, scrapers, and aggressive flooders
     */
    private static function verify_request_safety() {
        if (class_exists('Niyati_Gemini_API') && Niyati_Gemini_API::is_crawler_or_bot()) {
            return new WP_Error('bot_forbidden', 'Automated access not permitted.', ['status' => 403]);
        }

        $client_ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $rate_key = 'niyati_rate_' . md5($client_ip);
        $attempts = (int) get_transient($rate_key);
        if ($attempts >= 20) {
            return new WP_Error('rate_limit', 'Too many requests. Please wait a moment.', ['status' => 429]);
        }
        set_transient($rate_key, $attempts + 1, 60);

        return true;
    }

    /**
     * Handle Chat Message: Checks Free Quota first, then Paid Wallet Credits
     */
    public static function handle_chat($request) {
        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        $message       = sanitize_text_field($params['message'] ?? '');
        $chart_token   = sanitize_text_field($params['chart_token'] ?? '');
        $history       = $params['history'] ?? [];
        $astrologer_id = sanitize_key($params['astrologer_id'] ?? 'niyati');
        $lang          = sanitize_text_field($params['lang'] ?? 'en');
        if (class_exists('Niyati_Gemini_API')) {
            $lang = Niyati_Gemini_API::resolve_language($message, $lang);
        }

        if (empty($message)) {
            $empty_err = ($lang === 'hi') ? 'संदेश रिक्त नहीं हो सकता।' : 'Message cannot be empty.';
            return new WP_Error('empty_message', $empty_err, ['status' => 400]);
        }

        $visitor_id = Niyati_Limits::get_visitor_id();
        $user_id = get_current_user_id();
        if (!$user_id) {
            $cookie_user = wp_validate_auth_cookie('', 'logged_in');
            if ($cookie_user) {
                $user_id = $cookie_user;
                wp_set_current_user($user_id);
            }
        }
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }

        $astrologer       = self::resolve_astrologer($astrologer_id);
        $astro_id         = $astrologer['id'];
        $astro_name       = $astrologer['name'] ?? 'Niyati';
        $chat_cost        = max(1, intval($astrologer['chat_credits_cost'] ?? 1));
        $allow_free_quota = !empty($astrologer['allow_free_quota']);
        $elaborate_cost   = max(1, intval($astrologer['elaborate_credits_cost'] ?? 1));
        $tts_read_cost    = max(1, intval($astrologer['tts_read_credits_cost'] ?? 2));
        $tts_configured   = (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured());

        // Non-logged in user will not get service till logged in
        if (!$user_id) {
            $login_err = ($lang === 'hi') 
                ? "{$astro_name} से चैट जारी रखने के लिए कृपया पहले अपने खाते में लॉगिन करें।" 
                : "Please log in to your account first to continue chatting with {$astro_name}.";
            return new WP_Error('login_required', $login_err, [
                'status'    => 401,
                'login_url' => wp_login_url(wp_get_referer() ?: home_url())
            ]);
        }

        // 1. Check Free Quota (only if allowed for this astrologer) & Paid Balance
        $credit_status = self::check_service_credits($visitor_id, $user_id, $chat_cost, $allow_free_quota);
        $free_quota    = $credit_status['free_quota'];
        $paid_balance  = $credit_status['paid_balance'];

        // Pre-check for site directory navigation / report search intent
        $is_nav_query = self::is_navigation_query($message);

        // 2. TIER 1 GUARDRAIL CHECK: Fast Deterministic Interception for Sensitive Questions
        if (class_exists('Niyati_Guardrails')) {
            $guardrail = Niyati_Guardrails::check_message($message, $lang);
            if (!empty($guardrail['triggered'])) {
                if (class_exists('Niyati_Storage') && $user_id > 0) {
                    Niyati_Storage::append_chat_turn($user_id, $message, $guardrail['reply'], ['astrologer_id' => $astro_id], $astro_id);
                }
                return rest_ensure_response([
                    'success'          => true,
                    'astrologer_id'    => $astro_id,
                    'guardrail'        => true,
                    'category'         => $guardrail['category'],
                    'reply'            => $guardrail['reply'],
                    'used_credit_type' => 'none',
                    'quota'            => $free_quota,
                    'paid_credits'     => $paid_balance
                ]);
            }
        }

        // 3. Quota check: Allow if user has credits OR if query is a free site directory navigation query
        if (!$credit_status['allowed'] && !$is_nav_query) {
            return rest_ensure_response(self::build_insufficient_credits_payload(
                $astrologer,
                $chat_cost,
                $allow_free_quota,
                $free_quota,
                $paid_balance,
                $lang
            ));
        }

        // Retrieve cached or saved Kundli profile
        $profile = self::resolve_chart_data($chart_token, $user_id);

        // Call Gemini (Tier 2 Guardrails & Site Navigation embedded in prompt)
        $res = Niyati_Gemini_API::generate_chat_response($message, $profile, $history, $lang, $astro_id);

        if ($res['success']) {
            $is_llm_guardrail = false;
            if (preg_match('/\[DECL[A-Z_]*\]/i', $res['reply'])) {
                $is_llm_guardrail = true;
                $res['reply'] = trim(preg_replace('/\[DECL[A-Z_]*\]/i', '', $res['reply']));
                if (class_exists('Niyati_Guardrails')) {
                    $res['reply'] .= Niyati_Guardrails::get_credit_preservation_note($lang);
                }
            } elseif (class_exists('Niyati_Guardrails') && Niyati_Guardrails::is_guardrail_response($res['reply'])) {
                $is_llm_guardrail = true;
                $res['reply'] = trim(preg_replace('/\[DECL[A-Z_]*\]/i', '', $res['reply']));
                if (strpos($res['reply'], 'credit') === false && strpos($res['reply'], 'क्रेडिट') === false) {
                    $res['reply'] .= Niyati_Guardrails::get_credit_preservation_note($lang);
                }
            }

            $is_site_navigation = false;
            if (!$is_llm_guardrail && !empty($is_nav_query)) {
                if (self::is_site_navigation_response($res['reply'], $message)) {
                    $is_site_navigation = true;
                }
            }

            $res['reply'] = trim(preg_replace('/\[(?:DECL|NAV)[A-Z_]*\]/i', '', $res['reply']));

            if ($is_llm_guardrail) {
                if (class_exists('Niyati_Storage') && $user_id > 0) {
                    Niyati_Storage::append_chat_turn($user_id, $message, $res['reply'], ['astrologer_id' => $astro_id], $astro_id);
                }
                return rest_ensure_response([
                    'success'          => true,
                    'astrologer_id'    => $astro_id,
                    'guardrail'        => true,
                    'reply'            => $res['reply'],
                    'used_credit_type' => 'none',
                    'quota'            => $free_quota,
                    'paid_credits'     => $paid_balance
                ]);
            }

            if ($is_site_navigation) {
                if (strpos($res['reply'], 'credit') === false && strpos($res['reply'], 'क्रेडिट') === false) {
                    $res['reply'] .= self::get_navigation_credit_preservation_note($lang);
                }
                if (class_exists('Niyati_Storage') && $user_id > 0) {
                    Niyati_Storage::append_chat_turn($user_id, $message, $res['reply'], ['astrologer_id' => $astro_id], $astro_id);
                }
                return rest_ensure_response([
                    'success'          => true,
                    'astrologer_id'    => $astro_id,
                    'navigation'       => true,
                    'reply'            => $res['reply'],
                    'used_credit_type' => 'none',
                    'quota'            => $free_quota,
                    'paid_credits'     => $paid_balance
                ]);
            }

            // Fallback check: If user lacked credits and query was neither guardrail nor genuine site navigation
            if (!$credit_status['allowed']) {
                return rest_ensure_response(self::build_insufficient_credits_payload(
                    $astrologer,
                    $chat_cost,
                    $allow_free_quota,
                    $free_quota,
                    $paid_balance,
                    $lang
                ));
            }

            // Clean any accidental credit disclaimer note
            $res['reply'] = preg_replace('/\s*\*\s*\((?:Note|सूचना):[^\)]*(?:credit|क्रेडिट)[^\)]*\)\s*\*\s*/iu', '', $res['reply']);
            $res['reply'] = preg_replace('/\s*\*\s*\(Note:\s*Your chat credit has not been deducted[^\)]*\)\s*\*\s*/i', '', $res['reply']);
            $res['reply'] = preg_replace('/\s*\*\s*\(सूचना:\s*इस प्रश्न के लिए आपके चैट क्रेडिट[^\)]*\)\s*\*\s*/iu', '', $res['reply']);
            $res['reply'] = preg_replace('/\s*\*\s*\(Note:\s*Is sawaal ke liye aapka chat credit[^\)]*\)\s*\*\s*/i', '', $res['reply']);
            $res['reply'] = trim($res['reply']);

            $deduction = self::deduct_service_credits($visitor_id, $user_id, $chat_cost, $allow_free_quota);
            $updated_quota    = $deduction['quota'];
            $remaining_paid   = $deduction['paid_credits'];
            $used_credit_type = $deduction['used_credit_type'];

            $cta_cards = class_exists('Niyati_Linker') ? Niyati_Linker::get_matching_cta_cards($res['reply'], $message, 2) : [];

            if (class_exists('Niyati_Astrologers')) {
                Niyati_Astrologers::record_consultation_turn($astro_id, $visitor_id);
            }

            // Persist conversation turn to user's separate astrologer disk file
            if (class_exists('Niyati_Storage') && $user_id > 0) {
                Niyati_Storage::append_chat_turn(
                    $user_id,
                    $message,
                    $res['reply'],
                    ['cta_cards' => $cta_cards, 'astrologer_id' => $astro_id],
                    $astro_id
                );
            }

            $can_elaborate = (!$is_llm_guardrail && !$is_site_navigation && $used_credit_type !== 'none' && !self::is_meta_greeting($message, $res['reply']));

            return rest_ensure_response([
                'success'          => true,
                'astrologer_id'    => $astro_id,
                'reply'            => $res['reply'],
                'cta_cards'        => $cta_cards,
                'used_credit_type' => $used_credit_type,
                'credits_deducted' => $chat_cost,
                'quota'            => $updated_quota,
                'paid_credits'     => $remaining_paid,
                'can_elaborate'    => $can_elaborate,
                'elaborate_cost'   => $elaborate_cost,
                'can_tts_read'     => $tts_configured,
                'tts_read_cost'    => $tts_read_cost,
                'question'         => $message
            ]);
        }

        return rest_ensure_response([
            'success'      => false,
            'reply'        => $res['reply'],
            'error'        => $res['error'] ?? 'Unknown error',
            'quota'        => $free_quota,
            'paid_credits' => $paid_balance
        ]);
    }

    /**
     * Send SSE HTTP headers and flush buffers
     */
    public static function send_sse_headers() {
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', 'off');
        @ini_set('implicit_flush', '1');

        if (!headers_sent()) {
            header('Content-Type: text/event-stream; charset=utf-8');
            header('Cache-Control: no-cache, no-transform, must-revalidate');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
            header('Content-Encoding: none');
        }
        while (ob_get_level()) {
            @ob_end_flush();
        }
        if (function_exists('ob_implicit_flush')) {
            @ob_implicit_flush(true);
        }
        // Send initial 2KB SSE comment padding to immediately defeat Apache/FastCGI/proxy buffering
        echo ":" . str_repeat(" ", 2048) . "\n\n";
        @flush();
    }

    /**
     * Handle Streaming Chat Message via Server-Sent Events (SSE)
     */
    public static function handle_chat_stream($request) {
        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        $params = $request->get_json_params() ?: $request->get_params();

        $message       = sanitize_text_field($params['message'] ?? '');
        $chart_token   = sanitize_text_field($params['chart_token'] ?? '');
        $history       = $params['history'] ?? [];
        $astrologer_id = sanitize_key($params['astrologer_id'] ?? 'niyati');
        $lang          = sanitize_text_field($params['lang'] ?? 'en');
        if (class_exists('Niyati_Gemini_API')) {
            $lang = Niyati_Gemini_API::resolve_language($message, $lang);
        }

        if (empty($message)) {
            return new WP_Error('empty_message', 'Message cannot be empty', ['status' => 400]);
        }

        $visitor_id = Niyati_Limits::get_visitor_id();
        $user_id = get_current_user_id();
        if (!$user_id) {
            $cookie_user = wp_validate_auth_cookie('', 'logged_in');
            if ($cookie_user) {
                $user_id = $cookie_user;
                wp_set_current_user($user_id);
            }
        }
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }

        $astrologer       = self::resolve_astrologer($astrologer_id);
        $astro_id         = $astrologer['id'];
        $astro_name       = $astrologer['name'] ?? 'Niyati';
        $chat_cost        = max(1, intval($astrologer['chat_credits_cost'] ?? 1));
        $allow_free_quota = !empty($astrologer['allow_free_quota']);
        $elaborate_cost   = max(1, intval($astrologer['elaborate_credits_cost'] ?? 1));
        $tts_read_cost    = max(1, intval($astrologer['tts_read_credits_cost'] ?? 2));
        $tts_configured   = (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured());

        if (!$user_id) {
            $login_err = ($lang === 'hi') 
                ? "{$astro_name} से चैट जारी रखने के लिए कृपया पहले अपने खाते में लॉगिन करें।" 
                : "Please log in to your account first to continue chatting with {$astro_name}.";
            return new WP_Error('login_required', $login_err, [
                'status'    => 401,
                'login_url' => wp_login_url(wp_get_referer() ?: home_url())
            ]);
        }

        $credit_status = self::check_service_credits($visitor_id, $user_id, $chat_cost, $allow_free_quota);
        $free_quota    = $credit_status['free_quota'];
        $paid_balance  = $credit_status['paid_balance'];
        $is_nav_query  = self::is_navigation_query($message);

        // Tier 1 Guardrails: Fast Deterministic Check
        if (class_exists('Niyati_Guardrails')) {
            $guardrail = Niyati_Guardrails::check_message($message, $lang);
            if (!empty($guardrail['triggered'])) {
                if (class_exists('Niyati_Storage') && $user_id > 0) {
                    Niyati_Storage::append_chat_turn($user_id, $message, $guardrail['reply'], ['astrologer_id' => $astro_id], $astro_id);
                }
                self::send_sse_headers();
                echo "data: " . wp_json_encode(['token' => $guardrail['reply']]) . "\n\n";
                echo "data: " . wp_json_encode([
                    'done'             => true,
                    'astrologer_id'    => $astro_id,
                    'guardrail'        => true,
                    'category'         => $guardrail['category'],
                    'full_text'        => $guardrail['reply'],
                    'used_credit_type' => 'none',
                    'quota'            => $free_quota,
                    'paid_credits'     => $paid_balance,
                    'question'         => $message
                ]) . "\n\n";
                exit;
            }
        }

        // Quota check
        if (!$credit_status['allowed'] && !$is_nav_query) {
            return rest_ensure_response(self::build_insufficient_credits_payload(
                $astrologer,
                $chat_cost,
                $allow_free_quota,
                $free_quota,
                $paid_balance,
                $lang
            ));
        }

        $profile = self::resolve_chart_data($chart_token, $user_id);

        self::send_sse_headers();

        $res = Niyati_Gemini_API::stream_chat_response($message, $profile, $history, $lang, function($token) {
            echo "data: " . wp_json_encode(['token' => $token]) . "\n\n";
            if (ob_get_level()) {
                @ob_flush();
            }
            flush();
        }, $astro_id);

        if ($res['success']) {
            $is_llm_guardrail = false;
            if (preg_match('/\[DECL[A-Z_]*\]/i', $res['reply'])) {
                $is_llm_guardrail = true;
                $res['reply'] = trim(preg_replace('/\[DECL[A-Z_]*\]/i', '', $res['reply']));
                if (class_exists('Niyati_Guardrails')) {
                    $res['reply'] .= Niyati_Guardrails::get_credit_preservation_note($lang);
                }
            } elseif (class_exists('Niyati_Guardrails') && Niyati_Guardrails::is_guardrail_response($res['reply'])) {
                $is_llm_guardrail = true;
                $res['reply'] = trim(preg_replace('/\[DECL[A-Z_]*\]/i', '', $res['reply']));
                if (strpos($res['reply'], 'credit') === false && strpos($res['reply'], 'क्रेडिट') === false) {
                    $res['reply'] .= Niyati_Guardrails::get_credit_preservation_note($lang);
                }
            }

            $is_site_navigation = false;
            if (!$is_llm_guardrail && !empty($is_nav_query)) {
                if (self::is_site_navigation_response($res['reply'], $message)) {
                    $is_site_navigation = true;
                }
            }

            $res['reply'] = trim(preg_replace('/\[(?:DECL|NAV)[A-Z_]*\]/i', '', $res['reply']));

            if ($is_llm_guardrail || $is_site_navigation) {
                if ($is_site_navigation && strpos($res['reply'], 'credit') === false && strpos($res['reply'], 'क्रेडिट') === false) {
                    $res['reply'] .= self::get_navigation_credit_preservation_note($lang);
                }
                if (class_exists('Niyati_Storage') && $user_id > 0) {
                    Niyati_Storage::append_chat_turn($user_id, $message, $res['reply'], ['astrologer_id' => $astro_id], $astro_id);
                }
                echo "data: " . wp_json_encode([
                    'done'             => true,
                    'astrologer_id'    => $astro_id,
                    'guardrail'        => $is_llm_guardrail,
                    'navigation'       => $is_site_navigation,
                    'full_text'        => $res['reply'],
                    'used_credit_type' => 'none',
                    'quota'            => $free_quota,
                    'paid_credits'     => $paid_balance,
                    'question'         => $message
                ]) . "\n\n";
                exit;
            }

            if (!$credit_status['allowed']) {
                $err_payload = self::build_insufficient_credits_payload($astrologer, $chat_cost, $allow_free_quota, $free_quota, $paid_balance, $lang);
                echo "data: " . wp_json_encode([
                    'error'          => true,
                    'quota_exceeded' => true,
                    'needs_recharge' => true,
                    'reply'          => $err_payload['reply'],
                    'quota'          => $free_quota,
                    'paid_credits'   => $paid_balance
                ]) . "\n\n";
                exit;
            }

            $res['reply'] = preg_replace('/\s*\*\s*\((?:Note|सूचना):[^\)]*(?:credit|क्रेडिट)[^\)]*\)\s*\*\s*/iu', '', $res['reply']);
            $res['reply'] = trim($res['reply']);

            $deduction = self::deduct_service_credits($visitor_id, $user_id, $chat_cost, $allow_free_quota);
            $updated_quota    = $deduction['quota'];
            $remaining_paid   = $deduction['paid_credits'];
            $used_credit_type = $deduction['used_credit_type'];

            $cta_cards = class_exists('Niyati_Linker') ? Niyati_Linker::get_matching_cta_cards($res['reply'], $message, 2) : [];

            if (class_exists('Niyati_Astrologers')) {
                Niyati_Astrologers::record_consultation_turn($astro_id, $visitor_id);
            }

            if (class_exists('Niyati_Storage') && $user_id > 0) {
                Niyati_Storage::append_chat_turn(
                    $user_id,
                    $message,
                    $res['reply'],
                    ['cta_cards' => $cta_cards, 'astrologer_id' => $astro_id],
                    $astro_id
                );
            }

            $can_elaborate = ($used_credit_type !== 'none' && !self::is_meta_greeting($message, $res['reply']));

            echo "data: " . wp_json_encode([
                'done'             => true,
                'astrologer_id'    => $astro_id,
                'full_text'        => $res['reply'],
                'cta_cards'        => $cta_cards,
                'used_credit_type' => $used_credit_type,
                'credits_deducted' => $chat_cost,
                'quota'            => $updated_quota,
                'paid_credits'     => $remaining_paid,
                'can_elaborate'    => $can_elaborate,
                'elaborate_cost'   => $elaborate_cost,
                'can_tts_read'     => $tts_configured,
                'tts_read_cost'    => $tts_read_cost,
                'question'         => $message
            ]) . "\n\n";
            exit;
        }

        echo "data: " . wp_json_encode([
            'error'        => true,
            'reply'        => $res['reply'],
            'quota'        => $free_quota,
            'paid_credits' => $paid_balance
        ]) . "\n\n";
        exit;
    }

    /**
     * Handle Reset Chat: Archives active chat session on disk to .json.gz and resets active session
     */
    public static function handle_reset_chat($request) {
        $params = $request->get_json_params() ?: $request->get_params();
        $user_id = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }
        $astrologer_id = sanitize_key($params['astrologer_id'] ?? 'niyati');

        if ($user_id > 0 && class_exists('Niyati_Storage')) {
            Niyati_Storage::archive_active_chat($user_id, $astrologer_id);
        }

        return rest_ensure_response([
            'success'       => true,
            'astrologer_id' => $astrologer_id,
            'message'       => 'Chat session archived and reset.'
        ]);
    }

    /**
     * Get list of user's past archived chat consultations
     */
    public static function handle_get_chat_history($request) {
        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            return rest_ensure_response([
                'success'   => false,
                'logged_in' => false,
                'message'   => 'Please log in to view your past consultations.',
                'archives'  => []
            ]);
        }

        $archives = [];
        if (class_exists('Niyati_Storage')) {
            $archives = Niyati_Storage::get_user_archives_list($user_id);
        }

        return rest_ensure_response([
            'success'   => true,
            'logged_in' => true,
            'user_id'   => $user_id,
            'archives'  => $archives,
            'count'     => count($archives)
        ]);
    }

    /**
     * Get full transcript of a specific past consultation archive
     */
    public static function handle_get_archive_session($request) {
        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            return new WP_Error('not_logged_in', 'Please log in to view consultation archives.', ['status' => 401]);
        }

        $session_id = sanitize_text_field($request->get_param('session_id') ?? '');
        if (empty($session_id)) {
            return new WP_Error('missing_session_id', 'Session ID is required.', ['status' => 400]);
        }

        if (!class_exists('Niyati_Storage')) {
            return new WP_Error('storage_unavailable', 'Storage service unavailable.', ['status' => 500]);
        }

        $session = Niyati_Storage::get_archive_transcript($user_id, $session_id);
        if (!$session) {
            return new WP_Error('not_found', 'Consultation transcript not found or access denied.', ['status' => 404]);
        }

        return rest_ensure_response([
            'success' => true,
            'session' => $session
        ]);
    }

    /**
     * Check if a message is a meta greeting / introduction (not eligible for deep elaboration)
     */
    public static function is_meta_greeting($message, $reply = '') {
        $msg = trim(mb_strtolower($message, 'UTF-8'));
        $meta_patterns = [
            '/^(hi|hello|hey|namaste|pranam|namaskar|good\s*(morning|afternoon|evening))\b/iu',
            '/^(who\s*are\s*you|what\s*is\s*your\s*name|aap\s*kaun\s*ho|tum\s*kaun\s*ho|aapka\s*naam\s*kya\s*hai)\b/iu',
            '/^(kya\s*karti\s*ho|what\s*can\s*you\s*do|kaise\s*madad\s*karogi)\b/iu',
            '/^(thank\s*you|thanks|dhanyawad|shukriya|ok|okay|bye|alvida)\b/iu'
        ];
        foreach ($meta_patterns as $p) {
            if (preg_match($p, $msg)) {
                return true;
            }
        }
        if (mb_strlen($msg, 'UTF-8') < 12 && preg_match('/^(hi|hello|hey|namaste|ok|thanks)/iu', $msg)) {
            return true;
        }
        if (!empty($reply)) {
            $lower_rep = mb_strtolower($reply, 'UTF-8');
            if (preg_match('/^(i am niyati|main niyati hoon|main niyati hu|main aapki vedic astrologer hoon|namaste! main niyati)\b/iu', $lower_rep)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Handle Elaborated Deep-Dive Astrological Reading Request (Approx 200-250 words)
     */
    public static function handle_elaborate($request) {
        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        $params = $request->get_json_params() ?: $request->get_params();

        $user_id = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }

        $lang = sanitize_text_field($params['lang'] ?? 'en');

        if (!$user_id) {
            return new WP_Error('login_required', ($lang === 'hi' ? 'कृपया पहले लॉगिन करें।' : 'Please log in to continue.'), ['status' => 401]);
        }

        $question       = sanitize_text_field($params['question'] ?? '');
        $previous_reply = sanitize_textarea_field($params['previous_reply'] ?? '');
        $chart_token    = sanitize_text_field($params['chart_token'] ?? '');
        $visitor_id     = sanitize_text_field($params['visitor_id'] ?? Niyati_Limits::get_visitor_id());
        $astrologer_id  = sanitize_key($params['astrologer_id'] ?? 'niyati');

        if (empty($question)) {
            return new WP_Error('missing_question', 'Original question is missing.', ['status' => 400]);
        }

        $astrologer       = self::resolve_astrologer($astrologer_id);
        $astro_id         = $astrologer['id'];
        $allow_free_quota = !empty($astrologer['allow_free_quota']);
        $cost             = max(1, intval($astrologer['elaborate_credits_cost'] ?? 1));
        $tts_read_cost    = max(1, intval($astrologer['tts_read_credits_cost'] ?? 2));
        $tts_configured   = (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured());

        $credit_status = self::check_service_credits($visitor_id, $user_id, $cost, $allow_free_quota);
        $free_quota    = $credit_status['free_quota'];
        $paid_balance  = $credit_status['paid_balance'];

        if (!$credit_status['allowed']) {
            return rest_ensure_response(self::build_insufficient_credits_payload(
                $astrologer,
                $cost,
                $allow_free_quota,
                $free_quota,
                $paid_balance,
                $lang
            ));
        }

        // Get chart data (cached or fallback saved profile)
        $chart_data = self::resolve_chart_data($chart_token, $user_id, false);
        if (!$chart_data) {
            return new WP_Error('missing_chart', 'Birth chart data not found. Please regenerate chart.', ['status' => 400]);
        }

        // Call Gemini for 200-250 word deep-dive
        $res = Niyati_Gemini_API::generate_elaborated_response($question, $previous_reply, $chart_data, $lang, $astro_id);

        if (!$res['success'] || empty($res['reply'])) {
            return rest_ensure_response([
                'success'      => false,
                'reply'        => $res['reply'],
                'error'        => $res['error'] ?? 'Generation failed',
                'quota'        => $free_quota,
                'paid_credits' => $paid_balance
            ]);
        }

        $elaborated_reply = trim($res['reply']);

        $deduction        = self::deduct_service_credits($visitor_id, $user_id, $cost, $allow_free_quota);
        $updated_quota    = $deduction['quota'];
        $remaining_paid   = $deduction['paid_credits'];
        $used_credit_type = $deduction['used_credit_type'];

        $cta_cards = class_exists('Niyati_Linker') ? Niyati_Linker::get_matching_cta_cards($elaborated_reply, $question, 2) : [];

        if (class_exists('Niyati_Astrologers')) {
            Niyati_Astrologers::record_consultation_turn($astro_id, $visitor_id);
        }

        // Append to user separate astrologer disk storage
        if (class_exists('Niyati_Storage') && $user_id > 0) {
            $turn_note = ($lang === 'hi') ? "✨ [विस्तृत विश्लेषण] {$question}" : "✨ [Deep-Dive Analysis] {$question}";
            Niyati_Storage::append_chat_turn(
                $user_id,
                $turn_note,
                $elaborated_reply,
                ['is_elaborated' => true, 'cta_cards' => $cta_cards, 'astrologer_id' => $astro_id],
                $astro_id
            );
        }

        return rest_ensure_response([
            'success'          => true,
            'astrologer_id'    => $astro_id,
            'reply'            => $elaborated_reply,
            'cta_cards'        => $cta_cards,
            'is_elaborated'    => true,
            'cost'             => $cost,
            'used_credit_type' => $used_credit_type,
            'quota'            => $updated_quota,
            'paid_credits'     => $remaining_paid,
            'can_tts_read'     => $tts_configured,
            'tts_read_cost'    => $tts_read_cost
        ]);
    }

    /**
     * Handle Voice Consultation Turn
     * Input voice capped at 15s -> Output voice ~30s (65-80 words), uses astrologer's voice & pricing, stored 20 days.
     */
    public static function handle_voice_chat($request) {
        $voice_flag = defined('NIYATI_VOICE_ENABLED') && NIYATI_VOICE_ENABLED === true;
        $gcloud_ready = class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured();
        if (!$voice_flag && !$gcloud_ready) {
            return new WP_Error('voice_disabled', 'Voice consultation is currently disabled.', ['status' => 403]);
        }

        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        $params = $request->get_json_params() ?: $request->get_params();

        $user_id = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }

        $lang = sanitize_text_field($params['lang'] ?? 'hi');
        $is_localhost_test = (strpos(home_url(), 'localhost') !== false || strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false || php_sapi_name() === 'cli');

        if (!$user_id && $is_localhost_test) {
            $user_id = 1;
        }

        if (!$user_id) {
            return new WP_Error('login_required', ($lang === 'hi' ? 'वॉयस परामर्श के लिए कृपया पहले लॉगिन करें।' : 'Please log in to use voice consultations.'), ['status' => 401]);
        }

        $visitor_id    = sanitize_text_field($params['visitor_id'] ?? Niyati_Limits::get_visitor_id());
        $chart_token   = sanitize_text_field($params['chart_token'] ?? '');
        $astrologer_id = sanitize_key($params['astrologer_id'] ?? 'niyati');
        $audio_data    = $params['audio_data'] ?? ''; // Base64 data string
        $mime_type     = sanitize_text_field($params['mime_type'] ?? 'audio/webm');

        if (preg_match('/^data:([^;]+(?:;[^;]+)*);base64,(.+)$/s', $audio_data, $matches)) {
            $raw_mime = trim($matches[1]);
            $audio_data = trim($matches[2]);
            if (empty($mime_type) || $mime_type === 'audio/webm') {
                $mime_type = explode(';', $raw_mime)[0];
            }
        }
        $audio_data = str_replace(["\r", "\n", ' '], '', $audio_data);

        if (strpos($mime_type, ';') !== false) {
            $mime_type = trim(explode(';', $mime_type)[0]);
        }

        if (empty($audio_data)) {
            return new WP_Error('missing_audio', ($lang === 'hi' ? 'वॉयस ऑडियो डेटा प्राप्त नहीं हुआ।' : 'Audio voice data is required.'), ['status' => 400]);
        }

        $astrologer       = self::resolve_astrologer($astrologer_id);
        $astro_id         = $astrologer['id'];
        $allow_free_quota = !empty($astrologer['allow_free_quota']);
        $voice_cost       = max(1, intval($astrologer['voice_credits_cost'] ?? 5));

        $credit_status = self::check_service_credits($visitor_id, $user_id, $voice_cost, $allow_free_quota);
        $free_quota    = $credit_status['free_quota'];
        $paid_balance  = $credit_status['paid_balance'];

        if (!$credit_status['allowed']) {
            return rest_ensure_response(self::build_insufficient_credits_payload(
                $astrologer,
                $voice_cost,
                $allow_free_quota,
                $free_quota,
                $paid_balance,
                $lang
            ));
        }

        $chart_data = self::resolve_chart_data($chart_token, $user_id);

        // Decode and save input voice note (20-day retention)
        $input_bytes = base64_decode($audio_data);
        $in_file_info = null;
        if (class_exists('Niyati_Storage')) {
            $in_ext = (strpos($mime_type, 'wav') !== false) ? 'wav' : ((strpos($mime_type, 'mp4') !== false) ? 'mp4' : 'webm');
            $in_file_info = Niyati_Storage::save_voice_file($user_id, $input_bytes, $in_ext, 'user_in');
        }

        // Call Gemini Engine for ~30s spoken reply + astrologer's mapped voice TTS
        $res = Niyati_Gemini_API::process_voice_query($audio_data, $mime_type, $chart_data, $lang, $astro_id);

        if (!$res['success'] || empty($res['reply'])) {
            return rest_ensure_response([
                'success'      => false,
                'reply'        => $res['reply'],
                'error'        => $res['error'] ?? 'Voice processing failed',
                'quota'        => $free_quota,
                'paid_credits' => $paid_balance
            ]);
        }

        $transcription = $res['transcription'];
        $reply = $res['reply'];
        $duration_est = intval($res['duration'] ?? 30);

        $out_file_info = null;
        $audio_stream_url = '';
        if (!empty($res['audio_bytes']) && class_exists('Niyati_Storage')) {
            $out_file_info = Niyati_Storage::save_voice_file($user_id, $res['audio_bytes'], $res['audio_ext'] ?? 'mp3', 'niyati_out');
            if ($out_file_info && !empty($out_file_info['relative_path'])) {
                $audio_stream_url = rest_url(self::NAMESPACE . '/voice-media?file=' . urlencode($out_file_info['relative_path']) . '&u=' . $user_id);
            }
        }

        $deduction        = self::deduct_service_credits($visitor_id, $user_id, $voice_cost, $allow_free_quota);
        $updated_quota    = $deduction['quota'];
        $remaining_paid   = $deduction['paid_credits'];
        $used_credit_type = $deduction['used_credit_type'];

        $cta_cards = class_exists('Niyati_Linker') ? Niyati_Linker::get_matching_cta_cards($reply, $transcription, 2) : [];

        if (class_exists('Niyati_Astrologers')) {
            Niyati_Astrologers::record_consultation_turn($astro_id, $visitor_id);
        }

        if (class_exists('Niyati_Storage') && $user_id > 0) {
            $voice_meta = [
                'astrologer_id'  => $astro_id,
                'is_voice'       => true,
                'audio_url'      => $audio_stream_url,
                'audio_duration' => $duration_est,
                'transcription'  => $transcription,
                'voice_used'     => $res['voice_used'] ?? '',
                'cta_cards'      => $cta_cards,
                'in_audio_rel'   => $in_file_info['relative_path'] ?? '',
                'out_audio_rel'  => $out_file_info['relative_path'] ?? '',
                'expires_at'     => time() + (20 * 86400)
            ];
            $turn_note = "🎙️ [वॉयस प्रश्न] " . $transcription;
            Niyati_Storage::append_chat_turn($user_id, $turn_note, $reply, $voice_meta, $astro_id);
        }

        return rest_ensure_response([
            'success'          => true,
            'astrologer_id'    => $astro_id,
            'is_voice'         => true,
            'transcription'    => $transcription,
            'reply'            => $reply,
            'cta_cards'        => $cta_cards,
            'audio_url'        => $audio_stream_url,
            'audio_duration'   => $duration_est,
            'credits_deducted' => $voice_cost,
            'used_credit_type' => $used_credit_type,
            'quota'            => $updated_quota,
            'paid_credits'     => $remaining_paid
        ]);
    }

    /**
     * Stream Voice Audio Media File with 20-Day Cache Headers
     */
    public static function handle_stream_voice_media($request) {
        $params = $request->get_params();
        $file = sanitize_text_field($params['file'] ?? '');

        if (empty($file) || !class_exists('Niyati_Storage')) {
            return new WP_Error('invalid_file', 'Voice media file parameter is missing.', ['status' => 400]);
        }

        $full_path = Niyati_Storage::get_voice_file_path($file);
        if (!$full_path || !file_exists($full_path)) {
            return new WP_Error('not_found', 'Voice file not found or expired.', ['status' => 404]);
        }

        $ext = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));
        $content_type = 'audio/mpeg';
        if ($ext === 'wav') {
            $content_type = 'audio/wav';
        } elseif ($ext === 'webm') {
            $content_type = 'audio/webm';
        } elseif ($ext === 'ogg') {
            $content_type = 'audio/ogg';
        } elseif ($ext === 'mp4' || $ext === 'm4a') {
            $content_type = 'audio/mp4';
        }

        $filesize = filesize($full_path);

        header('Content-Type: ' . $content_type);
        header('Content-Length: ' . $filesize);
        header('Accept-Ranges: bytes');
        header('Cache-Control: public, max-age=1728000'); // 20 days browser caching
        header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 1728000));

        // Stream file directly and exit
        @readfile($full_path);
        exit;
    }

    /**
     * Create Order for Credit Pack
     */
    public static function handle_create_order($request) {
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        $pack_key   = sanitize_key($params['pack_key'] ?? '');
        $visitor_id = sanitize_text_field($params['visitor_id'] ?? Niyati_Limits::get_visitor_id());

        $packs = Niyati_Wallet::get_packs(true);
        if (!isset($packs[$pack_key])) {
            return new WP_Error('invalid_pack', 'अमान्य क्रेडिट पैक। Invalid credit pack.', ['status' => 400]);
        }

        $pack         = $packs[$pack_key];
        $key_id       = self::get_razorpay_key_id();
        $key_secret   = self::get_razorpay_key_secret();
        $gateway_mode = self::get_razorpay_mode();
        $user_id      = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = intval($params['user_id']);
        }

        // Customer Info snapshot
        $customer_name  = sanitize_text_field($params['customer_name'] ?? '');
        $customer_email = sanitize_email($params['customer_email'] ?? '');
        $customer_phone = sanitize_text_field($params['customer_phone'] ?? '');

        if ($user_id) {
            $user = get_userdata($user_id);
            if ($user) {
                if (empty($customer_name)) {
                    $customer_name = $user->display_name ?: $user->user_login;
                }
                if (empty($customer_email)) {
                    $customer_email = $user->user_email;
                }
            }
        }
        if (empty($customer_name)) {
            $customer_name = 'Visitor ' . substr($visitor_id, 0, 8);
        }

        // Generate internal transaction reference
        $internal_txn_id = class_exists('MR_Transactions')
            ? MR_Transactions::generate_internal_id()
            : ('MR-TXN-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)));

        // If Razorpay keys are not configured, fallback to offline simulation
        if (empty($key_id) || empty($key_secret)) {
            $sim_order_id = 'order_sim_' . wp_generate_uuid4();

            if (class_exists('MR_Transactions')) {
                MR_Transactions::create_transaction([
                    'internal_txn_id'  => $internal_txn_id,
                    'user_id'          => $user_id,
                    'customer_name'    => $customer_name,
                    'customer_email'   => $customer_email,
                    'customer_phone'   => $customer_phone,
                    'channel'          => 'chat_credit',
                    'item_key'         => $pack_key,
                    'item_name'        => 'Niyati Chat - ' . $pack['total_credits'] . ' Credits Pack',
                    'txn_type'         => 'top_up',
                    'gross_amount'     => $pack['offer_price'],
                    'discount_amount'  => 0.00,
                    'net_amount'       => $pack['offer_price'],
                    'currency'         => 'INR',
                    'gateway'          => 'razorpay',
                    'gateway_mode'     => $gateway_mode,
                    'gateway_order_id' => $sim_order_id,
                    'status'           => 'pending',
                    'metadata'         => [
                        'credits_added' => (int)$pack['total_credits'],
                        'validity_days' => (int)($pack['validity_days'] ?? 0),
                        'visitor_id'    => $visitor_id,
                    ]
                ]);
            }

            return rest_ensure_response([
                'success'         => true,
                'order_id'        => $sim_order_id,
                'internal_txn_id' => $internal_txn_id,
                'amount'          => $pack['offer_price'],
                'currency'        => 'INR',
                'pack'            => $pack,
                'simulated'       => true,
                'key_id'          => 'test_key',
            ]);
        }

        // Live Razorpay API Call
        $rzp_url = 'https://api.razorpay.com/v1/orders';
        $payload = [
            'amount'   => intval(round($pack['offer_price'] * 100)), // paise
            'currency' => 'INR',
            'receipt'  => $internal_txn_id,
            'notes'    => [
                'pack_key'        => $pack_key,
                'visitor_id'      => $visitor_id,
                'credits'         => $pack['total_credits'],
                'internal_txn_id' => $internal_txn_id,
                'channel'         => 'chat_credit'
            ]
        ];

        $response = wp_remote_post($rzp_url, [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($key_id . ':' . $key_secret),
                'Content-Type'  => 'application/json'
            ],
            'body'    => wp_json_encode($payload),
            'timeout' => 20
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('razorpay_error', $response->get_error_message(), ['status' => 500]);
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['id'])) {
            return new WP_Error('razorpay_failed', $body['error']['description'] ?? 'Unable to create payment order.', ['status' => 500]);
        }

        $razorpay_order_id = $body['id'];

        // Step 1: Record pending transaction in universal passbook ledger
        if (class_exists('MR_Transactions')) {
            $drop_url = esc_url_raw($params['drop_url'] ?? (wp_get_referer() ?: home_url($_SERVER['REQUEST_URI'] ?? '/')));
            MR_Transactions::create_transaction([
                'internal_txn_id'  => $internal_txn_id,
                'user_id'          => $user_id,
                'customer_name'    => $customer_name,
                'customer_email'   => $customer_email,
                'customer_phone'   => $customer_phone,
                'channel'          => 'chat_credit',
                'item_key'         => $pack_key,
                'item_name'        => 'Niyati Chat - ' . $pack['total_credits'] . ' Credits Pack',
                'txn_type'         => 'top_up',
                'gross_amount'     => $pack['offer_price'],
                'discount_amount'  => 0.00,
                'net_amount'       => $pack['offer_price'],
                'currency'         => 'INR',
                'gateway'          => 'razorpay',
                'gateway_mode'     => $gateway_mode,
                'gateway_order_id' => $razorpay_order_id,
                'status'           => 'pending',
                'drop_url'         => $drop_url,
                'metadata'         => [
                    'credits_added' => (int)$pack['total_credits'],
                    'validity_days' => (int)($pack['validity_days'] ?? 0),
                    'visitor_id'    => $visitor_id,
                ]
            ]);
        }

        return rest_ensure_response([
            'success'         => true,
            'order_id'        => $razorpay_order_id,
            'internal_txn_id' => $internal_txn_id,
            'amount'          => $pack['offer_price'],
            'currency'        => 'INR',
            'pack'            => $pack,
            'simulated'       => false,
            'key_id'          => $key_id,
        ]);
    }

    /**
     * Verify Payment and Credit Wallet
     */
    public static function handle_verify_payment($request) {
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        $pack_key        = sanitize_key($params['pack_key'] ?? '');
        $payment_id      = sanitize_text_field($params['payment_id'] ?? '');
        $order_id        = sanitize_text_field($params['order_id'] ?? '');
        $signature       = sanitize_text_field($params['signature'] ?? '');
        $internal_txn_id = sanitize_text_field($params['internal_txn_id'] ?? '');
        $visitor_id      = sanitize_text_field($params['visitor_id'] ?? Niyati_Limits::get_visitor_id());
        $phone           = sanitize_text_field($params['phone'] ?? '');
        $email           = sanitize_email($params['email'] ?? '');
        $user_id         = get_current_user_id();
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = intval($params['user_id']);
        }

        $packs = Niyati_Wallet::get_packs(false);
        if (!isset($packs[$pack_key])) {
            return new WP_Error('invalid_pack', 'Invalid pack key.', ['status' => 400]);
        }

        $pack       = $packs[$pack_key];
        $key_secret = self::get_razorpay_key_secret();

        if (strpos($order_id, 'order_sim_') !== false) {
            // Simulated payment verification (only allowed if WP_DEBUG is enabled)
            if (!defined('WP_DEBUG') || !WP_DEBUG) {
                return new WP_Error('simulation_disabled', 'Simulated payments are disabled in live production.', ['status' => 403]);
            }
            $verified = true;
            if (empty($payment_id)) {
                $payment_id = 'pay_sim_' . wp_generate_uuid4();
            }
        } else {
            // Real Razorpay signature verification
            $expected_sig = hash_hmac('sha256', $order_id . '|' . $payment_id, $key_secret);
            if (hash_equals($expected_sig, $signature)) {
                $verified = true;
            }
        }

        if (!$verified) {
            // Mark failed in universal ledger
            if (class_exists('MR_Transactions')) {
                $target_id = !empty($order_id) ? $order_id : $internal_txn_id;
                MR_Transactions::fail_transaction($target_id, 'Razorpay HMAC signature verification failed');
            }
            return new WP_Error('verification_failed', 'Payment verification failed.', ['status' => 400]);
        }

        $validity_days = intval($pack['validity_days'] ?? 0);

        // Add credits to wallet with full immutable pack snapshot and validity stacking
        $new_balance = Niyati_Wallet::add_credits(
            $visitor_id,
            $user_id,
            $pack['total_credits'],
            $pack['offer_price'],
            $payment_id,
            $pack_key,
            'razorpay',
            $params,
            $validity_days,
            $pack
        );

        // Step 2: Complete transaction in Universal Passbook
        if (class_exists('MR_Transactions')) {
            $target_id = !empty($order_id) ? $order_id : $internal_txn_id;
            MR_Transactions::complete_transaction(
                $target_id,
                $payment_id,
                $signature,
                [
                    'credits_added'        => (int)$pack['total_credits'],
                    'validity_days'        => (int)$validity_days,
                    'wallet_balance_after' => (int)$new_balance,
                    'verified_at'          => current_time('mysql'),
                ]
            );
        }

        $validity_info = Niyati_Wallet::get_validity_info($visitor_id, $user_id);

        return rest_ensure_response([
            'success'       => true,
            'message'       => 'क्रेडिट्स सफलतापूर्वक जुड़ गए हैं! (Credits added successfully!)',
            'credits_added' => $pack['total_credits'],
            'new_balance'   => $new_balance,
            'validity'      => $validity_info,
            'pack_title'    => $pack['title'],
        ]);
    }

    /**
     * Record payment failure or abandonment (Step 3)
     */
    public static function handle_fail_order($request) {
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_params();
        }

        $order_id        = sanitize_text_field($params['order_id'] ?? '');
        $internal_txn_id = sanitize_text_field($params['internal_txn_id'] ?? '');
        $reason          = sanitize_text_field($params['reason'] ?? 'Payment cancelled or dismissed by user');
        $drop_stage      = sanitize_text_field($params['drop_stage'] ?? '');
        $drop_url        = esc_url_raw($params['drop_url'] ?? (wp_get_referer() ?: ''));

        $target_id = !empty($order_id) ? $order_id : $internal_txn_id;

        $is_dismissed = ($drop_stage === 'gateway_modal_dismissed')
            || stripos($reason, 'dismissed') !== false
            || stripos($reason, 'cancelled') !== false
            || stripos($reason, 'closed') !== false;

        if (!empty($target_id) && class_exists('MR_Transactions')) {
            if ($is_dismissed) {
                MR_Transactions::mark_abandoned($target_id, 'gateway_modal_dismissed', $drop_url, [
                    'drop_reason' => $reason,
                    'client_type' => 'niyati_chat'
                ]);
            } else {
                MR_Transactions::fail_transaction($target_id, $reason);
            }
        }

        return rest_ensure_response([
            'success'   => true,
            'status'    => $is_dismissed ? 'abandoned' : 'failed',
            'message'   => $is_dismissed ? 'Abandoned cart drop-off recorded' : 'Transaction failure recorded'
        ]);
    }

    /**
     * City Search with Top Indian Cities + OSM geocoding
     */
    public static function handle_city_search($request) {
        $query = sanitize_text_field($request->get_param('q') ?? '');
        $query = trim(strtolower($query));

        if (empty($query)) {
            return rest_ensure_response([]);
        }

        $common_cities = [
            ['name' => 'New Delhi, Delhi, India', 'lat' => 28.6139, 'lon' => 77.2090, 'tz' => 5.5],
            ['name' => 'Mumbai, Maharashtra, India', 'lat' => 19.0760, 'lon' => 72.8777, 'tz' => 5.5],
            ['name' => 'Bengaluru (Bangalore), Karnataka, India', 'lat' => 12.9716, 'lon' => 77.5946, 'tz' => 5.5],
            ['name' => 'Kolkata, West Bengal, India', 'lat' => 22.5726, 'lon' => 88.3639, 'tz' => 5.5],
            ['name' => 'Chennai, Tamil Nadu, India', 'lat' => 13.0827, 'lon' => 80.2707, 'tz' => 5.5],
            ['name' => 'Hyderabad, Telangana, India', 'lat' => 17.3850, 'lon' => 78.4867, 'tz' => 5.5],
            ['name' => 'Ahmedabad, Gujarat, India', 'lat' => 23.0225, 'lon' => 72.5714, 'tz' => 5.5],
            ['name' => 'Pune, Maharashtra, India', 'lat' => 18.5204, 'lon' => 73.8567, 'tz' => 5.5],
            ['name' => 'Jaipur, Rajasthan, India', 'lat' => 26.9124, 'lon' => 75.7873, 'tz' => 5.5],
            ['name' => 'Lucknow, Uttar Pradesh, India', 'lat' => 26.8467, 'lon' => 80.9462, 'tz' => 5.5],
            ['name' => 'Kanpur, Uttar Pradesh, India', 'lat' => 26.4499, 'lon' => 80.3319, 'tz' => 5.5],
            ['name' => 'Nagpur, Maharashtra, India', 'lat' => 21.1458, 'lon' => 79.0882, 'tz' => 5.5],
            ['name' => 'Indore, Madhya Pradesh, India', 'lat' => 22.7196, 'lon' => 75.8577, 'tz' => 5.5],
            ['name' => 'Bhopal, Madhya Pradesh, India', 'lat' => 23.2599, 'lon' => 77.4126, 'tz' => 5.5],
            ['name' => 'Patna, Bihar, India', 'lat' => 25.5941, 'lon' => 85.1376, 'tz' => 5.5],
            ['name' => 'Vadodara, Gujarat, India', 'lat' => 22.3072, 'lon' => 73.1812, 'tz' => 5.5],
            ['name' => 'Varanasi, Uttar Pradesh, India', 'lat' => 25.3176, 'lon' => 82.9739, 'tz' => 5.5],
            ['name' => 'Meerut, Uttar Pradesh, India', 'lat' => 28.9845, 'lon' => 77.7064, 'tz' => 5.5],
            ['name' => 'Noida, Uttar Pradesh, India', 'lat' => 28.5355, 'lon' => 77.3910, 'tz' => 5.5],
            ['name' => 'Gurugram (Gurgaon), Haryana, India', 'lat' => 28.4595, 'lon' => 77.0266, 'tz' => 5.5],
            ['name' => 'Agra, Uttar Pradesh, India', 'lat' => 27.1767, 'lon' => 78.0081, 'tz' => 5.5],
            ['name' => 'Chandigarh, India', 'lat' => 30.7333, 'lon' => 76.7794, 'tz' => 5.5],
            ['name' => 'Surat, Gujarat, India', 'lat' => 21.1702, 'lon' => 72.8311, 'tz' => 5.5],
            ['name' => 'Dehradun, Uttarakhand, India', 'lat' => 30.3165, 'lon' => 78.0322, 'tz' => 5.5],
            ['name' => 'Haridwar, Uttarakhand, India', 'lat' => 29.9457, 'lon' => 78.1642, 'tz' => 5.5],
            ['name' => 'Prayagraj (Allahabad), Uttar Pradesh, India', 'lat' => 25.4358, 'lon' => 81.8463, 'tz' => 5.5],
            ['name' => 'Amritsar, Punjab, India', 'lat' => 31.6340, 'lon' => 74.8723, 'tz' => 5.5],
            ['name' => 'Ludhiana, Punjab, India', 'lat' => 30.9010, 'lon' => 75.8573, 'tz' => 5.5],
            ['name' => 'Ranchi, Jharkhand, India', 'lat' => 23.3441, 'lon' => 85.3096, 'tz' => 5.5],
            ['name' => 'Raipur, Chhattisgarh, India', 'lat' => 21.2514, 'lon' => 81.6296, 'tz' => 5.5],
            ['name' => 'Guwahati, Assam, India', 'lat' => 26.1445, 'lon' => 91.7362, 'tz' => 5.5],
            ['name' => 'Bhubaneswar, Odisha, India', 'lat' => 20.2961, 'lon' => 85.8245, 'tz' => 5.5],
            ['name' => 'Dubai, United Arab Emirates', 'lat' => 25.2048, 'lon' => 55.2708, 'tz' => 4.0],
            ['name' => 'London, United Kingdom', 'lat' => 51.5074, 'lon' => -0.1278, 'tz' => 0.0],
            ['name' => 'New York, United States', 'lat' => 40.7128, 'lon' => -74.0060, 'tz' => -5.0],
            ['name' => 'Toronto, Canada', 'lat' => 43.6532, 'lon' => -79.3832, 'tz' => -5.0],
            ['name' => 'Singapore', 'lat' => 1.3521, 'lon' => 103.8198, 'tz' => 8.0],
            ['name' => 'Sydney, Australia', 'lat' => -33.8688, 'lon' => 151.2093, 'tz' => 10.0],
        ];

        $results = [];
        foreach ($common_cities as $c) {
            if (stripos($c['name'], $query) !== false) {
                $results[] = $c;
                if (count($results) >= 8) break;
            }
        }

        // If not found in common list, call OpenStreetMap Nominatim
        if (empty($results) && strlen($query) >= 3) {
            $osm_url = 'https://nominatim.openstreetmap.org/search?format=json&q=' . urlencode($query) . '&limit=5&addressdetails=1';
            $osm_res = wp_remote_get($osm_url, [
                'headers' => ['User-Agent' => 'MeraRashifal-NiyatiBot/1.0'],
                'timeout' => 5
            ]);

            if (!is_wp_error($osm_res)) {
                $osm_data = json_decode(wp_remote_retrieve_body($osm_res), true);
                if (is_array($osm_data)) {
                    foreach ($osm_data as $item) {
                        $results[] = [
                            'name' => $item['display_name'] ?? $query,
                            'lat'  => floatval($item['lat']),
                            'lon'  => floatval($item['lon']),
                            'tz'   => 5.5
                        ];
                    }
                }
            }
        }

        return rest_ensure_response($results);
    }

    /**
     * Check if user message indicates an intent to navigate the site or find a report/tool/page
     */
    public static function is_navigation_query($message) {
        $text = trim($message);
        if (empty($text)) {
            return false;
        }

        $lower = mb_strtolower($text, 'UTF-8');

        // Direct report or feature query patterns
        $report_patterns = [
            'kundali report', 'kundli report', 'birth chart report', 'janam patri report',
            'matching report', 'kundali matching', 'kundli matching', 'gun milan', 'matchmaking', 'kundali milan', 'kundli milan', 'compatibility',
            'dosh report', 'mangal dosh', 'kaal sarp', 'pitra dosh', 'manglik',
            'dasha report', 'mahadasha report', 'antardasha report', 'current dasha',
            'panchang', 'choghadiya', 'muhurat', 'rahukaal', 'abhijit muhurat',
            'baby name', 'baby names', 'naam karan', 'name suitability', 'boy names', 'girl names',
            'palm reading', 'hastrekha', 'remedies', 'upay',
            'pricing', 'recharge', 'credits pack', 'buy credits', 'passbook',
            'site map', 'sitemap', 'site directory', 'website pages', 'all reports'
        ];

        foreach ($report_patterns as $rp) {
            if (mb_strpos($lower, $rp) !== false) {
                // If it mentions navigation words OR asks for the report/page/link
                if (preg_match('/\b(link|page|url|site|website|kahan|kaise|where|how to|download|pdf|button|click|view|dekhein|dekhna|bhejo|batao|chahiye|generate|create|open|navigate|show me|list|today|aaj)\b/iu', $lower)) {
                    return true;
                }
                // Specific phrases that are standalone navigation requests
                if (preg_match('/\b(kundali report|kundli report|birth chart report|gun milan|matchmaking|panchang|muhurat|pricing|recharge|passbook|sitemap)\b/iu', $lower)) {
                    return true;
                }
            }
        }

        // Generic navigation queries
        if (preg_match('/\b(where can i find|where is the|how can i get|give me link|send me link|page link|report link|website menu|site directory)\b/i', $lower)) {
            return true;
        }

        return false;
    }

    /**
     * Check if a response provides site navigation or links to Merarashifal pages
     */
    public static function is_site_navigation_response($reply, $message = '') {
        if (empty($reply)) {
            return false;
        }

        // 1. Explicit protocol tag from Gemini
        if (preg_match('/\[NAV_[A-Z_]*\]/i', $reply)) {
            return true;
        }

        // 2. Contains link to Merarashifal site directory pages
        $site_base = untrailingslashit(home_url());
        $escaped_base = preg_quote($site_base, '#');

        $dir_paths = [
            'kundali-details',
            'reports-catalog',
            'reports',
            'my-account-reports',
            'matchmaking-compatibility-check',
            'compatibility-check',
            'dosh',
            'dasha',
            'horoscope',
            'yearly-horoscope-prediction',
            'panchang',
            'daily-choghadiya-muhurat',
            'muhurat-dates',
            'festivals',
            'baby-names',
            'name-suitability',
            'palm-reading',
            'remedies-astrological',
            'pricing',
            'passbook',
            'my-account'
        ];

        $paths_regex = implode('|', array_map(function($p) { return preg_quote($p, '#'); }, $dir_paths));

        // Matches full URL or relative link to directory paths
        if (preg_match('#(?:' . $escaped_base . '|merarashifal\.com|https?://[^/\s]+)/(?:' . $paths_regex . ')#i', $reply)) {
            return true;
        }

        // 3. Contains action button markdown or CTA link
        if (preg_match('/\[(?:👉|✨|📜|🔍|🔗)[^\]]+\]\s*\((https?:\/\/[^\)]+)\)/u', $reply)) {
            return true;
        }

        // 4. Intent matched AND reply contains any markdown link or CTA
        if (!empty($message) && self::is_navigation_query($message) && preg_match('/\[[^\]]+\]\s*\((https?:\/\/[^\)]+)\)/i', $reply)) {
            return true;
        }

        return false;
    }

    /**
     * Credit preservation note for complimentary site navigation queries
     */
    public static function get_navigation_credit_preservation_note($lang = 'en') {
        if ($lang === 'hi') {
            return "\n\n*(सूचना: वेबसाइट डायरेक्टरी और रिपोर्ट नेविगेशन निःशुल्क है। इसके लिए कोई चैट क्रेडिट नहीं काटा गया है।)*";
        } elseif ($lang === 'hinglish') {
            return "\n\n*(Note: Site directory aur report navigation complimentary hai. Iske liye koi chat credit deduct nahi kiya gaya hai.)*";
        }
        return "\n\n*(Note: Site directory navigation is complimentary. No chat credit was deducted.)*";
    }

    /**
     * Format raw Dasha string (e.g. "Me>Me>Me") into user-friendly astrological name
     */
    public static function format_dasha_display($dasha_raw, $lang = 'en') {
        if (empty($dasha_raw)) {
            return '';
        }

        $planet_names = [
            'en' => [
                'Su' => 'Sun', 'Mo' => 'Moon', 'Ma' => 'Mars', 'Ra' => 'Rahu',
                'Ju' => 'Jupiter', 'Sa' => 'Saturn', 'Me' => 'Mercury', 'Ke' => 'Ketu', 'Ve' => 'Venus'
            ],
            'hi' => [
                'Su' => 'सूर्य', 'Mo' => 'चंद्र', 'Ma' => 'मंगल', 'Ra' => 'राहु',
                'Ju' => 'गुरु (बृहस्पति)', 'Sa' => 'शनि', 'Me' => 'बुध', 'Ke' => 'केतु', 'Ve' => 'शुक्र'
            ],
            'hinglish' => [
                'Su' => 'Surya (Sun)', 'Mo' => 'Chandra (Moon)', 'Ma' => 'Mangal (Mars)', 'Ra' => 'Rahu',
                'Ju' => 'Guru (Jupiter)', 'Sa' => 'Shani (Saturn)', 'Me' => 'Budh (Mercury)', 'Ke' => 'Ketu', 'Ve' => 'Shukra (Venus)'
            ]
        ];

        $parts = explode('>', $dasha_raw);
        $parts = array_map('trim', $parts);
        $primary_abbr = $parts[0] ?? '';

        $lang_key = in_array($lang, ['hi', 'hinglish'], true) ? $lang : 'en';
        $primary_name = $planet_names[$lang_key][$primary_abbr] ?? ($planet_names['en'][$primary_abbr] ?? $primary_abbr);

        if (count($parts) > 1) {
            return "{$primary_name} ({$dasha_raw})";
        }

        return $primary_name ?: $dasha_raw;
    }

    /**
     * Handle Switching to Another Astrologer (Separate History, Shared Kundli)
     */
    public static function handle_switch_astrologer($request) {
        $astro_id = sanitize_key($request->get_param('astrologer_id') ?? 'niyati');
        $lang     = sanitize_text_field($request->get_param('lang') ?? 'en');
        $chart_token = sanitize_text_field($request->get_param('chart_token') ?? '');

        $visitor_id = Niyati_Limits::get_visitor_id();
        $user_id = get_current_user_id();
        if (!$user_id) {
            $cookie_user = wp_validate_auth_cookie('', 'logged_in');
            if ($cookie_user) {
                $user_id = $cookie_user;
                wp_set_current_user($user_id);
            }
        }
        if (!$user_id && $request->get_param('user_id')) {
            $user_id = absint($request->get_param('user_id'));
        }

        $astrologer = self::resolve_astrologer($astro_id);
        $astro_id   = $astrologer['id'];
        $astro_name = $astrologer['name'] ?? 'Niyati';

        $astrologers_public = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_public_list() : [];
        $active_public = null;
        foreach ($astrologers_public as $ap) {
            if ($ap['id'] === $astro_id) {
                $active_public = $ap;
                break;
            }
        }

        $chat_history = [];
        $active_chart_token = $chart_token;
        $profile_summary = null;
        $needs_kundli = true;

        if ($user_id > 0 && class_exists('Niyati_Storage')) {
            $active_chat = Niyati_Storage::get_active_chat($user_id, $astro_id);
            if (!empty($active_chat['messages'])) {
                $chat_history = $active_chat['messages'];
                if (!empty($active_chat['chart_token'])) {
                    $active_chart_token = $active_chat['chart_token'];
                }
                $needs_kundli = false;
            }

            // Always reuse already-entered/saved Kundli birth chart when starting a new astrologer
            $resolved_profile = self::resolve_chart_data($active_chart_token, $user_id, false);
            if (is_array($resolved_profile) && !empty($resolved_profile['ascendant'])) {
                if (empty($active_chart_token)) {
                    $active_chart_token = 'chk_' . md5(($resolved_profile['name'] ?? '') . '_' . ($resolved_profile['dob'] ?? '') . '_' . ($resolved_profile['tob'] ?? '') . '_' . $user_id);
                }
                set_transient('niyati_sess_' . $active_chart_token, $resolved_profile, 30 * DAY_IN_SECONDS);
                $profile_summary = [
                    'name'      => $resolved_profile['name'] ?? 'Seeker',
                    'dob'       => $resolved_profile['dob'] ?? '',
                    'ascendant' => $resolved_profile['ascendant'] ?? '',
                    'moon_sign' => $resolved_profile['moon_sign'] ?? '',
                ];
                $needs_kundli = false;

                // Seed separate welcome greeting automatically if this astrologer has no messages yet
                if (empty($chat_history)) {
                    $greeting = self::build_chart_greeting($astrologer, $resolved_profile, $lang);
                    $profile_hash = !empty($resolved_profile['profile_hash']) ? $resolved_profile['profile_hash'] : md5(wp_json_encode($resolved_profile));
                    Niyati_Storage::set_active_chat_session(
                        $user_id,
                        $active_chart_token,
                        $profile_hash,
                        $resolved_profile['name'] ?? 'Seeker',
                        $greeting,
                        $astro_id,
                        $astro_name
                    );
                    $fresh = Niyati_Storage::get_active_chat($user_id, $astro_id);
                    $chat_history = $fresh['messages'] ?? [[
                        'role' => 'bot',
                        'text' => $greeting,
                        'time' => time(),
                    ]];
                }
            }
        }

        return rest_ensure_response([
            'success'           => true,
            'astrologer_id'     => $astro_id,
            'active_astrologer' => $active_public,
            'bot_name'          => $astro_name,
            'bot_title'         => $astrologer['title'] ?? '',
            'avatar_url'        => !empty($astrologer['icon_url']) ? $astrologer['icon_url'] : (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg'),
            'chat_history'      => $chat_history,
            'chart_token'       => $active_chart_token,
            'profile'           => $profile_summary,
            'needs_kundli'      => $needs_kundli,
            'quota'             => Niyati_Limits::check_quota($visitor_id),
            'paid_credits'      => Niyati_Wallet::get_balance($visitor_id, $user_id),
            'tts_configured'    => (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured()),
        ]);
    }

    /**
     * Public cached voice sample for Astrologers Directory cards (rate-limited, active astrologers only)
     */
    public static function handle_astrologer_sample($request) {
        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        if (!class_exists('Niyati_Google_TTS') || !Niyati_Google_TTS::is_configured()) {
            return new WP_Error('tts_unconfigured', 'Google Cloud TTS is not configured.', ['status' => 503]);
        }

        $astro_id = sanitize_key($request->get_param('astrologer_id') ?? 'niyati');
        $lang     = sanitize_key($request->get_param('lang') ?? 'hi');
        $astrologer = self::resolve_astrologer($astro_id);

        $voice_name = ($lang === 'en')
            ? ($astrologer['voice_en'] ?? 'en-IN-Chirp3-HD-Achernar')
            : ($astrologer['voice_hi'] ?? 'hi-IN-Chirp3-HD-Achernar');

        $res = Niyati_Google_TTS::get_or_create_sample($voice_name);
        if (is_wp_error($res) || empty($res['audio_base64'])) {
            $msg = is_wp_error($res) ? $res->get_error_message() : 'Unable to generate voice sample.';
            return new WP_Error('sample_failed', $msg, ['status' => 502]);
        }

        $mime = $res['mime_type'] ?? 'audio/mpeg';
        return rest_ensure_response([
            'success'       => true,
            'astrologer_id' => $astrologer['id'],
            'lang'          => $lang,
            'cached'        => !empty($res['cached']),
            'data_uri'      => 'data:' . $mime . ';base64,' . $res['audio_base64'],
        ]);
    }

    /**
     * Handle On-Demand Text-to-Speech Read-Aloud for a Text/Chip Reply
     * Only deducts tts_read_credits_cost when user explicitly clicks "Listen"
     */
    public static function handle_tts_read($request) {
        $safety = self::verify_request_safety();
        if (is_wp_error($safety)) {
            return $safety;
        }

        $params        = $request->get_json_params() ?: $request->get_params();
        $text          = sanitize_textarea_field($params['text'] ?? '');
        $lang          = sanitize_text_field($params['lang'] ?? 'hi');
        $astrologer_id = sanitize_key($params['astrologer_id'] ?? 'niyati');
        $visitor_id    = sanitize_text_field($params['visitor_id'] ?? Niyati_Limits::get_visitor_id());

        $user_id = get_current_user_id();
        if (!$user_id) {
            $cookie_user = wp_validate_auth_cookie('', 'logged_in');
            if ($cookie_user) {
                $user_id = $cookie_user;
                wp_set_current_user($user_id);
            }
        }
        if (!$user_id && !empty($params['user_id'])) {
            $user_id = absint($params['user_id']);
        }
        $is_localhost_test = (strpos(home_url(), 'localhost') !== false || strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false || php_sapi_name() === 'cli');
        if (!$user_id && $is_localhost_test) {
            $user_id = 1;
        }

        if (!$user_id) {
            return new WP_Error('login_required', ($lang === 'hi' ? 'ऑडियो सुनने के लिए कृपया लॉगिन करें।' : 'Please log in to listen to audio readings.'), ['status' => 401]);
        }

        if (empty(trim($text))) {
            return new WP_Error('empty_text', 'Text is required for audio synthesis.', ['status' => 400]);
        }

        $astrologer       = self::resolve_astrologer($astrologer_id);
        $astro_id         = $astrologer['id'];
        $allow_free_quota = !empty($astrologer['allow_free_quota']);
        $tts_cost         = max(1, intval($astrologer['tts_read_credits_cost'] ?? 2));

        $credit_status = self::check_service_credits($visitor_id, $user_id, $tts_cost, $allow_free_quota);
        $free_quota    = $credit_status['free_quota'];
        $paid_balance  = $credit_status['paid_balance'];

        if (!$credit_status['allowed']) {
            return rest_ensure_response(self::build_insufficient_credits_payload(
                $astrologer,
                $tts_cost,
                $allow_free_quota,
                $free_quota,
                $paid_balance,
                $lang
            ));
        }

        // Strip markdown links so TTS reads natural text cleanly instead of URLs
        $plain_speech = preg_replace('/\[([^\]]+)\]\([^\)]+\)/', '$1', $text);
        $plain_speech = preg_replace('/https?:\/\/\S+/', '', $plain_speech);
        $plain_speech = trim(preg_replace('/[*_#`]+/', '', $plain_speech));

        $detected_lang = preg_match('/[\x{0900}-\x{097F}]/u', $plain_speech) ? 'hi' : $lang;
        $synth = Niyati_Gemini_API::synthesize_niyati_voice($plain_speech, $detected_lang, $astrologer);

        if (empty($synth) || empty($synth['audio_bytes'])) {
            return new WP_Error('tts_failed', ($lang === 'hi' ? 'वॉयस ऑडियो तैयार करने में त्रुटि हुई। क्रेडिट नहीं काटा गया।' : 'Audio generation unavailable right now. No credits were deducted.'), ['status' => 502]);
        }

        $audio_stream_url = '';
        if (class_exists('Niyati_Storage')) {
            $out_info = Niyati_Storage::save_voice_file($user_id, $synth['audio_bytes'], $synth['audio_ext'] ?? 'mp3', 'tts_out');
            if ($out_info && !empty($out_info['relative_path'])) {
                $audio_stream_url = rest_url(self::NAMESPACE . '/voice-media?file=' . urlencode($out_info['relative_path']) . '&u=' . $user_id);
            }
        }

        if (empty($audio_stream_url)) {
            return new WP_Error('storage_failed', 'Unable to store generated audio file.', ['status' => 500]);
        }

        $deduction        = self::deduct_service_credits($visitor_id, $user_id, $tts_cost, $allow_free_quota);
        $updated_quota    = $deduction['quota'];
        $remaining_paid   = $deduction['paid_credits'];
        $used_credit_type = $deduction['used_credit_type'];
        $duration_est     = intval($synth['duration'] ?? 25);

        if (class_exists('Niyati_Storage')) {
            Niyati_Storage::attach_audio_to_turn($user_id, $astro_id, mb_substr($text, 0, 80, 'UTF-8'), $audio_stream_url, $duration_est);
        }

        return rest_ensure_response([
            'success'          => true,
            'astrologer_id'    => $astro_id,
            'audio_url'        => $audio_stream_url,
            'audio_duration'   => $duration_est,
            'voice_used'       => $synth['voice_used'] ?? '',
            'credits_deducted' => $tts_cost,
            'used_credit_type' => $used_credit_type,
            'quota'            => $updated_quota,
            'paid_credits'     => $remaining_paid,
        ]);
    }

    /**
     * Resolve active astrologer persona record (always falls back to Prime Niyati)
     */
    private static function resolve_astrologer($astrologer_id = '') {
        if (class_exists('Niyati_Astrologers')) {
            $item = Niyati_Astrologers::get_by_id($astrologer_id);
            if (!empty($item) && !empty($item['active'])) {
                return $item;
            }
            return Niyati_Astrologers::get_by_id(Niyati_Astrologers::PRIME_ID);
        }
        $settings = self::get_settings();
        return [
            'id'                     => 'niyati',
            'name'                   => $settings['bot_name'] ?? 'Niyati',
            'title'                  => $settings['bot_title'] ?? 'Vedic Astrologer',
            'icon_url'               => defined('NIYATI_PLUGIN_URL') ? (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg') : '',
            'chat_credits_cost'      => 1,
            'voice_credits_cost'     => 5,
            'tts_read_credits_cost'  => 2,
            'elaborate_credits_cost' => max(1, intval($settings['elaborate_credits_cost'] ?? 1)),
            'allow_free_quota'       => 1,
        ];
    }

    /**
     * Resolve chart data from session token or saved user Kundlis
     */
    private static function resolve_chart_data($chart_token, $user_id, $fallback_placeholder = true) {
        if (!empty($chart_token)) {
            $cached = get_transient('niyati_sess_' . $chart_token);
            if (is_array($cached) && !empty($cached)) {
                return $cached;
            }
        }
        if ($user_id > 0 && class_exists('Niyati_Storage')) {
            $saved = Niyati_Storage::get_saved_kundlis($user_id, true);
            if (!empty($saved) && is_array($saved)) {
                $first = reset($saved);
                if (is_array($first) && !empty($first)) {
                    return $first;
                }
            }
        }
        if (!$fallback_placeholder) {
            return null;
        }
        return [
            'name'      => 'Jatak',
            'ascendant' => 'Vedic Chart',
            'moon_sign' => 'Rashi',
        ];
    }

    /**
     * Check free quota (if allowed by astrologer) and paid wallet balance for required credit cost
     */
    private static function check_service_credits($visitor_id, $user_id, $cost, $allow_free_quota) {
        $cost         = max(1, intval($cost));
        $free_quota   = Niyati_Limits::check_quota($visitor_id);
        $paid_balance = Niyati_Wallet::get_balance($visitor_id, $user_id);

        $has_free = ($allow_free_quota && intval($free_quota['remaining'] ?? 0) >= $cost);
        $has_paid = ($paid_balance >= $cost);

        return [
            'allowed'      => ($has_free || $has_paid),
            'use_free'     => $has_free,
            'free_quota'   => $free_quota,
            'paid_balance' => $paid_balance,
        ];
    }

    /**
     * Deduct service credits respecting per-astrologer allow_free_quota toggle
     */
    private static function deduct_service_credits($visitor_id, $user_id, $cost, $allow_free_quota) {
        $cost         = max(1, intval($cost));
        $free_quota   = Niyati_Limits::check_quota($visitor_id);
        $paid_balance = Niyati_Wallet::get_balance($visitor_id, $user_id);

        if ($allow_free_quota && intval($free_quota['remaining'] ?? 0) >= $cost) {
            $updated_quota = $free_quota;
            for ($i = 0; $i < $cost; $i++) {
                $updated_quota = Niyati_Limits::increment_question_count($visitor_id);
            }
            return [
                'used_credit_type' => 'free',
                'quota'            => $updated_quota,
                'paid_credits'     => $paid_balance,
            ];
        }

        $remaining_paid = ($cost === 1)
            ? Niyati_Wallet::consume_credit($visitor_id, $user_id)
            : Niyati_Wallet::consume_credits($visitor_id, $user_id, $cost);

        return [
            'used_credit_type' => 'paid',
            'quota'            => $free_quota,
            'paid_credits'     => ($remaining_paid !== false) ? $remaining_paid : $paid_balance,
        ];
    }

    /**
     * Build consistent insufficient-credit error payload explaining per-astrologer cost
     */
    private static function build_insufficient_credits_payload($astrologer, $cost, $allow_free_quota, $free_quota, $paid_balance, $lang) {
        $astro_name = $astrologer['name'] ?? 'Niyati';
        if (!$allow_free_quota) {
            $msg = ($lang === 'hi')
                ? "**{$astro_name}** से परामर्श के लिए {$cost} पेड क्रेडिट आवश्यक हैं (इस विशेषज्ञ के लिए निःशुल्क क्रेडिट लागू नहीं हैं)। कृपया क्रेडिट्स रिचार्ज करें।"
                : "Consultation with **{$astro_name}** requires {$cost} paid credit(s) (free credits are not enabled for this astrologer). Please recharge to continue.";
        } else {
            $msg = ($lang === 'hi')
                ? "**{$astro_name}** से इस सेवा के लिए {$cost} क्रेडिट आवश्यक हैं। कृपया चैट जारी रखने के लिए क्रेडिट्स रिचार्ज करें।"
                : "This consultation with **{$astro_name}** requires {$cost} credit(s). Please recharge your wallet to continue.";
        }

        return [
            'success'          => false,
            'astrologer_id'    => $astrologer['id'] ?? 'niyati',
            'allow_free_quota' => $allow_free_quota,
            'required_credits' => $cost,
            'quota_exceeded'   => true,
            'needs_recharge'   => true,
            'reply'            => $msg,
            'quota'            => $free_quota,
            'paid_credits'     => $paid_balance,
            'packs'            => array_values(Niyati_Wallet::get_packs(true)),
        ];
    }

    /**
     * Build personalized opening greeting when computing chart or switching to an astrologer
     */
    private static function build_chart_greeting($astrologer, $profile, $lang = 'en', $client_time_greeting = '') {
        $bot_name = $astrologer['name'] ?? 'Niyati';
        $name     = !empty($profile['name']) ? sanitize_text_field($profile['name']) : 'Seeker';
        $asc      = !empty($profile['ascendant']) ? $profile['ascendant'] : 'लग्न';
        $rashi    = !empty($profile['moon_sign']) ? $profile['moon_sign'] : 'राशि';
        $dasha    = !empty($profile['current_dasha']['dasha_string']) ? $profile['current_dasha']['dasha_string'] : ($profile['current_dasha']['mahadasha'] ?? '');

        if (!empty($client_time_greeting)) {
            $time_greeting_en = $client_time_greeting;
        } else {
            $hour = (int) current_time('H');
            $time_greeting_en = ($hour >= 4 && $hour < 12) ? 'Good morning' : (($hour >= 12 && $hour < 17) ? 'Good afternoon' : 'Good evening');
        }

        $formatted_dasha = self::format_dasha_display($dasha, $lang);
        $base_url = rtrim(home_url(), '/');
        $dasha_url = $base_url . '/reports/dasha-timing-report/';

        if ($lang === 'hi') {
            $dasha_line = $formatted_dasha ? "🪐 **वर्तमान महादशा:** {$formatted_dasha} की महादशा\n" : "";
            $dasha_cta  = $formatted_dasha ? "\n👉 [विस्तृत महादशा फल एवं समय रिपोर्ट देखें]({$dasha_url})\n" : "";

            $greeting = "नमस्ते **{$name} जी**! मैं **{$bot_name}** हूँ, आपकी जन्म पत्रिका का विश्लेषण पूर्ण हो गया है।\n\n"
                      . "✨ **लग्न:** {$asc}\n"
                      . "🌙 **चंद्र राशि:** {$rashi}\n"
                      . $dasha_line
                      . $dasha_cta . "\n"
                      . "मैं आपकी कुंडली के आधार पर किस विषय (करियर, विवाह, स्वास्थ्य या आर्थिक स्थिति) पर आपका मार्गदर्शन करूँ?";
        } elseif ($lang === 'hinglish') {
            $dasha_line = $formatted_dasha ? "🪐 **Current Dasha:** {$formatted_dasha} ki dasha\n" : "";
            $dasha_cta  = $formatted_dasha ? "\n👉 [Check Detailed Dasha Timing Report]({$dasha_url})\n" : "";

            $greeting = "Namaste **{$name} ji**! Main **{$bot_name}** hoon, aapki kundli study kar li gayi hai.\n\n"
                      . "✨ **Lagna (Ascendant):** {$asc}\n"
                      . "🌙 **Moon Sign (Rashi):** {$rashi}\n"
                      . $dasha_line
                      . $dasha_cta . "\n"
                      . "Aap career, shaadi, finance ya dasha se jude kisi bhi sawaal ke baare mein pooch sakte hain.";
        } else {
            $dasha_line = $formatted_dasha ? "🪐 **Current Planetary Period:** {$formatted_dasha} Mahadasha\n" : "";
            $dasha_cta  = $formatted_dasha ? "\n👉 [Check Dasha Timing & Predictions Report]({$dasha_url})\n" : "";

            $greeting = "{$time_greeting_en}, **{$name}**! Namaste, I am **{$bot_name}**, your personal Vedic Astrologer. I have analyzed your birth chart.\n\n"
                      . "✨ **Ascendant (Lagna):** {$asc}\n"
                      . "🌙 **Moon Sign (Rashi):** {$rashi}\n"
                      . $dasha_line
                      . $dasha_cta . "\n"
                      . "What question is closest to your heart today? You can ask me about your career, marriage, finances, or life path.";
        }

        if (class_exists('Niyati_Linker')) {
            $greeting = Niyati_Linker::auto_link_response($greeting);
        }

        return $greeting;
    }
}
