<?php

/**
 * 2027 Horoscope Report Gate: Form-First Flow -> Login Redirect -> Auto-Generate & Deliver (1-Time Limit)
 * Standardized with MR_Report_Downloader (Zero 403 Forbidden) and MR_Mailer (Celestial Branded HTML)
 */

// 1. Handle Admin Testing Reset
add_action('init', 'mr_handle_free_horoscope_admin_reset');
function mr_handle_free_horoscope_admin_reset() {
    if (isset($_GET['reset_promo']) && is_user_logged_in() && current_user_can('manage_options')) {
        $uid = get_current_user_id();
        delete_user_meta($uid, 'mr_promo_yearly_consumed');
        delete_user_meta($uid, 'mr_promo_yearly_consumed_at');
        if (!empty($_GET['reset_all'])) {
            delete_user_meta($uid, 'mr_ig_verified');
            delete_user_meta($uid, 'mr_ig_verified_at');
            delete_user_meta($uid, 'mr_ig_handle');
        }
        wp_safe_redirect(remove_query_arg(['reset_promo', 'reset_all']));
        exit;
    }
}

// 2. AJAX Action: Generate Free 2027 Yearly Horoscope (Strict 1-Time Limit)
add_action('wp_ajax_mr_generate_free_yearly_report', 'mr_ajax_generate_free_yearly_report');
function mr_ajax_generate_free_yearly_report() {
    check_ajax_referer('mr_free_report_nonce', 'nonce');
    @ignore_user_abort(true);
    @set_time_limit(300);

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Please log in to claim your report.', 'code' => 'auth_required']);
    }

    $user_id = get_current_user_id();

    // STRICT 1-REPORT LIMIT PER USER (Admins testing via ?reset_promo=1 can reset)
    $consumed = get_user_meta($user_id, 'mr_promo_yearly_consumed', true);
    if ($consumed) {
        wp_send_json_error(['message' => 'You have already consumed your 1 free yearly horoscope report. Please purchase additional reports from the catalog.']);
    }

    $person_name = sanitize_text_field($_POST['person_name'] ?? '');
    $gender      = sanitize_text_field($_POST['gender'] ?? 'Male');
    $dob         = sanitize_text_field($_POST['dob'] ?? '');
    $tob         = sanitize_text_field($_POST['tob'] ?? '');
    $pob         = sanitize_text_field($_POST['pob'] ?? 'New Delhi, India');

    if (!$person_name || !$dob || !$tob || !$pob) {
        wp_send_json_error(['message' => 'Please provide complete birth details (Name, DOB, TOB, Place of Birth).']);
    }

    // Mark as consumed immediately
    update_user_meta($user_id, 'mr_promo_yearly_consumed', 1);
    update_user_meta($user_id, 'mr_promo_yearly_consumed_at', current_time('mysql'));

    // Upload & directory setup
    $upload_dir = wp_upload_dir();
    $target_dir = $upload_dir['basedir'] . '/mr-reports/' . $user_id;
    if (!file_exists($target_dir)) {
        wp_mkdir_p($target_dir);
    }

    // Standardized Person Name formatting for output file
    $clean_person = ucwords(preg_replace('/[^a-zA-Z0-9]+/', ' ', $person_name));
    $clean_person = trim(preg_replace('/\s+/', ' ', $clean_person));
    $formatted_name = str_replace(' ', '-', $clean_person);
    if (empty($formatted_name)) {
        $formatted_name = 'Native';
    }

    // 1. Build Yearly Report HTML
    if (class_exists('MR_Long_Yearly_Report_Builder')) {
        $html_content = MR_Long_Yearly_Report_Builder::build_yearly_report_html($person_name, $gender, $dob, $tob, $pob, 2027);
        $report_title = 'Yearly Horoscope Detailed Report 2027';
        $report_slug  = 'yearly_horoscope_long';
        $standard_filename = 'MeraRashifal-Yearly-Horoscope-Detailed-Report-' . $formatted_name . '.pdf';
        $base_name = 'MeraRashifal-Yearly-Horoscope-Detailed-Report-' . $formatted_name . '-' . time();
    } elseif (class_exists('MR_Yearly_Report_Builder')) {
        $html_content = MR_Yearly_Report_Builder::build_yearly_report_html($person_name, $gender, $dob, $tob, $pob, 2027);
        $report_title = 'Yearly Horoscope Vedic Report 2027';
        $report_slug  = 'yearly_horoscope_vedic';
        $standard_filename = 'MeraRashifal-Yearly-Horoscope-Short-Report-2027-' . $formatted_name . '.pdf';
        $base_name = 'MeraRashifal-Yearly-Horoscope-Short-Report-2027-' . $formatted_name . '-' . time();
    } else {
        $html_content = '<html><body><h1>2027 Yearly Horoscope</h1><p>Prepared for ' . esc_html($person_name) . '</p></body></html>';
        $report_title = 'Yearly Horoscope Report 2027';
        $report_slug  = 'yearly_horoscope_vedic';
        $standard_filename = 'MeraRashifal-Yearly-Horoscope-' . $formatted_name . '.pdf';
        $base_name = 'yearly-horoscope-2027-' . $formatted_name . '-' . time();
    }

    $html_file = $target_dir . '/' . $base_name . '.html';
    $pdf_file  = $target_dir . '/' . $base_name . '.pdf';
    file_put_contents($html_file, $html_content);

    // 2. Compile Vector PDF
    $pdf_generated = false;
    if (class_exists('MR_PDF_Engine')) {
        $render_result = MR_PDF_Engine::render_pdf($html_file, $pdf_file);
        if (!empty($render_result['success']) && file_exists($pdf_file) && filesize($pdf_file) > 1000) {
            $pdf_generated = true;
        }
    }

    if (!$pdf_generated) {
        $chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
        if (!file_exists($chrome)) {
            $chrome = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
        }
        if (file_exists($chrome)) {
            $normalized_html = wp_normalize_path($html_file);
            $cmd = '"' . $chrome . '" --headless --disable-gpu --no-margins --no-pdf-header-footer --print-to-pdf="' . $pdf_file . '" "file:///' . $normalized_html . '"';
            @exec($cmd);
            if (file_exists($pdf_file) && filesize($pdf_file) > 1000) {
                $pdf_generated = true;
            }
        }
    }

    $final_filename = $pdf_generated ? ($base_name . '.pdf') : ($base_name . '.html');
    $public_filename = $pdf_generated ? $standard_filename : ($base_name . '.html');

    // 3. Generate White-Labeled Download Token & Clean URL via MR_Report_Downloader (Zero 403 Forbidden)
    if (class_exists('MR_Report_Downloader')) {
        $download_token = MR_Report_Downloader::generate_token();
        $final_download_url = MR_Report_Downloader::get_download_url($download_token, $public_filename);
    } else {
        $download_token = md5(uniqid(wp_generate_password(16, true, true), true));
        $final_download_url = home_url('/download-report/' . $download_token . '/' . rawurlencode($public_filename));
    }

    // 4. Save into user generated reports database
    global $wpdb;
    $table_reports = $wpdb->prefix . 'mr_generated_reports';
    $user_obj = get_userdata($user_id);
    $recipient_email = ($user_obj && $user_obj->user_email) ? $user_obj->user_email : '';

    $wpdb->insert($table_reports, [
        'user_id'         => $user_id,
        'report_slug'     => $report_slug,
        'report_title'    => $report_title . ' - Free Promo',
        'person_name'     => $person_name,
        'gender'          => $gender,
        'dob'             => $dob,
        'tob'             => $tob,
        'pob'             => $pob,
        'recipient_email' => $recipient_email,
        'pdf_filename'    => $final_filename,
        'pdf_url'         => $final_download_url,
        'download_token'  => $download_token,
        'status'          => 'completed',
        'created_at'      => current_time('mysql'),
    ]);

    // 5. Send Branded Celestial HTML Email via MR_Mailer
    if (!empty($recipient_email) && is_email($recipient_email)) {
        $report_meta = [
            'person_name'  => $person_name,
            'report_title' => $report_title,
            'gender'       => $gender,
            'dob'          => $dob,
            'tob'          => $tob,
            'pob'          => $pob,
            'pdf_filename' => $final_filename,
        ];

        if (class_exists('MR_Mailer')) {
            MR_Mailer::send_report_ready_email($recipient_email, $report_meta, $final_download_url);
        } else {
            $subject = '✨ Your ' . $report_title . ' is Ready - MeraRashifal';
            $message = "Namaste " . esc_html($person_name) . ",\n\nYour personalized " . esc_html($report_title) . " has been compiled and is ready for download.\n\nYou can access your secure report at:\n" . $final_download_url . "\n\nWarm regards,\nMeraRashifal Astrological Services\nhttps://merarashifal.com";
            $headers = ['Content-Type: text/plain; charset=UTF-8'];
            @wp_mail($recipient_email, $subject, $message, $headers);
        }
    }

    wp_send_json_success([
        'message'       => 'Report generated successfully!',
        'pdf_url'       => $final_download_url,
        'dashboard_url' => home_url('/my-account/#reports'),
    ]);
}

// 3. Shortcode: [horoscope_2027_gate]
add_shortcode('horoscope_2027_gate', 'mr_render_horoscope_campaign_gate');
function mr_render_horoscope_campaign_gate() {
    ob_start();

    $is_logged_in = is_user_logged_in();
    $user_id      = $is_logged_in ? get_current_user_id() : 0;
    $current_user = $is_logged_in ? wp_get_current_user() : null;

    $login_page_url = class_exists('MR_Account_UI')
        ? MR_Account_UI::get_account_page_url()
        : home_url('/my-account/');
    $reports_archive_url = trailingslashit($login_page_url) . '#reports';

    // Check if logged-in user already consumed their 1 free promo report
    $promo_consumed = $is_logged_in ? get_user_meta($user_id, 'mr_promo_yearly_consumed', true) : false;

    if ($is_logged_in && $promo_consumed) {
        global $wpdb;
        $table_reports = $wpdb->prefix . 'mr_generated_reports';
        $existing_pdf_url = $wpdb->get_var($wpdb->prepare(
            "SELECT pdf_url FROM {$table_reports} WHERE user_id = %d AND status = 'completed' AND report_slug IN ('yearly_horoscope_long', 'yearly_horoscope_vedic') ORDER BY id DESC LIMIT 1",
            $user_id
        ));
        ?>
        <div class="mr-gate-card mr-consumed">
            <div class="mr-success-badge" style="background:#e0f2fe; color:#0369a1;">Promo Claimed (1/1)</div>
            <h1 class="mr-gate-title">Your 2027 Horoscope is Ready</h1>
            <p class="mr-gate-desc">
                You have already claimed your 1 free promotional yearly horoscope. You can view or download it anytime below or in your personal reports archive.
            </p>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:20px;">
                <?php if (!empty($existing_pdf_url)) : ?>
                    <a href="<?php echo esc_url($existing_pdf_url); ?>" target="_blank" class="mr-btn-submit" style="text-align:center; text-decoration:none; display:block; background:#16a34a;">
                        View / Download 2027 Report (PDF) &rarr;
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url($reports_archive_url); ?>" class="mr-btn-submit" style="text-align:center; text-decoration:none; display:block;">
                    View My Reports Archive &rarr;
                </a>
                <a href="<?php echo esc_url(home_url('/reports/')); ?>" style="text-align:center; text-decoration:none; font-size:14px; font-weight:600; color:#475569; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                    Explore All Paid Reports (Monthly, Kundali, Dasha) &rarr;
                </a>
                <?php if (current_user_can('manage_options')) : ?>
                    <a href="<?php echo esc_url(add_query_arg(['reset_promo' => '1', 'reset_all' => '1'])); ?>" style="text-align:center; text-decoration:none; font-size:12px; color:#d97706; padding:8px 12px; background:#fffbeb; border:1px dashed #f59e0b; border-radius:6px; margin-top:8px; font-weight:600;">
                        🔧 [Admin Test Tool] Reset Promo Status to Test Again
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <style>
        .mr-gate-card { max-width: 560px; margin: 24px auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px 26px; box-shadow: 0 10px 30px rgba(15,23,42,0.06); }
        .mr-success-badge { display: inline-block; font-size: 12px; font-weight: 700; padding: 5px 12px; border-radius: 999px; margin-bottom: 12px; }
        .mr-gate-title { font-size: 24px; font-weight: 800; color: #1e293b; margin: 0 0 8px 0; line-height: 1.3; }
        .mr-gate-desc { font-size: 14px; color: #475569; margin: 0; line-height: 1.55; }
        .mr-btn-submit { width: 100%; background: linear-gradient(135deg, #f59e0b, #ea580c); color: #ffffff; border: none; border-radius: 10px; padding: 13px 20px; font-size: 15px; font-weight: 700; cursor: pointer; box-sizing: border-box; }
        </style>
        <?php
        return ob_get_clean();
    }

    // Render Birth Details Form First (both logged-out and logged-in visitors)
    $nonce = $is_logged_in ? wp_create_nonce('mr_free_report_nonce') : '';
    $prefill_name = ($current_user && !empty($current_user->display_name)) ? $current_user->display_name : '';
    ?>
    <div class="mr-gate-card mr-unlocked">
        <div class="mr-step-badge">Free 2027 Yearly Horoscope &bull; ₹0 Offer</div>
        <h1 class="mr-gate-title">Claim Your Free 2027 Yearly Horoscope</h1>
        <p class="mr-gate-desc">
            Fill in your birth details below to generate your personalized 2027 Vedic annual report.<?php if (!$is_logged_in) : ?> After submitting, sign in to unlock and download your PDF.<?php endif; ?>
        </p>

        <form id="mr-free-birth-form" class="mr-birth-form">
            <input type="hidden" name="action" value="mr_generate_free_yearly_report">
            <input type="hidden" name="nonce" value="<?php echo esc_attr($nonce); ?>">

            <div class="mr-input-row">
                <label class="mr-form-label" for="mr_free_name">Full Name *</label>
                <input type="text" name="person_name" id="mr_free_name" value="<?php echo esc_attr($prefill_name); ?>" required class="mr-form-input" placeholder="e.g. Rahul Sharma">
            </div>

            <div class="mr-input-grid">
                <div>
                    <label class="mr-form-label" for="mr_free_gender">Gender *</label>
                    <select name="gender" id="mr_free_gender" required class="mr-form-input">
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="mr-form-label" for="mr_free_dob">Date of Birth *</label>
                    <input type="date" name="dob" id="mr_free_dob" required class="mr-form-input">
                </div>
            </div>

            <div class="mr-input-grid">
                <div>
                    <label class="mr-form-label" for="mr_free_tob">Time of Birth *</label>
                    <input type="time" name="tob" id="mr_free_tob" required class="mr-form-input">
                </div>
                <div style="position:relative;">
                    <label class="mr-form-label" for="mr_free_pob">Place of Birth (City, Country) *</label>
                    <input type="text" name="pob" id="mr_free_pob" required class="mr-form-input" autocomplete="off" value="New Delhi, India" placeholder="Start typing city name...">
                    <div id="mr-pob-suggestions" class="mr-suggestions-dropdown" style="display:none;"></div>
                </div>
            </div>

            <div class="mr-notice-limit" style="font-size:12px; color:#b45309; background:#fffbeb; padding:10px 14px; border-radius:6px; margin: 16px 0; border: 1px solid #fef3c7;">
                <i class="fa-solid fa-circle-info"></i> <strong>Note:</strong> Each user is eligible for 1 free Yearly Horoscope report.<?php if (!$is_logged_in) : ?> You will be taken to the login page next to generate and save your report.<?php endif; ?>
            </div>

            <button type="submit" id="mr-free-submit-btn" class="mr-btn-submit">
                <?php echo $is_logged_in ? 'Generate 2027 Yearly Horoscope (Free)' : 'Continue &amp; Generate Free Report &rarr;'; ?>
            </button>
        </form>

        <!-- Progress Container (Hidden by default) -->
        <div id="mr-free-progress-wrap" style="display:none; margin-top:20px; text-align:center;">
            <div style="font-size:14px; font-weight:600; color:#1e293b; margin-bottom:8px;" id="mr-free-status-txt">
                Initiating planetary calculations...
            </div>
            <div style="background:#e2e8f0; border-radius:10px; height:12px; overflow:hidden; width:100%; margin-bottom:12px;">
                <div id="mr-free-bar" style="width:15%; height:100%; background:linear-gradient(90deg, #f59e0b, #10b981); transition:width 0.4s ease;"></div>
            </div>
            <p style="font-size:12px; color:#64748b;">Computing Varshaphal, Solar Returns &amp; Astrological Yogas. Please do not refresh.</p>
        </div>

        <!-- Success Result (Hidden by default) -->
        <div id="mr-free-success-wrap" style="display:none; margin-top:24px; padding:20px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; text-align:center;">
            <h3 style="color:#166534; margin:0 0 8px 0; font-size:18px;">Your 2027 Horoscope is Ready!</h3>
            <p style="color:#15803d; font-size:13px; margin:0 0 16px 0;">Your personalized report has been compiled and saved to your account.</p>
            <a id="mr-free-pdf-link" href="#" target="_blank" class="mr-btn-submit" style="display:inline-block; text-decoration:none; padding:12px 24px; background:#16a34a;">
                View / Download 2027 Report (PDF)
            </a>
            <div style="margin-top:14px;">
                <a href="<?php echo esc_url($reports_archive_url); ?>" style="font-size:13px; color:#475569; text-decoration:underline;">
                    Go to My Account Reports Archive &rarr;
                </a>
            </div>
        </div>

        <div id="mr-free-error-msg" style="display:none; margin-top:14px; padding:12px; background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; border-radius:8px; font-size:13px;"></div>
    </div>

    <style>
    .mr-gate-card { max-width: 560px; margin: 24px auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px 26px; box-shadow: 0 10px 30px rgba(15,23,42,0.06); }
    .mr-step-badge { display: inline-block; background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; padding: 4px 11px; border-radius: 999px; margin-bottom: 12px; }
    .mr-gate-title { font-size: 24px; font-weight: 800; color: #1e293b; margin: 0 0 8px 0; line-height: 1.3; }
    .mr-gate-desc { font-size: 14px; color: #475569; margin: 0; line-height: 1.55; }
    .mr-btn-submit { width: 100%; background: linear-gradient(135deg, #f59e0b, #ea580c); color: #ffffff; border: none; border-radius: 10px; padding: 13px 20px; font-size: 15px; font-weight: 700; cursor: pointer; box-sizing: border-box; transition: opacity 0.2s ease, transform 0.1s ease; }
    .mr-btn-submit:hover { opacity: 0.95; }
    .mr-birth-form { margin-top: 18px; }
    .mr-input-row { margin-bottom: 14px; }
    .mr-input-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
    @media (max-width: 480px) { .mr-input-grid { grid-template-columns: 1fr; } .mr-gate-card { padding: 22px 18px; } }
    .mr-form-label { display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 5px; }
    .mr-form-input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 14px; background: #fff; box-sizing: border-box; }
    .mr-form-input:focus { outline: none; border-color: #f59e0b; box-shadow: 0 0 0 2px rgba(245,158,11,0.18); }
    .mr-suggestions-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.12);
        max-height: 200px;
        overflow-y: auto;
        z-index: 999999;
        margin-top: 4px;
        text-align: left;
    }
    .mr-suggestion-item {
        padding: 10px 14px;
        font-size: 13px;
        color: #1e293b;
        cursor: pointer;
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s ease;
        display: flex;
        align-items: center;
    }
    .mr-suggestion-item:last-child { border-bottom: none; }
    .mr-suggestion-item:hover { background: #f8fafc; color: #f59e0b; }
    </style>

    <script>
    (function($) {
        $(document).ready(function() {
            var isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
            var loginPageUrl = <?php echo wp_json_encode($login_page_url); ?>;
            var ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
            var storageKey = 'mr_free_2027_pending';

            var form = $('#mr-free-birth-form');
            var progWrap = $('#mr-free-progress-wrap');
            var progBar = $('#mr-free-bar');
            var progStatus = $('#mr-free-status-txt');
            var successWrap = $('#mr-free-success-wrap');
            var errorMsg = $('#mr-free-error-msg');
            var submitBtn = $('#mr-free-submit-btn');

            // City Autocomplete via High-Speed mr_city_search API
            var pobInput = $('#mr_free_pob');
            var suggBox = $('#mr-pob-suggestions');
            var cityTimer = null;

            pobInput.on('input focus', function() {
                var query = $(this).val().trim();
                if (query.length < 2) {
                    suggBox.hide().empty();
                    return;
                }

                clearTimeout(cityTimer);
                cityTimer = setTimeout(function() {
                    $.ajax({
                        url: ajaxUrl,
                        type: 'GET',
                        data: { action: 'mr_city_search', q: query },
                        dataType: 'json',
                        success: function(res) {
                            if (res && res.success && res.data && res.data.length) {
                                var html = '';
                                res.data.forEach(function(item) {
                                    var displayName = item.name || '';
                                    if (displayName) {
                                        var escapedName = $('<div>').text(displayName).html();
                                        html += '<div class="mr-suggestion-item" data-val="' + escapedName + '">' +
                                                '<i class="fa-solid fa-location-dot" style="margin-right:8px; color:#f59e0b; font-size:12px;"></i>' +
                                                '<span>' + escapedName + '</span>' +
                                                '</div>';
                                    }
                                });
                                if (html) {
                                    suggBox.html(html).show();
                                } else {
                                    suggBox.hide().empty();
                                }
                            } else {
                                suggBox.hide().empty();
                            }
                        },
                        error: function() {
                            suggBox.hide().empty();
                        }
                    });
                }, 160);
            });

            $(document).on('click', '.mr-suggestion-item', function(e) {
                e.stopPropagation();
                pobInput.val($(this).attr('data-val'));
                suggBox.hide().empty();
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('#mr_free_pob, #mr-pob-suggestions').length) {
                    suggBox.hide();
                }
            });

            function generateReportNow(payload) {
                errorMsg.hide().text('');
                submitBtn.prop('disabled', true).css('opacity', '0.6').text('Processing...');
                form.slideUp(200);
                progWrap.slideDown(200);

                progBar.css('width', '25%');
                progStatus.text('Calculating Vedic planetary coordinates for 2027...');

                setTimeout(function() {
                    progBar.css('width', '55%');
                    progStatus.text('Synthesizing Varshaphal & Gemini AI predictive insights...');
                }, 1200);

                setTimeout(function() {
                    progBar.css('width', '80%');
                    progStatus.text('Compiling high-resolution PDF report...');
                }, 2800);

                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'mr_generate_free_yearly_report',
                        nonce: form.find('input[name="nonce"]').val(),
                        person_name: payload.person_name,
                        gender: payload.gender,
                        dob: payload.dob,
                        tob: payload.tob,
                        pob: payload.pob
                    },
                    dataType: 'json',
                    success: function(res) {
                        if (res && res.success) {
                            progBar.css('width', '100%');
                            progStatus.text('Report Generated Successfully!');
                            setTimeout(function() {
                                progWrap.slideUp(150);
                                $('#mr-free-pdf-link').attr('href', res.data.pdf_url);
                                successWrap.slideDown(250);
                            }, 800);
                        } else {
                            progWrap.slideUp(150);
                            form.slideDown(200);
                            submitBtn.prop('disabled', false).css('opacity', '1').text('Generate 2027 Yearly Horoscope (Free)');
                            errorMsg.show().text((res && res.data && res.data.message) ? res.data.message : 'Error occurred while generating report.');
                        }
                    },
                    error: function() {
                        progWrap.slideUp(150);
                        form.slideDown(200);
                        submitBtn.prop('disabled', false).css('opacity', '1').text('Generate 2027 Yearly Horoscope (Free)');
                        errorMsg.show().text('Server communication error. Please try again.');
                    }
                });
            }

            form.on('submit', function(e) {
                e.preventDefault();
                errorMsg.hide().text('');

                var payload = {
                    person_name: $.trim($('#mr_free_name').val()),
                    gender: $('#mr_free_gender').val() || 'Male',
                    dob: $.trim($('#mr_free_dob').val()),
                    tob: $.trim($('#mr_free_tob').val()),
                    pob: $.trim($('#mr_free_pob').val())
                };

                if (!payload.person_name || !payload.dob || !payload.tob || !payload.pob) {
                    errorMsg.show().text('Please fill in all required birth details.');
                    return;
                }

                // If visitor is NOT logged in: save form details and redirect directly to login page
                if (!isLoggedIn) {
                    payload.saved_at = Date.now();
                    try {
                        localStorage.setItem(storageKey, JSON.stringify(payload));
                    } catch (err) {}
                    try {
                        sessionStorage.setItem(storageKey, JSON.stringify(payload));
                    } catch (err) {}

                    var baseRet = window.location.href.split('#')[0].split('?')[0];
                    var returnUrl = baseRet + '?auto_claim=1' +
                        '&fn=' + encodeURIComponent(payload.person_name) +
                        '&fg=' + encodeURIComponent(payload.gender) +
                        '&fd=' + encodeURIComponent(payload.dob) +
                        '&ft=' + encodeURIComponent(payload.tob) +
                        '&fp=' + encodeURIComponent(payload.pob);

                    document.cookie = 'mr_login_return_url=' + encodeURIComponent(returnUrl) + '; path=/; max-age=1800; SameSite=Lax';
                    document.cookie = 'mr_free_2027_data=' + encodeURIComponent(JSON.stringify(payload)) + '; path=/; max-age=1800; SameSite=Lax';
                    submitBtn.prop('disabled', true).css('opacity', '0.7').text('Redirecting to Login...');

                    var sep = (loginPageUrl.indexOf('?') === -1) ? '?' : '&';
                    window.location.href = loginPageUrl + sep + 'redirect_to=' + encodeURIComponent(returnUrl);
                    return;
                }

                // Logged in: generate immediately
                generateReportNow(payload);
            });

            // Auto-resume generation if user just returned from login with saved form details (storage or URL params)
            if (isLoggedIn) {
                var pending = null;
                var pendingRaw = null;
                try {
                    pendingRaw = localStorage.getItem(storageKey) || sessionStorage.getItem(storageKey);
                } catch (err) {}

                if (pendingRaw) {
                    try {
                        var parsed = JSON.parse(pendingRaw);
                        if (parsed && parsed.saved_at && ((Date.now() - parsed.saved_at) < 3600000)) {
                            pending = parsed;
                        }
                    } catch (err) {}
                }

                // Fallback to URL query params (for Instagram WebView -> Chrome handoff)
                if (!pending && window.URLSearchParams) {
                    var qs = new URLSearchParams(window.location.search);
                    if (qs.get('auto_claim') === '1' && qs.get('fn') && qs.get('fd') && qs.get('ft') && qs.get('fp')) {
                        pending = {
                            person_name: qs.get('fn'),
                            gender: qs.get('fg') || 'Male',
                            dob: qs.get('fd'),
                            tob: qs.get('ft'),
                            pob: qs.get('fp')
                        };
                    }
                }

                // Fallback 2: Cookie (survives redirects in same browser even if query string stripped)
                if (!pending) {
                    try {
                        var cm = document.cookie.match(/(?:^|;\s*)mr_free_2027_data=([^;]+)/);
                        if (cm && cm[1]) {
                            var cp = JSON.parse(decodeURIComponent(cm[1]));
                            if (cp && cp.person_name && cp.dob && cp.tob && cp.pob) {
                                pending = cp;
                            }
                        }
                    } catch (err) {}
                }

                try {
                    localStorage.removeItem(storageKey);
                    sessionStorage.removeItem(storageKey);
                    document.cookie = 'mr_free_2027_data=; path=/; max-age=0; SameSite=Lax';
                } catch (err) {}

                if (pending && pending.person_name && pending.dob && pending.tob && pending.pob) {
                    $('#mr_free_name').val(pending.person_name);
                    $('#mr_free_gender').val(pending.gender || 'Male');
                    $('#mr_free_dob').val(pending.dob);
                    $('#mr_free_tob').val(pending.tob);
                    $('#mr_free_pob').val(pending.pob);

                    if (window.history && window.history.replaceState && window.location.search.indexOf('auto_claim=1') !== -1) {
                        window.history.replaceState({}, document.title, window.location.pathname);
                    }

                    generateReportNow(pending);
                }
            }
        });
    })(jQuery);
    </script>
    <?php
    return ob_get_clean();
}

// 4. Add Columns in WP Admin Users List
add_filter('manage_users_columns', function($columns) {
    $columns['mr_ig_handle'] = 'Instagram Handle';
    $columns['mr_promo_consumed'] = 'Free Promo (2027)';
    return $columns;
});

add_filter('manage_users_custom_column', function($value, $column_name, $user_id) {
    if ('mr_ig_handle' === $column_name) {
        $handle = get_user_meta($user_id, 'mr_ig_handle', true);
        return $handle ? '<a href="https://instagram.com/' . esc_attr($handle) . '" target="_blank">@' . esc_html($handle) . '</a>' : '<span style="color:#aaa;">—</span>';
    }
    if ('mr_promo_consumed' === $column_name) {
        $consumed = get_user_meta($user_id, 'mr_promo_yearly_consumed', true);
        return $consumed ? '<span style="color:#16a34a; font-weight:700;">Claimed (1/1)</span>' : '<span style="color:#eab308;">Unclaimed</span>';
    }
    return $value;
}, 10, 3);

// 5. Promo Banner on Reports Catalog
add_filter('the_content', function($content) {
    if (!is_page(['reports-catalog', 'reports'])) {
        return $content;
    }

    $user_id = get_current_user_id();
    $consumed = $user_id ? get_user_meta($user_id, 'mr_promo_yearly_consumed', true) : false;

    if ($consumed) {
        return $content;
    }

    $promo_banner = '<div style="background: linear-gradient(135deg, #fef3c7, #fffbeb); border: 1px solid #f59e0b; border-radius: 12px; padding: 18px 24px; margin-bottom: 30px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; box-shadow: 0 4px 15px rgba(245, 158, 11, 0.1);">';
    $promo_banner .= '  <div style="display:flex; align-items:center; gap: 12px;">';
    $promo_banner .= '    <span style="font-size: 26px; color:#FF8C00;"><i class="fa-solid fa-gift"></i></span>';
    $promo_banner .= '    <div>';
    $promo_banner .= '      <div style="font-weight: 700; color: #92400e; font-size: 16px;">New Member Promo: Get 1 Free 2027 Yearly Horoscope</div>';
    $promo_banner .= '      <div style="font-size: 13px; color: #b45309;">Enter your birth details and sign in to claim your full 2027 Vedic annual report (₹0 cost).</div>';
    $promo_banner .= '    </div>';
    $promo_banner .= '  </div>';
    $promo_banner .= '  <a href="' . esc_url(home_url('/year-horoscope/')) . '" style="background: #1a1a1a; color: #fff; text-decoration: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; font-size: 14px; white-space: nowrap;">Claim Free Report &rarr;</a>';
    $promo_banner .= '</div>';

    return $promo_banner . $content;
});
