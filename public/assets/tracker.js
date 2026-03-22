/**
 * Smart Ad Manager – フロントエンドトラッカー（AdRotate準拠版）
 *
 * ・インプレッション: IntersectionObserver でビューポートに入ったタイミングで計測
 * ・クリック:         data-sam-click="base64(ad_id,group_id)" を持つ <a> タグをフック
 * ・sequential グループ: localStorage で順序管理
 */
(function () {
    'use strict';

    var cfg     = window.samTracker || {};
    var ajaxurl = cfg.ajaxurl || '';
    var nonce   = cfg.nonce   || '';

    /* ── AJAXヘルパー ── */
    function postAjax(action, trackData) {
        if (!ajaxurl) return;
        var body = new URLSearchParams({ action: action, track: trackData, nonce: nonce });
        fetch(ajaxurl, { method: 'POST', body: body }).catch(function () {});
    }

    /* ── インプレッション計測 ── */
    function trackImpression(adId, groupId) {
        var data = btoa(adId + ',' + groupId);
        postAjax('sam_track_impression', data);
    }

    /* ── クリック計測 ── */
    function trackClick(trackData) {
        postAjax('sam_track_click', trackData);
    }

    /* ────────────────────────────────────────
       インプレッション: IntersectionObserver
    ──────────────────────────────────────── */
    function initImpressions() {
        var ads = document.querySelectorAll('.sam-ad[data-track="1"][data-ad-id]');
        if (!ads.length) return;

        if (!('IntersectionObserver' in window)) {
            // フォールバック: 即時計測
            ads.forEach(function (el) {
                trackImpression(el.dataset.adId, el.dataset.groupId || 0);
            });
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var el = entry.target;
                    trackImpression(el.dataset.adId, el.dataset.groupId || 0);
                    observer.unobserve(el); // 1ページ1回のみ
                }
            });
        }, { threshold: 0.5 });

        ads.forEach(function (el) { observer.observe(el); });
    }

    /* ────────────────────────────────────────
       クリック: data-sam-click 属性をフック
    ──────────────────────────────────────── */
    function initClicks() {
        document.addEventListener('click', function (e) {
            // data-sam-click を持つ <a> を探す
            var link = e.target.closest('a[data-sam-click]');
            if (!link) return;

            var trackData = link.getAttribute('data-sam-click');
            var href      = link.getAttribute('href');
            if (!href || href === '#') {
                trackClick(trackData);
                return;
            }

            e.preventDefault();

            var done = false;
            function openLink() {
                if (done) return;
                done = true;
                window.open(href, link.target || '_blank');
            }

            // クリック記録してからリンクを開く（最大400ms待機）
            fetch(ajaxurl, {
                method: 'POST',
                body: new URLSearchParams({ action: 'sam_track_click', track: trackData, nonce: nonce })
            }).then(openLink).catch(openLink);

            setTimeout(openLink, 400);
        });
    }

    /* ────────────────────────────────────────
       Sequential グループ表示（localStorage管理）
    ──────────────────────────────────────── */
    function initSequential() {
        var seqEls = document.querySelectorAll('.sam-sequential[data-group-id]');
        seqEls.forEach(function (el) {
            var groupId = el.dataset.groupId;
            var ads;
            try { ads = JSON.parse(decodeURIComponent(el.dataset.ads) || '[]'); }
            catch (err) {
                try { ads = JSON.parse(el.dataset.ads || '[]'); } catch(e) { return; }
            }
            if (!ads.length) return;

            var key = 'sam_seq_g' + groupId;
            var pos = parseInt(localStorage.getItem(key) || '0', 10);
            pos = pos % ads.length;

            var item = ads[pos];
            if (!item) return;

            localStorage.setItem(key, (pos + 1) % ads.length);

            // HTMLを注入
            el.innerHTML = item.html;

            // インプレッション計測（trackerがY or I のとき）
            if (item.tracker === 'Y' || item.tracker === 'I') {
                var adEl = el.querySelector('.sam-ad');
                if (adEl) {
                    if ('IntersectionObserver' in window) {
                        var obs = new IntersectionObserver(function (entries) {
                            entries.forEach(function (entry) {
                                if (entry.isIntersecting) {
                                    trackImpression(item.ad_id, item.group_id || 0);
                                    obs.unobserve(entry.target);
                                }
                            });
                        }, { threshold: 0.5 });
                        obs.observe(adEl);
                    } else {
                        trackImpression(item.ad_id, item.group_id || 0);
                    }
                }
            }
        });
    }

    /* ── 初期化 ── */
    function init() {
        initSequential(); // sequential は先に DOM を組み立て
        initImpressions();
        initClicks();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
