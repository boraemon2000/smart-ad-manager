<?php
defined( 'ABSPATH' ) || exit;

/**
 * AJAXトラッカー（AdRotate準拠版）
 *
 * ・インプレッション: JS(IntersectionObserver)から非同期呼び出し
 * ・クリック:         bannercodeの<a>にdata-sam-click属性を付与しJSがフック
 * ・両方ともSAM_DB::log_*でIP重複除外・ボット除外を実施
 */
class SAM_Tracker {

    public function __construct() {
        add_action( 'wp_ajax_sam_track_impression',        [ $this, 'track_impression' ] );
        add_action( 'wp_ajax_nopriv_sam_track_impression', [ $this, 'track_impression' ] );
        add_action( 'wp_ajax_sam_track_click',             [ $this, 'track_click' ] );
        add_action( 'wp_ajax_nopriv_sam_track_click',      [ $this, 'track_click' ] );
    }

    /** インプレッション計測（JS→AJAX） */
    public function track_impression() {
        // ページキャッシュを無効化
        if ( ! defined( 'DONOTCACHEPAGE' ) )   define( 'DONOTCACHEPAGE',   true );
        if ( ! defined( 'DONOTCACHEDB' ) )     define( 'DONOTCACHEDB',     true );
        if ( ! defined( 'DONOTCACHEOBJECT' ) ) define( 'DONOTCACHEOBJECT', true );

        check_ajax_referer( 'sam_track', 'nonce' );

        $meta = $_POST['track'] ?? '';
        if ( $meta ) {
            // base64エンコードされた "ad_id,group_id" を解析
            $decoded = base64_decode( $meta, true );
            if ( $decoded ) {
                [ $ad_id, $group_id ] = array_pad( explode( ',', $decoded, 2 ), 2, 0 );
                $ad_id    = absint( $ad_id );
                $group_id = absint( $group_id );

                if ( $ad_id > 0 ) {
                    $ad = SAM_DB::get_ad( $ad_id );
                    if ( $ad && ( $ad->tracker === 'Y' || $ad->tracker === 'I' ) ) {
                        SAM_DB::log_impression( $ad_id, $group_id );
                    }
                }
            }
        } else {
            // フォールバック: シンプルなad_id指定
            $ad_id    = absint( $_POST['ad_id']    ?? 0 );
            $group_id = absint( $_POST['group_id'] ?? 0 );
            if ( $ad_id > 0 ) {
                $ad = SAM_DB::get_ad( $ad_id );
                if ( $ad && ( $ad->tracker === 'Y' || $ad->tracker === 'I' ) ) {
                    SAM_DB::log_impression( $ad_id, $group_id );
                }
            }
        }

        wp_send_json_success();
    }

    /** クリック計測（JS→AJAX） */
    public function track_click() {
        if ( ! defined( 'DONOTCACHEPAGE' ) )   define( 'DONOTCACHEPAGE',   true );
        if ( ! defined( 'DONOTCACHEDB' ) )     define( 'DONOTCACHEDB',     true );
        if ( ! defined( 'DONOTCACHEOBJECT' ) ) define( 'DONOTCACHEOBJECT', true );

        check_ajax_referer( 'sam_track', 'nonce' );

        $meta = $_POST['track'] ?? '';
        if ( $meta ) {
            $decoded = base64_decode( $meta, true );
            if ( $decoded ) {
                [ $ad_id, $group_id ] = array_pad( explode( ',', $decoded, 2 ), 2, 0 );
                $ad_id    = absint( $ad_id );
                $group_id = absint( $group_id );

                if ( $ad_id > 0 ) {
                    $ad = SAM_DB::get_ad( $ad_id );
                    if ( $ad && ( $ad->tracker === 'Y' || $ad->tracker === 'C' ) ) {
                        SAM_DB::log_click( $ad_id, $group_id );
                    }
                }
            }
        } else {
            $ad_id    = absint( $_POST['ad_id']    ?? 0 );
            $group_id = absint( $_POST['group_id'] ?? 0 );
            if ( $ad_id > 0 ) {
                $ad = SAM_DB::get_ad( $ad_id );
                if ( $ad && ( $ad->tracker === 'Y' || $ad->tracker === 'C' ) ) {
                    SAM_DB::log_click( $ad_id, $group_id );
                }
            }
        }

        wp_send_json_success();
    }
}
