/* Niyati Admin Script */
jQuery(document).ready(function ($) {
    // Init Color Picker
    if ($.fn.wpColorPicker) {
        $('.niyati-color-field').wpColorPicker();
    }

    // Toggle Gemini Key Visibility
    $('#btn-toggle-gemini-key').on('click', function () {
        var input = $('#gemini_api_key');
        var isPwd = input.attr('type') === 'password';
        input.attr('type', isPwd ? 'text' : 'password');
        $(this).find('.dashicons').toggleClass('dashicons-visibility dashicons-hidden');
    });

    // Toggle Vedic Key Visibility
    $('#btn-toggle-vedic-key').on('click', function () {
        var input = $('#vedic_api_key');
        var isPwd = input.attr('type') === 'password';
        input.attr('type', isPwd ? 'text' : 'password');
        $(this).find('.dashicons').toggleClass('dashicons-visibility dashicons-hidden');
    });

    // Test Gemini API
    $('#btn-test-gemini').on('click', function () {
        var btn = $(this);
        var badge = $('#gemini-test-result');
        var apiKey = $('#gemini_api_key').length ? $('#gemini_api_key').val().trim() : '';
        var model = $('#gemini_model').length ? $('#gemini_model').val() : '';

        badge.removeClass('success error').addClass('loading').text('Testing connection to Gemini...');
        btn.prop('disabled', true);

        $.post(niyatiAdmin.ajax_url, {
            action: 'niyati_test_gemini',
            nonce: niyatiAdmin.nonce,
            api_key: apiKey,
            model: model
        }, function (res) {
            btn.prop('disabled', false);
            badge.removeClass('loading');
            if (res.success) {
                badge.addClass('success').text('✓ ' + res.data.message);
            } else {
                badge.addClass('error').text('✕ ' + (res.data.message || 'Connection failed'));
            }
        }).fail(function () {
            btn.prop('disabled', false);
            badge.removeClass('loading').addClass('error').text('✕ Server request failed');
        });
    });

    // Test AstroAllAPI
    $('#btn-test-vedic').on('click', function () {
        var btn = $(this);
        var badge = $('#vedic-test-result');
        var apiKey = $('#vedic_api_key').length ? $('#vedic_api_key').val().trim() : '';

        badge.removeClass('success error').addClass('loading').text('Testing AstroAllAPI...');
        btn.prop('disabled', true);

        $.post(niyatiAdmin.ajax_url, {
            action: 'niyati_test_vedic',
            nonce: niyatiAdmin.nonce,
            api_key: apiKey
        }, function (res) {
            btn.prop('disabled', false);
            badge.removeClass('loading');
            if (res.success) {
                badge.addClass('success').text('✓ ' + res.data.message);
            } else {
                badge.addClass('error').text('✕ ' + (res.data.message || 'Connection failed'));
            }
        }).fail(function () {
            btn.prop('disabled', false);
            badge.removeClass('loading').addClass('error').text('✕ Server request failed');
        });
    });

    // WordPress Media Library Picker for Astrologer Icon & CTA Product Images
    $(document).on('click', '.niyati-media-upload-btn', function (e) {
        e.preventDefault();
        if (typeof wp === 'undefined' || !wp.media) {
            alert('WordPress Media Library is unavailable on this screen.');
            return;
        }
        var btn = $(this);
        var targetInput = $(btn.data('target'));
        var previewImg = btn.data('preview') ? $(btn.data('preview')) : null;
        var frame = wp.media({
            title: 'Select Image',
            button: { text: 'Use This Image' },
            multiple: false
        });
        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            if (attachment && attachment.url) {
                targetInput.val(attachment.url).trigger('change');
                if (previewImg && previewImg.length) {
                    previewImg.attr('src', attachment.url);
                }
            }
        });
        frame.open();
    });

    // Live Google Cloud TTS Voice Sample Player
    $(document).on('click', '.niyati-sample-voice-btn', function () {
        var btn = $(this);
        var selectEl = $(btn.data('select'));
        var statusEl = $(btn.data('status'));
        var player = $('#niyati-admin-sample-player')[0];
        var voiceName = selectEl.val();

        if (!voiceName) return;
        btn.prop('disabled', true);
        statusEl.css('color', '#475569').text('Synthesizing sample...');

        $.post(niyatiAdmin.ajax_url, {
            action: 'niyati_preview_tts_voice',
            nonce: niyatiAdmin.nonce,
            voice_name: voiceName
        }, function (res) {
            btn.prop('disabled', false);
            if (res.success && res.data && res.data.data_uri) {
                statusEl.css('color', '#166534').text((res.data.cached ? 'Playing cached sample: ' : 'Generated sample: ') + voiceName);
                if (player) {
                    player.style.display = 'block';
                    player.src = res.data.data_uri;
                    player.play().catch(function () {});
                }
            } else {
                statusEl.css('color', '#b91c1c').text('Error: ' + ((res.data && res.data.message) || 'Preview failed'));
            }
        }).fail(function () {
            btn.prop('disabled', false);
            statusEl.css('color', '#b91c1c').text('Server request failed.');
        });
    });

    // Testimonials Repeater
    $('#btn-add-testimonial').on('click', function () {
        var row = '<div class="niyati-testimonial-row" style="display:grid; grid-template-columns:1fr 1fr 80px 2fr auto; gap:8px; margin-bottom:8px; align-items:center;">' +
            '<input type="text" name="test_author[]" placeholder="Author name">' +
            '<input type="text" name="test_city[]" placeholder="City">' +
            '<input type="number" step="0.5" min="1" max="5" name="test_rating[]" value="5" title="Rating">' +
            '<input type="text" name="test_quote[]" placeholder="Short user review...">' +
            '<button type="button" class="button button-small niyati-remove-row">✕</button>' +
            '</div>';
        $('#niyati-testimonials-repeater').append(row);
    });

    $(document).on('click', '.niyati-remove-row', function () {
        var rows = $('.niyati-testimonial-row');
        if (rows.length > 1) {
            $(this).closest('.niyati-testimonial-row').remove();
        } else {
            $(this).closest('.niyati-testimonial-row').find('input').val('');
        }
    });
});
