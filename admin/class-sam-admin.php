<?php
defined( 'ABSPATH' ) || exit;

/**
 * 管理画面（AdRotate準拠版）
 * bannercode + %asset% 方式 / ライブプレビュー / tracker 設定
 */
class SAM_Admin {

    public function __construct() {
        add_action( 'admin_menu',               [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts',    [ $this, 'enqueue_assets' ] );
        add_action( 'admin_post_sam_save_ad',      [ $this, 'handle_save_ad' ] );
        add_action( 'admin_post_sam_delete_ad',    [ $this, 'handle_delete_ad' ] );
        add_action( 'admin_post_sam_save_group',   [ $this, 'handle_save_group' ] );
        add_action( 'admin_post_sam_delete_group', [ $this, 'handle_delete_group' ] );
    }

    /* ────────────────────────────────────────
       メニュー
    ──────────────────────────────────────── */
    public function add_menu() {
        add_menu_page( 'Smart Ad Manager', 'Ad Manager', 'manage_options',
            'smart-ad-manager', [ $this, 'page_dashboard' ], 'dashicons-megaphone', 58 );

        add_submenu_page( 'smart-ad-manager', 'ダッシュボード', 'ダッシュボード',
            'manage_options', 'smart-ad-manager',   [ $this, 'page_dashboard' ] );
        add_submenu_page( 'smart-ad-manager', '広告一覧', '広告一覧',
            'manage_options', 'sam-ads',             [ $this, 'page_ads' ] );
        add_submenu_page( 'smart-ad-manager', '広告グループ', 'グループ',
            'manage_options', 'sam-groups',          [ $this, 'page_groups' ] );
        add_submenu_page( 'smart-ad-manager', '統計', '統計',
            'manage_options', 'sam-statistics',      [ $this, 'page_statistics' ] );
        // 隠しページ
        add_submenu_page( null, '広告編集',     '', 'manage_options', 'sam-ad-edit',    [ $this, 'page_ad_edit' ] );
        add_submenu_page( null, 'グループ編集', '', 'manage_options', 'sam-group-edit', [ $this, 'page_group_edit' ] );
    }

    /* ────────────────────────────────────────
       アセット
    ──────────────────────────────────────── */
    public function enqueue_assets( $hook ) {
        $pages = [
            'toplevel_page_smart-ad-manager',
            'ad-manager_page_sam-ads',
            'ad-manager_page_sam-groups',
            'ad-manager_page_sam-statistics',
            'admin_page_sam-ad-edit',
            'admin_page_sam-group-edit',
        ];
        if ( ! in_array( $hook, $pages, true ) ) return;

        wp_enqueue_media();
        wp_enqueue_style(  'sam-admin', SAM_URL . 'admin/assets/admin.css', [], SAM_VERSION );
        wp_enqueue_script( 'sam-admin', SAM_URL . 'admin/assets/admin.js',
            [ 'jquery', 'jquery-ui-sortable' ], SAM_VERSION, true );

        wp_localize_script( 'sam-admin', 'samAdmin', [
            'ad_id'     => absint( $_GET['id'] ?? 0 ),
            'ajaxurl'   => admin_url( 'admin-ajax.php' ),
        ] );

        if ( in_array( $hook, [ 'toplevel_page_smart-ad-manager', 'ad-manager_page_sam-statistics', 'admin_page_sam-ad-edit' ], true ) ) {
            wp_enqueue_script( 'chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js', [], '4.4.0', true );
        }
    }

    /* ════════════════════════════════════════
       ダッシュボード
    ════════════════════════════════════════ */
    public function page_dashboard() {
        $kpi   = SAM_DB::get_kpi( 7 );
        $daily = SAM_DB::get_daily_totals( 14 );
        $top   = SAM_DB::get_summary( 7 );

        $imp = (int) $kpi->impressions;
        $clk = (int) $kpi->clicks;
        $ctr = $imp > 0 ? round( $clk / $imp * 100, 2 ) : 0;

        $labels = []; $imps = []; $clks = [];
        foreach ( $daily as $row ) {
            $labels[] = $row->stat_date;
            $imps[]   = (int) $row->impressions;
            $clks[]   = (int) $row->clicks;
        }
        ?>
        <div class="wrap sam-wrap">
            <h1>📊 Smart Ad Manager</h1>

            <div class="sam-kpi-grid">
                <?php $this->kpi_card( '過去7日 インプレッション', number_format($imp), 'sam-blue' ); ?>
                <?php $this->kpi_card( '過去7日 クリック数',       number_format($clk), 'sam-green' ); ?>
                <?php $this->kpi_card( 'CTR（過去7日）',           $ctr.'%',            'sam-orange' ); ?>
                <?php $this->kpi_card( '登録広告数',               SAM_DB::count_ads(), 'sam-purple' ); ?>
                <?php $this->kpi_card( 'グループ数',               count(SAM_DB::get_groups()), 'sam-gray' ); ?>
            </div>

            <div class="sam-card">
                <h2>インプレッション / クリック推移（過去14日）</h2>
                <canvas id="sam-chart-main" height="80"></canvas>
            </div>

            <div class="sam-card">
                <h2>広告パフォーマンス（過去7日）</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr>
                        <th>広告</th><th>ステータス</th>
                        <th>インプレッション</th><th>クリック</th><th>CTR</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $top as $row ) :
                        $r_imp = (int) $row->total_impressions;
                        $r_clk = (int) $row->total_clicks;
                        $r_ctr = $r_imp > 0 ? round( $r_clk / $r_imp * 100, 2 ) : 0;
                        $edit  = admin_url('admin.php?page=sam-ad-edit&id='.$row->id);
                    ?>
                        <tr>
                            <td>
                                <?php if ($row->image_url): ?>
                                    <img src="<?php echo esc_url($row->image_url); ?>"
                                         style="height:28px;width:auto;vertical-align:middle;margin-right:6px;">
                                <?php endif; ?>
                                <a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($row->title); ?></a>
                            </td>
                            <td><?php echo $this->status_badge($row->status); ?></td>
                            <td><?php echo number_format($r_imp); ?></td>
                            <td><?php echo number_format($r_clk); ?></td>
                            <td><?php echo $r_ctr; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var ctx = document.getElementById('sam-chart-main');
            if (!ctx) return;
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?php echo wp_json_encode($labels); ?>,
                    datasets: [
                        { label: 'インプレッション', data: <?php echo wp_json_encode($imps); ?>,
                          borderColor: '#2271b1', backgroundColor: 'rgba(34,113,177,0.1)', tension: 0.3, fill: true },
                        { label: 'クリック', data: <?php echo wp_json_encode($clks); ?>,
                          borderColor: '#00a32a', backgroundColor: 'rgba(0,163,42,0.1)',  tension: 0.3, fill: true }
                    ]
                },
                options: { responsive: true, plugins: { legend: { position: 'top' } } }
            });
        });
        </script>
        <?php
    }

    /* ════════════════════════════════════════
       広告一覧
    ════════════════════════════════════════ */
    public function page_ads() {
        $ads     = SAM_DB::get_ads();
        $summary = SAM_DB::get_summary( 7 );
        $stat_map = [];
        foreach ( $summary as $s ) $stat_map[$s->id] = $s;

        $tracker_labels = [ 'Y' => '両方', 'C' => 'クリックのみ', 'I' => 'IMPのみ', 'N' => 'なし' ];
        ?>
        <div class="wrap sam-wrap">
            <h1 class="wp-heading-inline">広告一覧</h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=sam-ad-edit')); ?>" class="page-title-action">+ 新規広告を追加</a>
            <?php $this->notice(); ?>

            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th style="width:70px">画像</th>
                    <th>タイトル</th>
                    <th>ステータス</th>
                    <th>計測</th>
                    <th>重み</th>
                    <th>IMP(7d)</th>
                    <th>CL(7d)</th>
                    <th>CTR</th>
                    <th>ショートコード</th>
                    <th>操作</th>
                </tr></thead>
                <tbody>
                <?php if ( empty($ads) ) : ?>
                    <tr><td colspan="10" style="text-align:center;padding:20px;">広告がありません。まず広告を追加してください。</td></tr>
                <?php endif; ?>
                <?php foreach ( $ads as $ad ) :
                    $s   = $stat_map[$ad->id] ?? null;
                    $imp = $s ? (int)$s->total_impressions : 0;
                    $clk = $s ? (int)$s->total_clicks      : 0;
                    $ctr = $imp > 0 ? round($clk/$imp*100,2) : 0;
                    $edit = admin_url('admin.php?page=sam-ad-edit&id='.$ad->id);
                    $del  = wp_nonce_url(admin_url('admin-post.php?action=sam_delete_ad&id='.$ad->id), 'sam_delete_ad_'.$ad->id);
                ?>
                <tr>
                    <td>
                        <?php if ($ad->image_url): ?>
                            <img src="<?php echo esc_url($ad->image_url); ?>" style="width:64px;height:36px;object-fit:cover;border-radius:2px;">
                        <?php else: ?><span style="color:#aaa">–</span><?php endif; ?>
                    </td>
                    <td><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($ad->title); ?></a></td>
                    <td><?php echo $this->status_badge($ad->status); ?></td>
                    <td><span class="sam-tracker-badge sam-tracker-<?php echo esc_attr($ad->tracker); ?>"><?php echo $tracker_labels[$ad->tracker] ?? '–'; ?></span></td>
                    <td><?php echo (int)$ad->weight; ?></td>
                    <td><?php echo number_format($imp); ?></td>
                    <td><?php echo number_format($clk); ?></td>
                    <td><?php echo $ctr; ?>%</td>
                    <td><code>[sam_ad id="<?php echo $ad->id; ?>"]</code></td>
                    <td>
                        <a href="<?php echo esc_url($edit); ?>" class="button button-small">編集</a>
                        <a href="<?php echo esc_url($del); ?>" class="button button-small sam-delete-btn"
                           data-confirm="「<?php echo esc_attr($ad->title); ?>」を削除しますか？">削除</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /* ════════════════════════════════════════
       広告編集（bannercodeメイン + ライブプレビュー）
    ════════════════════════════════════════ */
    public function page_ad_edit() {
        $id  = absint( $_GET['id'] ?? 0 );
        $ad  = $id ? SAM_DB::get_ad( $id ) : null;
        $new = ! $ad;

        $title      = $ad->title      ?? '';
        $bannercode = $ad->bannercode ?? '';
        $image_id   = $ad->image_id   ?? 0;
        $image_url  = $ad->image_url  ?? '';
        $tracker    = $ad->tracker    ?? 'N';
        $status     = $ad->status     ?? 'active';
        $weight     = $ad->weight     ?? 6;
        $start_date = $ad->start_date ?? '';
        $end_date   = $ad->end_date   ?? '';
        ?>
        <div class="wrap sam-wrap">
            <h1><?php echo $new ? '広告を新規追加' : '広告を編集'; ?></h1>
            <?php $this->notice(); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('sam_save_ad','sam_nonce'); ?>
                <input type="hidden" name="action" value="sam_save_ad">
                <?php if ($id): ?><input type="hidden" name="id" value="<?php echo $id; ?>"><?php endif; ?>

                <div class="sam-edit-grid">
                    <!-- 左カラム（メイン） -->
                    <div class="sam-edit-main">

                        <div class="sam-card">
                            <h2>広告名</h2>
                            <input type="text" name="title" id="sam-title" value="<?php echo esc_attr($title); ?>"
                                   class="widefat" required placeholder="管理用タイトル（広告主名・サイズなど）">
                        </div>

                        <div class="sam-card">
                            <h2>AdCode <span class="required">*</span></h2>
                            <p class="description">HTMLコードを直接入力。画像は <code>%asset%</code> で参照できます。</p>
                            <textarea id="sam-bannercode" name="bannercode" rows="8" class="widefat"
                                      placeholder="例: &lt;a href=&quot;https://example.com&quot;&gt;&lt;img src=&quot;%asset%&quot; /&gt;&lt;/a&gt;"><?php echo esc_textarea($bannercode); ?></textarea>

                            <p class="description" style="margin-top:8px;">
                                <strong>タグをクリックして挿入:</strong>
                                <?php
                                $tags = [
                                    '%asset%'  => '画像URL（下で選択した画像）',
                                    '%id%'     => '広告ID',
                                    '%title%'  => '広告名',
                                    '%random%' => 'ランダム数値（キャッシュバスティング用）',
                                ];
                                foreach ($tags as $tag => $desc): ?>
                                    <a href="#" class="sam-insert-tag button button-small"
                                       data-tag="<?php echo esc_attr($tag); ?>"
                                       title="<?php echo esc_attr($desc); ?>"><?php echo esc_html($tag); ?></a>
                                <?php endforeach; ?>
                            </p>

                            <p class="description"><strong>テンプレート例:</strong>
                                <a href="#" class="sam-set-template"
                                   data-tpl='&lt;a href="https://example.com" target="_blank"&gt;&lt;img src="%asset%" alt="%title%" /&gt;&lt;/a&gt;'>
                                    画像バナー（基本）</a> |
                                <a href="#" class="sam-set-template"
                                   data-tpl='&lt;a href="https://example.com" target="_blank" rel="nofollow"&gt;&lt;img src="%asset%" alt="%title%" /&gt;&lt;/a&gt;'>
                                    nofollow付き</a> |
                                <a href="#" class="sam-set-template"
                                   data-tpl='&lt;iframe src="https://example.com" width="300" height="250" frameborder="0" style="border:none;"&gt;&lt;/iframe&gt;'>
                                    iframeバナー</a>
                            </p>
                        </div>

                        <div class="sam-card">
                            <h2>プレビュー</h2>
                            <div id="sam-preview" class="sam-preview-box">
                                <em style="color:#aaa;">AdCodeを入力するとここにプレビューが表示されます</em>
                            </div>
                            <p class="description">※テーマのCSSは反映されません。参考表示です。</p>
                        </div>

                        <div class="sam-card">
                            <h2>バナーアセット（画像）</h2>
                            <p class="description">AdCodeの <code>%asset%</code> に差し込む画像を選択してください。</p>

                            <div id="sam-image-preview">
                                <?php if ($image_url): ?>
                                    <img src="<?php echo esc_url($image_url); ?>" style="max-width:300px;max-height:180px;object-fit:contain;">
                                <?php endif; ?>
                            </div>

                            <input type="hidden" name="image_id"  id="sam-image-id"  value="<?php echo (int)$image_id; ?>">
                            <input type="hidden" name="image_url" id="sam-image-url" value="<?php echo esc_attr($image_url); ?>">

                            <p>
                                <button type="button" class="button" id="sam-upload-btn">📁 メディアから選択</button>
                                <?php if ($image_url): ?>
                                    <button type="button" class="button" id="sam-remove-image-btn">✕ 削除</button>
                                <?php endif; ?>
                                <span id="sam-image-url-display" style="margin-left:8px;color:#666;font-size:12px;"><?php echo esc_html($image_url); ?></span>
                            </p>

                            <p class="description">
                                または直接URLを入力:
                                <input type="url" id="sam-image-url-input" placeholder="https://"
                                       value="<?php echo esc_attr($image_url); ?>" style="width:60%;vertical-align:middle;">
                                <button type="button" class="button button-small" id="sam-apply-url">適用</button>
                            </p>
                        </div>

                    </div><!-- .sam-edit-main -->

                    <!-- 右カラム（設定） -->
                    <div class="sam-edit-side">
                        <div class="sam-card">
                            <h2>ステータス</h2>
                            <label><input type="radio" name="status" value="active"   <?php checked($status,'active'); ?>> 有効</label><br>
                            <label><input type="radio" name="status" value="inactive" <?php checked($status,'inactive'); ?>> 無効</label>
                        </div>

                        <div class="sam-card">
                            <h2>統計 / 計測</h2>
                            <label><input type="checkbox" name="tracker_clicks"       value="1" <?php checked(in_array($tracker,['Y','C'],true)); ?>> クリックをカウント</label><br>
                            <label><input type="checkbox" name="tracker_impressions"  value="1" <?php checked(in_array($tracker,['Y','I'],true)); ?>> インプレッションをカウント</label>
                            <p class="description" style="margin-top:6px;">JavaScriptタグ（AdSense等）はクリック計測不可。インプレッションは計測できます。</p>
                            <input type="hidden" name="tracker" id="sam-tracker-value" value="<?php echo esc_attr($tracker); ?>">
                        </div>

                        <div class="sam-card">
                            <h2>重み（1〜10）</h2>
                            <input type="number" name="weight" value="<?php echo (int)$weight; ?>"
                                   min="1" max="10" style="width:70px;">
                            <p class="description">重み付きグループで使用。大きいほど表示頻度が高い。</p>
                        </div>

                        <div class="sam-card">
                            <h2>掲載期間（任意）</h2>
                            <p><label>開始日<br><input type="date" name="start_date" value="<?php echo esc_attr($start_date); ?>"></label></p>
                            <p><label>終了日<br><input type="date" name="end_date"   value="<?php echo esc_attr($end_date); ?>"></label></p>
                            <p class="description">空白で無期限。終了日を過ぎると自動的に非表示になります。</p>
                        </div>

                        <?php if ($id): ?>
                        <div class="sam-card">
                            <h2>ショートコード</h2>
                            <p><code>[sam_ad id="<?php echo $id; ?>"]</code>
                               <button type="button" class="button button-small sam-copy-btn"
                                       data-copy='[sam_ad id="<?php echo $id; ?>"]'>コピー</button></p>
                            <p style="font-size:11px;color:#888;">PHPから: <code>&lt;?php echo do_shortcode('[sam_ad id="<?php echo $id; ?>"]'); ?&gt;</code></p>
                        </div>
                        <?php endif; ?>

                        <div class="sam-card">
                            <button type="submit" class="button button-primary button-large" style="width:100%">
                                💾 <?php echo $new ? '広告を追加' : '変更を保存'; ?>
                            </button>
                            <p style="text-align:center;margin-top:8px;">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=sam-ads')); ?>">← 一覧に戻る</a>
                            </p>
                        </div>
                    </div><!-- .sam-edit-side -->
                </div><!-- .sam-edit-grid -->
            </form>

            <?php if ($id): ?>
            <?php
            $stats  = SAM_DB::get_ad_stats( $id, 30 );
            $labels = []; $imps = []; $clks = [];
            foreach ($stats as $row) {
                $labels[] = $row->stat_date;
                $imps[]   = (int)$row->impressions;
                $clks[]   = (int)$row->clicks;
            }
            ?>
            <div class="sam-card" style="margin-top:20px">
                <h2>この広告の統計（過去30日）</h2>
                <canvas id="sam-chart-ad" height="80"></canvas>
            </div>
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                var ctx = document.getElementById('sam-chart-ad');
                if (!ctx) return;
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: <?php echo wp_json_encode($labels); ?>,
                        datasets: [
                            { label: 'インプレッション', data: <?php echo wp_json_encode($imps); ?>, backgroundColor: 'rgba(34,113,177,0.65)' },
                            { label: 'クリック',         data: <?php echo wp_json_encode($clks); ?>, backgroundColor: 'rgba(0,163,42,0.65)' }
                        ]
                    },
                    options: { responsive: true, plugins: { legend: { position: 'top' } } }
                });
            });
            </script>
            <?php endif; ?>
        </div>
        <?php
    }

    /* ════════════════════════════════════════
       グループ一覧
    ════════════════════════════════════════ */
    public function page_groups() {
        $groups      = SAM_DB::get_groups();
        $type_labels = [ 'random' => 'ランダム', 'sequential' => '順番', 'weighted' => '重み付き' ];
        ?>
        <div class="wrap sam-wrap">
            <h1 class="wp-heading-inline">広告グループ</h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=sam-group-edit')); ?>" class="page-title-action">+ 新規グループを追加</a>
            <?php $this->notice(); ?>

            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th>グループ名</th><th>表示タイプ</th><th>広告数</th><th>ショートコード</th><th>操作</th>
                </tr></thead>
                <tbody>
                <?php if (empty($groups)): ?>
                    <tr><td colspan="5" style="text-align:center;padding:20px;">グループがありません。</td></tr>
                <?php endif; ?>
                <?php foreach ($groups as $g):
                    $cnt  = count(SAM_DB::get_group_ad_ids($g->id));
                    $edit = admin_url('admin.php?page=sam-group-edit&id='.$g->id);
                    $del  = wp_nonce_url(admin_url('admin-post.php?action=sam_delete_group&id='.$g->id), 'sam_delete_group_'.$g->id);
                ?>
                <tr>
                    <td><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($g->name); ?></a></td>
                    <td><?php echo esc_html($type_labels[$g->display_type] ?? $g->display_type); ?></td>
                    <td><?php echo $cnt; ?> 件</td>
                    <td><code>[sam_group id="<?php echo $g->id; ?>"]</code></td>
                    <td>
                        <a href="<?php echo esc_url($edit); ?>" class="button button-small">編集</a>
                        <a href="<?php echo esc_url($del); ?>" class="button button-small sam-delete-btn"
                           data-confirm="「<?php echo esc_attr($g->name); ?>」を削除しますか？">削除</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /* ════════════════════════════════════════
       グループ編集
    ════════════════════════════════════════ */
    public function page_group_edit() {
        $id    = absint($_GET['id'] ?? 0);
        $group = $id ? SAM_DB::get_group($id) : null;
        $new   = !$group;

        $name         = $group->name         ?? '';
        $display_type = $group->display_type ?? 'random';
        $group_ad_ids = $id ? SAM_DB::get_group_ad_ids($id) : [];
        $all_ads      = SAM_DB::get_ads(['status' => 'active']);
        ?>
        <div class="wrap sam-wrap">
            <h1><?php echo $new ? 'グループを新規追加' : 'グループを編集'; ?></h1>
            <?php $this->notice(); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('sam_save_group','sam_nonce'); ?>
                <input type="hidden" name="action" value="sam_save_group">
                <?php if ($id): ?><input type="hidden" name="id" value="<?php echo $id; ?>"><?php endif; ?>

                <div class="sam-edit-grid">
                    <div class="sam-edit-main">
                        <div class="sam-card">
                            <h2>グループ設定</h2>
                            <table class="form-table">
                                <tr>
                                    <th>グループ名 <span class="required">*</span></th>
                                    <td><input type="text" name="name" class="regular-text" required
                                               value="<?php echo esc_attr($name); ?>"
                                               placeholder="例: サイドバー右、記事下バナーなど"></td>
                                </tr>
                                <tr>
                                    <th>表示タイプ</th>
                                    <td>
                                        <label><input type="radio" name="display_type" value="random"     <?php checked($display_type,'random'); ?>> <strong>ランダム</strong> — 毎回ランダムに1件表示</label><br>
                                        <label><input type="radio" name="display_type" value="sequential" <?php checked($display_type,'sequential'); ?>> <strong>順番</strong> — 訪問ごとに順番に切り替え（localStorage使用）</label><br>
                                        <label><input type="radio" name="display_type" value="weighted"   <?php checked($display_type,'weighted'); ?>> <strong>重み付き</strong> — 広告の重みに比例してランダム表示</label>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="sam-card">
                            <h2>含める広告</h2>
                            <p class="description">ドラッグで並び替え可能（順番表示タイプで有効）</p>
                            <?php if (empty($all_ads)): ?>
                                <p>有効な広告がありません。先に広告を追加してください。</p>
                            <?php else: ?>
                            <ul id="sam-sortable-ads" class="sam-sortable">
                                <?php
                                // グループ内の広告を先頭に
                                $ordered = [];
                                foreach ($group_ad_ids as $aid) {
                                    foreach ($all_ads as $a) {
                                        if ($a->id == $aid) { $ordered[] = $a; break; }
                                    }
                                }
                                foreach ($all_ads as $a) {
                                    if (!in_array((string)$a->id, array_map('strval', $group_ad_ids), true)) {
                                        $ordered[] = $a;
                                    }
                                }
                                foreach ($ordered as $a):
                                    $checked = in_array((string)$a->id, array_map('strval', $group_ad_ids), true);
                                ?>
                                <li class="sam-sortable-item" data-id="<?php echo $a->id; ?>">
                                    <span class="dashicons dashicons-menu sam-handle"></span>
                                    <label>
                                        <input type="checkbox" name="ad_ids[]" value="<?php echo $a->id; ?>" <?php checked($checked); ?>>
                                        <?php if ($a->image_url): ?>
                                            <img src="<?php echo esc_url($a->image_url); ?>"
                                                 style="height:28px;width:auto;vertical-align:middle;">
                                        <?php endif; ?>
                                        <?php echo esc_html($a->title); ?>
                                        <small style="color:#999;">(重み:<?php echo $a->weight; ?>)</small>
                                    </label>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="sam-edit-side">
                        <?php if ($id): ?>
                        <div class="sam-card">
                            <h2>ショートコード</h2>
                            <p><code>[sam_group id="<?php echo $id; ?>"]</code>
                               <button type="button" class="button button-small sam-copy-btn"
                                       data-copy='[sam_group id="<?php echo $id; ?>"]'>コピー</button></p>
                            <p style="font-size:11px;color:#888;">AdRotate互換: <code>[adrotate group="<?php echo $id; ?>"]</code></p>
                        </div>
                        <?php endif; ?>
                        <div class="sam-card">
                            <button type="submit" class="button button-primary button-large" style="width:100%">
                                💾 <?php echo $new ? 'グループを作成' : '変更を保存'; ?>
                            </button>
                            <p style="text-align:center;margin-top:8px;">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=sam-groups')); ?>">← 一覧に戻る</a>
                            </p>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }

    /* ════════════════════════════════════════
       統計
    ════════════════════════════════════════ */
    public function page_statistics() {
        $days    = absint($_GET['days'] ?? 30);
        $days    = in_array($days, [7,14,30,90], true) ? $days : 30;
        $daily   = SAM_DB::get_daily_totals($days);
        $summary = SAM_DB::get_summary($days);

        $labels = []; $imps = []; $clks = [];
        foreach ($daily as $row) {
            $labels[] = $row->stat_date;
            $imps[]   = (int)$row->impressions;
            $clks[]   = (int)$row->clicks;
        }
        ?>
        <div class="wrap sam-wrap">
            <h1>📈 統計</h1>

            <div class="sam-period-selector">
                <?php foreach ([7=>'過去7日',14=>'過去14日',30=>'過去30日',90=>'過去90日'] as $d=>$label):
                    $url = admin_url('admin.php?page=sam-statistics&days='.$d);
                ?>
                    <a href="<?php echo esc_url($url); ?>"
                       class="button <?php echo $days===$d ? 'button-primary' : ''; ?>"><?php echo $label; ?></a>
                <?php endforeach; ?>
            </div>

            <div class="sam-card">
                <h2>日別推移（過去 <?php echo $days; ?> 日）</h2>
                <canvas id="sam-chart-stats" height="80"></canvas>
            </div>

            <div class="sam-card">
                <h2>広告別集計</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr>
                        <th>広告名</th><th>インプレッション</th><th>クリック</th><th>CTR</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($summary as $row):
                        $imp = (int)$row->total_impressions;
                        $clk = (int)$row->total_clicks;
                        $ctr = $imp > 0 ? round($clk/$imp*100,2) : 0;
                    ?>
                        <tr>
                            <td><?php echo esc_html($row->title); ?></td>
                            <td><?php echo number_format($imp); ?></td>
                            <td><?php echo number_format($clk); ?></td>
                            <td><?php echo $ctr; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var ctx = document.getElementById('sam-chart-stats');
            if (!ctx) return;
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: <?php echo wp_json_encode($labels); ?>,
                    datasets: [
                        { label: 'インプレッション', data: <?php echo wp_json_encode($imps); ?>, backgroundColor: 'rgba(34,113,177,0.7)', yAxisID:'y' },
                        { label: 'クリック', data: <?php echo wp_json_encode($clks); ?>, backgroundColor: 'rgba(0,163,42,0.7)', type:'line', tension:0.3, yAxisID:'y1' }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { position: 'top' } },
                    scales: {
                        y:  { type:'linear', position:'left',  title:{ display:true, text:'インプレッション' } },
                        y1: { type:'linear', position:'right', title:{ display:true, text:'クリック' }, grid:{ drawOnChartArea:false } }
                    }
                }
            });
        });
        </script>
        <?php
    }

    /* ════════════════════════════════════════
       POSTハンドラー
    ════════════════════════════════════════ */
    public function handle_save_ad() {
        check_admin_referer('sam_save_ad', 'sam_nonce');
        if (!current_user_can('manage_options')) wp_die('Unauthorized');

        // tracker フィールドをチェックボックスから組み立て
        $cl  = !empty($_POST['tracker_clicks']);
        $imp = !empty($_POST['tracker_impressions']);
        if ($cl && $imp)       $tracker = 'Y';
        elseif ($cl && !$imp)  $tracker = 'C';
        elseif (!$cl && $imp)  $tracker = 'I';
        else                   $tracker = 'N';

        $data = array_merge($_POST, ['tracker' => $tracker]);
        $id   = SAM_DB::save_ad($data);

        wp_safe_redirect(admin_url('admin.php?page=sam-ad-edit&id='.$id.'&updated=1'));
        exit;
    }

    public function handle_delete_ad() {
        $id = absint($_GET['id'] ?? 0);
        check_admin_referer('sam_delete_ad_'.$id);
        if (!current_user_can('manage_options')) wp_die('Unauthorized');

        SAM_DB::delete_ad($id);
        wp_safe_redirect(admin_url('admin.php?page=sam-ads&deleted=1'));
        exit;
    }

    public function handle_save_group() {
        check_admin_referer('sam_save_group', 'sam_nonce');
        if (!current_user_can('manage_options')) wp_die('Unauthorized');

        $group_id = SAM_DB::save_group([
            'id'           => absint($_POST['id'] ?? 0),
            'name'         => $_POST['name']         ?? '',
            'display_type' => $_POST['display_type'] ?? 'random',
            'ad_ids'       => $_POST['ad_ids']       ?? [],
        ]);

        wp_safe_redirect(admin_url('admin.php?page=sam-group-edit&id='.$group_id.'&updated=1'));
        exit;
    }

    public function handle_delete_group() {
        $id = absint($_GET['id'] ?? 0);
        check_admin_referer('sam_delete_group_'.$id);
        if (!current_user_can('manage_options')) wp_die('Unauthorized');

        SAM_DB::delete_group($id);
        wp_safe_redirect(admin_url('admin.php?page=sam-groups&deleted=1'));
        exit;
    }

    /* ════════════════════════════════════════
       ヘルパー
    ════════════════════════════════════════ */
    private function kpi_card($label, $value, $color='sam-blue') {
        echo '<div class="sam-kpi-card '.esc_attr($color).'">';
        echo '<div class="sam-kpi-value">'.esc_html($value).'</div>';
        echo '<div class="sam-kpi-label">'.esc_html($label).'</div>';
        echo '</div>';
    }

    private function status_badge($status) {
        $map = ['active' => ['有効','#00a32a'], 'inactive' => ['無効','#d63638']];
        $i   = $map[$status] ?? [$status, '#888'];
        return sprintf('<span style="background:%s;color:#fff;padding:2px 8px;border-radius:3px;font-size:11px;">%s</span>', $i[1], $i[0]);
    }

    private function notice() {
        if (!empty($_GET['updated'])) echo '<div class="notice notice-success is-dismissible"><p>✅ 保存しました。</p></div>';
        if (!empty($_GET['deleted'])) echo '<div class="notice notice-success is-dismissible"><p>🗑 削除しました。</p></div>';
    }
}
