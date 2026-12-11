/* Niyati Multi-Astrologer Directory Page Interactive Controller */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var wrap = document.getElementById('niyati-directory-wrap');
        if (!wrap) return;

        var restBase = (window.niyatiConfig && window.niyatiConfig.rest_url)
            ? window.niyatiConfig.rest_url
            : '/wp-json/niyati/v1';

        var activeAudio = null;

        // 1. Specialty Filter Chips
        var filterBtns = wrap.querySelectorAll('.niyati-dir-filter-btn');
        var cards = wrap.querySelectorAll('.niyati-dir-card');
        filterBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var selected = (btn.getAttribute('data-tag') || 'all').toLowerCase();
                filterBtns.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');

                cards.forEach(function (card) {
                    var tags = (card.getAttribute('data-tags') || '').toLowerCase();
                    if (selected === 'all' || tags.indexOf(selected) !== -1) {
                        card.style.display = 'flex';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        });

        // 2. Cached Voice Sample Playback directly on Directory Card
        wrap.addEventListener('click', function (e) {
            var sampleBtn = e.target.closest('.niyati-dir-sample-btn');
            if (sampleBtn) {
                var astroId = sampleBtn.getAttribute('data-astro-id');
                var lang = sampleBtn.getAttribute('data-lang') || 'hi';
                if (!astroId) return;

                var originalLabel = sampleBtn.getAttribute('data-orig-text') || sampleBtn.textContent;
                sampleBtn.setAttribute('data-orig-text', originalLabel);
                sampleBtn.disabled = true;
                sampleBtn.textContent = '⏳ Loading sample...';

                if (activeAudio) {
                    activeAudio.pause();
                    activeAudio = null;
                }

                fetch(restBase + '/astrologer-sample?astrologer_id=' + encodeURIComponent(astroId) + '&lang=' + encodeURIComponent(lang), {
                    credentials: 'same-origin'
                })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    sampleBtn.disabled = false;
                    if (res && res.success && res.data_uri) {
                        activeAudio = new Audio(res.data_uri);
                        sampleBtn.textContent = '🔊 Playing...';
                        activeAudio.onended = function () {
                            sampleBtn.textContent = originalLabel;
                        };
                        activeAudio.play().catch(function () {
                            sampleBtn.textContent = originalLabel;
                        });
                    } else {
                        sampleBtn.textContent = originalLabel;
                        alert((res && res.message) || 'Voice preview unavailable.');
                    }
                })
                .catch(function () {
                    sampleBtn.disabled = false;
                    sampleBtn.textContent = originalLabel;
                });
                return;
            }

            // 3. Direct Chat Launch on Same Page (locked to selected astrologer)
            var chatBtn = e.target.closest('.niyati-dir-btn-chat');
            if (chatBtn) {
                var targetAstro = chatBtn.getAttribute('data-astro-id') || 'niyati';
                if (activeAudio) {
                    activeAudio.pause();
                    activeAudio = null;
                }
                if (typeof window.openNiyatiChatWithAstrologer === 'function') {
                    window.openNiyatiChatWithAstrologer(targetAstro);
                } else if (typeof window.openNiyatiChat === 'function') {
                    window.openNiyatiChat();
                }
                return;
            }

            // 4. Open Full Profile & Testimonials Modal
            var profBtn = e.target.closest('.niyati-dir-btn-profile');
            if (profBtn) {
                openProfileModal(profBtn.getAttribute('data-astro-id'));
            }
        });

        // Profile Modal Controller
        var modal = document.getElementById('niyati-dir-modal');
        var modalBody = document.getElementById('niyati-dir-modal-body');
        var modalClose = document.getElementById('niyati-dir-modal-close');

        function closeProfileModal() {
            if (modal) modal.classList.remove('active');
        }

        if (modalClose) {
            modalClose.addEventListener('click', closeProfileModal);
        }
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeProfileModal();
            });
        }

        function escapeText(str) {
            var div = document.createElement('div');
            div.textContent = str == null ? '' : String(str);
            return div.innerHTML;
        }

        function openProfileModal(astroId) {
            if (!modal || !modalBody || !window.niyatiDirectoryData) return;
            var astro = window.niyatiDirectoryData[astroId];
            if (!astro) return;

            var reviewsHtml = '';
            if (Array.isArray(astro.testimonials) && astro.testimonials.length) {
                astro.testimonials.forEach(function (rev) {
                    reviewsHtml +=
                        '<div class="niyati-dir-quote">' +
                            '<div>★★★★★ (' + escapeText(rev.rating || 5) + '/5)</div>' +
                            '<div>“' + escapeText(rev.quote) + '”</div>' +
                            '<div style="margin-top:4px; font-weight:700; color:#1E293B;">— ' + escapeText(rev.author) + (rev.city ? ', ' + escapeText(rev.city) : '') + '</div>' +
                        '</div>';
                });
            } else {
                reviewsHtml = '<p style="color:#64748B; font-size:13px;">No detailed written reviews added yet.</p>';
            }

            modalBody.innerHTML =
                '<div style="display:flex; gap:14px; align-items:center; margin-bottom:14px;">' +
                    '<img src="' + escapeText(astro.icon_url) + '" alt="" class="niyati-dir-avatar">' +
                    '<div>' +
                        '<h2 style="margin:0; font-size:20px; color:#1E293B;">' + escapeText(astro.name) + '</h2>' +
                        '<div style="color:#64748B; font-size:13px;">' + escapeText(astro.title) + '</div>' +
                        '<div class="niyati-dir-stats">★ ' + escapeText(astro.star_rating) + ' (' + escapeText(astro.reviews_count) + ') • 👥 ' + escapeText(astro.users_served_label) + ' • 💬 ' + escapeText(astro.chats_served_label) + '</div>' +
                    '</div>' +
                '</div>' +
                (astro.bio ? '<p style="font-size:14px; color:#334155; line-height:1.55;">' + escapeText(astro.bio) + '</p>' : '') +
                '<div class="niyati-dir-pricing" style="margin:12px 0;">' +
                    '<span>💬 Chat: <strong>' + escapeText(astro.chat_credits_cost) + ' Cr</strong></span>' +
                    '<span>🎙️ Voice: <strong>' + escapeText(astro.voice_credits_cost) + ' Cr</strong></span>' +
                    '<span>🔊 Read Aloud: <strong>' + escapeText(astro.tts_read_credits_cost) + ' Cr</strong></span>' +
                    '<span>✨ Deep-Dive: <strong>' + escapeText(astro.elaborate_credits_cost) + ' Cr</strong></span>' +
                '</div>' +
                '<h4 style="margin:14px 0 6px 0; color:#7A1F3D;">Seeker Testimonials</h4>' +
                '<div class="niyati-dir-modal-reviews">' + reviewsHtml + '</div>' +
                '<button type="button" id="niyati-modal-start-chat" class="niyati-dir-btn-chat" style="width:100%;">Consult ' + escapeText(astro.name) + ' Now →</button>';

            var startBtn = document.getElementById('niyati-modal-start-chat');
            if (startBtn) {
                startBtn.addEventListener('click', function () {
                    closeProfileModal();
                    if (typeof window.openNiyatiChatWithAstrologer === 'function') {
                        window.openNiyatiChatWithAstrologer(astro.id);
                    }
                });
            }

            modal.classList.add('active');
        }
    });
})();
