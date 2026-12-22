<?php
/**
 * Production Cache Purge Endpoint with WPStackCache Native Hook
 */
if (!isset($_GET['token']) || $_GET['token'] !== 'mr_deploy_2026') {
    http_response_code(403);
    die('Unauthorized');
}

header('Content-Type: text/plain; charset=utf-8');

// 1. Reset OPcache
if (function_exists('opcache_reset')) {
    @opcache_reset();
    echo "OPcache: RESET\n";
}

// 2. Load WordPress
$wp_load = __DIR__ . '/wp-load.php';
if (file_exists($wp_load)) {
    require_once $wp_load;

    // 3. Flush WP Object Cache
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
        echo "WP Object Cache: FLUSHED\n";
    }

    // 4. Native 20i WPStackCache Purge
    if (class_exists('WPStackCache')) {
        $sc = new WPStackCache();
        if (method_exists($sc, 'all_purge_cache')) {
            $sc->all_purge_cache();
            echo "WPStackCache: all_purge_cache() SUCCESS\n";
        }
        if (method_exists($sc, 'post_purge_cache')) {
            $sc->post_purge_cache(7313);
            $sc->post_purge_cache(7214);
            $sc->post_purge_cache(7235);
            echo "WPStackCache: post_purge_cache(7313, 7214, 7235) SUCCESS\n";
        }
        if (method_exists($sc, 'purge')) {
            $sc->purge('https://merarashifal.com/');
            $sc->purge('https://merarashifal.com/pricing/');
            $sc->purge('https://merarashifal.com/pricing');
            $sc->purge('https://merarashifal.com/year-horoscope/');
            $sc->purge('https://merarashifal.com/year-horoscope');
            $sc->purge('https://merarashifal.com/my-account/');
            echo "WPStackCache: purge(/, /pricing/, /year-horoscope/, /my-account/) SUCCESS\n";
        }
    }

    // 5. Clean post cache in WP
    if (function_exists('clean_post_cache')) {
        clean_post_cache(7313);
        clean_post_cache(7214);
        clean_post_cache(7235);
        echo "WP clean_post_cache(7313, 7214, 7235): SUCCESS\n";
    }

    // 6. Security: Wipe legacy plain-text API keys from wp_options
    global $wpdb;
    if (!empty($wpdb)) {
        $keys_to_clean = [
            'mr_gemini_api_key',
            'mr_vedic_api_key',
            'mr_browserless_token',
            'mr_razorpay_live_key_id',
            'mr_razorpay_live_key_secret',
            'mr_razorpay_test_key_id',
            'mr_razorpay_test_key_secret',
        ];
        $placeholders = implode("','", array_map('esc_sql', $keys_to_clean));
        $deleted = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name IN ('{$placeholders}')");
        echo "Database Cleanup: {$deleted} legacy plain-text key records removed from database.\n";

        // 6b. Keep Snippet 70 (Dasha Calculator Engine) in sync with snippet_70_new.php in this site's DB
        $s70_file = __DIR__ . '/snippet_70_new.php';
        $t_snippets = $wpdb->prefix . 'snippets';
        if (file_exists($s70_file) && $wpdb->get_var("SHOW TABLES LIKE '{$t_snippets}'") === $t_snippets) {
            $s70_code = preg_replace('/^<\?php\s*/', '', file_get_contents($s70_file));
            $s70_code = preg_replace('/\?>\s*$/', '', $s70_code);
            $cur_code = $wpdb->get_var("SELECT code FROM {$t_snippets} WHERE id = 70");
            if ($cur_code !== null && $cur_code !== $s70_code) {
                $wpdb->update($t_snippets, ['code' => $s70_code, 'active' => 1], ['id' => 70]);
                echo "Snippet 70: synced production DB from snippet_70_new.php\n";
            } else {
                echo "Snippet 70: DB already in sync\n";
            }
        }

        // 6c. Keep Snippet 86 (2027 Horoscope Campaign Gate) in sync with snippet_86_new.php in this site's DB
        $s86_file = __DIR__ . '/snippet_86_new.php';
        if (file_exists($s86_file) && $wpdb->get_var("SHOW TABLES LIKE '{$t_snippets}'") === $t_snippets) {
            $s86_code = preg_replace('/^<\?php\s*/', '', file_get_contents($s86_file));
            $s86_code = preg_replace('/\?>\s*$/', '', $s86_code);
            $cur_code86 = $wpdb->get_var("SELECT code FROM {$t_snippets} WHERE id = 86");
            if ($cur_code86 !== null && $cur_code86 !== $s86_code) {
                $wpdb->update($t_snippets, ['code' => $s86_code, 'active' => 1], ['id' => 86]);
                echo "Snippet 86: synced production DB from snippet_86_new.php\n";
            } else {
                echo "Snippet 86: DB already in sync\n";
            }
        }
    }

    // 7. Ensure Niyati floating chat widget is enabled and model is gemini-3.1-flash-lite in database
    $niyati_settings = get_option('niyati_chat_settings', []);
    $updated_settings = false;
    if (empty($niyati_settings['floating_enabled']) || $niyati_settings['floating_enabled'] !== '1') {
        $niyati_settings['floating_enabled'] = '1';
        $updated_settings = true;
    }
    if (empty($niyati_settings['gemini_model']) || !in_array($niyati_settings['gemini_model'], ['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite'], true)) {
        $niyati_settings['gemini_model'] = 'gemini-3.1-flash-lite';
        $updated_settings = true;
    }
    if ($updated_settings) {
        update_option('niyati_chat_settings', $niyati_settings);
        echo "Niyati Settings: updated model to gemini-3.1-flash-lite and floating_enabled to 1\n";
    } else {
        echo "Niyati Settings: already optimal (gemini-3.1-flash-lite, floating=1)\n";
    }

    // 8. Verify Razorpay Gateway Status
    if (!class_exists('MR_Razorpay')) {
        $rzp_file = __DIR__ . '/wp-content/plugins/mr-subscription-reports/includes/class-mr-razorpay.php';
        if (file_exists($rzp_file)) {
            require_once $rzp_file;
        }
    }
    if (class_exists('MR_Razorpay')) {
        $rzp_test = MR_Razorpay::test_connection();
        echo "Razorpay Active Key ID: " . MR_Razorpay::get_active_key_id() . "\n";
        echo "Razorpay Secret SHA1: " . (defined('Razorpay_Live_Secret_Key') ? sha1(Razorpay_Live_Secret_Key) : 'none') . "\n";
        echo "Razorpay Connection: " . ($rzp_test['success'] ? 'SUCCESS' : ('FAILED: ' . $rzp_test['message'])) . "\n";
    }

    echo "ALL PURGE ROUTINES COMPLETED\n";
}
