<?php
/**
 * Public Astrologers Directory Page (/talk-to-astrologer/) & Shortcode [niyati_astrologers].
 * Displays all active configured astrologers with stats, ratings, voice samples, pricing,
 * and testimonials, launching a locked 1-on-1 chat window directly on the same page.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Directory {

    const PAGE_SLUG = 'talk-to-astrologer';
    const SHORTCODE = 'niyati_astrologers';

    public static function init() {
        add_shortcode(self::SHORTCODE, [__CLASS__, 'render_directory']);
        add_action('init', [__CLASS__, 'ensure_directory_page']);
    }

    /**
     * Ensure /talk-to-astrologer/ page exists cleanly without extra DB load on every request.
     */
    public static function ensure_directory_page() {
        if (get_transient('niyati_dir_page_checked')) {
            return;
        }

        $page = get_page_by_path(self::PAGE_SLUG);
        if (!$page) {
            $post_id = wp_insert_post([
                'post_title'   => 'Talk to Astrologer – AI Vedic Astrologers',
                'post_name'    => self::PAGE_SLUG,
                'post_content' => '[' . self::SHORTCODE . ']',
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ]);
            if (!is_wp_error($post_id) && $post_id) {
                update_option('niyati_directory_page_id', $post_id);
            }
        } else {
            update_option('niyati_directory_page_id', $page->ID);
        }

        set_transient('niyati_dir_page_checked', 1, HOUR_IN_SECONDS);
    }

    /**
     * Render [niyati_astrologers] directory grid + profile modal and ensure chat assets are loaded.
     */
    public static function render_directory($atts = []) {
        $dir_css_ver = file_exists(NIYATI_PLUGIN_DIR . 'assets/css/niyati-directory.css') ? filemtime(NIYATI_PLUGIN_DIR . 'assets/css/niyati-directory.css') : NIYATI_VERSION;
        $dir_js_ver  = file_exists(NIYATI_PLUGIN_DIR . 'assets/js/niyati-directory.js') ? filemtime(NIYATI_PLUGIN_DIR . 'assets/js/niyati-directory.js') : NIYATI_VERSION;

        wp_enqueue_style('niyati-chat-css');
        wp_enqueue_script('niyati-chat-js');
        wp_enqueue_style('niyati-directory-css', NIYATI_PLUGIN_URL . 'assets/css/niyati-directory.css', ['niyati-chat-css'], $dir_css_ver);
        wp_enqueue_script('niyati-directory-js', NIYATI_PLUGIN_URL . 'assets/js/niyati-directory.js', ['niyati-chat-js'], $dir_js_ver, true);

        $astrologers    = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_public_list() : [];
        $tts_configured = class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured();

        // Collect unique specialty filter tags across active astrologers
        $all_tags = [];
        $by_id    = [];
        foreach ($astrologers as $a) {
            $by_id[$a['id']] = $a;
            if (!empty($a['specialty_tags'])) {
                foreach (explode(',', $a['specialty_tags']) as $raw_tag) {
                    $clean_tag = trim($raw_tag);
                    if ($clean_tag !== '') {
                        $all_tags[strtolower($clean_tag)] = $clean_tag;
                    }
                }
            }
        }

        ob_start();
        ?>
        <script>
            window.niyatiDirectoryData = <?php echo wp_json_encode($by_id); ?>;
        </script>
        <div id="niyati-directory-wrap" class="niyati-dir-wrap">
            <div class="niyati-dir-hero">
                <h1>Talk to Verified Vedic Astrologers</h1>
                <p>Select an astrologer below to begin a private, dedicated consultation right here. Your saved Kundli is automatically available to every expert you consult.</p>
            </div>

            <?php if (!empty($all_tags)): ?>
                <div class="niyati-dir-filters" role="group" aria-label="Filter astrologers by specialty">
                    <button type="button" class="niyati-dir-filter-btn active" data-tag="all">All Experts (<?php echo count($astrologers); ?>)</button>
                    <?php foreach ($all_tags as $tag_key => $tag_label): ?>
                        <button type="button" class="niyati-dir-filter-btn" data-tag="<?php echo esc_attr($tag_key); ?>"><?php echo esc_html($tag_label); ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="niyati-dir-grid">
                <?php foreach ($astrologers as $a): ?>
                    <?php
                    $tags_arr = array_filter(array_map('trim', explode(',', $a['specialty_tags'] ?? '')));
                    $first_quote = !empty($a['testimonials'][0]) ? $a['testimonials'][0] : null;
                    ?>
                    <article class="niyati-dir-card<?php echo !empty($a['is_prime']) ? ' is-prime' : ''; ?>" data-tags="<?php echo esc_attr(strtolower(implode(',', $tags_arr))); ?>">
                        <?php if (!empty($a['is_prime'])): ?>
                            <span class="niyati-dir-prime-ribbon">★ PRIME ASSISTANT</span>
                        <?php endif; ?>

                        <div class="niyati-dir-card-head">
                            <div class="niyati-dir-avatar-wrap">
                                <img src="<?php echo esc_url($a['icon_url']); ?>" alt="<?php echo esc_attr($a['name']); ?>" class="niyati-dir-avatar">
                                <span class="niyati-dir-online" title="Online"></span>
                            </div>
                            <div>
                                <h2 class="niyati-dir-name"><?php echo esc_html($a['name']); ?></h2>
                                <div class="niyati-dir-title"><?php echo esc_html($a['title']); ?></div>
                                <div class="niyati-dir-stats">
                                    <span>★ <?php echo esc_html(number_format((float) $a['star_rating'], 1)); ?> (<?php echo intval($a['reviews_count']); ?>)</span>
                                    <span>👥 <?php echo esc_html($a['users_served_label']); ?> users</span>
                                    <span>💬 <?php echo esc_html($a['chats_served_label']); ?> chats</span>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($a['bio'])): ?>
                            <p class="niyati-dir-bio"><?php echo esc_html($a['bio']); ?></p>
                        <?php endif; ?>

                        <?php if (!empty($tags_arr)): ?>
                            <div class="niyati-dir-tags">
                                <?php foreach (array_slice($tags_arr, 0, 5) as $tg): ?>
                                    <span class="niyati-dir-tag"><?php echo esc_html($tg); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="niyati-dir-pricing">
                            <span>💬 Chat: <strong><?php echo intval($a['chat_credits_cost']); ?> Cr</strong></span>
                            <span>🎙️ Voice: <strong><?php echo intval($a['voice_credits_cost']); ?> Cr</strong></span>
                            <span>🔊 Listen: <strong><?php echo intval($a['tts_read_credits_cost']); ?> Cr</strong></span>
                            <span class="niyati-dir-free-pill <?php echo !empty($a['allow_free_quota']) ? 'yes' : 'no'; ?>">
                                <?php echo !empty($a['allow_free_quota']) ? 'Free Credits OK' : 'Paid Credits Only'; ?>
                            </span>
                        </div>

                        <?php if ($tts_configured): ?>
                            <div class="niyati-dir-voice-row">
                                <button type="button" class="niyati-dir-sample-btn" data-astro-id="<?php echo esc_attr($a['id']); ?>" data-lang="hi">🔊 Hear Hindi Voice</button>
                                <button type="button" class="niyati-dir-sample-btn" data-astro-id="<?php echo esc_attr($a['id']); ?>" data-lang="en">🔊 Hear English Voice</button>
                            </div>
                        <?php endif; ?>

                        <?php if ($first_quote): ?>
                            <div class="niyati-dir-quote">
                                “<?php echo esc_html($first_quote['quote']); ?>” — <strong><?php echo esc_html($first_quote['author']); ?></strong><?php echo !empty($first_quote['city']) ? ', ' . esc_html($first_quote['city']) : ''; ?>
                            </div>
                        <?php endif; ?>

                        <div class="niyati-dir-actions">
                            <button type="button" class="niyati-dir-btn-profile" data-astro-id="<?php echo esc_attr($a['id']); ?>">Reviews &amp; Profile</button>
                            <button type="button" class="niyati-dir-btn-chat" data-astro-id="<?php echo esc_attr($a['id']); ?>">Chat with <?php echo esc_html($a['name']); ?> →</button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="niyati-dir-modal" class="niyati-dir-modal" role="dialog" aria-modal="true" aria-label="Astrologer Profile">
            <div class="niyati-dir-modal-card">
                <button type="button" id="niyati-dir-modal-close" class="niyati-dir-modal-close" aria-label="Close">&times;</button>
                <div id="niyati-dir-modal-body"></div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
