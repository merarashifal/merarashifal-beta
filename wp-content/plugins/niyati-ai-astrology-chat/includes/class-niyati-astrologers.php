<?php
/**
 * Niyati Multi-Astrologer & Voice Persona Manager
 * Manages configurable AI astrologers (with Niyati always remaining the Prime Assistant),
 * mapped Google Cloud TTS voices, custom per-astrologer credit pricing, live/base stats,
 * star ratings, and testimonials.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Astrologers {

    const OPTION_KEY      = 'niyati_astrologers_list';
    const PRIME_ID        = 'niyati';
    const VISITORS_PREFIX = 'niyati_astro_visitors_';

    /**
     * Get default Niyati (Prime Assistant) record synced with legacy general settings.
     */
    public static function get_default_prime() {
        $settings = get_option('niyati_chat_settings', []);
        $default_avatar = defined('NIYATI_PLUGIN_URL') ? (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg') : '';

        return [
            'id'                     => self::PRIME_ID,
            'name'                   => !empty($settings['bot_name']) ? sanitize_text_field($settings['bot_name']) : 'Niyati',
            'title'                  => !empty($settings['bot_title']) ? sanitize_text_field($settings['bot_title']) : 'Prime Vedic Astrologer',
            'bio'                    => 'MeraRashifal\'s flagship Vedic Astrology assistant offering warm, empathetic birth-chart, marriage, career, and spiritual remedy guidance.',
            'specialty_tags'         => 'Kundli, Marriage, Career, Upay',
            'custom_persona_note'    => '',
            'icon_url'               => $default_avatar,
            'tts_provider'           => 'google_chirp3',
            'voice_hi'               => 'hi-IN-Chirp3-HD-Achernar',
            'voice_en'               => 'en-IN-Chirp3-HD-Achernar',
            'speaking_rate'          => 1.0,
            'chat_credits_cost'      => 1,
            'voice_credits_cost'     => 5,
            'tts_read_credits_cost'  => 2,
            'elaborate_credits_cost' => !empty($settings['elaborate_credits_cost']) ? max(1, intval($settings['elaborate_credits_cost'])) : 1,
            'allow_free_quota'       => 1,
            'base_users_count'       => 12500,
            'base_chats_count'       => 48200,
            'live_users_count'       => 0,
            'live_chats_count'       => 0,
            'star_rating'            => 4.9,
            'reviews_count'          => 340,
            'testimonials'           => [
                [
                    'author' => 'Ananya Sharma',
                    'city'   => 'Delhi',
                    'rating' => 5,
                    'quote'  => 'Niyati explained my 7th house and career timing with so much warmth—felt like talking to an elder sister.',
                ],
                [
                    'author' => 'Rohit Verma',
                    'city'   => 'Pune',
                    'rating' => 5,
                    'quote'  => 'Very reassuring and accurate Dasha guidance without creating any fear about Mangal Dosha.',
                ],
            ],
            'is_prime'               => 1,
            'active'                 => 1,
            'sort_order'             => 0,
        ];
    }

    /**
     * Retrieve all configured astrologers (auto-seeding Prime Niyati if needed).
     *
     * @param bool $active_only
     * @return array Keyed by astrologer id
     */
    public static function get_all($active_only = false) {
        $list = get_option(self::OPTION_KEY, []);
        if (!is_array($list) || empty($list)) {
            $list = [self::PRIME_ID => self::get_default_prime()];
            update_option(self::OPTION_KEY, $list);
        } elseif (!isset($list[self::PRIME_ID])) {
            $list[self::PRIME_ID] = self::get_default_prime();
            update_option(self::OPTION_KEY, $list);
        }

        // Ensure Prime flags & default fields exist on every record
        $prime_defaults = self::get_default_prime();
        foreach ($list as $id => &$item) {
            $item = wp_parse_args($item, $prime_defaults);
            $item['id'] = $id;
            $item['is_prime'] = ($id === self::PRIME_ID) ? 1 : 0;
            if ($id === self::PRIME_ID) {
                $item['active'] = 1; // Prime assistant always stays active
            }
        }
        unset($item);

        uasort($list, function ($a, $b) {
            if (!empty($a['is_prime']) && empty($b['is_prime'])) {
                return -1;
            }
            if (empty($a['is_prime']) && !empty($b['is_prime'])) {
                return 1;
            }
            return intval($a['sort_order'] ?? 10) <=> intval($b['sort_order'] ?? 10);
        });

        if ($active_only) {
            $list = array_filter($list, function ($item) {
                return !empty($item['active']);
            });
        }

        return $list;
    }

    /**
     * Get single astrologer by ID (falls back to Prime Niyati).
     */
    public static function get_by_id($id = self::PRIME_ID) {
        $all = self::get_all(false);
        $clean_id = sanitize_key($id);
        if (!empty($clean_id) && isset($all[$clean_id]) && !empty($all[$clean_id]['active'])) {
            return $all[$clean_id];
        }
        if (!empty($clean_id) && isset($all[$clean_id]) && is_admin()) {
            return $all[$clean_id];
        }
        return $all[self::PRIME_ID];
    }

    /**
     * Save (create or update) an astrologer profile from Admin POST data.
     */
    public static function save($data) {
        $all = self::get_all(false);

        $raw_id = sanitize_key($data['astrologer_id'] ?? ($data['id'] ?? ''));
        $name   = sanitize_text_field(trim($data['name'] ?? ''));
        if (empty($name)) {
            $name = 'Acharya';
        }

        if (empty($raw_id)) {
            $slug_base = sanitize_title($name) ?: 'astrologer';
            $slug_base = str_replace('-', '_', $slug_base);
            $raw_id = $slug_base;
            $suffix = 2;
            while (isset($all[$raw_id])) {
                $raw_id = $slug_base . '_' . $suffix;
                $suffix++;
            }
        }

        $is_prime = ($raw_id === self::PRIME_ID);
        $existing = $all[$raw_id] ?? [];

        $testimonials = [];
        if (!empty($data['testimonials']) && is_array($data['testimonials'])) {
            foreach ($data['testimonials'] as $t) {
                $quote  = sanitize_textarea_field(trim($t['quote'] ?? ''));
                $author = sanitize_text_field(trim($t['author'] ?? ''));
                if (!empty($quote) && !empty($author)) {
                    $testimonials[] = [
                        'author' => $author,
                        'city'   => sanitize_text_field(trim($t['city'] ?? '')),
                        'rating' => max(1, min(5, floatval($t['rating'] ?? 5))),
                        'quote'  => $quote,
                    ];
                }
            }
        }

        $default_avatar = defined('NIYATI_PLUGIN_URL') ? (NIYATI_PLUGIN_URL . 'assets/images/niyati-avatar.jpg') : '';
        $icon_url = esc_url_raw(trim($data['icon_url'] ?? ''));
        if (empty($icon_url)) {
            $icon_url = $existing['icon_url'] ?? $default_avatar;
        }

        $record = [
            'id'                     => $raw_id,
            'name'                   => $name,
            'title'                  => sanitize_text_field(trim($data['title'] ?? 'Vedic Astrologer')),
            'bio'                    => sanitize_textarea_field(trim($data['bio'] ?? '')),
            'specialty_tags'         => sanitize_text_field(trim($data['specialty_tags'] ?? '')),
            'custom_persona_note'    => sanitize_textarea_field(trim($data['custom_persona_note'] ?? '')),
            'icon_url'               => $icon_url,
            'tts_provider'           => sanitize_key($data['tts_provider'] ?? 'google_chirp3'),
            'voice_hi'               => sanitize_text_field(trim($data['voice_hi'] ?? 'hi-IN-Chirp3-HD-Achernar')),
            'voice_en'               => sanitize_text_field(trim($data['voice_en'] ?? 'en-IN-Chirp3-HD-Achernar')),
            'speaking_rate'          => max(0.75, min(1.25, floatval($data['speaking_rate'] ?? 1.0))),
            'chat_credits_cost'      => max(1, intval($data['chat_credits_cost'] ?? 1)),
            'voice_credits_cost'     => max(1, intval($data['voice_credits_cost'] ?? 5)),
            'tts_read_credits_cost'  => max(0, intval($data['tts_read_credits_cost'] ?? 2)),
            'elaborate_credits_cost' => max(1, intval($data['elaborate_credits_cost'] ?? 1)),
            'allow_free_quota'       => !empty($data['allow_free_quota']) ? 1 : 0,
            'base_users_count'       => max(0, intval($data['base_users_count'] ?? 0)),
            'base_chats_count'       => max(0, intval($data['base_chats_count'] ?? 0)),
            'live_users_count'       => intval($existing['live_users_count'] ?? 0),
            'live_chats_count'       => intval($existing['live_chats_count'] ?? 0),
            'star_rating'            => max(1.0, min(5.0, round(floatval($data['star_rating'] ?? 4.9), 1))),
            'reviews_count'          => max(0, intval($data['reviews_count'] ?? count($testimonials))),
            'testimonials'           => $testimonials,
            'is_prime'               => $is_prime ? 1 : 0,
            'active'                 => $is_prime ? 1 : (!empty($data['active']) ? 1 : 0),
            'sort_order'             => $is_prime ? 0 : max(1, intval($data['sort_order'] ?? 10)),
        ];

        $all[$raw_id] = $record;
        update_option(self::OPTION_KEY, $all);

        // Keep legacy general settings bot_name/bot_title synced when Prime Niyati is saved
        if ($is_prime) {
            $settings = get_option('niyati_chat_settings', []);
            if (is_array($settings)) {
                $settings['bot_name'] = $record['name'];
                $settings['bot_title'] = $record['title'];
                $settings['elaborate_credits_cost'] = $record['elaborate_credits_cost'];
                update_option('niyati_chat_settings', $settings);
            }
        }

        return $record;
    }

    /**
     * Delete a non-prime astrologer.
     */
    public static function delete($id) {
        $id = sanitize_key($id);
        if (empty($id) || $id === self::PRIME_ID) {
            return false;
        }
        $all = self::get_all(false);
        if (isset($all[$id])) {
            unset($all[$id]);
            update_option(self::OPTION_KEY, $all);
            return true;
        }
        return false;
    }

    /**
     * Increment live chats and unique users served counts for an astrologer.
     */
    public static function record_consultation_turn($astrologer_id, $visitor_id = '') {
        $all = self::get_all(false);
        $id = isset($all[$astrologer_id]) ? $astrologer_id : self::PRIME_ID;

        $all[$id]['live_chats_count'] = intval($all[$id]['live_chats_count'] ?? 0) + 1;

        if (!empty($visitor_id)) {
            $v_key = self::VISITORS_PREFIX . $id;
            $seen = get_option($v_key, []);
            if (!is_array($seen)) {
                $seen = [];
            }
            $hash = substr(md5($visitor_id), 0, 10);
            if (!isset($seen[$hash])) {
                // Keep bounded hash map (last 5,000 recent visitors) while incrementing lifetime count
                if (count($seen) >= 5000) {
                    array_shift($seen);
                }
                $seen[$hash] = 1;
                update_option($v_key, $seen, false);
                $all[$id]['live_users_count'] = intval($all[$id]['live_users_count'] ?? 0) + 1;
            }
        }

        update_option(self::OPTION_KEY, $all);
    }

    /**
     * Daily Cron Sanitizer: if any astrologer uses a voice removed from Google Cloud TTS,
     * replace it automatically with a matching active voice (same locale, tier, gender).
     */
    public static function sanitize_deleted_voices($live_catalog, $previous_catalog = []) {
        if (empty($live_catalog) || !is_array($live_catalog)) {
            return [];
        }

        $all = self::get_all(false);
        $migrations = [];
        $changed = false;

        foreach ($all as $id => &$astro) {
            foreach (['voice_hi', 'voice_en'] as $field) {
                $voice = $astro[$field] ?? '';
                if (!empty($voice) && !isset($live_catalog[$voice])) {
                    $replacement = Niyati_Google_TTS::find_replacement_voice($voice, $live_catalog, $previous_catalog);
                    if ($replacement !== $voice) {
                        $astro[$field] = $replacement;
                        $changed = true;
                        $migrations[] = [
                            'astrologer_id'   => $id,
                            'astrologer_name' => $astro['name'],
                            'field'           => $field,
                            'old_voice'       => $voice,
                            'new_voice'       => $replacement,
                            'at'              => current_time('mysql'),
                        ];
                    }
                }
            }
        }
        unset($astro);

        if ($changed) {
            update_option(self::OPTION_KEY, $all);
        }

        return $migrations;
    }

    /**
     * Format counts cleanly for UI badges (e.g. 48200 -> 48.2K+).
     */
    public static function format_count($num) {
        $num = max(0, intval($num));
        if ($num >= 100000) {
            return round($num / 100000, 1) . 'L+';
        }
        if ($num >= 1000) {
            return round($num / 1000, 1) . 'K+';
        }
        return number_format_i18n($num);
    }

    /**
     * Safe public astrologers payload for frontend widget (/init).
     */
    public static function get_public_list() {
        $active = self::get_all(true);
        $out = [];

        foreach ($active as $id => $a) {
            $total_users = intval($a['base_users_count'] ?? 0) + intval($a['live_users_count'] ?? 0);
            $total_chats = intval($a['base_chats_count'] ?? 0) + intval($a['live_chats_count'] ?? 0);

            $out[] = [
                'id'                     => $id,
                'name'                   => $a['name'],
                'title'                  => $a['title'],
                'bio'                    => $a['bio'],
                'specialty_tags'         => $a['specialty_tags'],
                'icon_url'               => $a['icon_url'],
                'is_prime'               => !empty($a['is_prime']),
                'chat_credits_cost'      => max(1, intval($a['chat_credits_cost'] ?? 1)),
                'voice_credits_cost'     => max(1, intval($a['voice_credits_cost'] ?? 5)),
                'tts_read_credits_cost'  => max(0, intval($a['tts_read_credits_cost'] ?? 2)),
                'elaborate_credits_cost' => max(1, intval($a['elaborate_credits_cost'] ?? 1)),
                'allow_free_quota'       => !empty($a['allow_free_quota']),
                'users_served'           => $total_users,
                'users_served_label'     => self::format_count($total_users),
                'chats_served'           => $total_chats,
                'chats_served_label'     => self::format_count($total_chats),
                'star_rating'            => floatval($a['star_rating'] ?? 4.9),
                'reviews_count'          => intval($a['reviews_count'] ?? 0),
                'testimonials'           => array_values($a['testimonials'] ?? []),
            ];
        }

        return $out;
    }
}
