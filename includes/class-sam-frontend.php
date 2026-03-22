<?php
defined( 'ABSPATH' ) || exit;

/**
 * フロントエンド：ショートコード・広告出力（AdRotate準拠版）
 *
 * bannercode + %asset% / %id% / %title% / %random% プレースホルダ方式
 *
 * ショートコード:
 *   [sam_ad id="1"]          – 個別広告
 *   [sam_group id="1"]       – グループ
 *   [adrotate banner="1"]    – AdRotate互換エイリアス
 *   [adrotate group="1"]     – AdRotate互換エイリアス
 */
class SAM_Frontend {

    public function __construct() {
        add_shortcode( 'sam_ad',    [ $this, 'shortcode_ad' ] );
        add_shortcode( 'sam_group', [ $this, 'shortcode_group' ] );
        // AdRotate 互換エイリアス（既存サイトからの移行用）
        add_shortcode( 'adrotate',  [ $this, 'shortcode_adrotate_compat' ] );

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
    }

    /* ── スクリプト登録 ── */
    public function enqueue_scripts() {
        wp_enqueue_script(
            'sam-tracker',
            SAM_URL . 'public/assets/tracker.js',
            [],
            SAM_VERSION,
            true
        );
        wp_localize_script( 'sam-tracker', 'samTracker', [
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'sam_track' ),
        ] );
    }

    /* ── [sam_ad id="X"] ── */
    public function shortcode_ad( $atts ) {
        $atts = shortcode_atts( [ 'id' => 0 ], $atts, 'sam_ad' );
        return $this->output_ad( absint( $atts['id'] ), 0 );
    }

    /* ── [sam_group id="X"] ── */
    public function shortcode_group( $atts ) {
        $atts  = shortcode_atts( [ 'id' => 0 ], $atts, 'sam_group' );
        return $this->output_group( absint( $atts['id'] ) );
    }

    /* ── [adrotate banner="X" / group="X"] 互換 ── */
    public function shortcode_adrotate_compat( $atts ) {
        $atts = shortcode_atts( [ 'banner' => 0, 'group' => 0 ], $atts, 'adrotate' );
        if ( $atts['banner'] > 0 ) return $this->output_ad( absint( $atts['banner'] ), 0 );
        if ( $atts['group']  > 0 ) return $this->output_group( absint( $atts['group'] ) );
        return '';
    }

    /* ════════════════════════════════════════
       広告出力コア
    ════════════════════════════════════════ */

    /** 個別広告を出力 */
    public function output_ad( $ad_id, $group_id = 0 ) {
        if ( ! $ad_id ) return '';

        $ad = SAM_DB::get_ad( $ad_id );
        if ( ! $ad ) return '';

        // ステータス・期間チェック
        $today = current_time( 'Y-m-d' );
        if ( $ad->status !== 'active' )                    return '';
        if ( $ad->start_date && $ad->start_date > $today ) return '';
        if ( $ad->end_date   && $ad->end_date   < $today ) return '';

        // PHPインプレッション計測（tracker=Y or I のとき）
        if ( $ad->tracker === 'Y' || $ad->tracker === 'I' ) {
            SAM_DB::log_impression( $ad_id, $group_id );
        }

        return $this->render_ad( $ad, $group_id );
    }

    /** グループから広告を選択して出力 */
    public function output_group( $group_id ) {
        if ( ! $group_id ) return '';

        $group = SAM_DB::get_group( $group_id );
        if ( ! $group ) return '';

        $ads = SAM_DB::get_group_ads( $group_id );
        if ( empty( $ads ) ) return '';

        // sequential は JS（localStorage）で処理
        if ( $group->display_type === 'sequential' ) {
            return $this->render_sequential( $group_id, $ads );
        }

        $ad = $this->select_ad( $ads, $group->display_type );
        if ( ! $ad ) return '';

        if ( $ad->tracker === 'Y' || $ad->tracker === 'I' ) {
            SAM_DB::log_impression( $ad->id, $group_id );
        }

        return $this->render_ad( $ad, $group_id );
    }

    /* ── 表示アルゴリズム ── */
    private function select_ad( $ads, $display_type ) {
        if ( empty( $ads ) ) return null;

        if ( $display_type === 'weighted' ) {
            $total = array_sum( array_column( $ads, 'weight' ) );
            if ( $total <= 0 ) return $ads[ array_rand( $ads ) ];

            $rand = mt_rand( 1, $total );
            $cum  = 0;
            foreach ( $ads as $ad ) {
                $cum += $ad->weight;
                if ( $rand <= $cum ) return $ad;
            }
            return $ads[0];
        }

        // random（デフォルト）
        return $ads[ array_rand( $ads ) ];
    }

    /* ── sequential: 全広告をJSONで埋め込みJSに委譲 ── */
    private function render_sequential( $group_id, $ads ) {
        $items = [];
        foreach ( $ads as $ad ) {
            $items[] = [
                'ad_id'    => (int) $ad->id,
                'group_id' => (int) $group_id,
                'tracker'  => $ad->tracker,
                'html'     => $this->render_ad( $ad, $group_id, false ),
            ];
        }
        return sprintf(
            '<div class="sam-sequential" data-group-id="%d" data-ads="%s"></div>',
            (int) $group_id,
            esc_attr( wp_json_encode( $items ) )
        );
    }

    /* ════════════════════════════════════════
       HTML生成（bannercode + プレースホルダ置換）
    ════════════════════════════════════════ */

    /**
     * @param object $ad
     * @param int    $group_id
     * @param bool   $with_tracking  data-track属性を付与するか
     */
    public function render_ad( $ad, $group_id = 0, $with_tracking = true ) {
        $bannercode = $ad->bannercode;

        // bannercodeが空なら画像+リンクのデフォルトテンプレートを生成
        if ( empty( trim( $bannercode ) ) ) {
            if ( empty( $ad->image_url ) ) return '';
            $alt        = esc_attr( $ad->alt_text ?? $ad->title );
            $bannercode = sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer"><img src="%%asset%%" alt="%s" /></a>',
                esc_url( $ad->link_url ?? '#' ),
                $alt
            );
        }

        // プレースホルダ置換
        $bannercode = wp_unslash( $bannercode );
        $bannercode = str_replace( '%asset%',  esc_url( $ad->image_url ),          $bannercode );
        $bannercode = str_replace( '%id%',     (int) $ad->id,                      $bannercode );
        $bannercode = str_replace( '%title%',  esc_html( $ad->title ),             $bannercode );
        $bannercode = str_replace( '%random%', mt_rand( 100000, 999999 ),          $bannercode );

        // クリック計測用 data-track を <a> タグに付与（tracker=Y or C）
        if ( $with_tracking && ( $ad->tracker === 'Y' || $ad->tracker === 'C' ) ) {
            $track_data = base64_encode( $ad->id . ',' . $group_id );
            // <a> タグに data-sam-track を付与（JSがクリックをフック）
            $bannercode = preg_replace_callback(
                '/<a\s/i',
                function ( $m ) use ( $track_data ) {
                    return '<a data-sam-click="' . esc_attr( $track_data ) . '" ';
                },
                $bannercode
            );
        }

        $track_attr   = $with_tracking ? ' data-track="1"' : '';
        $gid_attr     = $group_id ? ' data-group-id="' . (int) $group_id . '"' : '';

        return sprintf(
            '<div class="sam-ad"%s data-ad-id="%d"%s>%s</div>',
            $track_attr,
            (int) $ad->id,
            $gid_attr,
            $bannercode
        );
    }
}
