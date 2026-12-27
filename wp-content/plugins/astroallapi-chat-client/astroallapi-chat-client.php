<?php
/**
 * Plugin Name: AstroAllAPI Chat & Voice Consultations
 * Plugin URI: https://chat.astroallapi.com
 * Description: Privacy-first, multi-astrologer AI text & voice consultation directory and 1-on-1 chat drawer powered by chat.astroallapi.com. Keeps API keys, birth details, family profiles, and chat history locally in WordPress while exposing clean developer hooks for token/credit add-ons.
 * Version: 2.0.0
 * Author: AstroAllAPI
 * Author URI: https://astroallapi.com
 * License: GPL2+
 */

if (!defined('ABSPATH')) {
    exit;
}

class AstroAllAPI_Chat_Client {

    const VERSION          = '2.0.0';
    const DB_VERSION       = '2.0.0';
    const OPTION_KEY       = 'astroallapi_chat_client_settings';
    const DB_VER_OPTION    = 'astroallapi_chat_client_db_ver';
    const VISITOR_COOKIE   = 'ac_guest_vid';
    const REST_NAMESPACE   = 'astroallapi-chat/v1';

    public static function init() {
        add_action('plugins_loaded', [__CLASS__, 'maybe_upgrade_db']);
        add_action('init', [__CLASS__, 'ensure_guest_cookie'], 1);
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
        add_action('admin_menu', [__CLASS__, 'register_admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_sdk']);
        add_shortcode('astro_chat_directory', [__CLASS__, 'shortcode_directory']);
        add_shortcode('astro_chat', [__CLASS__, 'shortcode_trigger']);
        register_activation_hook(__FILE__, [__CLASS__, 'on_activate']);
    }

    public static function get_settings() {
        $defaults = [
            'platform_url'      => 'https://chat.astroallapi.com',
            'public_key'        => '',
            'default_lang'      => 'en',
            'google_places_key' => '',
            'floating_enabled'  => 1,
            'floating_slug'     => '',
        ];
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) {
            $saved = [];
        }
        return array_merge($defaults, $saved);
    }

    public static function on_activate() {
        self::create_tables();
        self::ensure_directory_page();
    }

    public static function maybe_upgrade_db() {
        if (get_option(self::DB_VER_OPTION) !== self::DB_VERSION) {
            self::create_tables();
        }
    }

    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $profiles_table = $wpdb->prefix . 'astroall_chat_profiles';
        $messages_table = $wpdb->prefix . 'astroall_chat_messages';

        $sql_profiles = "CREATE TABLE {$profiles_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_key VARCHAR(100) NOT NULL,
            profile_id VARCHAR(64) NOT NULL,
            name VARCHAR(191) NOT NULL DEFAULT '',
            relation VARCHAR(40) NOT NULL DEFAULT 'Self',
            gender VARCHAR(20) NOT NULL DEFAULT '',
            dob VARCHAR(20) NOT NULL DEFAULT '',
            tob VARCHAR(16) NOT NULL DEFAULT '',
            place VARCHAR(191) NOT NULL DEFAULT '',
            lat DECIMAL(10,6) NOT NULL DEFAULT 28.613900,
            lon DECIMAL(10,6) NOT NULL DEFAULT 77.209000,
            tz DECIMAL(5,2) NOT NULL DEFAULT 5.50,
            kundli_summary_json LONGTEXT NOT NULL,
            chart_cta_json LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_profile_id (profile_id),
            KEY idx_owner_active (owner_key, is_active, updated_at)
        ) {$charset};";

        $sql_messages = "CREATE TABLE {$messages_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_key VARCHAR(100) NOT NULL,
            profile_id VARCHAR(64) NOT NULL,
            astrologer_slug VARCHAR(100) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'user',
            content LONGTEXT NOT NULL,
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_thread (owner_key, profile_id, astrologer_slug, id)
        ) {$charset};";

        dbDelta($sql_profiles);
        dbDelta($sql_messages);
        update_option(self::DB_VER_OPTION, self::DB_VERSION);
    }

    public static function ensure_directory_page() {
        $existing = get_page_by_path('talk-to-astrologer');
        if ($existing) {
            return $existing->ID;
        }
        return wp_insert_post([
            'post_title'   => 'Talk to Astrologer',
            'post_name'    => 'talk-to-astrologer',
            'post_content' => '[astro_chat_directory]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ]);
    }

    /**
     * Ensure an opaque anonymous visitor cookie exists for guest sessions.
     * Only sets the cookie on REST/AJAX requests so public HTML pages remain CDN-cacheable.
     */
    public static function ensure_guest_cookie() {
        if (is_admin() || wp_doing_cron()) {
            return;
        }
        $is_api = (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax();
        if (!$is_api) {
            return;
        }
        if (empty($_COOKIE[self::VISITOR_COOKIE])) {
            $vid = self::generate_hex_token(16);
            $_COOKIE[self::VISITOR_COOKIE] = $vid;
            if (!headers_sent()) {
                setcookie(self::VISITOR_COOKIE, $vid, [
                    'expires'  => time() + YEAR_IN_SECONDS,
                    'path'     => COOKIEPATH ? COOKIEPATH : '/',
                    'secure'   => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }

    private static function generate_hex_token($bytes = 16) {
        try {
            return bin2hex(random_bytes($bytes));
        } catch (Exception $e) {
            return md5(uniqid((string) wp_rand(), true));
        }
    }

    /**
     * Resolve local WordPress owner identifier + privacy-safe HMAC anonymous ID for AstroAll.
     */
    public static function get_current_actor() {
        $wp_user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
        $visitor_id = '';
        if (!empty($_COOKIE[self::VISITOR_COOKIE])) {
            $visitor_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) wp_unslash($_COOKIE[self::VISITOR_COOKIE]));
        }
        $is_api = (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax();
        if (!$visitor_id && $wp_user_id <= 0 && $is_api) {
            $visitor_id = self::generate_hex_token(16);
            $_COOKIE[self::VISITOR_COOKIE] = $visitor_id;
            if (!headers_sent()) {
                setcookie(self::VISITOR_COOKIE, $visitor_id, [
                    'expires'  => time() + YEAR_IN_SECONDS,
                    'path'     => COOKIEPATH ? COOKIEPATH : '/',
                    'secure'   => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
        $owner_key = $wp_user_id > 0 ? ('wp_' . $wp_user_id) : ($visitor_id ? ('gst_' . $visitor_id) : '');
        $salt      = function_exists('wp_salt') ? wp_salt('auth') : AUTH_SALT;
        $anon_uid  = $owner_key ? ('anon_' . substr(hash_hmac('sha256', $owner_key, (string) $salt), 0, 24)) : '';
        return [
            'wp_user_id' => $wp_user_id,
            'visitor_id' => $visitor_id,
            'owner_key'  => $owner_key,
            'anon_uid'   => $anon_uid,
        ];
    }

    public static function register_admin_menu() {
        add_options_page(
            'AstroAllAPI Chat',
            'AstroAllAPI Chat',
            'manage_options',
            'astroallapi-chat-client',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function register_settings() {
        register_setting('astroallapi_chat_client_group', self::OPTION_KEY, [__CLASS__, 'sanitize_settings']);
    }

    public static function sanitize_settings($input) {
        return [
            'platform_url'      => untrailingslashit(esc_url_raw($input['platform_url'] ?? 'https://chat.astroallapi.com')),
            'public_key'        => sanitize_text_field($input['public_key'] ?? ''),
            'default_lang'      => in_array($input['default_lang'] ?? 'en', ['en', 'hi', 'hinglish'], true) ? $input['default_lang'] : 'en',
            'google_places_key' => sanitize_text_field($input['google_places_key'] ?? ''),
            'floating_enabled'  => !empty($input['floating_enabled']) ? 1 : 0,
            'floating_slug'     => sanitize_text_field($input['floating_slug'] ?? ''),
        ];
    }

    public static function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (isset($_POST['create_directory_page']) && check_admin_referer('astro_create_dir_page')) {
            self::ensure_directory_page();
            echo '<div class="notice notice-success"><p>/talk-to-astrologer/ directory page is ready.</p></div>';
        }
        $opts = self::get_settings();
        $has_tokens_addon = class_exists('AstroAllAPI_Chat_Tokens');
        ?>
        <div class="wrap">
            <h1>AstroAllAPI Chat &amp; Voice Client Settings <small style="font-size:12px;color:#64748b;">v<?php echo esc_html(self::VERSION); ?> · Privacy Proxy Mode</small></h1>
            <p>
                Configure astrologers, voices, starter prompts, and Kundli keys in your
                <a href="<?php echo esc_url($opts['platform_url'] . '/dashboard'); ?>" target="_blank" rel="noopener">Chat.AstroAllAPI.com Partner Studio</a>.
                Your <code>ask_...</code> API key stays strictly on this WordPress server and is never exposed in page HTML.
            </p>
            <div class="notice notice-info inline" style="padding:10px 14px;margin:12px 0;">
                <strong>Privacy &amp; Architecture Status:</strong>
                Zero-Storage Ephemeral Proxy active (birth details, family profiles, and 10-turn chat history remain in your WordPress database only).
                &nbsp;|&nbsp;
                <strong>Token Manager Add-On:</strong>
                <?php if ($has_tokens_addon): ?>
                    <span style="color:#15803d;font-weight:700;">Active</span>
                    (<a href="<?php echo esc_url(admin_url('admin.php?page=astroallapi-chat-tokens')); ?>">Configure Rules &amp; Rates</a>)
                <?php else: ?>
                    <span style="color:#92400e;">Not installed (unlimited access unless a developer hook enforces credits)</span>
                <?php endif; ?>
            </div>
            <form method="post" action="options.php">
                <?php settings_fields('astroallapi_chat_client_group'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">Platform URL</th>
                        <td><input type="url" name="<?php echo esc_attr(self::OPTION_KEY); ?>[platform_url]" value="<?php echo esc_attr($opts['platform_url']); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row">Unified AstroAllAPI Key (ask_...)</th>
                        <td>
                            <input type="password" name="<?php echo esc_attr(self::OPTION_KEY); ?>[public_key]" value="<?php echo esc_attr($opts['public_key']); ?>" placeholder="ask_..." class="regular-text code" autocomplete="new-password" required />
                            <p class="description">Stored server-side in WordPress options only; proxied securely via <code>/wp-json/astroallapi-chat/v1/*</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Default Language</th>
                        <td>
                            <select name="<?php echo esc_attr(self::OPTION_KEY); ?>[default_lang]">
                                <option value="en" <?php selected($opts['default_lang'], 'en'); ?>>English (en)</option>
                                <option value="hi" <?php selected($opts['default_lang'], 'hi'); ?>>Hindi (hi)</option>
                                <option value="hinglish" <?php selected($opts['default_lang'], 'hinglish'); ?>>Hinglish (Roman Hindi)</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Floating Consultation Button</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[floating_enabled]" value="1" <?php checked($opts['floating_enabled'], 1); ?> /> Show floating chat button site-wide</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Default Astrologer Slug (Optional)</th>
                        <td><input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[floating_slug]" value="<?php echo esc_attr($opts['floating_slug']); ?>" placeholder="maa-niyati" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row">Google Places API Key (Optional Override)</th>
                        <td>
                            <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[google_places_key]" value="<?php echo esc_attr($opts['google_places_key']); ?>" placeholder="Uses Partner Studio key if blank" class="regular-text code" />
                            <p class="description">Keep your domain HTTP-referrer restriction (e.g. <code><?php echo esc_html(home_url('/*')); ?></code>) enabled — runs directly in your site's browser.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Save Plugin Configuration'); ?>
            </form>
            <hr />
            <form method="post">
                <?php wp_nonce_field('astro_create_dir_page'); ?>
                <p><strong>Shortcodes:</strong> Use <code>[astro_chat_directory]</code> on <code>/talk-to-astrologer/</code> or <code>[astro_chat slug="maa-niyati" label="Talk Now"]</code> anywhere.</p>
                <button type="submit" name="create_directory_page" value="1" class="button button-secondary">Ensure /talk-to-astrologer/ Page Exists</button>
            </form>
        </div>
        <?php
    }

    public static function enqueue_sdk() {
        $opts = self::get_settings();
        if (empty($opts['public_key'])) {
            return;
        }
        $actor = self::get_current_actor();

        wp_enqueue_script(
            'astroallapi-chat-sdk',
            $opts['platform_url'] . '/sdk/astro-chat.js',
            [],
            self::VERSION,
            true
        );

        $inline_cfg_arr = [
            'baseUrl'            => untrailingslashit(rest_url('astroallapi-chat')),
            'assetBaseUrl'       => $opts['platform_url'],
            'proxyMode'          => true,
            'disableStream'      => true,
            'wpNonce'            => wp_create_nonce('wp_rest'),
            'externalUserId'     => $actor['anon_uid'],
            'lang'               => $opts['default_lang'],
            'floating'           => !empty($opts['floating_enabled']),
            'floatingAstrologer' => $opts['floating_slug'],
        ];
        if (!empty($opts['google_places_key'])) {
            $inline_cfg_arr['googlePlacesKey'] = $opts['google_places_key'];
        }
        /**
         * Allow add-ons (like astroallapi-chat-tokens) or custom code to append loginUrl/rechargeUrl/flags.
         */
        $inline_cfg_arr = apply_filters('astroallapi_chat_frontend_config', $inline_cfg_arr, $actor);

        $inline_cfg = wp_json_encode($inline_cfg_arr);
        wp_add_inline_script(
            'astroallapi-chat-sdk',
            "window.addEventListener('DOMContentLoaded', function(){ if(window.AstroChat){ window.AstroChat.init({$inline_cfg}); } });",
            'after'
        );
    }

    public static function shortcode_directory() {
        return '<div data-astro-directory></div>';
    }

    public static function shortcode_trigger($atts) {
        $a = shortcode_atts([
            'slug'  => '',
            'label' => 'Consult Astrologer',
        ], $atts);
        $slug  = esc_attr($a['slug']);
        $label = esc_html($a['label']);
        return '<button type="button" class="button astroallapi-open-btn" onclick="if(window.AstroChat){window.AstroChat.open(\'' . esc_js($slug) . '\');}">' . $label . '</button>';
    }

    /* =========================================================================
     * WordPress REST API Proxy (/wp-json/astroallapi-chat/v1/*)
     * ========================================================================= */

    public static function register_rest_routes() {
        $ns = self::REST_NAMESPACE;

        register_rest_route($ns, '/astrologers', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_astrologers'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/init', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_init'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/places', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_places'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/place-details', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_place_details'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/kundli', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_kundli'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/kundli/profiles/(?P<pid>[a-zA-Z0-9_-]+)/select', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_select_profile'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/kundli/profiles/(?P<pid>[a-zA-Z0-9_-]+)', [
            'methods'             => 'DELETE',
            'callback'            => [__CLASS__, 'rest_delete_profile'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/chat', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_chat'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/elaborate', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_elaborate'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/voice', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_voice'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/tts-read', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_tts_read'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($ns, '/reset-chat', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_post_reset_chat'],
            'permission_callback' => '__return_true',
        ]);
    }

    private static function get_wallet_payload($actor) {
        $wallet = apply_filters(
            'astroallapi_chat_wallet_payload',
            [],
            (int) $actor['wp_user_id'],
            (string) $actor['visitor_id']
        );
        return is_array($wallet) ? $wallet : [];
    }

    private static function authorize_action($actor, $action_key, $astro_slug = '') {
        $res = apply_filters(
            'astroallapi_chat_authorize_action',
            ['allowed' => true],
            (int) $actor['wp_user_id'],
            (string) $actor['visitor_id'],
            (string) $action_key,
            (string) $astro_slug
        );
        if (!is_array($res)) {
            $res = ['allowed' => true];
        }
        if (empty($res['allowed'])) {
            $status  = !empty($res['status']) ? (int) $res['status'] : 402;
            $payload = [
                'error'        => $res['error'] ?? 'Insufficient credits.',
                'code'         => $res['code'] ?? ($status === 401 ? 'LOGIN_REQUIRED' : 'INSUFFICIENT_CREDITS'),
                'login_url'    => $res['login_url'] ?? '',
                'recharge_url' => $res['recharge_url'] ?? '',
                'wallet'       => $res['wallet'] ?? self::get_wallet_payload($actor),
            ];
            return new WP_REST_Response($payload, $status);
        }
        return true;
    }

    private static function notify_after_action($actor, $action_key, $astro_slug = '', $meta = []) {
        do_action(
            'astroallapi_chat_after_action',
            (int) $actor['wp_user_id'],
            (string) $actor['visitor_id'],
            (string) $action_key,
            (string) $astro_slug,
            is_array($meta) ? $meta : []
        );
    }

    /**
     * Execute server-to-server request to chat.astroallapi.com.
     */
    private static function upstream_json($method, $path, $body = null, $timeout = 45) {
        $opts = self::get_settings();
        if (empty($opts['public_key'])) {
            return new WP_Error('missing_key', 'AstroAllAPI Key is not configured in WordPress Settings.', ['status' => 500]);
        }
        $url  = $opts['platform_url'] . $path;
        $args = [
            'method'  => strtoupper($method),
            'timeout' => $timeout,
            'headers' => [
                'x-api-key' => $opts['public_key'],
                'Accept'    => 'application/json',
            ],
        ];
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $resp = wp_remote_request($url, $args);
        if (is_wp_error($resp)) {
            return new WP_Error('upstream_network', $resp->get_error_message(), ['status' => 502]);
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $raw  = wp_remote_retrieve_body($resp);
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            $json = [];
        }
        if ($code < 200 || $code >= 300) {
            $msg = $json['detail']['error'] ?? $json['error'] ?? $json['detail'] ?? ("Upstream error HTTP {$code}");
            return new WP_Error('upstream_http_' . $code, is_string($msg) ? $msg : 'Upstream API request failed.', [
                'status' => $code >= 400 ? $code : 502,
                'detail' => $json['detail'] ?? null,
            ]);
        }
        if (isset($json['response']) && is_array($json['response'])) {
            return $json['response'];
        }
        return $json;
    }

    private static function upstream_multipart_voice($audio_file, $fields, $timeout = 55) {
        $opts = self::get_settings();
        if (empty($opts['public_key'])) {
            return new WP_Error('missing_key', 'AstroAllAPI Key is not configured.', ['status' => 500]);
        }
        $tmp_path = $audio_file['tmp_name'] ?? '';
        if (!$tmp_path || !file_exists($tmp_path)) {
            return new WP_Error('missing_audio', 'Audio upload missing.', ['status' => 400]);
        }
        $audio_bytes = file_get_contents($tmp_path);
        if ($audio_bytes === false || strlen($audio_bytes) < 50) {
            return new WP_Error('empty_audio', 'Recorded audio is empty.', ['status' => 400]);
        }
        $boundary  = '----AstroAllWPBoundary' . wp_generate_password(20, false, false);
        $eol       = "\r\n";
        $filename  = sanitize_file_name($audio_file['name'] ?? 'voice.webm');
        $mime_type = !empty($audio_file['type']) ? sanitize_text_field($audio_file['type']) : 'audio/webm';

        $body = '';
        foreach ($fields as $k => $v) {
            $body .= '--' . $boundary . $eol;
            $body .= 'Content-Disposition: form-data; name="' . $k . '"' . $eol . $eol;
            $body .= (string) $v . $eol;
        }
        $body .= '--' . $boundary . $eol;
        $body .= 'Content-Disposition: form-data; name="audio"; filename="' . $filename . '"' . $eol;
        $body .= 'Content-Type: ' . $mime_type . $eol . $eol;
        $body .= $audio_bytes . $eol;
        $body .= '--' . $boundary . '--' . $eol;

        $resp = wp_remote_post($opts['platform_url'] . '/v1/voice', [
            'timeout' => $timeout,
            'headers' => [
                'x-api-key'    => $opts['public_key'],
                'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
                'Accept'       => 'application/json',
            ],
            'body'    => $body,
        ]);
        if (is_wp_error($resp)) {
            return new WP_Error('upstream_network', $resp->get_error_message(), ['status' => 502]);
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if (!is_array($json)) {
            $json = [];
        }
        if ($code < 200 || $code >= 300) {
            $msg = $json['detail']['error'] ?? $json['error'] ?? ("Voice API failed HTTP {$code}");
            return new WP_Error('upstream_http_' . $code, is_string($msg) ? $msg : 'Voice API failed.', [
                'status' => $code >= 400 ? $code : 502,
            ]);
        }
        if (isset($json['response']) && is_array($json['response'])) {
            return $json['response'];
        }
        return $json;
    }

    private static function error_response(WP_Error $err) {
        $data   = $err->get_error_data();
        $status = (is_array($data) && !empty($data['status'])) ? (int) $data['status'] : 400;
        return new WP_REST_Response(['error' => $err->get_error_message()], $status);
    }

    /**
     * Local $wpdb helpers for Family Profiles & 10-turn Chat History.
     */
    private static function get_local_profiles($owner_key) {
        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_profiles';
        $rows  = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} WHERE owner_key = %s ORDER BY is_active DESC, updated_at DESC", $owner_key),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map([__CLASS__, 'format_profile_row'], $rows);
    }

    private static function get_active_local_profile_row($owner_key, $profile_id = null) {
        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_profiles';
        if ($profile_id) {
            $row = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$table} WHERE owner_key = %s AND profile_id = %s LIMIT 1", $owner_key, $profile_id),
                ARRAY_A
            );
            if ($row) {
                return $row;
            }
        }
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE owner_key = %s AND is_active = 1 ORDER BY updated_at DESC LIMIT 1", $owner_key),
            ARRAY_A
        );
        if ($row) {
            return $row;
        }
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE owner_key = %s ORDER BY updated_at DESC LIMIT 1", $owner_key),
            ARRAY_A
        );
    }

    private static function format_profile_row($row) {
        if (!$row) {
            return null;
        }
        $summary = json_decode($row['kundli_summary_json'] ?? '{}', true);
        if (!is_array($summary)) {
            $summary = [];
        }
        $ctas = json_decode($row['chart_cta_json'] ?? '[]', true);
        if (!is_array($ctas)) {
            $ctas = [];
        }
        return [
            'profile_id'    => $row['profile_id'],
            'name'          => $row['name'],
            'relation'      => $row['relation'],
            'gender'        => $row['gender'],
            'dob'           => $row['dob'],
            'tob'           => $row['tob'],
            'place'         => $row['place'],
            'lat'           => (float) $row['lat'],
            'lon'           => (float) $row['lon'],
            'tz'            => (float) $row['tz'],
            'is_active'     => (bool) $row['is_active'],
            'ascendant'     => $summary['ascendant'] ?? '',
            'moon_sign'     => $summary['moon_sign'] ?? '',
            'nakshatra'     => $summary['nakshatra'] ?? '',
            'current_dasha' => $summary['current_dasha'] ?? [],
            'planets'       => $summary['planets'] ?? [],
            'doshas'        => $summary['doshas'] ?? [],
            'provider'      => $summary['provider'] ?? 'astroallapi',
            'chart_cta_cards' => $ctas,
        ];
    }

    private static function extract_sanitized_summary($row_or_kundli) {
        if (!$row_or_kundli) {
            return null;
        }
        $summary = isset($row_or_kundli['kundli_summary_json'])
            ? json_decode($row_or_kundli['kundli_summary_json'], true)
            : $row_or_kundli;
        if (!is_array($summary)) {
            return null;
        }
        // Explicitly strip PII fields (name, place, dob, tob, lat, lon) before leaving WordPress.
        return [
            'relation'      => (string) ($row_or_kundli['relation'] ?? $summary['relation'] ?? 'Self'),
            'ascendant'     => (string) ($summary['ascendant'] ?? ''),
            'moon_sign'     => (string) ($summary['moon_sign'] ?? ''),
            'nakshatra'     => (string) ($summary['nakshatra'] ?? ''),
            'current_dasha' => is_array($summary['current_dasha'] ?? null) ? $summary['current_dasha'] : [],
            'planets'       => is_array($summary['planets'] ?? null) ? array_slice($summary['planets'], 0, 12) : [],
            'doshas'        => is_array($summary['doshas'] ?? null) ? $summary['doshas'] : [],
            'provider'      => (string) ($summary['provider'] ?? 'astroallapi'),
        ];
    }

    private static function get_local_history($owner_key, $profile_id, $astro_slug, $limit = 20) {
        if (!$profile_id || !$astro_slug) {
            return [];
        }
        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_messages';
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, role, content, meta_json FROM {$table} WHERE owner_key = %s AND profile_id = %s AND astrologer_slug = %s ORDER BY id DESC LIMIT %d",
                $owner_key,
                $profile_id,
                $astro_slug,
                (int) $limit
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        $rows = array_reverse($rows);
        $out  = [];
        foreach ($rows as $r) {
            $meta = json_decode($r['meta_json'] ?? '{}', true);
            $out[] = [
                'id'      => (int) $r['id'],
                'role'    => $r['role'],
                'content' => $r['content'],
                'meta'    => is_array($meta) ? $meta : [],
            ];
        }
        return $out;
    }

    private static function to_upstream_client_history($history_rows) {
        $out = [];
        foreach ($history_rows as $m) {
            $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $txt  = trim((string) ($m['content'] ?? ''));
            if ($txt !== '') {
                $out[] = [
                    'role'    => $role,
                    'content' => function_exists('mb_substr') ? mb_substr($txt, 0, 2000) : substr($txt, 0, 2000),
                ];
            }
        }
        return array_slice($out, -20);
    }

    private static function save_local_message($owner_key, $profile_id, $astro_slug, $role, $content, $meta = []) {
        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_messages';
        $wpdb->insert(
            $table,
            [
                'owner_key'       => $owner_key,
                'profile_id'      => $profile_id,
                'astrologer_slug' => $astro_slug,
                'role'            => $role,
                'content'         => (string) $content,
                'meta_json'       => wp_json_encode($meta ?: new stdClass()),
                'created_at'      => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        return (int) $wpdb->insert_id;
    }

    /* =========================================================================
     * REST Route Handlers
     * ========================================================================= */

    public static function rest_get_astrologers(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $res   = self::upstream_json('GET', '/v1/astrologers', null, 20);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }
        $opts = self::get_settings();
        if (!empty($opts['google_places_key'])) {
            $res['google_places_configured'] = true;
            $res['google_places_api_key']    = $opts['google_places_key'];
        }
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_get_init(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $slug  = sanitize_text_field((string) $req->get_param('astrologer_slug'));
        $lang  = sanitize_text_field((string) ($req->get_param('lang') ?: 'en'));

        $qs  = http_build_query([
            'external_user_id' => $actor['anon_uid'],
            'astrologer_slug'  => $slug,
            'lang'             => $lang,
            'ephemeral'        => 'true',
        ]);
        $res = self::upstream_json('GET', '/v1/init?' . $qs, null, 25);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        $opts = self::get_settings();
        if (!empty($opts['google_places_key'])) {
            $res['google_places_configured'] = true;
            $res['google_places_api_key']    = $opts['google_places_key'];
        }

        $profiles   = self::get_local_profiles($actor['owner_key']);
        $active_row = self::get_active_local_profile_row($actor['owner_key']);
        $active_fmt = self::format_profile_row($active_row);
        $act_slug   = $res['selected_astrologer']['slug'] ?? $slug;
        $history    = $active_fmt ? self::get_local_history($actor['owner_key'], $active_fmt['profile_id'], $act_slug, 20) : [];

        $res['kundli']            = $active_fmt;
        $res['kundli_profiles']   = $profiles;
        $res['active_profile_id'] = $active_fmt ? $active_fmt['profile_id'] : null;
        $res['history']           = $history;
        if ($active_fmt && !empty($active_fmt['chart_cta_cards'])) {
            $res['chart_cta_cards'] = $active_fmt['chart_cta_cards'];
        }

        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_get_places(WP_REST_Request $req) {
        $q   = sanitize_text_field((string) $req->get_param('q'));
        $res = self::upstream_json('GET', '/v1/places?q=' . rawurlencode($q), null, 15);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_get_place_details(WP_REST_Request $req) {
        $pid = sanitize_text_field((string) $req->get_param('place_id'));
        $res = self::upstream_json('GET', '/v1/place-details?place_id=' . rawurlencode($pid), null, 15);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_post_kundli(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));

        $auth = self::authorize_action($actor, 'chart_fetch', $slug);
        if ($auth !== true) {
            return $auth;
        }

        // Send ephemeral birth computation payload with ZERO name & ZERO place string.
        $upstream_payload = [
            'external_user_id' => $actor['anon_uid'],
            'dob'              => sanitize_text_field((string) ($body['dob'] ?? '')),
            'tob'              => sanitize_text_field((string) ($body['tob'] ?? '12:00')),
            'lat'              => (float) ($body['lat'] ?? 28.6139),
            'lon'              => (float) ($body['lon'] ?? 77.2090),
            'tz'               => (float) ($body['tz'] ?? 5.5),
            'place'            => '',
            'name'             => '',
            'gender'           => sanitize_text_field((string) ($body['gender'] ?? '')),
            'relation'         => sanitize_text_field((string) ($body['relation'] ?? 'Self')),
            'astrologer_slug'  => $slug,
            'lang'             => sanitize_text_field((string) ($body['lang'] ?? 'en')),
            'ephemeral'        => true,
        ];

        $res = self::upstream_json('POST', '/v1/kundli', $upstream_payload, 35);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        // Save full profile locally inside WordPress $wpdb only.
        global $wpdb;
        $table      = $wpdb->prefix . 'astroall_chat_profiles';
        $edit_pid   = sanitize_text_field((string) ($body['profile_id'] ?? ''));
        $now        = current_time('mysql');
        $kundli_res = is_array($res['kundli'] ?? null) ? $res['kundli'] : [];
        $summary    = self::extract_sanitized_summary($kundli_res);
        if (empty($summary['ascendant']) && empty($summary['moon_sign'])) {
            return new WP_REST_Response([
                'error' => 'Birth chart calculation returned empty Lagna/Moon sign. Please verify birth place and try again.',
            ], 502);
        }
        $cta_json   = wp_json_encode($res['chart_cta_cards'] ?? []);

        $wpdb->update($table, ['is_active' => 0], ['owner_key' => $actor['owner_key']], ['%d'], ['%s']);

        $existing = $edit_pid ? $wpdb->get_row(
            $wpdb->prepare("SELECT id, profile_id FROM {$table} WHERE owner_key = %s AND profile_id = %s", $actor['owner_key'], $edit_pid),
            ARRAY_A
        ) : null;

        $row_data = [
            'owner_key'           => $actor['owner_key'],
            'name'                => sanitize_text_field((string) ($body['name'] ?? '')),
            'relation'            => sanitize_text_field((string) ($body['relation'] ?? 'Self')),
            'gender'              => sanitize_text_field((string) ($body['gender'] ?? '')),
            'dob'                 => $upstream_payload['dob'],
            'tob'                 => $upstream_payload['tob'],
            'place'               => sanitize_text_field((string) ($body['place'] ?? '')),
            'lat'                 => $upstream_payload['lat'],
            'lon'                 => $upstream_payload['lon'],
            'tz'                  => $upstream_payload['tz'],
            'kundli_summary_json' => wp_json_encode($summary ?: new stdClass()),
            'chart_cta_json'      => $cta_json,
            'is_active'           => 1,
            'updated_at'          => $now,
        ];

        if ($existing) {
            $profile_id = $existing['profile_id'];
            $wpdb->update($table, $row_data, ['id' => (int) $existing['id']]);
        } else {
            $profile_id = 'prof_' . self::generate_hex_token(8);
            $row_data['profile_id'] = $profile_id;
            $row_data['created_at'] = $now;
            $wpdb->insert($table, $row_data);
        }

        self::notify_after_action($actor, 'chart_fetch', $slug, ['profile_id' => $profile_id]);

        $profiles   = self::get_local_profiles($actor['owner_key']);
        $active_row = self::get_active_local_profile_row($actor['owner_key'], $profile_id);
        $active_fmt = self::format_profile_row($active_row);
        $history    = $slug ? self::get_local_history($actor['owner_key'], $profile_id, $slug, 20) : [];

        $out = [
            'kundli'            => $active_fmt,
            'kundli_profiles'   => $profiles,
            'active_profile_id' => $profile_id,
            'history'           => $history,
            'starter_chips'     => $res['starter_chips'] ?? [],
            'chart_cta_cards'   => $res['chart_cta_cards'] ?? [],
        ];
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $out['wallet'] = $wallet;
        }
        return new WP_REST_Response($out, 200);
    }

    public static function rest_select_profile(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $pid   = sanitize_text_field((string) $req['pid']);
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));

        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_profiles';
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE owner_key = %s AND profile_id = %s LIMIT 1", $actor['owner_key'], $pid),
            ARRAY_A
        );
        if (!$row) {
            return new WP_REST_Response(['error' => 'Profile not found.'], 404);
        }
        $wpdb->update($table, ['is_active' => 0], ['owner_key' => $actor['owner_key']], ['%d'], ['%s']);
        $wpdb->update($table, ['is_active' => 1, 'updated_at' => current_time('mysql')], ['id' => (int) $row['id']]);

        $profiles   = self::get_local_profiles($actor['owner_key']);
        $active_fmt = self::format_profile_row(self::get_active_local_profile_row($actor['owner_key'], $pid));
        $history    = $slug ? self::get_local_history($actor['owner_key'], $pid, $slug, 20) : [];

        $out = [
            'kundli'            => $active_fmt,
            'kundli_profiles'   => $profiles,
            'active_profile_id' => $pid,
            'history'           => $history,
            'chart_cta_cards'   => $active_fmt['chart_cta_cards'] ?? [],
        ];
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $out['wallet'] = $wallet;
        }
        return new WP_REST_Response($out, 200);
    }

    public static function rest_delete_profile(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $pid   = sanitize_text_field((string) $req['pid']);
        $slug  = sanitize_text_field((string) $req->get_param('astrologer_slug'));

        global $wpdb;
        $prof_table = $wpdb->prefix . 'astroall_chat_profiles';
        $msg_table  = $wpdb->prefix . 'astroall_chat_messages';

        $deleted = $wpdb->delete($prof_table, ['owner_key' => $actor['owner_key'], 'profile_id' => $pid], ['%s', '%s']);
        if ($deleted) {
            $wpdb->delete($msg_table, ['owner_key' => $actor['owner_key'], 'profile_id' => $pid], ['%s', '%s']);
        }

        $next_active = self::get_active_local_profile_row($actor['owner_key']);
        if ($next_active && empty($next_active['is_active'])) {
            $wpdb->update($prof_table, ['is_active' => 1], ['id' => (int) $next_active['id']]);
            $next_active['is_active'] = 1;
        }
        $active_fmt = self::format_profile_row($next_active);
        $profiles   = self::get_local_profiles($actor['owner_key']);
        $history    = ($active_fmt && $slug) ? self::get_local_history($actor['owner_key'], $active_fmt['profile_id'], $slug, 20) : [];

        $out = [
            'kundli'            => $active_fmt,
            'kundli_profiles'   => $profiles,
            'active_profile_id' => $active_fmt ? $active_fmt['profile_id'] : null,
            'history'           => $history,
        ];
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $out['wallet'] = $wallet;
        }
        return new WP_REST_Response($out, 200);
    }

    public static function rest_post_chat(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug       = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));
        $message    = trim((string) ($body['message'] ?? ''));
        $lang       = sanitize_text_field((string) ($body['lang'] ?? 'en'));
        $profile_id = sanitize_text_field((string) ($body['profile_id'] ?? ''));

        if ($message === '' || $slug === '') {
            return new WP_REST_Response(['error' => 'Message and astrologer are required.'], 400);
        }

        $auth = self::authorize_action($actor, 'text_chat', $slug);
        if ($auth !== true) {
            return $auth;
        }

        $active_row   = self::get_active_local_profile_row($actor['owner_key'], $profile_id ?: null);
        $eff_pid      = $active_row ? $active_row['profile_id'] : ($profile_id ?: 'default');
        $summary      = self::extract_sanitized_summary($active_row);
        $history_rows = self::get_local_history($actor['owner_key'], $eff_pid, $slug, 20);

        $upstream_payload = [
            'external_user_id' => $actor['anon_uid'],
            'astrologer_slug'  => $slug,
            'message'          => $message,
            'lang'             => $lang,
            'ephemeral'        => true,
            'kundli_summary'   => $summary,
            'client_history'   => self::to_upstream_client_history($history_rows),
        ];

        $res = self::upstream_json('POST', '/v1/chat', $upstream_payload, 50);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'user', $message, ['lang' => $lang]);
        $msg_id = self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'assistant', (string) ($res['reply'] ?? ''), [
            'quick_chips' => $res['quick_chips'] ?? [],
            'cta_cards'   => $res['cta_cards'] ?? [],
            'lang'        => $res['lang'] ?? $lang,
        ]);

        self::notify_after_action($actor, 'text_chat', $slug, ['message_id' => $msg_id]);

        $res['message_id'] = $msg_id;
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_post_elaborate(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug       = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));
        $topic      = trim((string) ($body['topic_message'] ?? ''));
        $lang       = sanitize_text_field((string) ($body['lang'] ?? 'en'));
        $profile_id = sanitize_text_field((string) ($body['profile_id'] ?? ''));

        $auth = self::authorize_action($actor, 'deep_dive', $slug);
        if ($auth !== true) {
            return $auth;
        }

        $active_row   = self::get_active_local_profile_row($actor['owner_key'], $profile_id ?: null);
        $eff_pid      = $active_row ? $active_row['profile_id'] : ($profile_id ?: 'default');
        $summary      = self::extract_sanitized_summary($active_row);
        $history_rows = self::get_local_history($actor['owner_key'], $eff_pid, $slug, 20);

        $upstream_payload = [
            'external_user_id' => $actor['anon_uid'],
            'astrologer_slug'  => $slug,
            'topic_message'    => $topic,
            'lang'             => $lang,
            'ephemeral'        => true,
            'kundli_summary'   => $summary,
            'client_history'   => self::to_upstream_client_history($history_rows),
        ];

        $res = self::upstream_json('POST', '/v1/elaborate', $upstream_payload, 55);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'user', '[Deep Dive] ' . $topic, ['lang' => $lang]);
        $msg_id = self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'assistant', (string) ($res['reply'] ?? ''), [
            'cta_cards' => $res['cta_cards'] ?? [],
            'lang'      => $res['lang'] ?? $lang,
        ]);

        self::notify_after_action($actor, 'deep_dive', $slug, ['message_id' => $msg_id]);

        $res['message_id'] = $msg_id;
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_post_voice(WP_REST_Request $req) {
        $actor      = self::get_current_actor();
        $files      = $req->get_file_params();
        $audio_file = $files['audio'] ?? null;
        $slug       = sanitize_text_field((string) $req->get_param('astrologer_slug'));
        $lang       = sanitize_text_field((string) ($req->get_param('lang') ?: 'en'));
        $profile_id = sanitize_text_field((string) $req->get_param('profile_id'));

        if (!$audio_file || $slug === '') {
            return new WP_REST_Response(['error' => 'Audio file and astrologer are required.'], 400);
        }

        $auth = self::authorize_action($actor, 'voice_chat', $slug);
        if ($auth !== true) {
            return $auth;
        }

        $active_row = self::get_active_local_profile_row($actor['owner_key'], $profile_id ?: null);
        $eff_pid    = $active_row ? $active_row['profile_id'] : ($profile_id ?: 'default');
        $summary    = self::extract_sanitized_summary($active_row);

        $fields = [
            'external_user_id'    => $actor['anon_uid'],
            'astrologer_slug'     => $slug,
            'lang'                => $lang,
            'ephemeral'           => 'true',
            'kundli_summary_json' => $summary ? wp_json_encode($summary) : '',
        ];

        $res = self::upstream_multipart_voice($audio_file, $fields, 60);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        $trans = (string) ($res['transcription'] ?? '');
        self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'user', '🎤 ' . $trans, ['lang' => $lang]);
        $msg_id = self::save_local_message($actor['owner_key'], $eff_pid, $slug, 'assistant', (string) ($res['reply'] ?? ''), [
            'cta_cards' => $res['cta_cards'] ?? [],
            'lang'      => $res['lang'] ?? $lang,
        ]);

        self::notify_after_action($actor, 'voice_chat', $slug, ['message_id' => $msg_id]);

        $res['message_id'] = $msg_id;
        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_post_tts_read(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));
        $text = trim((string) ($body['text'] ?? ''));
        $lang = sanitize_text_field((string) ($body['lang'] ?? 'en'));

        if ($text === '' || $slug === '') {
            return new WP_REST_Response(['error' => 'Text and astrologer are required.'], 400);
        }

        $auth = self::authorize_action($actor, 'tts_read', $slug);
        if ($auth !== true) {
            return $auth;
        }

        $res = self::upstream_json('POST', '/v1/tts-read', [
            'external_user_id' => $actor['anon_uid'],
            'astrologer_slug'  => $slug,
            'text'             => $text,
            'lang'             => $lang,
            'ephemeral'        => true,
        ], 35);
        if (is_wp_error($res)) {
            return self::error_response($res);
        }

        self::notify_after_action($actor, 'tts_read', $slug, []);

        $wallet = self::get_wallet_payload($actor);
        if (!empty($wallet)) {
            $res['wallet'] = $wallet;
        }
        return new WP_REST_Response($res, 200);
    }

    public static function rest_post_reset_chat(WP_REST_Request $req) {
        $actor = self::get_current_actor();
        $body  = $req->get_json_params();
        if (!is_array($body)) {
            $body = [];
        }
        $slug       = sanitize_text_field((string) ($body['astrologer_slug'] ?? ''));
        $profile_id = sanitize_text_field((string) ($body['profile_id'] ?? ''));
        $active_row = self::get_active_local_profile_row($actor['owner_key'], $profile_id ?: null);
        $eff_pid    = $active_row ? $active_row['profile_id'] : ($profile_id ?: 'default');

        global $wpdb;
        $table = $wpdb->prefix . 'astroall_chat_messages';
        if ($slug) {
            $wpdb->delete($table, [
                'owner_key'       => $actor['owner_key'],
                'profile_id'      => $eff_pid,
                'astrologer_slug' => $slug,
            ], ['%s', '%s', '%s']);
        }
        return new WP_REST_Response(['reset' => true], 200);
    }
}

AstroAllAPI_Chat_Client::init();
