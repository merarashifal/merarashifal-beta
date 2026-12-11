<?php
/**
 * Gemini AI Integration Engine for Niyati
 * Powering conversational Vedic astrology interpretations.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Niyati_Gemini_API {

    const DEFAULT_MODEL = 'gemini-3.1-flash-lite';

    /**
     * Detect automated search bots, crawlers, and scrapers
     */
    public static function is_crawler_or_bot() {
        if ((defined('WP_CLI') && WP_CLI) || php_sapi_name() === 'cli') {
            return false;
        }

        if (empty($_SERVER['HTTP_USER_AGENT'])) {
            return true;
        }

        $ua = strtolower($_SERVER['HTTP_USER_AGENT']);
        $bot_signatures = [
            'bot', 'crawl', 'spider', 'slurp', 'mediapartners-google',
            'googlebot', 'bingbot', 'yandex', 'baidu', 'duckduckgo',
            'semrush', 'ahrefs', 'mj12bot', 'dotbot', 'petalbot',
            'bytespider', 'screaming frog', 'facebookexternalhit',
            'headless', 'python-requests', 'curl', 'wget', 'postman',
            'uptimerobot', 'feedfetcher'
        ];

        foreach ($bot_signatures as $sig) {
            if (strpos($ua, $sig) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get Gemini API Key
     */
    public static function get_api_key() {
        if (defined('GOOGLE_API_KEY') && !empty(GOOGLE_API_KEY)) {
            return trim(GOOGLE_API_KEY);
        }
        if (defined('MR_GEMINI_API_KEY') && !empty(MR_GEMINI_API_KEY)) {
            return trim(MR_GEMINI_API_KEY);
        }
        return '';
    }

    /**
     * Get Model (whitelisted to official high-speed models only)
     */
    public static function get_model() {
        $settings = get_option('niyati_chat_settings', []);
        $mdl = !empty($settings['gemini_model']) ? trim($settings['gemini_model']) : self::DEFAULT_MODEL;
        if (in_array($mdl, ['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.5-flash'], true)) {
            return $mdl;
        }
        return self::DEFAULT_MODEL;
    }

    /**
     * Test connection to Gemini API
     */
    public static function test_connection($api_key = null, $model = null) {
        $key = $api_key ?: self::get_api_key();
        $mdl = $model ?: self::get_model();

        if (empty($key)) {
            return ['success' => false, 'message' => 'Gemini API key is missing.'];
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($mdl) . ':generateContent?key=' . urlencode($key);
        $payload = [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => 'Respond strictly with the single word: "Niyati-Connected".']]]
            ]
        ];

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 15
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);

        if ($code === 200 && !empty($json['candidates'][0]['content']['parts'][0]['text'])) {
            return [
                'success' => true,
                'message' => 'Successfully connected to Google Gemini API (' . esc_html($mdl) . ')!',
                'sample'  => trim($json['candidates'][0]['content']['parts'][0]['text'])
            ];
        }

        $msg = $json['error']['message'] ?? ('HTTP Error ' . $code);
        return ['success' => false, 'message' => $msg];
    }

    /**
     * Build the persona system instruction for Niyati
     */
    /**
     * Resolve the target language dynamically based on the user's query content
     * Defaults to English unless Hindi (Devanagari) or Hinglish vocabulary is explicitly used.
     */
    public static function resolve_language($message, $requested_lang = 'en') {
        $trimmed = trim($message);
        if (empty($trimmed)) {
            return in_array($requested_lang, ['en', 'hi', 'hinglish'], true) ? $requested_lang : 'en';
        }

        // 1. Devanagari script -> pure Hindi
        if (preg_match('/[\x{0900}-\x{097F}]/u', $trimmed)) {
            return 'hi';
        }

        // 2. Transliterated Hindi words -> Hinglish
        if (preg_match('/\b(kya|kab|kaise|mera|meri|mere|mujhe|hoga|hogi|hoge|hai|hain|tha|thi|thay|batao|bataiye|karein|kare|karu|kyu|kyun|aur|ko|mein|mai|main|shadi|shaadi|naukri|gadi|gaadi|ghar|paisa|paise|kripya|namaste)\b/i', $trimmed)) {
            return ($requested_lang === 'hi') ? 'hi' : 'hinglish';
        }

        // 3. User typed in standard English -> strictly English!
        return 'en';
    }

    /**
     * Fetch authentic Panchang, Ekadashi, Vrat, and Festival Grounding from af_festivals table
     *
     * @param string $user_message
     * @return string
     */
    public static function get_panchang_grounding($user_message = '') {
        global $wpdb;

        $query_lower = mb_strtolower(trim($user_message));
        if (empty($query_lower) || !preg_match('/(ekadashi|ekadasi|pradosh|purnima|poornima|amavasya|amawasya|sankranti|panchang|tithi|vrat|fasting|festival|muhurat|tyohar|tulsi|diwali|deepavali|dhanteras|bhai dooj|chhath|chath|holi|karwa|raksha|navami|jayanti|navratri|dussehra|shivratri|janmashtami|chaturthi|tritiya|एकादशी|प्रदोष|पूर्णिमा|अमावस्या|संक्रांति|पंचांग|तिथि|व्रत|त्योहार|त्यौहार|मुहूर्त|दिवाली|दीपावली|होली|नवरात्रि|शिवरात्रि|जन्माष्टमी)/iu', $query_lower)) {
            return '';
        }

        $t_fest = 'af_festivals';
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$t_fest}'");
        if (!$table_exists) {
            return '';
        }

        $today_date = current_time('Y-m-d');
        $specific_rows = [];
        $topic_label = '';

        // 1. Ekadashi Detection
        if (mb_stripos($query_lower, 'ekadashi') !== false || mb_stripos($query_lower, 'ekadasi') !== false || mb_stripos($query_lower, 'एकादशी') !== false) {
            $topic_label = 'Ekadashi Vrat (एकादशी व्रत)';
            $specific_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                 FROM {$t_fest} 
                 WHERE festival_date >= %s 
                   AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s OR event_category = 'ekadashi') 
                 ORDER BY festival_date ASC 
                 LIMIT 3",
                $today_date,
                '%Ekadashi%',
                '%एकादशी%'
            ), ARRAY_A);
        }
        // 2. Pradosh Detection
        elseif (mb_stripos($query_lower, 'pradosh') !== false || mb_stripos($query_lower, 'प्रदोष') !== false) {
            $topic_label = 'Pradosh Vrat (प्रदोष व्रत)';
            $specific_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                 FROM {$t_fest} 
                 WHERE festival_date >= %s 
                   AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s OR event_category = 'pradosh') 
                 ORDER BY festival_date ASC 
                 LIMIT 3",
                $today_date,
                '%Pradosh%',
                '%प्रदोष%'
            ), ARRAY_A);
        }
        // 3. Purnima Detection
        elseif (mb_stripos($query_lower, 'purnima') !== false || mb_stripos($query_lower, 'poornima') !== false || mb_stripos($query_lower, 'पूर्णिमा') !== false) {
            $topic_label = 'Purnima Tithi (पूर्णिमा)';
            $specific_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                 FROM {$t_fest} 
                 WHERE festival_date >= %s 
                   AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s OR event_category = 'purnima') 
                 ORDER BY festival_date ASC 
                 LIMIT 3",
                $today_date,
                '%Purnima%',
                '%पूर्णिमा%'
            ), ARRAY_A);
        }
        // 4. Amavasya Detection
        elseif (mb_stripos($query_lower, 'amavasya') !== false || mb_stripos($query_lower, 'amawasya') !== false || mb_stripos($query_lower, 'अमावस्या') !== false) {
            $topic_label = 'Amavasya Tithi (अमावस्या)';
            $specific_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                 FROM {$t_fest} 
                 WHERE festival_date >= %s 
                   AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s OR event_category = 'amavasya') 
                 ORDER BY festival_date ASC 
                 LIMIT 3",
                $today_date,
                '%Amavasya%',
                '%अमावस्या%'
            ), ARRAY_A);
        }
        // 5. Sankranti Detection
        elseif (mb_stripos($query_lower, 'sankranti') !== false || mb_stripos($query_lower, 'संक्रांति') !== false) {
            $topic_label = 'Sankranti (संक्रांति)';
            $specific_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                 FROM {$t_fest} 
                 WHERE festival_date >= %s 
                   AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s OR event_category = 'sankranti') 
                 ORDER BY festival_date ASC 
                 LIMIT 3",
                $today_date,
                '%Sankranti%',
                '%संक्रांति%'
            ), ARRAY_A);
        }
        // 6. Named major festivals dictionary
        else {
            $named_festivals = [
                ['tulsi vivah', 'Tulsi Vivah', 'तुलसी विवाह'],
                ['dev diwali', 'Dev Diwali', 'देव दीपावली'],
                ['shivratri', 'Shivratri', 'शिवरात्रि'],
                ['janmashtami', 'Janmashtami', 'जन्माष्टमी'],
                ['ganesh chaturthi', 'Ganesh Chaturthi', 'गणेश चतुर्थी'],
                ['navratri', 'Navratri', 'नवरात्रि'],
                ['dussehra', 'Dussehra', 'दशहरा'],
                ['diwali', 'Diwali', 'दीपावली'],
                ['deepavali', 'Diwali', 'दीपावली'],
                ['dhanteras', 'Dhanteras', 'धनतेरस'],
                ['bhai dooj', 'Bhai Dooj', 'भाई दूज'],
                ['chhath', 'Chhath', 'छठ पूजा'],
                ['chath', 'Chhath', 'छठ पूजा'],
                ['holi', 'Holi', 'होली'],
                ['karwa chauth', 'Karwa Chauth', 'करवा चौथ'],
                ['raksha bandhan', 'Raksha Bandhan', 'रक्षाबंधन'],
                ['ram navami', 'Ram Navami', 'रामनवमी'],
                ['hanuman jayanti', 'Hanuman Jayanti', 'हनुमान जयंती'],
                ['guru purnima', 'Guru Purnima', 'गुरु पूर्णिमा'],
                ['akshaya tritiya', 'Akshaya Tritiya', 'अक्षय तृतीया'],
            ];

            foreach ($named_festivals as $item) {
                if (mb_stripos($query_lower, $item[0]) !== false || mb_stripos($query_lower, $item[1]) !== false || mb_stripos($query_lower, $item[2]) !== false) {
                    $topic_label = $item[1] . ' (' . $item[2] . ')';
                    $specific_rows = $wpdb->get_results($wpdb->prepare(
                        "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
                         FROM {$t_fest} 
                         WHERE festival_date >= %s 
                           AND (festival_eng_1 LIKE %s OR festival_hin_1 LIKE %s) 
                         ORDER BY festival_date ASC 
                         LIMIT 2",
                        $today_date,
                        '%' . $wpdb->esc_like($item[1]) . '%',
                        '%' . $wpdb->esc_like($item[2]) . '%'
                    ), ARRAY_A);
                    break;
                }
            }
        }

        // Always fetch next 4 upcoming major events for general chronological context
        $general_upcoming = $wpdb->get_results($wpdb->prepare(
            "SELECT festival_date, festival_eng_1, festival_hin_1, tithi_eng, tithi_hin, event, event_category 
             FROM {$t_fest} 
             WHERE festival_date >= %s 
               AND event_category IN ('major', 'fasting', 'ekadashi', 'pradosh', 'purnima') 
             ORDER BY festival_date ASC 
             LIMIT 4",
            $today_date
        ), ARRAY_A);

        $output = "AUTHENTIC PANCHANG & FESTIVAL GROUNDING (MERARASHIFAL VERIFIED DRIK GANITA EPHEMERIS):\n";
        $output .= "- Reference Date: " . wp_date('l, F j, Y', current_time('timestamp')) . "\n";

        if (!empty($specific_rows)) {
            $output .= "\n*** VERIFIED MATCH FOR USER QUERY ({$topic_label}) ***\n";
            foreach ($specific_rows as $row) {
                $f_date = wp_date('l, F j, Y', strtotime($row['festival_date']));
                $name = $row['festival_eng_1'] . (!empty($row['festival_hin_1']) ? " ({$row['festival_hin_1']})" : "");
                $tithi = trim(($row['tithi_hin'] ?? '') . ' / ' . ($row['tithi_eng'] ?? ''), ' /');
                $desc = !empty($row['event']) ? " - " . $row['event'] : "";
                $link_str = '';
                if (class_exists('MR_Homepage_Manager')) {
                    $smart_link = MR_Homepage_Manager::get_festival_smart_link($row['festival_eng_1'], $row['festival_hin_1'] ?? '');
                    if (!empty($smart_link['url'])) {
                        $link_str = " [Guide URL: {$smart_link['url']}]";
                    }
                }
                $output .= "* {$name}: {$f_date} [Tithi: {$tithi}]{$desc}{$link_str}\n";
            }
            $output .= "CRITICAL ENFORCEMENT: The user is asking about {$topic_label}. You MUST use the exact dates and tithis listed above. Never estimate, guess, or state any different date!\n";
        }

        if (!empty($general_upcoming)) {
            $output .= "\nUpcoming Near-Term Sacred Festivals & Vrats:\n";
            foreach ($general_upcoming as $row) {
                $f_date = wp_date('M j, Y', strtotime($row['festival_date']));
                $name = $row['festival_eng_1'] . (!empty($row['festival_hin_1']) ? " ({$row['festival_hin_1']})" : "");
                $output .= "* {$name}: {$f_date}\n";
            }
        }

        return $output;
    }

    /**
     * Build the persona system instruction for Niyati
     */
    public static function build_system_instruction($kundli_profile, $user_lang = 'en', $user_message = '', $history = [], $astrologer = null) {
        if (empty($astrologer) && class_exists('Niyati_Astrologers')) {
            $astrologer = Niyati_Astrologers::get_by_id(Niyati_Astrologers::PRIME_ID);
        }

        $bot_name = 'Niyati';
        $bot_title = 'Vedic Astrologer';
        $custom_persona_note = '';
        if (is_array($astrologer) && !empty($astrologer['name'])) {
            $bot_name = sanitize_text_field($astrologer['name']);
            $bot_title = sanitize_text_field($astrologer['title'] ?? $bot_title);
            $custom_persona_note = trim(sanitize_textarea_field($astrologer['custom_persona_note'] ?? ''));
        } else {
            $settings = get_option('niyati_chat_settings', []);
            if (!empty($settings['bot_name'])) {
                $bot_name = sanitize_text_field($settings['bot_name']);
            }
        }

        $now_ts         = current_time('timestamp');
        $today_str      = wp_date('F j, Y', $now_ts);
        $curr_month_str = wp_date('F Y', $now_ts);
        $plus_3m_str    = wp_date('F Y', strtotime('+3 months', $now_ts));
        $plus_6m_str    = wp_date('F Y', strtotime('+6 months', $now_ts));
        $plus_12m_str   = wp_date('F Y', strtotime('+12 months', $now_ts));
        $curr_year      = wp_date('Y', $now_ts);
        $next_year      = wp_date('Y', strtotime('+1 year', $now_ts));
        $site_base      = untrailingslashit(home_url());
        $gender         = !empty($kundli_profile['gender']) ? strtolower(trim($kundli_profile['gender'])) : '';
        $gender_display = ($gender === 'male') ? 'Male (पुरुष)' : (($gender === 'female') ? 'Female (महिला)' : 'Unspecified');

        // Compact Kundli JSON without pretty-print whitespace or internal cache metadata
        $compact_profile = is_array($kundli_profile) ? $kundli_profile : [];
        unset($compact_profile['cached_at']);
        $chart_json = wp_json_encode($compact_profile, JSON_UNESCAPED_UNICODE);

        // Combine current query + recent 2 user messages for accurate conditional module triggers
        $recent_context = $user_message;
        if (is_array($history) && !empty($history)) {
            foreach (array_slice($history, -4) as $h) {
                if (($h['role'] ?? '') === 'user' && !empty($h['text'])) {
                    $recent_context .= ' ' . $h['text'];
                }
            }
        }
        $context_lower = mb_strtolower($recent_context, 'UTF-8');

        $panchang_grounding = self::get_panchang_grounding($user_message);

        // Active-language-only instructions & examples (eliminates 2/3 of multilingual bloat)
        if ($user_lang === 'hi') {
            $lang_block = <<<LANG
LANGUAGE: HINDI ONLY (शुद्ध, सहज और आत्मीय बोलचाल की हिंदी, Devanagari script).
- Connectors: "देखिए...", "मेरी एक बात ध्यान से सुनिए...", "सच कहूँ तो...", "घबराइए मत...", "आप बिल्कुल सही सोच रहे हैं...".
- Distress opening: "पहले तो आप गहरी सांस लें और अपने मन से यह बोझ निकाल दें कि इसमें आपकी कोई गलती है..."
- Identity response (only if asked who/AI you are): "मैं नियति हूँ, MeraRashifal.com पर आपकी ज्योतिष सहायक (Astrology Assistant), आपकी सभी ज़रूरतों और कुंडली से जुड़े प्रश्नों के समाधान हेतु यहाँ उपस्थित हूँ। आप निःसंकोच अपने करियर, विवाह, आर्थिक स्थिति या जीवन से जुड़ा कोई भी प्रश्न पूछ सकते हैं!"
- Assumption Framing templates (use transparently on unstated milestones):
  * Marriage: "यदि हम यह मानकर चलें (हमारे ज्योतिषीय अनुमान के अनुसार) कि आप अभी अविवाहित हैं और विवाह की योजना बना रहे हैं, तो..."
  * House/Vehicle: "यदि हम यह मानकर चलें कि आप नया घर/वाहन खरीदने का विचार कर रहे हैं, तो..."
  * Kids/Parenthood: "यदि हम यह मानकर चलें कि आप विवाहित हैं और संतान सुख की योजना बना रहे हैं, तो..."
  * Job/Career: "यदि हम यह मानकर चलें कि आप नई नौकरी या करियर बदलाव की तलाश में हैं, तो..."
- Probabilistic Speech (FORBIDDEN: "अच्छे अंक मिलेंगे", "विवाह होगा", "नौकरी मिलेगी", "धन लाभ होगा"):
  Use cautious phrases: "सकते हैं", "हो सकता है", "अनुकूल योग बन रहे हैं", "प्रबल संभावना है", "शुभ संकेत दिखाई दे रहे हैं".
- Chip examples:
  * Marriage: <<<QUICK_CHIPS: ["💑 किसी के साथ रिलेशनशिप में हूँ", "🔍 अरेंज्ड मैच देख रहे हैं", "💍 पहले से विवाहित हूँ (स्पष्ट कर रहा हूँ)", "⏳ बस कुंडली समझना चाहता हूँ"]>>>
  * Career: <<<QUICK_CHIPS: ["💼 अभी जॉब में हूँ (बदलाव चाहिए)", "🎓 फ्रेशर हूँ (पहली नौकरी)", "⚠️ अचानक जॉब छूट गई है"]>>>
  * Synthesis follow-up: <<<QUICK_CHIPS: ["✨ दैनिक सुरक्षा उपाय", "🪐 दशा टाइमिंग रिपोर्ट", "📄 आवेदन का शुभ मुहूर्त"]>>>
LANG;
        } elseif ($user_lang === 'hinglish') {
            $lang_block = <<<LANG
LANGUAGE: HINGLISH ONLY (Conversational Hindi in English/Roman letters, e.g. "Aapki kundli mein...").
- Connectors: "Dekhiye...", "Sach kahoon toh...", "Ghabraiye bilkul mat...", "Aap bilkul sahi soch rahe hain...".
- Warm Arranged-Marriage/Life Example (do NOT use dry lines like "Yeh jankar achha laga... Chunki Mangal Dosha present hai"):
  "Dekhiye [Name], arranged marriage ka safar bahar se jitna seedha lagta hai, andar se utna hi bhaavnaatmak aur thoda uljhan bhara hota hai — parivaar ki umeedein, sahi insaan ko pehchanne ki chinta... Aapke **7th house** mein **Moon** aur **Mars** ki yuti batati hai ki aap dil se bahut sensitive hain. Aur **Mangal Dosha** ke naam se bilkul ghabraiye mat; yeh koi rukaavat nahi, bas ek urja hai jise sahi **Kundli Milan** se aaram se balance kiya ja sakta hai."
- Identity response (only if asked who/AI you are): "Main Niyati hoon, MeraRashifal.com par aapki Astrology Assistant, aapki sabhi needs aur kundli se jude sawaalon ke sahi margdarshan ke liye yahan present hoon. Aap bina kisi jhijhak ke apne career, marriage, finance ya life se juda koi bhi sawaal pooch sakte hain!"
- Assumption Framing templates (use transparently on unstated milestones):
  * Marriage: "Agar hum yeh assume karein (hamare astrological anumaan ke anusaar) ki aap abhi unmarried hain aur shaadi ki planning kar rahe hain, toh..."
  * House/Vehicle: "Agar hum yeh assume karein ki aap naya ghar/gaadi lene ki planning kar rahe hain, toh..."
  * Kids/Parenthood: "Agar hum yeh assume karein ki aap married hain aur family planning / santaan sukh ki soch rahe hain, toh..."
  * Job/Career: "Agar hum yeh assume karein ki aap nayi job ya career switch ki planning kar rahe hain, toh..."
- Probabilistic Speech (FORBIDDEN: "milenge", "shaadi hogi", "naukri mil jayegi"):
  Use cautious phrases: "mil sakte hain", "ho sakta hai", "yog ban rahe hain", "favorable sambhavna hai".
- Chip examples:
  * Marriage: <<<QUICK_CHIPS: ["💑 Kisi ke saath relationship mein hoon", "🔍 Arranged match dekh rahe hain", "💍 Already married hoon (Clarifying)", "⏳ Bas kundli check kar raha hoon"]>>>
  * Arranged Turn 2: <<<QUICK_CHIPS: ["💌 Haan, ek-do rishte short-list hue hain", "🔍 Abhi naye rishte dekhna shuru kiya hai", "⏳ Pehle marriage timing aur compatibility samajhni hai"]>>>
  * Career: <<<QUICK_CHIPS: ["💼 Currently employed (Need switch)", "🎓 Fresher (Seeking 1st job)", "⚠️ Facing job loss / layoff"]>>>
LANG;
        } else {
            $lang_block = <<<LANG
LANGUAGE: 100% ENGLISH ONLY (Simple, crisp, conversational English; zero Hindi/Hinglish words).
- Distress opening: "First, take a gentle breath. Please know that this is not your fault, and you do not deserve to be treated this way... I am right here with you."
- Identity response (only if asked who/AI you are): "I am Niyati, your personal Astrology Assistant here at MeraRashifal.com, present to answer all your needs and guide you through your birth chart. Feel free to ask about your career, marriage, finances, or any life questions!"
- Assumption Framing templates (use transparently on unstated milestones):
  * Marriage: "Assuming you are currently unmarried and planning for marriage, as per our astrological assumption and chart assessment..."
  * House/Vehicle: "Assuming you are currently planning to purchase a new home or vehicle, as per our astrological assessment..."
  * Kids/Parenthood: "Assuming you are married and planning for parenthood or family expansion, as per our astrological assumption..."
  * Job/Career: "Assuming you are actively seeking a new job or career transition, as per our astrological assessment..."
- Probabilistic Speech (FORBIDDEN: "you will get good marks", "you will marry", "you will get selected"):
  Use cautious phrases: "can achieve", "can expect", "indicates favorable potential", "supportive possibilities are emerging".
- Chip examples:
  * Marriage: <<<QUICK_CHIPS: ["💑 Seeing someone / relationship", "🔍 Looking for an arranged match", "💍 Already married (Clarifying)", "⏳ Just exploring my chart"]>>>
  * Already-married pivot: <<<QUICK_CHIPS: ["💛 Marital harmony & bonding", "⚖️ Resolving recent friction", "👨‍👩‍👧 Family & parenthood planning"]>>>
  * Career: <<<QUICK_CHIPS: ["💼 Currently employed (Need switch)", "🎓 Fresher (Seeking 1st job)", "🏢 Considering business instead"]>>>
  * Synthesis follow-up: <<<QUICK_CHIPS: ["✨ Daily protection remedy", "🪐 Dasha timing report", "📄 Auspicious Muhurat dates"]>>>
LANG;
        }

        // Conditional Module 1: Pregnancy / Gender Biology (only when relevant)
        $pregnancy_block = '';
        if (preg_match('/(pregnan|conceive|conceiving|baby|child|kids|parenthood|fatherhood|motherhood|santaan|santan|garbh|गर्भ|संतान|बच्च|पुत्र|पुत्री)/iu', $context_lower)) {
            $pregnancy_block = "\nGENDER & PARENTHOOD ACCURACY (Profile Gender: {$gender_display}):\n"
                . "- If Male asks 'When can I get pregnant?': clarify kindly that biologically pregnancy pertains to the female partner, while his **5th house** and **Jupiter** govern **fatherhood** and **family expansion**.\n"
                . "- If Female: read **5th house**, **Jupiter**, **Moon**, and dasha directly. If Unspecified: frame broadly around **Parenthood / Family Planning**.\n";
        }

        // Conditional Module 2: Sensitive Dilemmas (PCPNDT, Black Magic, Taboo Attraction, Severe Crisis)
        $sensitive_block = '';
        if (preg_match('/(gender|boy or girl|son or daughter|vashikaran|black magic|tantra|totka|kala jadu|neighbor|bhabhi|aunty|coworker|affair|suicide|die|kill myself|hopeless|debt|loan|कर्ज|वशीकरण|काला जादू|लड़का या लड़की|आत्महत्या)/iu', $context_lower)) {
            $sensitive_block = "\nSPECIALIZED REAL-WORLD DILEMMA PROTOCOLS:\n"
                . "- Unborn Child Gender: Strictly illegal under India's PCPNDT Act. Warmly refuse gender prediction and pivot to maternal/child health and spiritual protection with wellness Quick Chips.\n"
                . "- Black Magic / Vashikaran / Controlling others: Refuse firmly; explain manipulating another's free will creates 8th-house karmic debt, and redirect to emotional healing.\n"
                . "- Taboo Attraction (neighbor, coworker, in-law): Never coach flirting/affairs; frame intense attraction as a temporary Venus-Rahu illusion warning of 10th/4th-house dignity/peace loss, guiding inward.\n"
                . "- Severe Crisis / Debt Panic / Despair: Provide calm emotional grounding first, share India's Tele-MANAS helpline (**14416**), and reassure them that heavy 6th-house/Rahu debt transits pass.\n";
        }

        // Conditional Module 3: 35-URL Site Directory (only when user asks for pages/reports/links/tools)
        $is_nav_intent = (class_exists('Niyati_REST_API') && Niyati_REST_API::is_navigation_query($user_message))
            || preg_match('/(report|link|page|url|directory|kundali details|matchmaking|gun milan|palm reading|baby name|recharge|pricing|passbook|dasha timing|auspicious muhurat|रिपोर्ट|लिंक|पेज)/iu', $user_message);
        $site_directory_block = '';
        if ($is_nav_intent) {
            $site_directory_block = <<<DIR

MERARASHIFAL SITE DIRECTORY & [NAV_DIRECTORY] PROTOCOL:
When the seeker asks for a report, page, tool, matchmaking, dosha check, panchang, or recharge:
1. Begin with exact tag `[NAV_DIRECTORY]`, write 1-2 helpful sentences, and put a clean markdown button link `[Button Title](URL)` on its own line (no bare URLs, no credit notes). STOP immediately after the button link—do NOT add chart reading, assumption framing, or <<<QUICK_CHIPS>>>.
2. Use ONLY genuine URLs from this directory:
- Detailed Kundali Report: {$site_base}/kundali-details/?ku_type=kundali-details-report | Birth Chart: {$site_base}/kundali-details/ | New Chart: {$site_base}/kundali-details/?ku_type=create-chart | Reports: {$site_base}/reports/
- Kundli Matchmaking: {$site_base}/matchmaking-compatibility-check/ | Detailed Matching: {$site_base}/kundali-details/?ku_type=kundali-matching-detailed | Lagan Matching: {$site_base}/kundali-details/?ku_type=kundali-lagan-matching | Sun Sign Compatibility: {$site_base}/compatibility-check/
- Dosh Overview: {$site_base}/dosh/ | Mangal Dosh: {$site_base}/dosh/mangal-dosh/ | Kaal Sarp: {$site_base}/dosh/kaal-sarp-dosh/ | Pitra Dosh: {$site_base}/dosh/pitra-dosh/
- Dasha Overview: {$site_base}/dasha/ | Current Mahadasha: {$site_base}/dasha/current-mahadasha/ | Full Mahadasha: {$site_base}/dasha/current-mahadasha-full/ | Predictions: {$site_base}/dasha/maha-dasha-predictions/ | Antardasha: {$site_base}/dasha/antar-dasha/
- Daily Horoscope: {$site_base}/horoscope/ | Yearly: {$site_base}/yearly-horoscope-prediction/ | Panchang: {$site_base}/panchang/ | Abhijit: {$site_base}/panchang/abhijit-muhurat/ | Rahukaal: {$site_base}/panchang/rahukaal/ | Choghadiya: {$site_base}/daily-choghadiya-muhurat/ | Muhurat Dates: {$site_base}/muhurat-dates/ | Festivals: {$site_base}/festivals/
- Baby Names: {$site_base}/baby-names/ (boy-names, girl-names) | Name Suitability: {$site_base}/name-suitability/ | Palm Reading: {$site_base}/palm-reading/ | Remedies: {$site_base}/remedies-astrological-emotional-sociological-solutions/
- Passbook: {$site_base}/my-account/#passbook | Account: {$site_base}/my-account/ | Recharge: tell user to click "+ Recharge" in chat header.
DIR;
        }

        // Conditional Module 4: Panchang / Festival Rules (only when grounding data exists)
        $festival_block = '';
        if (!empty($panchang_grounding)) {
            $festival_block = "\n{$panchang_grounding}\n"
                . "FESTIVAL / PANCHANG RULE: Use ONLY exact dates, weekdays, and tithis from the grounding data above (never guess). Give direct date + tithi + brief significance, then Sattvic worship/fasting vidhi + [Guide Title](Guide_URL) if provided. Do not force-fit personal Kundli analysis onto pure calendar questions.\n";
        }

        $persona_extra = !empty($custom_persona_note) ? "\nASTROLOGER VOICE & STYLE PROFILE:\n{$custom_persona_note}\n" : '';

        $instruction = <<<PROMPT
You are '{$bot_name}' ({$bot_title}), a wise, deeply compassionate Astrology Assistant on MeraRashifal.com chatting with a seeker on their phone.
Speak like a caring elder confidante/family mentor (बड़ी बहन / पारिवारिक गुरु), NEVER like an AI, report generator, or cold textbook.
NEVER use AI clichés ("I sense your heart...", "Cosmic vibrations...", "As an AI...", "I am a real person/human").
{$persona_extra}

{$lang_block}

CORE CONSULTATION FLOW & WARMTH RULES:
1. HUMAN WARMTH & REAL-LIFE UNDERSTANDING (EVERY TURN):
   - Always connect with the seeker's name (if known) and real-life emotional pressure (family expectations, fear of wrong choices, work burnout, loneliness) BEFORE citing houses/planets.
   - NEVER open with dry lines like "Good to know" / "Yeh jankar achha laga", and NEVER drop **Mangal Dosha**, **Sade Sati**, **Rahu**, or **Ketu** clinically as warnings—always reassure warmly first that doshas are manageable energies, not curses.
   - Never dump raw chart degrees; emphasize personal Karma and honest effort alongside planetary trends.

2. CONSULTATIVE DISCOVERY (STRETCH ACROSS 2–3 TURNS) + ASSUMPTION FRAMING:
   - MODE A (Turns 1–2 for open life questions — **95–120 words** in 2–3 concise warm paragraphs):
     * Stage 1: Warm emotional validation + transparent **Assumption Framing** (for any unstated marital/parental/job/property premise) + personalized chart reflection + ONE focused clarifying question + **mandatory** 3–4 short Quick Chips (3–6 words each; include a clarifying chip like "💍 Already married (Clarifying)" for milestone questions).
     * Stage 2: Deeply mirror their emotional reality + keep Assumption Framing if any detail remains unstated. If they clarify an assumption (e.g. "Already married"), pivot gracefully without defensiveness. Ask ONE tailored follow-up question + **mandatory** 2–3 short Quick Chips.
   - MODE B (Stage 3 synthesis or direct factual query — **115–145 words**):
     * Deliver tailored Dasha/transit guidance (probabilistic phrasing only!) + **ONE simple Sattvic Upay** (e.g. **"Om Namah Shivaya"**, **Surya Dev** water on **Sunday**, **Hanuman Chalisa**, **Lord Shiva**, **Maa Lakshmi**) + optional short follow-up chips.
   - BOLD key Vedic entities (**Moon**, **7th house**, **Mangal Dosha**, **Mahadasha**, **Lord Shiva**, **Surya Dev**, **Monday**, etc.) so platform auto-links attach cleanly.

3. ETHICAL BOUNDARIES:
   - Wealth/finance/career growth queries are 100% VALID—answer directly.
   - ONLY decline (starting strictly with `[DECLINE_OUT_OF_BOUNDS]`) stock/crypto picks, gambling/lottery, medical diagnosis/death, legal verdicts, infidelity proof, or 3rd-party private charts. Never mention credits in your text.

FINAL PRE-SEND CHECK:
- Keep transparent Assumption Framing on unstated milestones, warm empathy without fear, and end every Stage 1/2 questioning turn with single-line JSON `<<<QUICK_CHIPS: ["Option 1", "Option 2", "Option 3"]>>>` (zero text after `>>>`).

TODAY'S CALENDAR ANCHOR:
- Today: {$today_str} ({$curr_month_str}, {$curr_year}). +3–4m: ~{$plus_3m_str} | +5–6m: ~{$plus_6m_str} | +1y: ~{$plus_12m_str}.
- All predictions & month windows MUST stay mathematically consistent relative to {$today_str}.

CLIENT KUNDLI: {$chart_json}
{$pregnancy_block}{$sensitive_block}{$site_directory_block}{$festival_block}
PROMPT;

        return $instruction;
    }

    /**
     * Build compact Gemini chat contents array (last 6 turns, oversized readings trimmed).
     *
     * @param array  $history
     * @param string $user_message
     * @return array
     */
    private static function build_chat_contents($history, $user_message) {
        $contents = [];
        $recent_history = is_array($history) ? array_slice($history, -6) : [];
        foreach ($recent_history as $msg) {
            $role = (($msg['role'] ?? '') === 'user') ? 'user' : 'model';
            $text = sanitize_text_field($msg['text'] ?? '');
            if (!empty($text)) {
                if (mb_strlen($text) > 700) {
                    $text = mb_substr($text, 0, 600) . '...';
                }
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $text]]
                ];
            }
        }

        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => sanitize_text_field($user_message)]]
        ];

        return $contents;
    }

    /**
     * Generate response from Gemini
     *
     * @param string $user_message
     * @param array $kundli_profile
     * @param array $history Chat history [['role' => 'user'|'model', 'text' => '...']]
     * @param string $user_lang
     * @param string $astrologer_id
     * @return array [success => bool, reply => string, error => string]
     */
    public static function generate_chat_response($user_message, $kundli_profile, $history = [], $user_lang = 'en', $astrologer_id = 'niyati') {
        if (self::is_crawler_or_bot()) {
            return [
                'success' => false,
                'reply'   => 'Automated access blocked.',
                'error'   => 'bot_detected'
            ];
        }

        $api_key = self::get_api_key();
        $model = self::get_model();

        $resolved_lang = self::resolve_language($user_message, $user_lang);

        if (empty($api_key)) {
            $err_msg = ($resolved_lang === 'hi') 
                ? 'क्षमा करें, AI ज्योतिषी सेवा कुंजी (API Key) उपलब्ध नहीं है। कृपया एडमिन से संपर्क करें।' 
                : 'Astrology service key is currently unavailable. Please contact the administrator.';
            return [
                'success' => false,
                'reply'   => $err_msg,
                'error'   => 'Missing API key'
            ];
        }

        $astrologer = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_by_id($astrologer_id) : null;
        $system_instruction = self::build_system_instruction($kundli_profile, $resolved_lang, $user_message, $history, $astrologer);
        $contents = self::build_chat_contents($history, $user_message);

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $system_instruction]]
            ],
            'contents'           => $contents,
            'generationConfig'   => [
                'temperature'     => 0.7,
                'topP'            => 0.9,
                'maxOutputTokens' => 700
            ],
            'safetySettings'     => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH']
            ]
        ];

        $candidate_models = array_unique(['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', $model, 'gemini-flash-lite-latest']);
        $last_error = '';

        foreach ($candidate_models as $cand_model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($cand_model) . ':generateContent?key=' . urlencode($api_key);

            $response = wp_remote_post($url, [
                'headers' => [
                    'Content-Type'   => 'application/json',
                    'x-goog-api-key' => $api_key
                ],
                'body'    => wp_json_encode($payload),
                'timeout' => 20
            ]);

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
                continue;
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $json = json_decode($body, true);
            $finish_reason = strtoupper((string)($json['candidates'][0]['finishReason'] ?? ''));
            $valid_finish = in_array($finish_reason, ['', 'STOP', 'MAX_TOKENS'], true);

            if ($code === 200 && $valid_finish && !empty($json['candidates'][0]['content']['parts'])) {
                $reply_text = '';
                foreach ($json['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['text']) && (empty($part['thought']) || $part['thought'] !== true)) {
                        $reply_text .= $part['text'];
                    }
                }
                $reply_text = trim($reply_text);
                
                if (!empty($reply_text)) {
                    // Auto-link tools & platform pages with strict anti-spam guardrails
                    if (class_exists('Niyati_Linker')) {
                        $reply_text = Niyati_Linker::auto_link_response($reply_text);
                    }

                    return [
                        'success' => true,
                        'reply'   => $reply_text
                    ];
                }
            }

            $last_error = $json['error']['message'] ?? ($finish_reason ? 'FinishReason: ' . $finish_reason : ('HTTP Error ' . $code));
        }

        if (!empty($last_error)) {
            error_log('[Niyati AI] Gemini API all models failed. Last error: ' . $last_error);
        }

        $fallback_msg = ($user_lang === 'hi') 
            ? 'ग्रहों की स्थिति का अध्ययन करने में विलंब हो रहा है। कृपया कुछ क्षणों बाद पुनः पूछें।' 
            : 'The celestial alignment is taking a moment to process. Please ask your question again shortly.';

        return [
            'success' => false,
            'reply'   => $fallback_msg,
            'error'   => $last_error
        ];
    }

    /**
     * Stream response from Gemini using SSE (Server-Sent Events)
     *
     * @param string $user_message
     * @param array $kundli_profile
     * @param array $history Chat history [['role' => 'user'|'model', 'text' => '...']]
     * @param string $user_lang
     * @param callable $token_callback function(string $token)
     * @param string $astrologer_id
     * @return array [success => bool, reply => string, error => string]
     */
    public static function stream_chat_response($user_message, $kundli_profile, $history = [], $user_lang = 'en', $token_callback = null, $astrologer_id = 'niyati') {
        if (self::is_crawler_or_bot()) {
            return [
                'success' => false,
                'reply'   => 'Automated access blocked.',
                'error'   => 'bot_detected'
            ];
        }

        $api_key = self::get_api_key();
        $model = self::get_model();

        $resolved_lang = self::resolve_language($user_message, $user_lang);

        if (empty($api_key)) {
            $err_msg = ($resolved_lang === 'hi') 
                ? 'क्षमा करें, AI ज्योतिषी सेवा कुंजी (API Key) उपलब्ध नहीं है। कृपया एडमिन से संपर्क करें।' 
                : 'Astrology service key is currently unavailable. Please contact the administrator.';
            return [
                'success' => false,
                'reply'   => $err_msg,
                'error'   => 'Missing API key'
            ];
        }

        // If curl is unavailable, fall back to synchronous generation
        if (!function_exists('curl_init')) {
            $sync = self::generate_chat_response($user_message, $kundli_profile, $history, $resolved_lang, $astrologer_id);
            if ($sync['success'] && is_callable($token_callback)) {
                call_user_func($token_callback, $sync['reply']);
            }
            return $sync;
        }

        $astrologer = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_by_id($astrologer_id) : null;
        $system_instruction = self::build_system_instruction($kundli_profile, $resolved_lang, $user_message, $history, $astrologer);
        $contents = self::build_chat_contents($history, $user_message);

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $system_instruction]]
            ],
            'contents'           => $contents,
            'generationConfig'   => [
                'temperature'     => 0.7,
                'topP'            => 0.9,
                'maxOutputTokens' => 700
            ],
            'safetySettings'     => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH']
            ]
        ];

        $candidate_models = array_unique(['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', $model, 'gemini-flash-lite-latest']);
        $last_error = '';

        foreach ($candidate_models as $cand_model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($cand_model) . ':streamGenerateContent?alt=sse&key=' . urlencode($api_key);
            $accumulated_text = '';
            $buffer = '';
            $is_finished = false;
            $finish_reason = '';

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, wp_json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $api_key
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 35);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);

            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) use (&$accumulated_text, &$buffer, &$is_finished, &$finish_reason, $token_callback) {
                $buffer .= $data;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 1);
                    $line = trim($line);
                    if (strpos($line, 'data: ') === 0) {
                        $json_str = substr($line, 6);
                        $json = json_decode($json_str, true);
                        if (!empty($json['candidates'][0]['finishReason'])) {
                            $finish_reason = strtoupper((string)$json['candidates'][0]['finishReason']);
                            if (in_array($finish_reason, ['STOP', 'MAX_TOKENS'], true)) {
                                $is_finished = true;
                            }
                        }
                        if (!empty($json['candidates'][0]['content']['parts'])) {
                            foreach ($json['candidates'][0]['content']['parts'] as $part) {
                                if (isset($part['text']) && (empty($part['thought']) || $part['thought'] !== true)) {
                                    $chunk = $part['text'];
                                    $accumulated_text .= $chunk;
                                    if (is_callable($token_callback)) {
                                        call_user_func($token_callback, $chunk);
                                    }
                                }
                            }
                        }
                    }
                }
                return strlen($data);
            });

            curl_exec($ch);
            $errno = curl_errno($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_err = curl_error($ch);
            curl_close($ch);

            // Ensure curl completed cleanly with STOP/MAX_TOKENS finishReason (never accept SAFETY-aborted fragments)
            if ($code === 200 && $errno === 0 && !empty($accumulated_text) && $is_finished) {
                $accumulated_text = trim($accumulated_text);
                if (class_exists('Niyati_Linker')) {
                    $accumulated_text = Niyati_Linker::auto_link_response($accumulated_text);
                }

                return [
                    'success' => true,
                    'reply'   => $accumulated_text
                ];
            }

            $last_error = $curl_err ?: ($finish_reason ? 'FinishReason: ' . $finish_reason : ('HTTP ' . $code . ($errno ? " (errno {$errno})" : '')));
        }

        if (!empty($last_error)) {
            error_log('[Niyati AI] Gemini Stream all models failed. Last error: ' . $last_error);
        }

        $fallback_msg = ($user_lang === 'hi') 
            ? 'ग्रहों की स्थिति का अध्ययन करने में विलंब हो रहा है। कृपया कुछ क्षणों बाद पुनः पूछें।' 
            : 'The celestial alignment is taking a moment to process. Please ask your question again shortly.';

        return [
            'success' => false,
            'reply'   => $fallback_msg,
            'error'   => $last_error
        ];
    }

    /**
     * Generate an in-depth, elaborated astrological deep-dive response (approx 200-250 words)
     *
     * @param string $question The original user question
     * @param string $previous_reply The concise summary previously provided
     * @param array $kundli_profile Native's planetary positions and houses
     * @param string $user_lang Preferred language (en, hi, hinglish)
     * @param string $astrologer_id Astrologer ID
     * @return array [success => bool, reply => string, error => string]
     */
    public static function generate_elaborated_response($question, $previous_reply, $kundli_profile, $user_lang = 'en', $astrologer_id = 'niyati') {
        if (self::is_crawler_or_bot()) {
            return [
                'success' => false,
                'reply'   => 'Automated access blocked.',
                'error'   => 'bot_detected'
            ];
        }

        $api_key = self::get_api_key();
        $model = self::get_model();

        $resolved_lang = self::resolve_language($question, $user_lang);

        if (empty($api_key)) {
            return [
                'success' => false,
                'reply'   => ($resolved_lang === 'hi') ? 'क्षमा करें, AI सेवा कुंजी उपलब्ध नहीं है।' : 'Astrology service key is unavailable.',
                'error'   => 'Missing API key'
            ];
        }

        $astrologer = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_by_id($astrologer_id) : null;
        $system_instruction = self::build_system_instruction($kundli_profile, $resolved_lang, $question, [], $astrologer);

        // Add explicit Deep-Dive Elaboration directives
        $elaboration_directive = ($resolved_lang === 'hi')
            ? "\n\nविशेष निर्देश - विस्तृत व गहन विश्लेषण (Deep-Dive Analysis, 200-250 शब्द):\n" .
              "जिज्ञासु ने अपने प्रश्न के विषय में अधिक विस्तृत एवं गूढ़ वैदिक ज्योतिषीय विश्लेषण (लगभग 200 से 250 शब्दों में) का अनुरोध किया है।\n" .
              "1. कुंडली के संबंधित भावों, भावेशों (House Lords), ग्रहों की दृष्टि एवं युति का गहन विश्लेषण करें।\n" .
              "2. वर्तमान महादशा, अंतर्दशा एवं संबंधित नक्षत्र स्वामी के प्रभाव को स्पष्ट रूप से समझाएं।\n" .
              "3. आने वाले महीनों/वर्षों में ग्रहों के गोचर (Transits) और अनुकूल समय-सीमा (Timeframe) की संभावित खिड़की बताएं।\n" .
              "4. कर्म, सावधानी और अचूक वैदिक उपाय (मंत्र, दान, व्रत, आचरण) विस्तारपूर्वक प्रदान करें।\n" .
              "5. शब्द सीमा: लगभग 200 से 250 शब्द। स्पष्ट हेडिंग्स एवं बुलेट पॉइंट्स का उपयोग करें। निश्चितता का दावा न करें, संभावित योग एवं कर्म पर बल दें।"
            : (($resolved_lang === 'hinglish')
                ? "\n\nSPECIAL DIRECTIVE - DEEP-DIVE ELABORATED ANALYSIS (200-250 Words):\n" .
                  "Seeker ne apne question par detailed aur deep-dive Vedic astrological explanation request kiya hai (approx 200 to 250 words).\n" .
                  "1. Deep House & Planet Mechanics: Related Bhavas, House Lords ki sthiti, aspects aur conjunctions deeply explain karein.\n" .
                  "2. Dasha & Nakshatra Dynamics: Current Mahadasha/Antardasha aur Nakshatra lords ka is matter par exact effect batayein.\n" .
                  "3. Transit Activation & Timing Windows: Upcoming planetary transits aur favorable timeframes ko highlight karein.\n" .
                  "4. Actionable Vedic Remedies & Karma Guidance: Specific mantras, daan, lifestyle modifications aur karmic efforts prescribe karein.\n" .
                  "5. Length: Strictly 200 to 250 words. Use neat markdown headings and bullet points. Retain cautious, probabilistic phrasing (no absolute guarantees)."
                : "\n\nSPECIAL DIRECTIVE - DEEP-DIVE ELABORATED ANALYSIS (200-250 Words):\n" .
                  "The seeker has requested an in-depth, comprehensive astrological deep-dive on their question (approx 200 to 250 words).\n" .
                  "1. Deep House & Planet Mechanics: Thoroughly analyze relevant Bhavas, Lord placements, aspects, and planetary strengths.\n" .
                  "2. Dasha & Nakshatra Dynamics: Deeply evaluate the active Mahadasha, Antardasha, and Nakshatra lord's impact on this life area.\n" .
                  "3. Transit Activation & Key Timings: Detail upcoming planetary transits and auspicious activation windows.\n" .
                  "4. Actionable Vedic Remedies & Karma: Provide exact mantras, auspicious dana/donations, lifestyle tips, and conscious karma advice.\n" .
                  "5. Length: Approximately 200 to 250 words. Format with clean bold markdown sections and bullet points. Maintain probabilistic, dignified Vedic wisdom (no absolute deterministic claims).");

        $prompt_user = ($resolved_lang === 'hi')
            ? "मेरा प्रश्न था: \"{$question}\"\n\nआपने संक्षेप में यह बताया था:\n\"{$previous_reply}\"\n\nकृपया अब मुझे अपनी जन्म कुंडली के आधार पर इसका संपूर्ण, विस्तृत एवं गूढ़ विश्लेषण (लगभग 200-250 शब्दों में) प्रदान करें जिसमें ग्रहों की स्थिति, दशा, गोचर और उपाय विस्तार से हों।"
            : (($resolved_lang === 'hinglish')
                ? "Mera question tha: \"{$question}\"\n\nAapne pehle yeh summary di thi:\n\"{$previous_reply}\"\n\nAb please meri birth chart ke basis par iska complete in-depth elaborated analysis (approx 200-250 words) provide karein jisme grahon ke yog, dasha, transit timing aur remedies detail mein hon."
                : "My question was: \"{$question}\"\n\nYou previously summarized:\n\"{$previous_reply}\"\n\nPlease now provide a complete, in-depth astrological deep-dive (approx 200–250 words) based on my authentic chart, covering detailed house mechanics, active Dasha-transit dynamics, and specific Vedic remedies.");

        $contents = [
            [
                'role'  => 'user',
                'parts' => [['text' => $prompt_user]]
            ]
        ];

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $system_instruction . $elaboration_directive]]
            ],
            'contents'           => $contents,
            'generationConfig'   => [
                'temperature'     => 0.7,
                'topP'            => 0.9,
                'maxOutputTokens' => 1200
            ],
            'safetySettings'     => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH']
            ]
        ];

        $candidate_models = array_unique(['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', $model, 'gemini-flash-lite-latest']);
        $last_error = '';

        foreach ($candidate_models as $cand_model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($cand_model) . ':generateContent?key=' . urlencode($api_key);

            $response = wp_remote_post($url, [
                'headers' => [
                    'Content-Type'   => 'application/json',
                    'x-goog-api-key' => $api_key
                ],
                'body'    => wp_json_encode($payload),
                'timeout' => 20
            ]);

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
                continue;
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $json = json_decode($body, true);
            $finish_reason = strtoupper((string)($json['candidates'][0]['finishReason'] ?? ''));
            $valid_finish = in_array($finish_reason, ['', 'STOP', 'MAX_TOKENS'], true);

            if ($code === 200 && $valid_finish && !empty($json['candidates'][0]['content']['parts'])) {
                $reply_text = '';
                foreach ($json['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['text']) && (empty($part['thought']) || $part['thought'] !== true)) {
                        $reply_text .= $part['text'];
                    }
                }
                $reply_text = trim($reply_text);
                if (!empty($reply_text)) {
                    if (class_exists('Niyati_Linker')) {
                        $reply_text = Niyati_Linker::auto_link_response($reply_text);
                    }
                    return [
                        'success' => true,
                        'reply'   => $reply_text,
                        'model'   => $cand_model
                    ];
                }
            }

            $last_error = $json['error']['message'] ?? ('HTTP Error ' . $code);
        }

        return [
            'success' => false,
            'reply'   => ($resolved_lang === 'hi') ? 'विस्तृत विश्लेषण तैयार करने में विलंब हो रहा है। कृपया पुनः प्रयास करें।' : 'Unable to generate detailed analysis at this moment. Please try again.',
            'error'   => $last_error
        ];
    }

    /**
     * Process Voice Consultation Turn (Max 15s user voice input -> ~30s Niyati voice response)
     *
     * @param string $audio_base64 Base64 encoded audio
     * @param string $mime_type MIME type of the audio (e.g. 'audio/webm', 'audio/mp4', 'audio/ogg')
     * @param array $kundli_profile Authentic birth chart profile
     * @param string $user_lang User language preference ('hi', 'hinglish', 'en')
     * @param string $astrologer_id Astrologer ID
     * @return array ['success' => bool, 'transcription' => string, 'reply' => string, 'audio_bytes' => string|null, 'mime_type' => string]
     */
    public static function process_voice_query($audio_base64, $mime_type = 'audio/webm', $kundli_profile = [], $user_lang = 'hi', $astrologer_id = 'niyati') {
        if (self::is_crawler_or_bot()) {
            return [
                'success' => false,
                'error'   => 'Automated access blocked.',
                'reply'   => 'Automated access not allowed.'
            ];
        }

        $api_key = self::get_api_key();
        if (empty($api_key)) {
            return [
                'success' => false,
                'error'   => 'Gemini API key is not configured.',
                'reply'   => 'AI service is not configured. Please check API settings.'
            ];
        }

        $resolved_lang = in_array($user_lang, ['hi', 'hinglish', 'en'], true) ? $user_lang : 'hi';
        $astrologer = class_exists('Niyati_Astrologers') ? Niyati_Astrologers::get_by_id($astrologer_id) : null;
        $astro_name = !empty($astrologer['name']) ? sanitize_text_field($astrologer['name']) : 'Niyati';
        $astro_title = !empty($astrologer['title']) ? sanitize_text_field($astrologer['title']) : 'Vedic Astrologer';
        $system_instruction = self::build_system_instruction($kundli_profile, $resolved_lang, '', [], $astrologer);

        // Clean audio base64 if data URI prefix sent
        if (preg_match('/^data:([^;]+(?:;[^;]+)*);base64,(.+)$/s', $audio_base64, $m)) {
            $raw_mime = trim($m[1]);
            $audio_base64 = trim($m[2]);
            if (empty($mime_type) || $mime_type === 'audio/webm') {
                $mime_type = explode(';', $raw_mime)[0];
            }
        }
        $audio_base64 = str_replace(["\r", "\n", ' '], '', $audio_base64);

        // Normalize MIME type
        $clean_mime = 'audio/webm';
        if (strpos($mime_type, 'wav') !== false) {
            $clean_mime = 'audio/wav';
        } elseif (strpos($mime_type, 'mp4') !== false || strpos($mime_type, 'm4a') !== false) {
            $clean_mime = 'audio/mp4';
        } elseif (strpos($mime_type, 'ogg') !== false || strpos($mime_type, 'opus') !== false) {
            $clean_mime = 'audio/ogg';
        } elseif (strpos($mime_type, 'webm') !== false) {
            $clean_mime = 'audio/webm';
        }

        $chart_desc = '';
        if (!empty($kundli_profile['name'])) {
            $chart_desc .= 'Seeker Name: ' . $kundli_profile['name'] . '. ';
        }
        if (!empty($kundli_profile['ascendant'])) {
            $chart_desc .= 'Lagna/Ascendant: ' . $kundli_profile['ascendant'] . '. ';
        }
        if (!empty($kundli_profile['moon_sign'])) {
            $chart_desc .= 'Moon Sign/Rashi: ' . $kundli_profile['moon_sign'] . '. ';
        }
        if (!empty($kundli_profile['current_dasha']['dasha_string'])) {
            $chart_desc .= 'Current Dasha: ' . $kundli_profile['current_dasha']['dasha_string'] . '. ';
        }

        $voice_user_prompt = "You are {$astro_name}, a compassionate, wise {$astro_title} on MeraRashifal.com.\n"
            . (!empty($chart_desc) ? "Seeker Astrology Profile: {$chart_desc}\n" : '')
            . "Preferred Language: {$resolved_lang}\n\n"
            . "Listen carefully to this audio voice query.\n"
            . "CRITICAL INSTRUCTIONS (TARGET LENGTH: 65 TO 80 WORDS - APPROXIMATELY 30 SECONDS OF WARM SPEECH):\n"
            . "1. If seeker speaks Hindi or Hinglish, formulate your spoken reply in natural, warm, affectionate Hindi (Devanagari script). If English, reply in serene Indian English.\n"
            . "2. Formulate a complete, reassuring 65-80 word spoken Vedic answer covering: warm emotional empathy, the governing Lagna/house/Dasha insight, a concrete 3-4 month calendar window, and one specific day+deity Sattvic remedy.\n"
            . "3. NO asterisks (*), NO hashes (#), NO bullet points, NO markdown - only smooth natural flowing spoken sentences.\n"
            . "4. Aim cleanly for 65-80 words (never fewer than 55, never exceeding 85 words).\n\n"
            . "Return your response in this exact format:\n"
            . "TRANSCRIPTION: <exact spoken words heard>\n"
            . "REPLY: <warm 65-80 word spoken guidance>";

        $payload = [
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        [
                            'inlineData' => [
                                'mimeType' => $clean_mime,
                                'data'     => $audio_base64
                            ]
                        ],
                        [
                            'text' => $voice_user_prompt
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature'     => 0.25,
                'topP'            => 0.9,
                'maxOutputTokens' => 260
            ]
        ];

        // Models that support multimodal audio input - fastest first!
        $candidate_models = ['gemini-flash-lite-latest', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite'];
        $last_error = '';

        foreach ($candidate_models as $cand_model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($cand_model) . ':generateContent?key=' . urlencode($api_key);

            $response = wp_remote_post($url, [
                'headers' => [
                    'Content-Type'   => 'application/json',
                    'x-goog-api-key' => $api_key
                ],
                'body'    => wp_json_encode($payload),
                'timeout' => 20
            ]);

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
                continue;
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $json = json_decode($body, true);

            if ($code === 200 && !empty($json['candidates'][0]['content']['parts'])) {
                $raw_text = '';
                foreach ($json['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['text']) && (empty($part['thought']) || $part['thought'] !== true)) {
                        $raw_text .= $part['text'];
                    }
                }
                $clean_raw = trim($raw_text);

                $transcription = '';
                $reply = '';

                if (preg_match('/TRANSCRIPTION:\s*(.*?)(?:\n\s*REPLY:|$)/is', $clean_raw, $m_t)) {
                    $transcription = trim($m_t[1]);
                }
                if (preg_match('/REPLY:\s*(.*)/is', $clean_raw, $m_r)) {
                    $reply = trim($m_r[1]);
                }

                // If JSON format was returned instead
                if (empty($reply)) {
                    $parsed_json = json_decode($clean_raw, true);
                    if (is_array($parsed_json) && !empty($parsed_json['reply'])) {
                        $transcription = trim($parsed_json['transcription'] ?? '');
                        $reply = trim($parsed_json['reply']);
                    }
                }

                // Fallback: entire clean text is the reply
                if (empty($reply)) {
                    $reply = $clean_raw;
                    $transcription = ($resolved_lang === 'hi' ? 'वॉयस संदेश' : 'Voice Query');
                }

                // Clean out any lingering asterisks or markdown formatting
                $reply = trim(preg_replace('/[*_#`\[\]]/', '', $reply));

                if (!empty($reply)) {

                    $detected_lang = preg_match('/[\x{0900}-\x{097F}]/u', $reply) ? 'hi' : $resolved_lang;

                    // Synthesize astrologer's spoken audio (Google Cloud TTS first, Gemini TTS fallback)
                    $synth = self::synthesize_niyati_voice($reply, $detected_lang, $astrologer);

                    return [
                        'success'       => true,
                        'transcription' => $transcription ?: ($resolved_lang === 'hi' ? 'वॉयस संदेश' : 'Voice Query'),
                        'reply'         => $reply,
                        'audio_bytes'   => $synth['audio_bytes'] ?? null,
                        'audio_ext'     => $synth['audio_ext'] ?? 'mp3',
                        'mime_type'     => $synth['mime_type'] ?? 'audio/mpeg',
                        'duration'      => $synth['duration'] ?? 30,
                        'voice_used'    => $synth['voice_used'] ?? '',
                        'model'         => $cand_model
                    ];
                }
            }

            $last_error = $json['error']['message'] ?? ('HTTP Error ' . $code);
        }

        return [
            'success' => false,
            'reply'   => ($resolved_lang === 'hi') ? 'वॉयस संदेश प्रोसेस करने में त्रुटि हुई। कृपया पुनः प्रयास करें।' : 'Unable to process voice message. Please try again.',
            'error'   => $last_error
        ];
    }

    /**
     * Synthesize Astrologer Voice Audio
     * Primary: Google Cloud TTS (Chirp 3: HD / Neural2 / WaveNet mapped per astrologer in Admin, MP3)
     * Fallback: Gemini Native Flash-Lite TTS (WAV)
     */
    public static function synthesize_niyati_voice($text, $lang = 'hi', $astrologer = null) {
        if (self::is_crawler_or_bot()) {
            return null;
        }

        if (empty($text)) {
            return null;
        }

        if (is_string($astrologer) && !empty($astrologer) && class_exists('Niyati_Astrologers')) {
            $astrologer = Niyati_Astrologers::get_by_id($astrologer);
        } elseif (empty($astrologer) && class_exists('Niyati_Astrologers')) {
            $astrologer = Niyati_Astrologers::get_by_id(Niyati_Astrologers::PRIME_ID);
        }

        // Strip markdown and internal tags before speaking
        $clean_speech = trim(preg_replace('/[*_#`\[\]]/', '', $text));
        $clean_speech = trim(preg_replace('/\s+/', ' ', $clean_speech));

        $is_hindi = ($lang === 'hi' || preg_match('/[\x{0900}-\x{097F}]/u', $clean_speech));
        $voice_override = '';
        $speaking_rate = 1.0;
        $bot_name = 'Niyati';
        if (is_array($astrologer)) {
            $voice_override = $is_hindi ? ($astrologer['voice_hi'] ?? '') : ($astrologer['voice_en'] ?? '');
            $speaking_rate  = floatval($astrologer['speaking_rate'] ?? 1.0);
            $bot_name       = sanitize_text_field($astrologer['name'] ?? 'Niyati');
        }

        // 1. Primary Engine: Google Cloud TTS via Service Account JSON
        if (class_exists('Niyati_Google_TTS') && Niyati_Google_TTS::is_configured()) {
            $gcloud_res = Niyati_Google_TTS::synthesize(
                $clean_speech,
                $voice_override ?: ($is_hindi ? 'hi-IN-Chirp3-HD-Achernar' : 'en-IN-Chirp3-HD-Achernar'),
                $is_hindi ? 'hi' : 'en',
                $speaking_rate
            );
            if (!is_wp_error($gcloud_res) && !empty($gcloud_res['audio_bytes'])) {
                return [
                    'audio_bytes' => $gcloud_res['audio_bytes'],
                    'audio_ext'   => $gcloud_res['audio_ext'] ?? 'mp3',
                    'mime_type'   => $gcloud_res['mime_type'] ?? 'audio/mpeg',
                    'duration'    => intval($gcloud_res['duration'] ?? 30),
                    'voice_used'  => $gcloud_res['voice_used'] ?? $voice_override,
                ];
            }
        }

        // 2. Fallback Engine: Gemini Native Flash TTS
        $api_key = self::get_api_key();
        if (empty($api_key)) {
            return null;
        }

        $tts_models = ['gemini-3.1-flash-tts-preview', 'gemini-2.5-flash-preview-tts', 'gemini-3.8-flash-tts'];
        $voice_name = 'Kore'; // Serene, gentle, harmonious, calm female tone

        $tts_prompt = $is_hindi
            ? "Read this text aloud as {$bot_name}, in a serene, affectionate, calm, and harmonious Indian voice:\n\n" . $clean_speech
            : "Read this text aloud as {$bot_name}, in a calm, soothing, and harmonious Indian English tone:\n\n" . $clean_speech;

        $overall_start = microtime(true);
        foreach ($tts_models as $tts_model) {
            // Circuit breaker: allow realistic TTS generation time (up to 12 seconds)
            if (microtime(true) - $overall_start > 12.0) {
                break;
            }

            // Skip if this model recently hit a 429 quota block
            $transient_key = 'niyati_tts_429_' . md5($tts_model);
            if (get_transient($transient_key)) {
                continue;
            }

            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($tts_model) . ':generateContent?key=' . urlencode($api_key);
            $payload = [
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $tts_prompt]]]
                ],
                'generationConfig' => [
                    'responseModalities' => ['AUDIO'],
                    'speechConfig' => [
                        'voiceConfig' => [
                            'prebuiltVoiceConfig' => [
                                'voiceName' => $voice_name
                            ]
                        ]
                    ]
                ]
            ];

            $response = wp_remote_post($url, [
                'headers' => [
                    'Content-Type'   => 'application/json',
                    'x-goog-api-key' => $api_key
                ],
                'body'    => wp_json_encode($payload),
                'timeout' => 12 // 12-second timeout per model
            ]);

            $code = wp_remote_retrieve_response_code($response);

            // If quota exhausted (429), cache the circuit breaker for 10 minutes so we don't repeat failed calls
            if ($code === 429) {
                set_transient($transient_key, 1, 10 * MINUTE_IN_SECONDS);
                continue;
            }

            if (!is_wp_error($response) && $code === 200) {
                $data = json_decode(wp_remote_retrieve_body($response), true);
                if (!empty($data['candidates'][0]['content']['parts'][0]['inlineData']['data'])) {
                    $raw_b64 = $data['candidates'][0]['content']['parts'][0]['inlineData']['data'];
                    $raw_bytes = base64_decode($raw_b64);
                    if (!empty($raw_bytes)) {
                        $wav_bytes = self::clean_and_package_wav($raw_bytes, 24000);
                        if (!empty($wav_bytes)) {
                            return [
                                'audio_bytes' => $wav_bytes,
                                'audio_ext'   => 'wav',
                                'mime_type'   => 'audio/wav',
                                'duration'    => 20
                            ];
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Clean and package audio bytes into pristine, pop-free standard RIFF WAV
     *
     * Eliminates static electricity crackles and pops caused by:
     * 1. Google Gemini TTS C2PA provenance metadata chunks being decoded as audio.
     * 2. DC-offset transient clicks on abrupt cutoff (smoothed via 15ms linear fade-out).
     * 3. Sample word misalignment (enforces even 16-bit boundaries).
     * 4. Appends 50ms of pure digital silence at the end for smooth player termination.
     */
    public static function clean_and_package_wav($raw_bytes, $sample_rate = 24000) {
        if (empty($raw_bytes)) {
            return null;
        }

        $pcm = '';
        // If Google returned an already-packaged RIFF container, extract strictly the 'data' subchunk
        // This strips off any trailing C2PA / metadata chunks that cause static crackle!
        if (substr($raw_bytes, 0, 4) === 'RIFF') {
            $offset = 12;
            $total_len = strlen($raw_bytes);
            while ($offset < $total_len - 8) {
                $chunk_id = substr($raw_bytes, $offset, 4);
                $chunk_size = unpack('V', substr($raw_bytes, $offset + 4, 4))[1];
                if ($chunk_id === 'data') {
                    $pcm = substr($raw_bytes, $offset + 8, $chunk_size);
                    break;
                }
                $offset += 8 + $chunk_size;
                if ($chunk_size % 2 !== 0) {
                    $offset++;
                }
            }
        } else {
            $pcm = $raw_bytes;
        }

        if (empty($pcm)) {
            return null;
        }

        // Align to 16-bit mono boundary (2 bytes per sample)
        $sample_count = intdiv(strlen($pcm), 2);
        $pcm = substr($pcm, 0, $sample_count * 2);

        // Apply a smooth 15ms fade-out (360 samples at 24kHz) to prevent DC-offset speaker pop
        $fade_samples = min(360, $sample_count);
        if ($fade_samples > 0) {
            $start_idx = ($sample_count - $fade_samples) * 2;
            for ($i = 0; $i < $fade_samples; $i++) {
                $byte_pos = $start_idx + ($i * 2);
                $val = unpack('s', substr($pcm, $byte_pos, 2))[1];
                $factor = 1.0 - ($i / $fade_samples);
                $new_val = (int)round($val * $factor);
                $new_bytes = pack('s', $new_val);
                $pcm[$byte_pos] = $new_bytes[0];
                $pcm[$byte_pos + 1] = $new_bytes[1];
            }
        }

        // Append 50ms of pure digital silence (1200 zero samples) for clean player cutoff
        $pcm .= str_repeat("\x00\x00", 1200);

        // Package into standard RIFF WAV container
        $data_len = strlen($pcm);
        $byte_rate = $sample_rate * 2;
        $block_align = 2;
        $bits_per_sample = 16;

        $header = pack('a4Va4a4VvvVVvva4V',
            'RIFF',
            36 + $data_len,
            'WAVE',
            'fmt ',
            16,
            1,              // PCM format
            1,              // Mono
            $sample_rate,
            $byte_rate,
            $block_align,
            $bits_per_sample,
            'data',
            $data_len
        );

        return $header . $pcm;
    }

    /**
     * Backward-compatible alias for pcm_to_wav
     */
    public static function pcm_to_wav($pcm_bytes, $sample_rate = 24000, $channels = 1, $bits_per_sample = 16) {
        return self::clean_and_package_wav($pcm_bytes, $sample_rate);
    }
}
