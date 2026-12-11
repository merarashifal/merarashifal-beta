<?php
/**
 * Niyati Storage Engine: Disk-Based File Storage & Archiving
 *
 * Stores all chat conversations and family Kundli profiles on server disk as structured
 * JSON files rather than cluttering the MySQL database.
 * Supports cross-device sync, rolling session buffers, Gzip archival, and automated cleanup.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Storage {

    const BASE_FOLDER    = 'niyati-data';
    const KUNDLI_FOLDER  = 'kundli';
    const CHATS_FOLDER   = 'chats';
    const ARCHIVE_FOLDER = 'archive';
    const VOICE_FOLDER   = 'voice';

    const MAX_ACTIVE_MESSAGES = 60; // Max messages retained in active session file before rolling

    /**
     * Get root storage directory path on server disk
     */
    public static function get_base_dir() {
        $upload_dir = wp_upload_dir();
        $base = trailingslashit($upload_dir['basedir']) . self::BASE_FOLDER;
        if (!file_exists($base)) {
            wp_mkdir_p($base);
            self::protect_directory($base);
        }
        return $base;
    }

    /**
     * Get subfolder path (kundli, chats, archive)
     */
    public static function get_sub_dir($folder) {
        $base = self::get_base_dir();
        $sub = trailingslashit($base) . $folder;
        if (!file_exists($sub)) {
            wp_mkdir_p($sub);
        }
        return $sub;
    }

    /**
     * Secure directory with .htaccess and empty index.php to prevent direct web HTTP access
     * Note: PHP scripts on server can still read and write freely.
     */
    public static function protect_directory($dir) {
        $htaccess = trailingslashit($dir) . '.htaccess';
        if (!file_exists($htaccess)) {
            $content = "# Deny direct HTTP access to Niyati private data\n"
                     . "<IfModule mod_authz_core.c>\n"
                     . "    Require all denied\n"
                     . "</IfModule>\n"
                     . "<IfModule !mod_authz_core.c>\n"
                     . "    Order deny,allow\n"
                     . "    Deny from all\n"
                     . "</IfModule>\n";
            @file_put_contents($htaccess, $content);
        }

        $index_php = trailingslashit($dir) . 'index.php';
        if (!file_exists($index_php)) {
            @file_put_contents($index_php, "<?php\n// Silence is golden.\n");
        }
    }

    /* =========================================================================
     * 1. FAMILY KUNDLI PROFILES STORAGE (Single JSON per user on server disk)
     * ========================================================================= */

    /**
     * Get deterministic profile hash for a specific birth profile
     */
    public static function get_profile_hash($birth_data) {
        $name = strtolower(trim($birth_data['name'] ?? 'user'));
        $dob  = trim($birth_data['dob'] ?? '');
        // Normalize DOB so both DD/MM/YYYY and YYYY-MM-DD yield the identical hash
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $dob, $m)) {
            $dob = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        }
        $tob  = trim($birth_data['tob'] ?? '12:00');
        $lat  = round(floatval($birth_data['lat'] ?? 28.6139), 3);
        $lon  = round(floatval($birth_data['lon'] ?? 77.2090), 3);
        return md5("{$name}_{$dob}_{$tob}_{$lat}_{$lon}");
    }

    /**
     * Get user Kundlis file path
     */
    protected static function get_kundli_file_path($user_id) {
        $dir = self::get_sub_dir(self::KUNDLI_FOLDER);
        return trailingslashit($dir) . 'user_' . absint($user_id) . '_kundlis.json';
    }

    /**
     * Retrieve all saved family Kundlis for a logged-in user
     *
     * @param int $user_id
     * @param int  $user_id
     * @param bool $keyed If true, returns associative array keyed by hash. Default false (sequential array).
     * @return array Array of profiles
     */
    public static function get_saved_kundlis($user_id, $keyed = false) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }

        $file = self::get_kundli_file_path($user_id);
        if (!file_exists($file)) {
            return [];
        }

        $raw = @file_get_contents($file);
        if (!$raw) {
            return [];
        }

        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['profiles'])) {
            return [];
        }

        $profiles = $json['profiles'];
        // Ensure all loaded profiles have DOB normalized to standard HTML5 input format (YYYY-MM-DD)
        foreach ($profiles as &$p) {
            if (!empty($p['dob']) && preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', trim($p['dob']), $m)) {
                $p['dob'] = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
            }
        }
        unset($p);

        return $keyed ? $profiles : array_values($profiles);
    }

    /**
     * Look up an existing family member's Kundli profile for a user
     *
     * @param int $user_id
     * @param array $birth_data
     * @return array|null Returns profile array if found, null if not
     */
    public static function find_saved_kundli($user_id, $birth_data) {
        $profiles = self::get_saved_kundlis($user_id, true);
        if (empty($profiles)) {
            return null;
        }

        $hash = self::get_profile_hash($birth_data);
        if (isset($profiles[$hash])) {
            return $profiles[$hash];
        }

        return null;
    }

    /**
     * Save or update a family member's Kundli profile in the user's JSON file
     *
     * @param int $user_id
     * @param array $birth_data
     * @param array $profile_data
     * @return bool
     */
    public static function save_kundli_profile($user_id, $birth_data, $profile_data) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }

        $file = self::get_kundli_file_path($user_id);
        $data = [
            'user_id'    => $user_id,
            'updated_at' => time(),
            'profiles'   => []
        ];

        if (file_exists($file)) {
            $raw = @file_get_contents($file);
            if ($raw) {
                $existing = json_decode($raw, true);
                if (is_array($existing) && !empty($existing['profiles'])) {
                    $data['profiles'] = $existing['profiles'];
                }
            }
        }

        $hash = self::get_profile_hash($birth_data);
        $profile_entry = array_merge($birth_data, $profile_data);
        if (!empty($profile_entry['dob']) && preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', trim($profile_entry['dob']), $m)) {
            $profile_entry['dob'] = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        }
        $profile_entry['profile_hash'] = $hash;
        $profile_entry['cached_at']    = time();

        $data['profiles'][$hash] = $profile_entry;
        $data['updated_at']      = time();

        return (bool) @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /* =========================================================================
     * 2. CHAT STORAGE & CROSS-DEVICE SYNC (Single file on disk per user)
     * ========================================================================= */

    /**
     * Get active chat file path for a user
     */
    protected static function get_chat_file_path($user_id, $astrologer_id = 'niyati') {
        $dir = self::get_sub_dir(self::CHATS_FOLDER);
        $clean_astro = sanitize_key($astrologer_id ?: 'niyati');
        if ($clean_astro === 'niyati' || empty($clean_astro)) {
            return trailingslashit($dir) . 'user_' . absint($user_id) . '.json';
        }
        return trailingslashit($dir) . 'user_' . absint($user_id) . '__' . $clean_astro . '.json';
    }

    /**
     * Load active chat conversation for a user and astrologer
     *
     * @param int $user_id
     * @param string $astrologer_id
     * @return array [success => bool, messages => array, chart_token => string, updated_at => int]
     */
    public static function get_active_chat($user_id, $astrologer_id = 'niyati') {
        $user_id = absint($user_id);
        $astrologer_id = sanitize_key($astrologer_id ?: 'niyati');
        if ($user_id <= 0) {
            return ['success' => false, 'messages' => [], 'chart_token' => '', 'astrologer_id' => $astrologer_id];
        }

        $file = self::get_chat_file_path($user_id, $astrologer_id);
        if (!file_exists($file)) {
            return ['success' => false, 'messages' => [], 'chart_token' => '', 'astrologer_id' => $astrologer_id];
        }

        $raw = @file_get_contents($file);
        if (!$raw) {
            return ['success' => false, 'messages' => [], 'chart_token' => '', 'astrologer_id' => $astrologer_id];
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['success' => false, 'messages' => [], 'chart_token' => '', 'astrologer_id' => $astrologer_id];
        }

        return [
            'success'             => true,
            'astrologer_id'       => $json['astrologer_id'] ?? $astrologer_id,
            'messages'            => $json['messages'] ?? [],
            'chart_token'         => $json['chart_token'] ?? '',
            'active_profile_hash' => $json['active_profile_hash'] ?? '',
            'active_profile_name' => $json['active_profile_name'] ?? '',
            'updated_at'          => $json['updated_at'] ?? 0,
        ];
    }

    /**
     * Initialize or update active chat metadata (e.g. when Kundli is calculated or greeting sent)
     */
    public static function set_active_chat_session($user_id, $chart_token, $profile_hash = '', $profile_name = '', $initial_greeting = '', $astrologer_id = 'niyati', $astrologer_name = 'Niyati') {
        $user_id = absint($user_id);
        $astrologer_id = sanitize_key($astrologer_id ?: 'niyati');
        if ($user_id <= 0) {
            return false;
        }

        $file = self::get_chat_file_path($user_id, $astrologer_id);
        $data = [
            'user_id'             => $user_id,
            'astrologer_id'       => $astrologer_id,
            'astrologer_name'     => sanitize_text_field($astrologer_name ?: 'Niyati'),
            'chart_token'         => $chart_token,
            'active_profile_hash' => $profile_hash,
            'active_profile_name' => $profile_name,
            'created_at'          => time(),
            'updated_at'          => time(),
            'messages'            => []
        ];

        if (!empty($initial_greeting)) {
            $data['messages'][] = [
                'role'      => 'model',
                'text'      => $initial_greeting,
                'timestamp' => time()
            ];
        }

        return (bool) @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Append user prompt and Gemini reply to user's active chat file for a specific astrologer
     *
     * @param int $user_id
     * @param string $user_message
     * @param string $bot_reply
     * @param array $extra_meta
     * @param string $astrologer_id
     * @return bool
     */
    public static function append_chat_turn($user_id, $user_message, $bot_reply, $extra_meta = [], $astrologer_id = 'niyati') {
        $user_id = absint($user_id);
        $astrologer_id = sanitize_key($astrologer_id ?: ($extra_meta['astrologer_id'] ?? 'niyati'));
        if ($user_id <= 0) {
            return false;
        }

        $file = self::get_chat_file_path($user_id, $astrologer_id);
        $data = [
            'user_id'       => $user_id,
            'astrologer_id' => $astrologer_id,
            'created_at'    => time(),
            'updated_at'    => time(),
            'messages'      => []
        ];

        if (file_exists($file)) {
            $raw = @file_get_contents($file);
            if ($raw) {
                $existing = json_decode($raw, true);
                if (is_array($existing)) {
                    $data = $existing;
                }
            }
        }
        $data['astrologer_id'] = $astrologer_id;
        if (!empty($extra_meta['astrologer_name'])) {
            $data['astrologer_name'] = sanitize_text_field($extra_meta['astrologer_name']);
        }

        $now = time();
        if (!empty($user_message)) {
            $user_turn = [
                'role'      => 'user',
                'text'      => $user_message,
                'timestamp' => $now
            ];
            if (!empty($extra_meta['is_voice'])) {
                $user_turn['is_voice'] = true;
            }
            $data['messages'][] = $user_turn;
        }

        if (!empty($bot_reply)) {
            $model_turn = [
                'role'      => 'model',
                'text'      => $bot_reply,
                'timestamp' => $now
            ];
            if (!empty($extra_meta['order_btn'])) {
                $model_turn['order_btn'] = $extra_meta['order_btn'];
            }
            if (!empty($extra_meta['cta_cards']) && is_array($extra_meta['cta_cards'])) {
                $model_turn['cta_cards'] = $extra_meta['cta_cards'];
            }
            if (!empty($extra_meta['is_voice'])) {
                $model_turn['is_voice']       = true;
                $model_turn['audio_url']      = $extra_meta['audio_url'] ?? '';
                $model_turn['audio_duration'] = $extra_meta['audio_duration'] ?? 10;
            }
            $data['messages'][] = $model_turn;
        }

        // Rolling buffer: if messages exceed MAX_ACTIVE_MESSAGES, keep only the latest turns
        if (count($data['messages']) > self::MAX_ACTIVE_MESSAGES) {
            $data['messages'] = array_slice($data['messages'], -self::MAX_ACTIVE_MESSAGES);
        }

        $data['updated_at'] = $now;

        return (bool) @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Attach synthesized audio URL to an existing model message in chat history (so replays are free).
     */
    public static function attach_audio_to_turn($user_id, $astrologer_id, $text_snippet, $audio_url, $audio_duration = 20) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || empty($audio_url)) {
            return false;
        }
        $file = self::get_chat_file_path($user_id, $astrologer_id);
        if (!file_exists($file)) {
            return false;
        }
        $data = json_decode(@file_get_contents($file), true);
        if (!is_array($data) || empty($data['messages'])) {
            return false;
        }
        $needle = mb_substr(trim(preg_replace('/[*_#`\[\]]/', '', (string)$text_snippet)), 0, 50, 'UTF-8');
        $updated = false;
        for ($i = count($data['messages']) - 1; $i >= 0; $i--) {
            if (($data['messages'][$i]['role'] ?? '') === 'model') {
                $msg_clean = trim(preg_replace('/[*_#`\[\]]/', '', (string)($data['messages'][$i]['text'] ?? '')));
                if (!empty($needle) && mb_strpos($msg_clean, $needle) !== false) {
                    $data['messages'][$i]['is_voice'] = true;
                    $data['messages'][$i]['audio_url'] = $audio_url;
                    $data['messages'][$i]['audio_duration'] = intval($audio_duration);
                    $updated = true;
                    break;
                }
            }
        }
        if ($updated) {
            $data['updated_at'] = time();
            @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return $updated;
    }

    /* =========================================================================
     * 3. CHAT ARCHIVING & COMPRESSION LIFECYCLE (Gzip .json.gz)
     * ========================================================================= */

    /**
     * Archive an active chat session to a compressed .json.gz file and reset active session
     *
     * @param int $user_id
     * @param string $astrologer_id
     * @return string|false Return archive file path if created, false on error
     */
    public static function archive_active_chat($user_id, $astrologer_id = 'niyati') {
        $user_id = absint($user_id);
        $astrologer_id = sanitize_key($astrologer_id ?: 'niyati');
        if ($user_id <= 0) {
            return false;
        }

        $file = self::get_chat_file_path($user_id, $astrologer_id);
        if (!file_exists($file)) {
            return false;
        }

        $raw = @file_get_contents($file);
        if (!$raw) {
            return false;
        }

        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['messages'])) {
            @unlink($file);
            return false;
        }

        // Year/Month archive directory
        $archive_base = self::get_sub_dir(self::ARCHIVE_FOLDER);
        $year_month_dir = trailingslashit($archive_base) . date('Y/m');
        if (!file_exists($year_month_dir)) {
            wp_mkdir_p($year_month_dir);
        }

        $timestamp = date('Ymd_His');
        $archive_file = trailingslashit($year_month_dir) . "user_{$user_id}_{$astrologer_id}_{$timestamp}.json.gz";

        // Compress using level 9 Gzip
        $compressed = gzencode($raw, 9);
        if ($compressed) {
            @file_put_contents($archive_file, $compressed, LOCK_EX);
        }

        // Delete active file so user starts fresh next session
        @unlink($file);

        return $archive_file;
    }

    /**
     * Automated WP-Cron Cleanup: Purge archived .json.gz files older than retention threshold
     *
     * @param int $retention_days Default 90 days
     * @return int Number of purged files
     */
    public static function cleanup_old_archives($retention_days = 90) {
        $retention_days = max(7, absint($retention_days));
        $cutoff_time = time() - ($retention_days * DAY_IN_SECONDS);

        $archive_base = self::get_sub_dir(self::ARCHIVE_FOLDER);
        if (!file_exists($archive_base)) {
            return 0;
        }

        $deleted_count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($archive_base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile() && substr($item->getFilename(), -8) === '.json.gz') {
                if ($item->getMTime() < $cutoff_time) {
                    @unlink($item->getRealPath());
                    $deleted_count++;
                }
            } elseif ($item->isDir()) {
                // Remove empty directory
                @rmdir($item->getRealPath());
            }
        }

        return $deleted_count;
    }

    /**
     * Get list of past consultation archives for a user
     *
     * @param int $user_id
     * @return array List of archives with metadata and previews, sorted newest first
     */
    public static function get_user_archives_list($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }

        $archive_base = self::get_sub_dir(self::ARCHIVE_FOLDER);
        if (!file_exists($archive_base)) {
            return [];
        }

        $archives = [];
        $prefix = "user_{$user_id}_";

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($archive_base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        $base_real = realpath($archive_base);

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $filename = $item->getFilename();
            if (substr($filename, -8) !== '.json.gz' || strpos($filename, $prefix) !== 0) {
                continue;
            }

            $real_path = $item->getRealPath();
            $rel_path = str_replace('\\', '/', substr($real_path, strlen($base_real) + 1));

            $raw_gz = @file_get_contents($real_path);
            if (!$raw_gz) {
                continue;
            }
            $raw_json = @gzdecode($raw_gz);
            if (!$raw_json) {
                continue;
            }
            $data = json_decode($raw_json, true);
            if (!is_array($data)) {
                continue;
            }

            $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
            $user_messages = array_values(array_filter($messages, function($m) {
                return ($m['role'] ?? '') === 'user';
            }));

            // Extract first question preview
            $preview = '';
            if (!empty($user_messages)) {
                $preview = $user_messages[0]['text'] ?? '';
            } elseif (!empty($messages)) {
                $preview = $messages[0]['text'] ?? '';
            }
            $preview = wp_strip_all_tags($preview);
            if (mb_strlen($preview, 'UTF-8') > 90) {
                $preview = mb_substr($preview, 0, 87, 'UTF-8') . '...';
            }

            $created_at = intval($data['created_at'] ?? $item->getMTime());
            $updated_at = intval($data['updated_at'] ?? $item->getMTime());
            $profile_name = sanitize_text_field($data['active_profile_name'] ?? '');

            $archives[] = [
                'session_id'      => base64_encode($rel_path),
                'file_name'       => $filename,
                'astrologer_id'   => sanitize_key($data['astrologer_id'] ?? 'niyati'),
                'astrologer_name' => sanitize_text_field($data['astrologer_name'] ?? 'Niyati'),
                'created_at'      => $created_at,
                'updated_at'      => $updated_at,
                'date_formatted'  => date_i18n('d M Y, h:i A', $created_at),
                'profile_name'    => $profile_name ?: __('Self', 'niyati-ai-astrology-chat'),
                'total_messages'  => count($messages),
                'question_count'  => count($user_messages),
                'preview'         => $preview,
            ];
        }

        // Sort newest first
        usort($archives, function($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });

        return $archives;
    }

    /**
     * Retrieve full transcript of a specific past consultation archive
     *
     * @param int $user_id
     * @param string $session_id Base64 encoded relative path to archive file
     * @return array|false
     */
    public static function get_archive_transcript($user_id, $session_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || empty($session_id)) {
            return false;
        }

        $rel_path = base64_decode($session_id, true);
        if (!$rel_path || strpos($rel_path, '..') !== false) {
            return false;
        }

        // Sanitize path: only allow digits, letters, underscores, hyphens, slashes and ending in .json.gz
        $rel_path = str_replace('\\', '/', trim($rel_path));
        if (!preg_match('/^[\w\-\.\/]+\.json\.gz$/', $rel_path)) {
            return false;
        }

        $filename = basename($rel_path);
        if (strpos($filename, "user_{$user_id}_") !== 0) {
            return false;
        }

        $archive_base = self::get_sub_dir(self::ARCHIVE_FOLDER);
        $full_path = trailingslashit($archive_base) . $rel_path;

        if (!file_exists($full_path)) {
            return false;
        }

        $raw_gz = @file_get_contents($full_path);
        if (!$raw_gz) {
            return false;
        }

        $raw_json = @gzdecode($raw_gz);
        if (!$raw_json) {
            return false;
        }

        $data = json_decode($raw_json, true);
        if (!is_array($data)) {
            return false;
        }

        $created_at = intval($data['created_at'] ?? filemtime($full_path));
        $updated_at = intval($data['updated_at'] ?? filemtime($full_path));

        return [
            'session_id'          => $session_id,
            'created_at'          => $created_at,
            'updated_at'          => $updated_at,
            'date_formatted'      => date_i18n('d M Y, h:i A', $created_at),
            'active_profile_name' => $data['active_profile_name'] ?? '',
            'chart_token'         => $data['chart_token'] ?? '',
            'messages'            => $data['messages'] ?? [],
        ];
    }

    /* =========================================================================
     * 4. VOICE AUDIO MEDIA STORAGE & 20-DAY RETENTION LIFECYCLE
     * ========================================================================= */

    /**
     * Save voice audio file to server disk
     *
     * @param int $user_id
     * @param string $file_bytes
     * @param string $extension ('webm', 'mp3', 'ogg', 'wav')
     * @param string $prefix ('user_in', 'niyati_out')
     * @return array|false ['filename' => ..., 'relative_path' => ..., 'full_path' => ..., 'size' => ..., 'created_at' => ..., 'expires_at' => ...]
     */
    public static function save_voice_file($user_id, $file_bytes, $extension = 'webm', $prefix = 'niyati_out') {
        if (empty($file_bytes)) {
            return false;
        }

        $user_id = absint($user_id);
        $voice_base = self::get_sub_dir(self::VOICE_FOLDER);

        // Subdirectory partitioned by Year-Month to keep directories scalable
        $sub_dir_name = date('Y-m');
        $target_dir = trailingslashit($voice_base) . $sub_dir_name;
        if (!file_exists($target_dir)) {
            wp_mkdir_p($target_dir);
        }

        $clean_ext = in_array(strtolower($extension), ['webm', 'mp3', 'ogg', 'wav', 'mp4', 'm4a']) ? strtolower($extension) : 'webm';
        $now = time();
        $random_hash = wp_generate_password(8, false, false);
        $filename = sprintf('%s_u%d_%d_%s.%s', $prefix, $user_id, $now, $random_hash, $clean_ext);
        $full_path = trailingslashit($target_dir) . $filename;
        $rel_path = "{$sub_dir_name}/{$filename}";

        $written = @file_put_contents($full_path, $file_bytes);
        if ($written === false) {
            return false;
        }

        return [
            'filename'      => $filename,
            'relative_path' => $rel_path,
            'full_path'     => $full_path,
            'size_bytes'    => $written,
            'created_at'    => $now,
            'expires_at'    => $now + (20 * 86400) // Exactly 20 days retention
        ];
    }

    /**
     * Locate voice file on disk
     */
    public static function get_voice_file_path($relative_path) {
        $relative_path = str_replace('\\', '/', trim($relative_path));
        // Strict path traversal defense
        if (strpos($relative_path, '..') !== false || !preg_match('/^[\w\-\/]+\.(webm|mp3|ogg|wav|mp4|m4a)$/i', $relative_path)) {
            return false;
        }

        $voice_base = self::get_sub_dir(self::VOICE_FOLDER);
        $full_path = trailingslashit($voice_base) . $relative_path;

        return file_exists($full_path) ? $full_path : false;
    }

    /**
     * Purge voice files older than 20 days
     *
     * @param int $retention_days (Default: 20)
     * @return array ['deleted_count' => ..., 'freed_bytes' => ...]
     */
    public static function purge_expired_voice_media($retention_days = 20) {
        $voice_base = self::get_sub_dir(self::VOICE_FOLDER);
        $retention_days = max(1, intval($retention_days));
        $cutoff_time = time() - ($retention_days * 86400);

        $deleted_count = 0;
        $freed_bytes = 0;

        if (!is_dir($voice_base)) {
            return ['deleted_count' => 0, 'freed_bytes' => 0];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($voice_base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $ext = strtolower($item->getExtension());
                if (in_array($ext, ['webm', 'mp3', 'ogg', 'wav', 'mp4', 'm4a'])) {
                    if ($item->getMTime() < $cutoff_time) {
                        $size = $item->getSize();
                        if (@unlink($item->getRealPath())) {
                            $deleted_count++;
                            $freed_bytes += $size;
                        }
                    }
                }
            } elseif ($item->isDir()) {
                // Delete empty monthly folders
                @rmdir($item->getRealPath());
            }
        }

        return [
            'deleted_count' => $deleted_count,
            'freed_bytes'   => $freed_bytes
        ];
    }
}
