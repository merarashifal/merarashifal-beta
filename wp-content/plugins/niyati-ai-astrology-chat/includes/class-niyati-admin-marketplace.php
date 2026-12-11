<?php
/**
 * Admin UI & Handlers for Multi-Astrologer Personas, Google Cloud TTS Voices,
 * Daily Voice Sync Audit, Keyword Auto-Links, and Product/Service CTA Cards.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Admin_Marketplace {

    public static function init() {
        add_action('admin_post_niyati_save_gcloud_tts', [__CLASS__, 'handle_save_gcloud_tts']);
        add_action('admin_post_niyati_sync_google_voices', [__CLASS__, 'handle_sync_google_voices']);
        add_action('admin_post_niyati_save_astrologer', [__CLASS__, 'handle_save_astrologer']);
        add_action('admin_post_niyati_delete_astrologer', [__CLASS__, 'handle_delete_astrologer']);
        add_action('admin_post_niyati_save_link_rule', [__CLASS__, 'handle_save_link_rule']);
        add_action('admin_post_niyati_delete_link_rule', [__CLASS__, 'handle_delete_link_rule']);
        add_action('admin_post_niyati_save_cta_card', [__CLASS__, 'handle_save_cta_card']);
        add_action('admin_post_niyati_delete_cta_card', [__CLASS__, 'handle_delete_cta_card']);
        add_action('wp_ajax_niyati_preview_tts_voice', [__CLASS__, 'ajax_preview_tts_voice']);
    }

    private static function redirect_tab($tab, $params = []) {
        $args = array_merge(['page' => 'niyati-chat-settings', 'tab' => $tab], $params);
        wp_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function handle_save_gcloud_tts() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_save_gcloud_tts_action', 'niyati_nonce');

        $raw_json = '';
        if (!empty($_FILES['gcloud_sa_file']['tmp_name']) && is_uploaded_file($_FILES['gcloud_sa_file']['tmp_name'])) {
            $raw_json = file_get_contents($_FILES['gcloud_sa_file']['tmp_name']);
        } elseif (!empty($_POST['gcloud_sa_json'])) {
            $raw_json = wp_unslash($_POST['gcloud_sa_json']);
        }

        if (empty(trim((string) $raw_json))) {
            self::redirect_tab('astrologers', ['message' => 'tts_empty']);
        }

        $saved = class_exists('Niyati_Google_TTS') ? Niyati_Google_TTS::save_service_account_json($raw_json) : ['success' => false, 'message' => 'Google TTS engine missing.'];
        if (empty($saved['success'])) {
            self::redirect_tab('astrologers', ['message' => 'tts_error', 'err' => urlencode($saved['message'] ?? 'Invalid Google Service Account JSON.')]);
        }

        Niyati_Google_TTS::sync_voices_catalog();
        self::redirect_tab('astrologers', ['message' => 'tts_saved']);
    }

    public static function handle_sync_google_voices() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_sync_voices_action', 'niyati_nonce');

        if (!class_exists('Niyati_Google_TTS')) {
            self::redirect_tab('astrologers', ['message' => 'tts_error', 'err' => urlencode('Google TTS engine unavailable.')]);
        }

        $res = Niyati_Google_TTS::sync_voices_catalog();
        if (empty($res['success'])) {
            self::redirect_tab('astrologers', ['message' => 'tts_error', 'err' => urlencode($res['message'] ?? 'Voice sync failed.')]);
        }

        self::redirect_tab('astrologers', [
            'message'  => 'voices_synced',
            'added'    => count($res['added'] ?? []),
            'removed'  => count($res['removed'] ?? []),
            'migrated' => count($res['migrations'] ?? []),
        ]);
    }

    public static function handle_save_astrologer() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_save_astrologer_action', 'niyati_nonce');

        $testimonials = [];
        $authors = $_POST['test_author'] ?? [];
        $cities  = $_POST['test_city'] ?? [];
        $ratings = $_POST['test_rating'] ?? [];
        $quotes  = $_POST['test_quote'] ?? [];

        if (is_array($authors)) {
            foreach ($authors as $idx => $author) {
                $q = trim(wp_unslash($quotes[$idx] ?? ''));
                $a = trim(wp_unslash($author));
                if ($a !== '' && $q !== '') {
                    $testimonials[] = [
                        'author' => $a,
                        'city'   => wp_unslash($cities[$idx] ?? ''),
                        'rating' => floatval($ratings[$idx] ?? 5),
                        'quote'  => $q,
                    ];
                }
            }
        }

        $payload = [
            'id'                     => sanitize_key($_POST['astrologer_id'] ?? ''),
            'name'                   => wp_unslash($_POST['name'] ?? ''),
            'title'                  => wp_unslash($_POST['title'] ?? ''),
            'bio'                    => wp_unslash($_POST['bio'] ?? ''),
            'specialty_tags'         => wp_unslash($_POST['specialty_tags'] ?? ''),
            'custom_persona_note'    => wp_unslash($_POST['custom_persona_note'] ?? ''),
            'icon_url'               => wp_unslash($_POST['icon_url'] ?? ''),
            'voice_hi'               => wp_unslash($_POST['voice_hi'] ?? 'hi-IN-Chirp3-HD-Achernar'),
            'voice_en'               => wp_unslash($_POST['voice_en'] ?? 'en-IN-Chirp3-HD-Achernar'),
            'speaking_rate'          => floatval($_POST['speaking_rate'] ?? 1.0),
            'chat_credits_cost'      => intval($_POST['chat_credits_cost'] ?? 1),
            'voice_credits_cost'     => intval($_POST['voice_credits_cost'] ?? 5),
            'tts_read_credits_cost'  => intval($_POST['tts_read_credits_cost'] ?? 2),
            'elaborate_credits_cost' => intval($_POST['elaborate_credits_cost'] ?? 1),
            'allow_free_quota'       => !empty($_POST['allow_free_quota']) ? 1 : 0,
            'base_users_count'       => intval($_POST['base_users_count'] ?? 0),
            'base_chats_count'       => intval($_POST['base_chats_count'] ?? 0),
            'star_rating'            => floatval($_POST['star_rating'] ?? 4.9),
            'reviews_count'          => intval($_POST['reviews_count'] ?? count($testimonials)),
            'testimonials'           => $testimonials,
            'active'                 => !empty($_POST['active']) ? 1 : 0,
            'sort_order'             => intval($_POST['sort_order'] ?? 10),
        ];

        Niyati_Astrologers::save($payload);
        self::redirect_tab('astrologers', ['message' => 'astrologer_saved']);
    }

    public static function handle_delete_astrologer() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_delete_astrologer_action', 'niyati_nonce');

        $id = sanitize_key($_POST['astrologer_id'] ?? '');
        Niyati_Astrologers::delete($id);
        self::redirect_tab('astrologers', ['message' => 'astrologer_deleted']);
    }

    public static function handle_save_link_rule() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_save_link_rule_action', 'niyati_nonce');

        Niyati_Linker::save_custom_link_rule([
            'rule_id'  => wp_unslash($_POST['rule_id'] ?? ''),
            'title'    => wp_unslash($_POST['title'] ?? ''),
            'url'      => wp_unslash($_POST['url'] ?? ''),
            'keywords' => wp_unslash($_POST['keywords'] ?? ''),
            'active'   => !empty($_POST['active']) ? 1 : 0,
        ]);

        self::redirect_tab('links_ctas', ['message' => 'link_rule_saved']);
    }

    public static function handle_delete_link_rule() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_delete_link_rule_action', 'niyati_nonce');

        Niyati_Linker::delete_custom_link_rule(wp_unslash($_POST['rule_id'] ?? ''));
        self::redirect_tab('links_ctas', ['message' => 'link_rule_deleted']);
    }

    public static function handle_save_cta_card() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_save_cta_card_action', 'niyati_nonce');

        Niyati_Linker::save_cta_card([
            'cta_id'      => wp_unslash($_POST['cta_id'] ?? ''),
            'title'       => wp_unslash($_POST['title'] ?? ''),
            'subtitle'    => wp_unslash($_POST['subtitle'] ?? ''),
            'price_label' => wp_unslash($_POST['price_label'] ?? ''),
            'image_url'   => wp_unslash($_POST['image_url'] ?? ''),
            'button_text' => wp_unslash($_POST['button_text'] ?? ''),
            'button_url'  => wp_unslash($_POST['button_url'] ?? ''),
            'keywords'    => wp_unslash($_POST['keywords'] ?? ''),
            'active'      => !empty($_POST['active']) ? 1 : 0,
        ]);

        self::redirect_tab('links_ctas', ['message' => 'cta_saved']);
    }

    public static function handle_delete_cta_card() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('niyati_delete_cta_card_action', 'niyati_nonce');

        Niyati_Linker::delete_cta_card(wp_unslash($_POST['cta_id'] ?? ''));
        self::redirect_tab('links_ctas', ['message' => 'cta_deleted']);
    }

    /**
     * AJAX endpoint to preview any Google Cloud TTS voice sample from Admin dropdowns.
     */
    public static function ajax_preview_tts_voice() {
        check_ajax_referer('niyati_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        $voice_name = sanitize_text_field(wp_unslash($_POST['voice_name'] ?? ''));
        if (empty($voice_name)) {
            wp_send_json_error(['message' => 'Voice name is required.']);
        }
        if (!class_exists('Niyati_Google_TTS') || !Niyati_Google_TTS::is_configured()) {
            wp_send_json_error(['message' => 'Please upload Google Cloud Service Account JSON first.']);
        }

        $res = Niyati_Google_TTS::get_or_create_sample($voice_name);
        if (is_wp_error($res) || empty($res['audio_base64'])) {
            $msg = is_wp_error($res) ? $res->get_error_message() : 'Could not synthesize voice sample.';
            wp_send_json_error(['message' => $msg]);
        }

        $mime = $res['mime_type'] ?? 'audio/mpeg';
        wp_send_json_success([
            'voice_name' => $voice_name,
            'data_uri'   => 'data:' . $mime . ';base64,' . $res['audio_base64'],
            'cached'     => !empty($res['cached']),
        ]);
    }

    /**
     * Render Astrologers & Google Cloud TTS Voices Tab
     */
    public static function render_astrologers_tab() {
        $tts_configured = class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured();
        $sa_info        = $tts_configured ? Niyati_Google_TTS::get_service_account() : null;
        $audit          = class_exists('Niyati_Google_TTS') ? Niyati_Google_TTS::get_audit_log() : [];
        $voices_hi      = class_exists('Niyati_Google_TTS') ? Niyati_Google_TTS::get_voices_catalog('hi-IN') : [];
        $voices_en      = class_exists('Niyati_Google_TTS') ? Niyati_Google_TTS::get_voices_catalog('en-IN') : [];

        $astrologers = Niyati_Astrologers::get_all(false);
        $edit_id     = isset($_GET['edit_astrologer']) ? sanitize_key($_GET['edit_astrologer']) : '';
        $edit_astro  = ($edit_id && isset($astrologers[$edit_id])) ? $astrologers[$edit_id] : null;
        $is_editing_prime = ($edit_astro && $edit_astro['id'] === Niyati_Astrologers::PRIME_ID);

        $testimonials = $edit_astro['testimonials'] ?? [
            ['author' => '', 'city' => '', 'rating' => 5, 'quote' => ''],
        ];
        $cred_source = '';
        if (defined('GOOGLE_TTS_SERVICE_ACCOUNT_JSON') && !empty(GOOGLE_TTS_SERVICE_ACCOUNT_JSON)) {
            $cred_source = 'wp-config.php (GOOGLE_TTS_SERVICE_ACCOUNT_JSON)';
        } elseif (defined('GOOGLE_TTS_SERVICE_ACCOUNT_PATH') && !empty(GOOGLE_TTS_SERVICE_ACCOUNT_PATH)) {
            $cred_source = 'wp-config.php Path (GOOGLE_TTS_SERVICE_ACCOUNT_PATH)';
        } elseif ($tts_configured) {
            $cred_source = 'Protected Private Storage (.private)';
        }
        ?>

        <!-- Card 1: Google Cloud TTS Service Account & Voice Sync Audit -->
        <div class="niyati-card" style="margin-bottom:24px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px; border-bottom:1px solid #f1f5f9; padding-bottom:14px; margin-bottom:16px;">
                <div>
                    <h2 style="margin:0;">Google Cloud TTS Engine (Chirp 3: HD &amp; Neural2)</h2>
                    <p class="description" style="margin:4px 0 0 0;">
                        Supports <code>wp-config.php</code> constants (recommended for maximum security) or Admin upload. A daily cron checks live Google voices and auto-migrates any retired voice cleanly.
                    </p>
                </div>
                <div>
                    <?php if ($tts_configured): ?>
                        <span style="display:inline-block; padding:5px 12px; border-radius:999px; background:#dcfce7; color:#166534; font-weight:700; font-size:12px;">
                            ✓ Connected via <?php echo esc_html($cred_source); ?> (<?php echo esc_html($sa_info['project_id'] ?? 'Ready'); ?>)
                        </span>
                    <?php else: ?>
                        <span style="display:inline-block; padding:5px 12px; border-radius:999px; background:#fef3c7; color:#92400e; font-weight:700; font-size:12px;">
                            ⚠ Not Configured — Add to <code>wp-config.php</code> or Upload Below
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="display:flex; gap:24px; flex-wrap:wrap;">
                <div style="flex:1; min-width:300px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px;">
                    <h4 style="margin:0 0 8px 0;">Option A (Recommended): Configure in <code>wp-config.php</code></h4>
                    <p class="description" style="margin:0 0 8px 0;">
                        Keep your Service Account JSON outside web-accessible folders and add one constant in <code>wp-config.php</code>:
                    </p>
                    <pre style="background:#0f172a; color:#e2e8f0; padding:10px; border-radius:6px; font-size:11px; overflow:auto; margin:0 0 12px 0;">// Store JSON outside htdocs/public_html (Best):
define('GOOGLE_TTS_SERVICE_ACCOUNT_PATH', 'C:/xampp/secrets/google-tts-sa.json');

// Or inline JSON inside wp-config.php:
// define('GOOGLE_TTS_SERVICE_ACCOUNT_JSON', '{"type":"service_account",...}');</pre>

                    <details <?php echo !$cred_source || strpos($cred_source, 'wp-config.php') === false ? 'open' : ''; ?>>
                        <summary style="cursor:pointer; font-weight:600; font-size:12.5px; color:#334155; margin-bottom:8px;">
                            Option B: Upload or Paste JSON (Protected Storage)
                        </summary>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" style="margin-top:8px;">
                            <?php wp_nonce_field('niyati_save_gcloud_tts_action', 'niyati_nonce'); ?>
                            <input type="hidden" name="action" value="niyati_save_gcloud_tts">
                            <p style="margin:0 0 8px 0;">
                                <input type="file" name="gcloud_sa_file" accept=".json,application/json">
                            </p>
                            <p style="margin:0 0 10px 0;">
                                <textarea name="gcloud_sa_json" rows="3" class="large-text code" placeholder='Or paste Service Account JSON contents here {"type": "service_account", "project_id": "...", "private_key": "...", "client_email": "..."}'></textarea>
                            </p>
                            <button type="submit" class="button button-primary">Save Credentials Securely</button>
                        </form>
                    </details>
                </div>

                <div style="flex:1; min-width:300px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
                        <h4 style="margin:0;">Daily Voice Catalog Sync &amp; Audit Log</h4>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:0;">
                            <?php wp_nonce_field('niyati_sync_voices_action', 'niyati_nonce'); ?>
                            <input type="hidden" name="action" value="niyati_sync_google_voices">
                            <button type="submit" class="button button-secondary" <?php disabled(!$tts_configured); ?>>
                                🔄 Sync Live Voices Now
                            </button>
                        </form>
                    </div>
                    <?php $synced_ts = !empty($audit['last_synced_at']) ? intval($audit['last_synced_at']) : 0; ?>
                    <p style="margin:0 0 8px 0; font-size:12px; color:#475569;">
                        <strong>Last Sync:</strong> <?php echo $synced_ts ? esc_html(wp_date('Y-m-d H:i', $synced_ts) . ' (' . ($audit['last_status'] ?? 'OK') . ')') : esc_html($audit['last_status'] ?? 'Not synced yet (using verified baseline)'); ?>
                        &nbsp;|&nbsp; <strong>HI Voices:</strong> <?php echo count($voices_hi); ?>
                        &nbsp;|&nbsp; <strong>EN-IN Voices:</strong> <?php echo count($voices_en); ?>
                    </p>
                    <?php if (!empty($audit['added_voices'])): ?>
                        <div style="font-size:12px; color:#166534; margin-bottom:4px;">
                            <strong>Newly Added:</strong> <?php echo esc_html(implode(', ', array_slice($audit['added_voices'], 0, 8))); ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($audit['removed_voices'])): ?>
                        <div style="font-size:12px; color:#b91c1c; margin-bottom:4px;">
                            <strong>Removed by Google:</strong> <?php echo esc_html(implode(', ', array_slice($audit['removed_voices'], 0, 8))); ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($audit['migrations'])): ?>
                        <div style="font-size:12px; color:#92400e;">
                            <strong>Auto-Migrated Astrologer Voices:</strong>
                            <ul style="margin:4px 0 0 16px;">
                                <?php foreach (array_slice($audit['migrations'], 0, 4) as $mig): ?>
                                    <li><?php echo esc_html(($mig['astrologer'] ?? '') . ': ' . ($mig['old_voice'] ?? '') . ' → ' . ($mig['new_voice'] ?? '')); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php elseif ($tts_configured): ?>
                        <p class="description" style="margin:6px 0 0 0;">All mapped astrologer voices are healthy and present in Google Cloud TTS.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Card 2: Configured Astrologers Table -->
        <div class="niyati-card" style="margin-bottom:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:16px;">
                <div>
                    <h2 style="margin:0;">Astrologers &amp; Voice Personas</h2>
                    <p class="description" style="margin:4px 0 0 0;">
                        Niyati stays MeraRashifal's Prime Assistant (non-deletable, always first). Add specialist astrologers with custom icons, voices, per-action credit rates, ratings, and testimonials.
                    </p>
                </div>
                <a href="#astrologer-form" class="button button-primary">+ Add New Astrologer</a>
            </div>

            <table class="widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:24%;">Astrologer</th>
                        <th style="width:20%;">Mapped Voices (HI / EN)</th>
                        <th style="width:18%;">Pricing (Credits)</th>
                        <th style="width:10%;">Free Credits</th>
                        <th style="width:14%;">Stats &amp; Rating</th>
                        <th style="width:14%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($astrologers as $a): ?>
                        <?php
                        $total_users = intval($a['base_users_count']) + intval($a['live_users_count']);
                        $total_chats = intval($a['base_chats_count']) + intval($a['live_chats_count']);
                        ?>
                        <tr style="<?php echo empty($a['active']) ? 'opacity:0.6;' : ''; ?>">
                            <td>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <img src="<?php echo esc_url($a['icon_url']); ?>" alt="" style="width:42px; height:42px; border-radius:50%; object-fit:cover; border:2px solid <?php echo !empty($a['is_prime']) ? '#d97706' : '#cbd5e1'; ?>;">
                                    <div>
                                        <strong><?php echo esc_html($a['name']); ?></strong>
                                        <?php if (!empty($a['is_prime'])): ?>
                                            <span style="display:inline-block; background:#fef3c7; color:#92400e; font-size:10px; font-weight:700; padding:1px 6px; border-radius:999px; margin-left:4px;">PRIME</span>
                                        <?php endif; ?>
                                        <?php if (empty($a['active'])): ?>
                                            <span style="display:inline-block; background:#f1f5f9; color:#475569; font-size:10px; font-weight:700; padding:1px 6px; border-radius:999px;">HIDDEN</span>
                                        <?php endif; ?>
                                        <div style="font-size:12px; color:#64748b;"><?php echo esc_html($a['title']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td style="font-size:12px;">
                                <div><strong>HI:</strong> <?php echo esc_html($a['voice_hi']); ?></div>
                                <div><strong>EN:</strong> <?php echo esc_html($a['voice_en']); ?></div>
                                <div style="color:#64748b;">Speed: <?php echo esc_html($a['speaking_rate']); ?>x</div>
                            </td>
                            <td style="font-size:12px;">
                                <div>Chat: <strong><?php echo intval($a['chat_credits_cost']); ?></strong> Cr</div>
                                <div>Voice: <strong><?php echo intval($a['voice_credits_cost']); ?></strong> Cr</div>
                                <div>Read Text Aloud: <strong><?php echo intval($a['tts_read_credits_cost']); ?></strong> Cr</div>
                                <div>Deep-Dive: <strong><?php echo intval($a['elaborate_credits_cost']); ?></strong> Cr</div>
                            </td>
                            <td>
                                <?php if (!empty($a['allow_free_quota'])): ?>
                                    <span style="color:#166534; font-weight:700;">Yes</span>
                                <?php else: ?>
                                    <span style="color:#b91c1c; font-weight:700;">No (Paid Only)</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px;">
                                <div>★ <strong><?php echo esc_html(number_format((float) $a['star_rating'], 1)); ?></strong> (<?php echo intval($a['reviews_count']); ?> reviews)</div>
                                <div>Users: <?php echo number_format($total_users); ?></div>
                                <div>Chats: <?php echo number_format($total_chats); ?></div>
                            </td>
                            <td>
                                <a href="<?php echo esc_url(add_query_arg(['page' => 'niyati-chat-settings', 'tab' => 'astrologers', 'edit_astrologer' => $a['id']], admin_url('admin.php')) . '#astrologer-form'); ?>" class="button button-small">Edit</a>
                                <?php if (empty($a['is_prime'])): ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('Delete this astrologer persona?');">
                                        <?php wp_nonce_field('niyati_delete_astrologer_action', 'niyati_nonce'); ?>
                                        <input type="hidden" name="action" value="niyati_delete_astrologer">
                                        <input type="hidden" name="astrologer_id" value="<?php echo esc_attr($a['id']); ?>">
                                        <button type="submit" class="button button-small button-link-delete">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Card 3: Add / Edit Astrologer Form -->
        <div id="astrologer-form" class="niyati-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                <h2 style="margin:0;">
                    <?php echo $edit_astro ? esc_html('Edit Astrologer: ' . $edit_astro['name']) : 'Add New Astrologer'; ?>
                    <?php if ($is_editing_prime): ?>
                        <span style="font-size:12px; background:#fef3c7; color:#92400e; padding:3px 10px; border-radius:999px; vertical-align:middle;">Prime Website Assistant</span>
                    <?php endif; ?>
                </h2>
                <?php if ($edit_astro): ?>
                    <a href="<?php echo esc_url(add_query_arg(['page' => 'niyati-chat-settings', 'tab' => 'astrologers'], admin_url('admin.php'))); ?>" class="button button-secondary">Cancel Edit</a>
                <?php endif; ?>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('niyati_save_astrologer_action', 'niyati_nonce'); ?>
                <input type="hidden" name="action" value="niyati_save_astrologer">
                <input type="hidden" name="astrologer_id" value="<?php echo esc_attr($edit_astro['id'] ?? ''); ?>">

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:16px; margin-bottom:16px;">
                    <div>
                        <label><strong>Astrologer Name</strong></label><br>
                        <input type="text" name="name" value="<?php echo esc_attr($edit_astro['name'] ?? ''); ?>" class="regular-text" style="width:100%;" placeholder="e.g. Acharya Dev Sharma" required>
                    </div>
                    <div>
                        <label><strong>Title / Tagline</strong></label><br>
                        <input type="text" name="title" value="<?php echo esc_attr($edit_astro['title'] ?? ''); ?>" class="regular-text" style="width:100%;" placeholder="e.g. Senior KP & Career Astrologer">
                    </div>
                    <div>
                        <label><strong>Specialty Tags (comma separated)</strong></label><br>
                        <input type="text" name="specialty_tags" value="<?php echo esc_attr($edit_astro['specialty_tags'] ?? ''); ?>" class="regular-text" style="width:100%;" placeholder="Career, Finance, Vastu, Marriage">
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-bottom:16px;">
                    <div>
                        <label><strong>Avatar Icon Image URL</strong></label><br>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <input type="url" id="astro_icon_url" name="icon_url" value="<?php echo esc_attr($edit_astro['icon_url'] ?? ''); ?>" class="regular-text" style="flex:1;" placeholder="https://...">
                            <button type="button" class="button niyati-media-upload-btn" data-target="#astro_icon_url" data-preview="#astro_icon_preview">Choose Image</button>
                        </div>
                        <div style="margin-top:8px;">
                            <img id="astro_icon_preview" src="<?php echo esc_url($edit_astro['icon_url'] ?? (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg')); ?>" style="width:48px; height:48px; border-radius:50%; object-fit:cover; border:1px solid #cbd5e1;">
                        </div>
                    </div>
                    <div>
                        <label><strong>Short Bio (Shown in Astrologer Switcher Card)</strong></label><br>
                        <textarea name="bio" rows="2" class="large-text" style="width:100%;"><?php echo esc_textarea($edit_astro['bio'] ?? ''); ?></textarea>
                    </div>
                    <div>
                        <label><strong>Custom Persona / Tone Note (Optional System Prompt Add-on)</strong></label><br>
                        <textarea name="custom_persona_note" rows="2" class="large-text" style="width:100%;" placeholder="e.g. Speak like an experienced scholarly guru using classical Parashari references politely."><?php echo esc_textarea($edit_astro['custom_persona_note'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- Voice Mapping & Instant Audio Sample Preview -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:16px;">
                    <h4 style="margin:0 0 12px 0;">Google Cloud TTS Voice Mapping &amp; Live Sample Preview</h4>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(290px, 1fr)); gap:16px; align-items:start;">
                        <div style="min-width:0;">
                            <label for="astro_voice_hi"><strong>Hindi Voice (hi-IN)</strong></label>
                            <div style="display:flex; gap:8px; align-items:center; margin-top:6px; min-width:0;">
                                <select id="astro_voice_hi" name="voice_hi" style="flex:1 1 auto; width:100%; min-width:0; max-width:100%;">
                                    <?php self::render_voice_options($voices_hi, $edit_astro['voice_hi'] ?? 'hi-IN-Chirp3-HD-Achernar'); ?>
                                </select>
                                <button type="button" class="button button-secondary niyati-sample-voice-btn" style="flex:0 0 auto; white-space:nowrap;" data-select="#astro_voice_hi" data-status="#sample_status_hi">🔊 Sample</button>
                            </div>
                            <div id="sample_status_hi" style="font-size:11px; color:#475569; margin-top:4px; min-height:16px;"></div>
                        </div>
                        <div style="min-width:0;">
                            <label for="astro_voice_en"><strong>English Voice (en-IN)</strong></label>
                            <div style="display:flex; gap:8px; align-items:center; margin-top:6px; min-width:0;">
                                <select id="astro_voice_en" name="voice_en" style="flex:1 1 auto; width:100%; min-width:0; max-width:100%;">
                                    <?php self::render_voice_options($voices_en, $edit_astro['voice_en'] ?? 'en-IN-Chirp3-HD-Achernar'); ?>
                                </select>
                                <button type="button" class="button button-secondary niyati-sample-voice-btn" style="flex:0 0 auto; white-space:nowrap;" data-select="#astro_voice_en" data-status="#sample_status_en">🔊 Sample</button>
                            </div>
                            <div id="sample_status_en" style="font-size:11px; color:#475569; margin-top:4px; min-height:16px;"></div>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1;">
                        <div>
                            <label for="astro_speaking_rate"><strong>Speaking Speed (0.75x – 1.25x):</strong></label>
                            <input type="number" id="astro_speaking_rate" name="speaking_rate" step="0.05" min="0.75" max="1.25" value="<?php echo esc_attr($edit_astro['speaking_rate'] ?? '1.0'); ?>" class="small-text" style="margin-left:6px;">
                            <span class="description">1.0 = natural pace</span>
                        </div>
                        <audio id="niyati-admin-sample-player" controls style="display:none; flex:1 1 280px; max-width:460px; height:36px;"></audio>
                    </div>
                </div>

                <!-- Pricing, Free Credits Toggle & Social Proof -->
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(175px, 1fr)); gap:14px; margin-bottom:16px;">
                    <div>
                        <label><strong>Text Chat Cost (Credits)</strong></label><br>
                        <input type="number" min="1" name="chat_credits_cost" value="<?php echo esc_attr($edit_astro['chat_credits_cost'] ?? 1); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Voice Query Cost (Credits)</strong></label><br>
                        <input type="number" min="1" name="voice_credits_cost" value="<?php echo esc_attr($edit_astro['voice_credits_cost'] ?? 5); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Read-Aloud TTS Cost</strong></label><br>
                        <input type="number" min="0" name="tts_read_credits_cost" value="<?php echo esc_attr($edit_astro['tts_read_credits_cost'] ?? 2); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Deep-Dive Cost</strong></label><br>
                        <input type="number" min="1" name="elaborate_credits_cost" value="<?php echo esc_attr($edit_astro['elaborate_credits_cost'] ?? 1); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Allow Free Credits?</strong></label><br>
                        <label style="display:inline-flex; align-items:center; gap:6px; margin-top:6px;">
                            <input type="checkbox" name="allow_free_quota" value="1" <?php checked(!isset($edit_astro) || !empty($edit_astro['allow_free_quota'])); ?>>
                            <span>Yes (use daily free limit)</span>
                        </label>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:14px; margin-bottom:16px;">
                    <div>
                        <label><strong>Base Users Count</strong></label><br>
                        <input type="number" min="0" name="base_users_count" value="<?php echo esc_attr($edit_astro['base_users_count'] ?? 500); ?>" class="small-text" style="width:100%;">
                        <span class="description">Live: +<?php echo intval($edit_astro['live_users_count'] ?? 0); ?></span>
                    </div>
                    <div>
                        <label><strong>Base Chats Count</strong></label><br>
                        <input type="number" min="0" name="base_chats_count" value="<?php echo esc_attr($edit_astro['base_chats_count'] ?? 1200); ?>" class="small-text" style="width:100%;">
                        <span class="description">Live: +<?php echo intval($edit_astro['live_chats_count'] ?? 0); ?></span>
                    </div>
                    <div>
                        <label><strong>Star Rating (1.0 – 5.0)</strong></label><br>
                        <input type="number" step="0.1" min="1" max="5" name="star_rating" value="<?php echo esc_attr($edit_astro['star_rating'] ?? 4.9); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Reviews Count</strong></label><br>
                        <input type="number" min="0" name="reviews_count" value="<?php echo esc_attr($edit_astro['reviews_count'] ?? 25); ?>" class="small-text" style="width:100%;">
                    </div>
                    <div>
                        <label><strong>Sort Order &amp; Visibility</strong></label><br>
                        <input type="number" min="0" name="sort_order" value="<?php echo esc_attr($edit_astro['sort_order'] ?? 10); ?>" class="small-text" style="width:65px;" <?php echo $is_editing_prime ? 'readonly' : ''; ?>>
                        <label style="margin-left:8px;">
                            <input type="checkbox" name="active" value="1" <?php checked(!isset($edit_astro) || !empty($edit_astro['active'])); ?> <?php echo $is_editing_prime ? 'disabled' : ''; ?>> Active
                        </label>
                        <?php if ($is_editing_prime): ?>
                            <input type="hidden" name="active" value="1">
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Testimonials Repeater -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                        <h4 style="margin:0;">Testimonials (Shown when user opens astrologer profile)</h4>
                        <button type="button" id="btn-add-testimonial" class="button button-small">+ Add Testimonial</button>
                    </div>
                    <div id="niyati-testimonials-repeater">
                        <?php foreach ($testimonials as $t): ?>
                            <div class="niyati-testimonial-row" style="display:grid; grid-template-columns:1fr 1fr 80px 2fr auto; gap:8px; margin-bottom:8px; align-items:center;">
                                <input type="text" name="test_author[]" value="<?php echo esc_attr($t['author'] ?? ''); ?>" placeholder="Author name">
                                <input type="text" name="test_city[]" value="<?php echo esc_attr($t['city'] ?? ''); ?>" placeholder="City">
                                <input type="number" step="0.5" min="1" max="5" name="test_rating[]" value="<?php echo esc_attr($t['rating'] ?? 5); ?>" title="Rating">
                                <input type="text" name="test_quote[]" value="<?php echo esc_attr($t['quote'] ?? ''); ?>" placeholder="Short user review...">
                                <button type="button" class="button button-small niyati-remove-row">✕</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="button button-primary button-large">
                    <?php echo $edit_astro ? 'Update Astrologer Profile' : 'Create Astrologer Profile'; ?>
                </button>
            </form>
        </div>
        <?php
    }

    private static function render_voice_options($voices, $selected_name) {
        $grouped = [];
        foreach ($voices as $v) {
            $group = ($v['tier'] ?? 'Standard') . ' — ' . ($v['gender'] ?? 'NEUTRAL');
            $grouped[$group][] = $v;
        }
        foreach ($grouped as $label => $items) {
            echo '<optgroup label="' . esc_attr($label) . '">';
            foreach ($items as $item) {
                $vname = $item['name'];
                $parts = explode('-', $vname);
                $short = end($parts);
                $display = $short ? ($short . ' (' . $vname . ')') : $vname;
                echo '<option value="' . esc_attr($vname) . '" ' . selected($selected_name, $vname, false) . '>'
                    . esc_html($display)
                    . '</option>';
            }
            echo '</optgroup>';
        }
    }

    /**
     * Render Keyword Auto-Links & Product/Service CTA Cards Tab
     */
    public static function render_links_ctas_tab() {
        $link_rules = Niyati_Linker::get_custom_link_rules(false);
        $edit_rule_id = isset($_GET['edit_rule']) ? sanitize_key($_GET['edit_rule']) : '';
        $edit_rule = ($edit_rule_id && isset($link_rules[$edit_rule_id])) ? $link_rules[$edit_rule_id] : null;

        $cta_cards = Niyati_Linker::get_cta_cards(false);
        $edit_cta_id = isset($_GET['edit_cta']) ? sanitize_key($_GET['edit_cta']) : '';
        $edit_cta = ($edit_cta_id && isset($cta_cards[$edit_cta_id])) ? $cta_cards[$edit_cta_id] : null;
        ?>

        <!-- Section 1: Product / Service CTA Cards -->
        <div class="niyati-card" style="margin-bottom:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:16px;">
                <div>
                    <h2 style="margin:0;">Product &amp; Service CTA Cards (Keyword Triggered)</h2>
                    <p class="description" style="margin:4px 0 0 0;">
                        Whenever any keyword matches the user's question or astrologer's reply, up to 2 active CTA cards display cleanly right below the chat bubble.
                    </p>
                </div>
                <a href="#cta-card-form" class="button button-primary">+ Add CTA Card</a>
            </div>

            <table class="widefat fixed striped" style="margin-bottom:20px;">
                <thead>
                    <tr>
                        <th style="width:24%;">Product / Service</th>
                        <th style="width:12%;">Price</th>
                        <th style="width:28%;">Trigger Keywords</th>
                        <th style="width:20%;">Button &amp; URL</th>
                        <th style="width:8%;">Active</th>
                        <th style="width:8%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cta_cards as $c): ?>
                        <tr style="<?php echo empty($c['active']) ? 'opacity:0.65;' : ''; ?>">
                            <td>
                                <strong><?php echo esc_html($c['title']); ?></strong>
                                <div style="font-size:12px; color:#64748b;"><?php echo esc_html($c['subtitle']); ?></div>
                            </td>
                            <td><strong><?php echo esc_html($c['price_label'] ?: '—'); ?></strong></td>
                            <td style="font-size:12px;"><?php echo esc_html(implode(', ', $c['keywords'] ?? [])); ?></td>
                            <td style="font-size:12px;">
                                <strong><?php echo esc_html($c['button_text']); ?></strong><br>
                                <a href="<?php echo esc_url($c['button_url']); ?>" target="_blank"><?php echo esc_html($c['button_url']); ?></a>
                            </td>
                            <td><?php echo !empty($c['active']) ? '✓ Yes' : 'Paused'; ?></td>
                            <td>
                                <a href="<?php echo esc_url(add_query_arg(['page' => 'niyati-chat-settings', 'tab' => 'links_ctas', 'edit_cta' => $c['id']], admin_url('admin.php')) . '#cta-card-form'); ?>" class="button button-small">Edit</a>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('Delete this CTA card?');">
                                    <?php wp_nonce_field('niyati_delete_cta_card_action', 'niyati_nonce'); ?>
                                    <input type="hidden" name="action" value="niyati_delete_cta_card">
                                    <input type="hidden" name="cta_id" value="<?php echo esc_attr($c['id']); ?>">
                                    <button type="submit" class="button button-small button-link-delete">✕</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div id="cta-card-form" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px;">
                <h3 style="margin:0 0 12px 0;"><?php echo $edit_cta ? 'Edit CTA Card: ' . esc_html($edit_cta['title']) : 'Add New Product / Service CTA Card'; ?></h3>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('niyati_save_cta_card_action', 'niyati_nonce'); ?>
                    <input type="hidden" name="action" value="niyati_save_cta_card">
                    <input type="hidden" name="cta_id" value="<?php echo esc_attr($edit_cta['id'] ?? ''); ?>">

                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin-bottom:12px;">
                        <div>
                            <label><strong>Card Title</strong></label><br>
                            <input type="text" name="title" value="<?php echo esc_attr($edit_cta['title'] ?? ''); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                        <div>
                            <label><strong>Price Badge (e.g. ₹499 or Free)</strong></label><br>
                            <input type="text" name="price_label" value="<?php echo esc_attr($edit_cta['price_label'] ?? ''); ?>" class="regular-text" style="width:100%;">
                        </div>
                        <div>
                            <label><strong>CTA Button Text</strong></label><br>
                            <input type="text" name="button_text" value="<?php echo esc_attr($edit_cta['button_text'] ?? 'Explore →'); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                        <div>
                            <label><strong>Destination URL</strong></label><br>
                            <input type="url" name="button_url" value="<?php echo esc_attr($edit_cta['button_url'] ?? ''); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px; margin-bottom:12px;">
                        <div>
                            <label><strong>Short Subtitle</strong></label><br>
                            <input type="text" name="subtitle" value="<?php echo esc_attr($edit_cta['subtitle'] ?? ''); ?>" class="regular-text" style="width:100%;">
                        </div>
                        <div>
                            <label><strong>Trigger Keywords (comma-separated)</strong></label><br>
                            <input type="text" name="keywords" value="<?php echo esc_attr(implode(', ', $edit_cta['keywords'] ?? [])); ?>" class="regular-text" style="width:100%;" placeholder="Mangal Dosha, marriage, shaadi, मांगलिक" required>
                        </div>
                        <div>
                            <label><strong>Thumbnail Image URL (Optional)</strong></label><br>
                            <div style="display:flex; gap:6px;">
                                <input type="url" id="cta_image_url" name="image_url" value="<?php echo esc_attr($edit_cta['image_url'] ?? ''); ?>" class="regular-text" style="flex:1;">
                                <button type="button" class="button niyati-media-upload-btn" data-target="#cta_image_url">Media</button>
                            </div>
                        </div>
                    </div>
                    <label style="margin-right:16px;">
                        <input type="checkbox" name="active" value="1" <?php checked(!isset($edit_cta) || !empty($edit_cta['active'])); ?>> Active (show in chat responses)
                    </label>
                    <button type="submit" class="button button-primary"><?php echo $edit_cta ? 'Update CTA Card' : 'Save CTA Card'; ?></button>
                </form>
            </div>
        </div>

        <!-- Section 2: Inline Hyperlink Keyword Rules -->
        <div class="niyati-card">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:16px;">
                <div>
                    <h2 style="margin:0;">Inline Keyword Hyperlink Rules</h2>
                    <p class="description" style="margin:4px 0 0 0;">
                        Controls automatic contextual linking inside astrology replies (max 3 links per reply; each URL linked at most once).
                    </p>
                </div>
                <a href="#link-rule-form" class="button button-primary">+ Add Keyword Link Rule</a>
            </div>

            <div id="link-rule-form" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:18px;">
                <h3 style="margin:0 0 12px 0;"><?php echo $edit_rule ? 'Edit Link Rule: ' . esc_html($edit_rule['title']) : 'Add / Edit Keyword Link Rule'; ?></h3>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('niyati_save_link_rule_action', 'niyati_nonce'); ?>
                    <input type="hidden" name="action" value="niyati_save_link_rule">
                    <input type="hidden" name="rule_id" value="<?php echo esc_attr($edit_rule['id'] ?? ''); ?>">

                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin-bottom:12px;">
                        <div>
                            <label><strong>Rule Title</strong></label><br>
                            <input type="text" name="title" value="<?php echo esc_attr($edit_rule['title'] ?? ''); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                        <div>
                            <label><strong>Target URL</strong></label><br>
                            <input type="url" name="url" value="<?php echo esc_attr($edit_rule['url'] ?? ''); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                        <div>
                            <label><strong>Keywords (comma-separated)</strong></label><br>
                            <input type="text" name="keywords" value="<?php echo esc_attr(implode(', ', $edit_rule['keywords'] ?? [])); ?>" class="regular-text" style="width:100%;" required>
                        </div>
                    </div>
                    <label style="margin-right:16px;">
                        <input type="checkbox" name="active" value="1" <?php checked(!isset($edit_rule) || !empty($edit_rule['active'])); ?>> Active
                    </label>
                    <button type="submit" class="button button-primary"><?php echo $edit_rule ? 'Update Link Rule' : 'Save Link Rule'; ?></button>
                    <?php if ($edit_rule): ?>
                        <a href="<?php echo esc_url(add_query_arg(['page' => 'niyati-chat-settings', 'tab' => 'links_ctas'], admin_url('admin.php'))); ?>" class="button button-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>

            <table class="widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:22%;">Title</th>
                        <th style="width:32%;">URL</th>
                        <th style="width:32%;">Keywords</th>
                        <th style="width:6%;">Active</th>
                        <th style="width:8%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($link_rules as $r): ?>
                        <tr style="<?php echo empty($r['active']) ? 'opacity:0.6;' : ''; ?>">
                            <td><strong><?php echo esc_html($r['title']); ?></strong></td>
                            <td style="font-size:12px;"><a href="<?php echo esc_url($r['url']); ?>" target="_blank"><?php echo esc_html($r['url']); ?></a></td>
                            <td style="font-size:12px;"><?php echo esc_html(implode(', ', $r['keywords'] ?? [])); ?></td>
                            <td><?php echo !empty($r['active']) ? '✓' : 'Off'; ?></td>
                            <td>
                                <a href="<?php echo esc_url(add_query_arg(['page' => 'niyati-chat-settings', 'tab' => 'links_ctas', 'edit_rule' => $r['id']], admin_url('admin.php')) . '#link-rule-form'); ?>" class="button button-small">Edit</a>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('Delete this keyword link rule?');">
                                    <?php wp_nonce_field('niyati_delete_link_rule_action', 'niyati_nonce'); ?>
                                    <input type="hidden" name="action" value="niyati_delete_link_rule">
                                    <input type="hidden" name="rule_id" value="<?php echo esc_attr($r['id']); ?>">
                                    <button type="submit" class="button button-small button-link-delete">✕</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
