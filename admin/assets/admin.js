/* Smart Ad Manager – Admin JS（AdRotate準拠版） */
jQuery(function ($) {

    /* ─── メディアアップローダー ─── */
    var mediaUploader;

    $('#sam-upload-btn').on('click', function (e) {
        e.preventDefault();

        if (mediaUploader) {
            mediaUploader.open();
            return;
        }

        mediaUploader = wp.media({
            title:    '広告画像を選択',
            button:   { text: 'この画像を使用' },
            multiple: false,
            library:  { type: 'image' }
        });

        mediaUploader.on('select', function () {
            var att = mediaUploader.state().get('selection').first().toJSON();
            applyImage(att.id, att.url);
        });

        mediaUploader.open();
    });

    // URLを直接入力して適用
    $('#sam-apply-url').on('click', function () {
        var url = $('#sam-image-url-input').val().trim();
        if (url) applyImage(0, url);
    });

    function applyImage(id, url) {
        $('#sam-image-id').val(id);
        $('#sam-image-url').val(url);
        $('#sam-image-url-input').val(url);
        $('#sam-image-url-display').text(url);

        var $preview = $('#sam-image-preview');
        $preview.html('<img src="' + url + '" style="max-width:300px;max-height:180px;object-fit:contain;">');

        if (!$('#sam-remove-image-btn').length) {
            $('#sam-upload-btn').after(' <button type="button" class="button" id="sam-remove-image-btn">✕ 削除</button>');
        }

        // プレビューも更新
        updatePreview();
    }

    $(document).on('click', '#sam-remove-image-btn', function () {
        $('#sam-image-id').val('');
        $('#sam-image-url').val('');
        $('#sam-image-url-input').val('');
        $('#sam-image-url-display').text('');
        $('#sam-image-preview').html('');
        $(this).remove();
        updatePreview();
    });

    /* ─── ライブプレビュー（AdRotate方式） ─── */
    function updatePreview() {
        var code = $('#sam-bannercode').val();
        if (!code.trim()) {
            $('#sam-preview').html('<em style="color:#aaa;">AdCodeを入力するとここにプレビューが表示されます</em>');
            return;
        }

        // JS/インラインスクリプト・ins タグはプレビュー不可
        if (/<(ins|script)[^>]*>|onclick=|onload=/i.test(code)) {
            $('#sam-preview').html('<div style="background:#fff3cd;padding:10px;border-radius:4px;">⚠ JavaScriptを含む広告はプレビューできません。</div>');
            return;
        }

        var imageUrl = $('#sam-image-url').val();
        var title    = $('#sam-title').val() || '（タイトル）';
        var adId     = (typeof samAdmin !== 'undefined' && samAdmin.ad_id) ? samAdmin.ad_id : 0;
        var rand     = Math.floor(Math.random() * 900000 + 100000);

        code = code
            .replace(/%asset%/g,  imageUrl)
            .replace(/%id%/g,     adId)
            .replace(/%title%/g,  title)
            .replace(/%random%/g, rand);

        $('#sam-preview').html(code);
    }

    $('#sam-bannercode').on('input paste change', updatePreview);
    $('#sam-title').on('input', updatePreview);
    updatePreview(); // 初期表示

    /* ─── タグ挿入ボタン ─── */
    $(document).on('click', '.sam-insert-tag', function (e) {
        e.preventDefault();
        var tag = $(this).data('tag');
        insertAtCursor(document.getElementById('sam-bannercode'), tag);
        updatePreview();
    });

    /* ─── テンプレート適用 ─── */
    $(document).on('click', '.sam-set-template', function (e) {
        e.preventDefault();
        var tpl = $(this).data('tpl');
        // HTML エンティティをデコード
        var decoded = $('<textarea>').html(tpl).val();
        $('#sam-bannercode').val(decoded);
        updatePreview();
    });

    function insertAtCursor(el, text) {
        if (!el) return;
        var start = el.selectionStart;
        var end   = el.selectionEnd;
        var val   = el.value;
        el.value  = val.substring(0, start) + text + val.substring(end);
        el.selectionStart = el.selectionEnd = start + text.length;
        el.focus();
    }

    /* ─── tracker チェックボックス → hidden フィールドに反映 ─── */
    function updateTrackerValue() {
        var cl  = $('[name="tracker_clicks"]').is(':checked');
        var imp = $('[name="tracker_impressions"]').is(':checked');
        var val = 'N';
        if (cl && imp) val = 'Y';
        else if (cl)   val = 'C';
        else if (imp)  val = 'I';
        $('#sam-tracker-value').val(val);
    }
    $('[name="tracker_clicks"], [name="tracker_impressions"]').on('change', updateTrackerValue);

    /* ─── 削除確認 ─── */
    $(document).on('click', '.sam-delete-btn', function (e) {
        var msg = $(this).data('confirm') || 'この項目を削除しますか？';
        if (!confirm(msg)) e.preventDefault();
    });

    /* ─── ショートコードコピー ─── */
    $(document).on('click', '.sam-copy-btn', function () {
        var text = $(this).data('copy');
        var $btn = $(this);
        if (!text) return;

        function showFeedback() {
            var orig = $btn.text();
            $btn.text('✅ コピー完了').prop('disabled', true);
            setTimeout(function () { $btn.text(orig).prop('disabled', false); }, 1500);
        }

        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(showFeedback);
        } else {
            var $tmp = $('<textarea>').val(text).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            showFeedback();
        }
    });

    /* ─── ソータブル（グループ編集） ─── */
    if ($('#sam-sortable-ads').length) {
        $('#sam-sortable-ads').sortable({
            handle: '.sam-handle',
            axis:   'y',
            placeholder: 'sam-sortable-placeholder',
            forcePlaceholderSize: true
        });
    }

});
