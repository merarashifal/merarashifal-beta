<?php
/**
 * Deploy Weekly Horoscope Page, Snippets (#11 & #63), Rewrite Rules & API Data
 * Run via browser: https://beta.merarashifal.com/deploy-weekly-horoscope.php?run=1
 * Or via CLI: php deploy-weekly-horoscope.php
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/wp-load.php';

if (php_sapi_name() !== 'cli' && !current_user_can('manage_options') && !isset($_GET['run'])) {
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Deploy Weekly Horoscope</title></head><body style="font-family:sans-serif;padding:40px;max-width:640px;margin:auto;">';
    echo '<h2>Deploy Weekly Horoscope</h2>';
    echo '<p>This will sync Snippet #63, update Snippet #11 for EN+HI (<code>split=true</code>), create the <code>/weekly-horoscope/</code> page, flush rewrite rules, and fetch this week\'s horoscopes.</p>';
    echo '<p><a href="?run=1" style="display:inline-block;background:#964900;color:#fff;padding:12px 24px;text-decoration:none;border-radius:6px;font-weight:bold;">Run Deployment Now</a></p>';
    echo '</body></html>';
    exit;
}

if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

global $wpdb;

// 1. Sync snippet_63_new.php -> af_snippets ID 63
$s63_path = __DIR__ . '/snippet_63_new.php';
if (file_exists($s63_path)) {
    $code63 = preg_replace('/^<\?php\s*/', '', file_get_contents($s63_path));
    $res63 = $wpdb->update(
        'af_snippets',
        ['code' => $code63, 'modified' => current_time('mysql')],
        ['id' => 63]
    );
    echo "[1/5] Snippet #63 synced: " . ($res63 !== false ? "OK (" . strlen($code63) . " bytes)" : "FAIL: " . $wpdb->last_error) . "\n";
} else {
    echo "[1/5] SKIP: snippet_63_new.php not found\n";
}

// 2. Update Snippet #11 to support both 'en' and 'hi'
$code11 = $wpdb->get_var("SELECT code FROM af_snippets WHERE id = 11");
if ($code11) {
    $start_marker = "function afwhx_fetch_store(";
    $end_marker   = "/* ==================== ADMIN RUNNERS ==================== */";
    $p1 = strpos($code11, $start_marker);
    $p2 = strpos($code11, $end_marker);
    if ($p1 !== false && $p2 !== false) {
        $new_fn = <<<'PHP'
function afwhx_fetch_store($weekParam = 'thisweek', $langs = ['en', 'hi']) {
    $apiKey = afwhx_get_api_key();
    if (!$apiKey) return ['ok'=>false,'error'=>'Missing ASTROALL_API_KEY'];

    if (!is_array($langs) || empty($langs)) {
        $langs = ['en', 'hi'];
    }

    $meta = afwhx_week_meta($weekParam);
    $inserted = 0; $updated = 0; $errors = [];

    foreach ($langs as $lang) {
        $lang = ($lang === 'en') ? 'en' : 'hi';
        for ($z = 1; $z <= 12; $z++) {
            $url  = afwhx_api_url($z, $lang, $apiKey, $weekParam);
            $resp = wp_remote_get($url, ['timeout'=>20]);
            if (is_wp_error($resp)) { $errors[] = "Z{$z}({$lang}): HTTP ".$resp->get_error_message(); continue; }

            $code = wp_remote_retrieve_response_code($resp);
            $body = wp_remote_retrieve_body($resp);
            $json = json_decode($body, true);

            if ($code !== 200 || !is_array($json) || ($json['status'] ?? 0) != 200) {
                $errors[] = "Z{$z}({$lang}): Bad API (HTTP {$code}) body=".substr($body,0,200);
                continue;
            }

            $parsed = afwhx_parse($json);

            if (!empty($parsed['total_text'])) {
                foreach (['status','finances','relationship','career','travel','family','friends','health'] as $s) {
                    $k = $s.'_text';
                    if (empty($parsed[$k])) $parsed[$k] = $parsed['total_text'];
                }
            }

            $row = array_merge($parsed, [
                'zodiac_id'       => $z,
                'zodiac_name'     => afwhx_zname($z),
                'lang'            => $lang,

                'week_year'       => $meta['week_year'],
                'week_number'     => $meta['week_number'],
                'week_start_date' => $meta['week_start_date'],
                'week_end_date'   => $meta['week_end_date'],
                'month_number'    => $meta['month_number'],
                'month_name'      => $meta['month_name'],
                'week_of_month'   => $meta['week_of_month'],

                'remaining_api_calls' => $json['remaining_api_calls'] ?? null,
                'api_week_param'      => $weekParam,
            ]);

            $res = afwhx_upsert_dynamic($row, $body);
            if ($res === false) { $errors[] = "Z{$z}({$lang}): DB upsert failed"; }
            else { if ($res >= 2) $updated++; else $inserted++; }
        }
    }

    return ['ok'=>true,'meta'=>$meta,'inserted'=>$inserted,'updated'=>$updated,'errors'=>$errors];
}}

PHP;
        $updated11 = substr($code11, 0, $p1) . $new_fn . "\n" . substr($code11, $p2);
        $wpdb->update('af_snippets', ['code' => $updated11, 'modified' => current_time('mysql')], ['id' => 11]);
        echo "[2/5] Snippet #11 updated for EN+HI\n";
    } else {
        echo "[2/5] Snippet #11 markers not found, skipped\n";
    }
} else {
    echo "[2/5] Snippet #11 not found\n";
}

// 3. Create /weekly-horoscope/ page cloned from 3135 if missing
$existing = get_page_by_path('weekly-horoscope', OBJECT, 'page');
if ($existing) {
    echo "[3/5] Page /weekly-horoscope/ already exists (ID={$existing->ID})\n";
} else {
    $src = get_post(3135);
    if (!$src) {
        echo "[3/5] ERROR: Source page 3135 (Horoscope) not found\n";
    } else {
        $new_content = str_replace('Click On Your Sun Sign', 'Weekly Horoscope — Click On Your Sun Sign', $src->post_content);
        $new_id = wp_insert_post([
            'post_title'     => 'Weekly Horoscope',
            'post_name'      => 'weekly-horoscope',
            'post_content'   => $new_content,
            'post_status'    => 'publish',
            'post_type'      => 'page',
            'post_author'    => $src->post_author,
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
        ], true);
        if (is_wp_error($new_id)) {
            echo "[3/5] ERROR creating page: " . $new_id->get_error_message() . "\n";
        } else {
            $skip_keys = ['_edit_lock', '_edit_last', '_wp_desired_post_slug', '_elementor_css', '_elementor_element_cache'];
            $metas = $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM af_postmeta WHERE post_id = %d", 3135));
            foreach ($metas as $m) {
                if (in_array($m->meta_key, $skip_keys, true)) continue;
                $val = $m->meta_value;
                if ($m->meta_key === '_elementor_data') {
                    $val = str_replace('Click On Your Sun Sign', 'Weekly Horoscope \u2014 Click On Your Sun Sign', $val);
                }
                $wpdb->insert('af_postmeta', [
                    'post_id'    => $new_id,
                    'meta_key'   => $m->meta_key,
                    'meta_value' => $val,
                ]);
            }
            echo "[3/5] Created /weekly-horoscope/ page (ID={$new_id})\n";
        }
    }
}

// 4. Register rewrite rules & flush
add_rewrite_rule('^weekly-horoscope/([^/]+)/?$', 'index.php?pagename=horoscope&mr_path=$matches[1]/weekly-horoscope', 'top');
flush_rewrite_rules(true);
echo "[4/5] Flushed rewrite rules\n";

// 5. Fetch this week's horoscopes in EN + HI (if afwhx_fetch_store is loaded)
if (function_exists('afwhx_fetch_store')) {
    $res = afwhx_fetch_store('thisweek', ['en', 'hi']);
    echo "[5/5] API Fetch: " . json_encode($res, JSON_UNESCAPED_SLASHES) . "\n";
} else {
    echo "[5/5] SKIP API fetch (reload page or run /wp-admin/?afwhx=run_thisweek)\n";
}
