<?php
/**
 * Google Cloud Text-to-Speech Integration (Chirp 3: HD, Neural2, WaveNet, Standard)
 * Handles Service Account OAuth2 JWT authentication, live voice catalog syncing,
 * daily deprecated-voice sanitization, cached admin voice samples, and MP3 synthesis.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Google_TTS {

    const CATALOG_OPTION   = 'niyati_tts_voices_catalog';
    const AUDIT_OPTION     = 'niyati_tts_voice_audit';
    const TOKEN_TRANSIENT  = 'niyati_gcloud_tts_oauth_token';
    const PRIVATE_DIR      = '.private';
    const SA_FILENAME      = 'gcloud-tts-sa.json';
    const SAMPLES_DIR      = 'voice-samples';

    /**
     * Resolve Service Account JSON array from wp-config constants or protected storage.
     *
     * @return array|null
     */
    public static function get_service_account() {
        $raw = '';

        if (defined('GOOGLE_TTS_SERVICE_ACCOUNT_JSON') && !empty(GOOGLE_TTS_SERVICE_ACCOUNT_JSON)) {
            $raw = trim(GOOGLE_TTS_SERVICE_ACCOUNT_JSON);
        } elseif (defined('GOOGLE_TTS_SERVICE_ACCOUNT_PATH') && !empty(GOOGLE_TTS_SERVICE_ACCOUNT_PATH) && file_exists(GOOGLE_TTS_SERVICE_ACCOUNT_PATH)) {
            $raw = @file_get_contents(GOOGLE_TTS_SERVICE_ACCOUNT_PATH);
        } else {
            $private_file = self::get_private_sa_path();
            if (file_exists($private_file)) {
                $raw = @file_get_contents($private_file);
            }
        }

        if (empty($raw)) {
            return null;
        }

        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }

        return $json;
    }

    /**
     * Get protected disk path for admin-uploaded Service Account JSON.
     */
    public static function get_private_sa_path() {
        $base = class_exists('Niyati_Storage') ? Niyati_Storage::get_sub_dir(self::PRIVATE_DIR) : trailingslashit(wp_upload_dir()['basedir']) . 'niyati-data/' . self::PRIVATE_DIR;
        if (class_exists('Niyati_Storage')) {
            Niyati_Storage::protect_directory($base);
        }
        return trailingslashit($base) . self::SA_FILENAME;
    }

    /**
     * Save uploaded or pasted Service Account JSON safely outside web-accessible URLs.
     *
     * @param string $json_string
     * @return array ['success' => bool, 'message' => string]
     */
    public static function save_service_account_json($json_string) {
        $decoded = json_decode(trim($json_string), true);
        if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            return [
                'success' => false,
                'message' => 'Invalid Google Service Account JSON. Must contain client_email and private_key.'
            ];
        }

        $path = self::get_private_sa_path();
        $written = @file_put_contents($path, wp_json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (!$written) {
            return [
                'success' => false,
                'message' => 'Failed to write Service Account JSON to protected storage.'
            ];
        }

        delete_transient(self::TOKEN_TRANSIENT);
        return [
            'success' => true,
            'message' => 'Service Account credentials saved securely for ' . sanitize_email($decoded['client_email'])
        ];
    }

    /**
     * Whether Google Cloud TTS credentials are configured and valid.
     */
    public static function is_configured() {
        return self::get_service_account() !== null;
    }

    /**
     * Base64URL encode helper for JWT signing.
     */
    private static function base64url_encode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Obtain cached or fresh OAuth2 access token via RS256 JWT assertion.
     *
     * @return string|WP_Error
     */
    public static function get_access_token() {
        $cached = get_transient(self::TOKEN_TRANSIENT);
        if (!empty($cached) && is_string($cached)) {
            return $cached;
        }

        $sa = self::get_service_account();
        if (!$sa) {
            return new WP_Error('missing_credentials', 'Google Cloud TTS Service Account JSON is not configured.');
        }

        if (!function_exists('openssl_sign')) {
            return new WP_Error('missing_openssl', 'PHP OpenSSL extension is required for Google Cloud OAuth2 signing.');
        }

        $now = time();
        $header = self::base64url_encode(wp_json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim  = self::base64url_encode(wp_json_encode([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signature = '';
        $signing_input = $header . '.' . $claim;
        $ok = @openssl_sign($signing_input, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
        if (!$ok) {
            return new WP_Error('jwt_sign_failed', 'Failed to sign OAuth2 JWT with the provided private key.');
        }

        $jwt = $signing_input . '.' . self::base64url_encode($signature);

        $response = wp_remote_post('https://oauth2.googleapis.com/token', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body'    => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200 || empty($data['access_token'])) {
            $msg = $data['error_description'] ?? ($data['error'] ?? ('OAuth HTTP ' . $code));
            return new WP_Error('oauth_failed', $msg);
        }

        $ttl = max(300, intval($data['expires_in'] ?? 3600) - 300);
        set_transient(self::TOKEN_TRANSIENT, $data['access_token'], $ttl);

        return $data['access_token'];
    }

    /**
     * Derive human-readable tier label from Google voice ID.
     */
    public static function detect_voice_tier($voice_name) {
        if (strpos($voice_name, '-Chirp3-HD-') !== false) {
            return 'Chirp 3: HD';
        }
        if (strpos($voice_name, '-Chirp-HD-') !== false) {
            return 'Chirp-HD';
        }
        if (strpos($voice_name, '-Neural2-') !== false) {
            return 'Neural2';
        }
        if (strpos($voice_name, '-Wavenet-') !== false) {
            return 'WaveNet';
        }
        if (strpos($voice_name, '-Standard-') !== false) {
            return 'Standard';
        }
        return 'Other';
    }

    /**
     * Built-in baseline voice catalog (ensures dropdowns work before first live API sync).
     */
    public static function get_baseline_voices() {
        $chirp3_female = ['Achernar', 'Aoede', 'Autonoe', 'Callirrhoe', 'Despina', 'Erinome', 'Gacrux', 'Kore', 'Laomedeia', 'Leda', 'Pulcherrima', 'Sulafat', 'Vindemiatrix', 'Zephyr'];
        $chirp3_male   = ['Achird', 'Algenib', 'Algieba', 'Alnilam', 'Charon', 'Enceladus', 'Fenrir', 'Iapetus', 'Orus', 'Puck', 'Rasalgethi', 'Sadachbia', 'Sadaltager', 'Schedar', 'Umbriel', 'Zubenelgenubi'];

        $voices = [];
        foreach (['hi-IN', 'en-IN'] as $locale) {
            foreach ($chirp3_female as $persona) {
                $name = "{$locale}-Chirp3-HD-{$persona}";
                $voices[$name] = ['name' => $name, 'locale' => $locale, 'gender' => 'FEMALE', 'tier' => 'Chirp 3: HD'];
            }
            foreach ($chirp3_male as $persona) {
                $name = "{$locale}-Chirp3-HD-{$persona}";
                $voices[$name] = ['name' => $name, 'locale' => $locale, 'gender' => 'MALE', 'tier' => 'Chirp 3: HD'];
            }

            $neural2_map = ['A' => 'FEMALE', 'B' => 'MALE', 'C' => 'MALE', 'D' => 'FEMALE'];
            foreach ($neural2_map as $suffix => $gender) {
                $name = "{$locale}-Neural2-{$suffix}";
                $voices[$name] = ['name' => $name, 'locale' => $locale, 'gender' => $gender, 'tier' => 'Neural2'];
            }

            $std_map = ['A' => 'FEMALE', 'B' => 'MALE', 'C' => 'MALE', 'D' => 'FEMALE', 'E' => 'FEMALE', 'F' => 'MALE'];
            foreach ($std_map as $suffix => $gender) {
                $wn = "{$locale}-Wavenet-{$suffix}";
                $voices[$wn] = ['name' => $wn, 'locale' => $locale, 'gender' => $gender, 'tier' => 'WaveNet'];
                $st = "{$locale}-Standard-{$suffix}";
                $voices[$st] = ['name' => $st, 'locale' => $locale, 'gender' => $gender, 'tier' => 'Standard'];
            }
        }

        return $voices;
    }

    /**
     * Get cached voice catalog (falls back to baseline if not synced yet).
     */
    public static function get_voices_catalog($locale = '') {
        $catalog = get_option(self::CATALOG_OPTION, []);
        if (empty($catalog) || !is_array($catalog)) {
            $catalog = self::get_baseline_voices();
        }

        if (!empty($locale)) {
            return array_filter($catalog, function ($v) use ($locale) {
                return ($v['locale'] ?? '') === $locale;
            });
        }

        return $catalog;
    }

    /**
     * Get latest daily sync & voice diff audit log.
     */
    public static function get_audit_log() {
        return get_option(self::AUDIT_OPTION, [
            'last_synced_at' => 0,
            'last_status'    => 'Not synced yet',
            'added_voices'   => [],
            'removed_voices' => [],
            'migrations'     => [],
        ]);
    }

    /**
     * Sync live Google Cloud TTS voice list for hi-IN and en-IN, track added/removed voices,
     * and sanitize any astrologer mapped to a deprecated/deleted voice.
     *
     * @return array Sync summary
     */
    public static function sync_voices_catalog() {
        $token = self::get_access_token();
        if (is_wp_error($token)) {
            $audit = self::get_audit_log();
            $audit['last_status'] = 'Error: ' . $token->get_error_message();
            update_option(self::AUDIT_OPTION, $audit);
            return ['success' => false, 'message' => $token->get_error_message()];
        }

        $live_catalog = [];
        foreach (['hi-IN', 'en-IN'] as $locale) {
            $url = 'https://texttospeech.googleapis.com/v1/voices?languageCode=' . urlencode($locale);
            $res = wp_remote_get($url, [
                'headers' => ['Authorization' => 'Bearer ' . $token],
                'timeout' => 15,
            ]);

            if (is_wp_error($res)) {
                return ['success' => false, 'message' => $res->get_error_message()];
            }

            $code = wp_remote_retrieve_response_code($res);
            $json = json_decode(wp_remote_retrieve_body($res), true);
            if ($code !== 200 || empty($json['voices'])) {
                $err = $json['error']['message'] ?? ('HTTP ' . $code);
                return ['success' => false, 'message' => $err];
            }

            foreach ($json['voices'] as $v) {
                $name = sanitize_text_field($v['name'] ?? '');
                if (empty($name)) {
                    continue;
                }
                $live_catalog[$name] = [
                    'name'        => $name,
                    'locale'      => $locale,
                    'gender'      => strtoupper($v['ssmlGender'] ?? 'FEMALE'),
                    'tier'        => self::detect_voice_tier($name),
                    'sample_rate' => intval($v['naturalSampleRateHertz'] ?? 24000),
                ];
            }
        }

        if (empty($live_catalog)) {
            return ['success' => false, 'message' => 'Empty voice catalog returned from Google Cloud TTS.'];
        }

        ksort($live_catalog);

        $previous = get_option(self::CATALOG_OPTION, []);
        if (!is_array($previous) || empty($previous)) {
            $previous = self::get_baseline_voices();
        }

        $added   = array_values(array_diff(array_keys($live_catalog), array_keys($previous)));
        $removed = array_values(array_diff(array_keys($previous), array_keys($live_catalog)));

        update_option(self::CATALOG_OPTION, $live_catalog);

        $migrations = [];
        if (class_exists('Niyati_Astrologers')) {
            $migrations = Niyati_Astrologers::sanitize_deleted_voices($live_catalog, $previous);
        }

        $audit = [
            'last_synced_at' => current_time('timestamp'),
            'last_status'    => 'OK (' . count($live_catalog) . ' active voices)',
            'added_voices'   => $added,
            'removed_voices' => $removed,
            'migrations'     => $migrations,
        ];
        update_option(self::AUDIT_OPTION, $audit);

        return [
            'success'    => true,
            'count'      => count($live_catalog),
            'added'      => $added,
            'removed'    => $removed,
            'migrations' => $migrations,
            'message'    => sprintf('Synced %d active voices (%d added, %d removed, %d auto-migrated).', count($live_catalog), count($added), count($removed), count($migrations)),
        ];
    }

    /**
     * Pick closest replacement voice from the same locale, tier, and gender when one is deleted.
     */
    public static function find_replacement_voice($old_voice, $live_catalog, $previous_catalog = []) {
        $meta = $previous_catalog[$old_voice] ?? [
            'locale' => (strpos($old_voice, 'en-IN') === 0) ? 'en-IN' : 'hi-IN',
            'tier'   => self::detect_voice_tier($old_voice),
            'gender' => 'FEMALE',
        ];

        // Pass 1: exact same locale + tier + gender
        foreach ($live_catalog as $cand) {
            if ($cand['locale'] === $meta['locale'] && $cand['tier'] === $meta['tier'] && $cand['gender'] === $meta['gender']) {
                return $cand['name'];
            }
        }
        // Pass 2: exact same locale + gender (any premium tier first)
        foreach ($live_catalog as $cand) {
            if ($cand['locale'] === $meta['locale'] && $cand['gender'] === $meta['gender']) {
                return $cand['name'];
            }
        }
        // Pass 3: any voice in same locale
        foreach ($live_catalog as $cand) {
            if ($cand['locale'] === $meta['locale']) {
                return $cand['name'];
            }
        }

        return $old_voice;
    }

    /**
     * Synthesize speech via Google Cloud TTS and return raw MP3 bytes.
     *
     * @param string $text
     * @param string $voice_name e.g. 'hi-IN-Chirp3-HD-Achernar'
     * @param string $lang 'hi' | 'hinglish' | 'en'
     * @param float  $speaking_rate 0.75 to 1.25
     * @return array|WP_Error ['audio_bytes' => string, 'audio_ext' => 'mp3', 'mime_type' => 'audio/mpeg', 'duration' => int]
     */
    public static function synthesize($text, $voice_name = 'hi-IN-Chirp3-HD-Achernar', $lang = 'hi', $speaking_rate = 1.0) {
        $token = self::get_access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        $clean_speech = trim(preg_replace('/[*_#`\[\]]/', '', (string)$text));
        if (empty($clean_speech)) {
            return new WP_Error('empty_text', 'No text provided for speech synthesis.');
        }

        $locale = (strpos($voice_name, 'en-') === 0) ? substr($voice_name, 0, 5) : 'hi-IN';
        if (strpos($voice_name, 'hi-IN') === 0) {
            $locale = 'hi-IN';
        } elseif (strpos($voice_name, 'en-IN') === 0) {
            $locale = 'en-IN';
        }

        $rate = max(0.75, min(1.25, floatval($speaking_rate)));

        $payload = [
            'input'       => ['text' => $clean_speech],
            'voice'       => [
                'languageCode' => $locale,
                'name'         => $voice_name,
            ],
            'audioConfig' => [
                'audioEncoding' => 'MP3',
                'speakingRate'  => $rate,
            ],
        ];

        $res = wp_remote_post('https://texttospeech.googleapis.com/v1/text:synthesize', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($payload),
            'timeout' => 15,
        ]);

        if (is_wp_error($res)) {
            return $res;
        }

        $code = wp_remote_retrieve_response_code($res);
        $data = json_decode(wp_remote_retrieve_body($res), true);
        if ($code !== 200 || empty($data['audioContent'])) {
            $err = $data['error']['message'] ?? ('Google TTS HTTP ' . $code);
            return new WP_Error('tts_synth_failed', $err);
        }

        $bytes = base64_decode($data['audioContent']);
        if (empty($bytes)) {
            return new WP_Error('tts_decode_failed', 'Failed to decode MP3 audio bytes.');
        }

        $word_count = count(preg_split('/\s+/u', $clean_speech, -1, PREG_SPLIT_NO_EMPTY));
        $est_duration = max(3, (int)ceil($word_count / 2.3));

        return [
            'audio_bytes' => $bytes,
            'audio_ext'   => 'mp3',
            'mime_type'   => 'audio/mpeg',
            'duration'    => $est_duration,
            'voice_used'  => $voice_name,
        ];
    }

    /**
     * Get or generate a cached 3-second admin preview sample for any Google voice ID.
     *
     * @param string $voice_name
     * @return array|WP_Error ['audio_base64' => string, 'mime_type' => 'audio/mpeg', 'cached' => bool]
     */
    public static function get_or_create_sample($voice_name) {
        $safe_name = preg_replace('/[^a-zA-Z0-9_-]/', '', $voice_name);
        if (empty($safe_name)) {
            return new WP_Error('invalid_voice', 'Invalid voice identifier.');
        }

        $dir = class_exists('Niyati_Storage') ? Niyati_Storage::get_sub_dir(self::SAMPLES_DIR) : trailingslashit(wp_upload_dir()['basedir']) . 'niyati-data/' . self::SAMPLES_DIR;
        $sample_file = trailingslashit($dir) . $safe_name . '.mp3';

        if (file_exists($sample_file) && filesize($sample_file) > 500) {
            $bytes = @file_get_contents($sample_file);
            if (!empty($bytes)) {
                return [
                    'audio_base64' => base64_encode($bytes),
                    'mime_type'    => 'audio/mpeg',
                    'cached'       => true,
                ];
            }
        }

        $is_hindi = (strpos($voice_name, 'hi-') === 0);
        $sample_text = $is_hindi
            ? 'नमस्ते, मैं आपकी वैदिक ज्योतिष सहायक हूँ। आज हम आपकी कुंडली के शुभ योगों को समझेंगे।'
            : 'Namaste, I am your Vedic astrology guide. Let us explore the supportive periods in your birth chart together.';

        $synth = self::synthesize($sample_text, $voice_name, $is_hindi ? 'hi' : 'en', 1.0);
        if (is_wp_error($synth)) {
            return $synth;
        }

        @file_put_contents($sample_file, $synth['audio_bytes'], LOCK_EX);

        return [
            'audio_base64' => base64_encode($synth['audio_bytes']),
            'mime_type'    => 'audio/mpeg',
            'cached'       => false,
        ];
    }
}
