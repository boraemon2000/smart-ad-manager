<?php
defined( 'ABSPATH' ) || exit;

/**
 * データベース操作クラス（AdRotate準拠版）
 *
 * テーブル:
 *   sam_ads       – 広告（bannercode + %asset% 方式）
 *   sam_groups    – グループ
 *   sam_group_ads – グループ-広告 中間テーブル
 *   sam_stats     – 日別統計（ad_id + group_id + stat_date）
 *   sam_tracker   – IP重複除外用トラッカー
 */
class SAM_DB {

    /* ── テーブル名ヘルパー ── */
    public static function tbl( $name ) {
        global $wpdb;
        return $wpdb->prefix . 'sam_' . $name;
    }

    /* ════════════════════════════════════════
       テーブル作成（アクティベーション時）
    ════════════════════════════════════════ */
    public static function create_tables() {
        global $wpdb;
        $c = $wpdb->get_charset_collate();

        $ads     = self::tbl( 'ads' );
        $grps    = self::tbl( 'groups' );
        $ga      = self::tbl( 'group_ads' );
        $stats   = self::tbl( 'stats' );
        $tracker = self::tbl( 'tracker' );

        $sql = "
        CREATE TABLE {$ads} (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            title       VARCHAR(255) NOT NULL DEFAULT '',
            bannercode  LONGTEXT     NOT NULL,
            image_id    INT UNSIGNED NOT NULL DEFAULT 0,
            image_url   VARCHAR(255) NOT NULL DEFAULT '',
            tracker     CHAR(1)      NOT NULL DEFAULT 'N',
            status      VARCHAR(20)  NOT NULL DEFAULT 'active',
            weight      TINYINT UNSIGNED NOT NULL DEFAULT 6,
            start_date  DATE DEFAULT NULL,
            end_date    DATE DEFAULT NULL,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status)
        ) {$c};

        CREATE TABLE {$grps} (
            id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name         VARCHAR(255) NOT NULL DEFAULT '',
            display_type VARCHAR(20)  NOT NULL DEFAULT 'random',
            created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$c};

        CREATE TABLE {$ga} (
            group_id   INT UNSIGNED NOT NULL,
            ad_id      INT UNSIGNED NOT NULL,
            sort_order INT          NOT NULL DEFAULT 0,
            PRIMARY KEY (group_id, ad_id)
        ) {$c};

        CREATE TABLE {$stats} (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ad_id       INT UNSIGNED NOT NULL,
            group_id    INT UNSIGNED NOT NULL DEFAULT 0,
            stat_date   DATE         NOT NULL,
            impressions INT UNSIGNED NOT NULL DEFAULT 0,
            clicks      INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY ad_grp_date (ad_id, group_id, stat_date),
            KEY ad_id (ad_id)
        ) {$c};

        CREATE TABLE {$tracker} (
            id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ipaddress VARCHAR(45)  NOT NULL DEFAULT '',
            timer     INT(15)      NOT NULL DEFAULT 0,
            ad_id     INT UNSIGNED NOT NULL DEFAULT 0,
            group_id  INT UNSIGNED NOT NULL DEFAULT 0,
            stat      CHAR(1)      NOT NULL DEFAULT 'i',
            PRIMARY KEY (id),
            KEY ip_ad_stat (ipaddress(20), ad_id, stat)
        ) {$c};
        ";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'sam_db_version', SAM_VERSION );
    }

    /* ════════════════════════════════════════
       広告 CRUD
    ════════════════════════════════════════ */

    public static function get_ad( $id ) {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM ' . self::tbl( 'ads' ) . ' WHERE id = %d', absint( $id ) )
        );
    }

    public static function get_ads( $args = [] ) {
        global $wpdb;
        $args = wp_parse_args( $args, [
            'status'      => '',
            'active_only' => false,
            'orderby'     => 'created_at',
            'order'       => 'DESC',
            'limit'       => 200,
            'offset'      => 0,
        ] );

        $where  = '1=1';
        $params = [];

        if ( $args['status'] ) {
            $where   .= ' AND status = %s';
            $params[] = $args['status'];
        }

        if ( $args['active_only'] ) {
            $today   = current_time( 'Y-m-d' );
            $where  .= " AND status = 'active'";
            $where  .= ' AND (start_date IS NULL OR start_date <= %s)';
            $params[] = $today;
            $where  .= ' AND (end_date IS NULL OR end_date >= %s)';
            $params[] = $today;
        }

        $allowed = [ 'id', 'title', 'status', 'weight', 'created_at', 'updated_at' ];
        $orderby = in_array( $args['orderby'], $allowed, true ) ? $args['orderby'] : 'created_at';
        $order   = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        $params[] = $args['limit'];
        $params[] = $args['offset'];

        $sql = "SELECT * FROM " . self::tbl( 'ads' ) . " WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
    }

    public static function count_ads( $status = '' ) {
        global $wpdb;
        $table = self::tbl( 'ads' );
        if ( $status ) {
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) );
        }
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
    }

    public static function save_ad( $data ) {
        global $wpdb;
        $table = self::tbl( 'ads' );

        $allowed_statuses = [ 'active', 'inactive' ];
        $allowed_trackers = [ 'Y', 'N', 'C', 'I' ];

        $fields = [
            'title'      => sanitize_text_field( $data['title']      ?? '' ),
            'bannercode' => wp_kses_post( wp_unslash( $data['bannercode'] ?? '' ) ),
            'image_id'   => absint( $data['image_id']   ?? 0 ),
            'image_url'  => esc_url_raw( $data['image_url']  ?? '' ),
            'tracker'    => in_array( $data['tracker'] ?? 'N', $allowed_trackers, true ) ? $data['tracker'] : 'N',
            'status'     => in_array( $data['status']  ?? 'active', $allowed_statuses, true ) ? $data['status'] : 'active',
            'weight'     => min( 10, max( 1, absint( $data['weight'] ?? 6 ) ) ),
            'start_date' => ! empty( $data['start_date'] ) ? sanitize_text_field( $data['start_date'] ) : null,
            'end_date'   => ! empty( $data['end_date'] )   ? sanitize_text_field( $data['end_date'] )   : null,
        ];
        $formats = [ '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' ];

        if ( ! empty( $data['id'] ) ) {
            $wpdb->update( $table, $fields, [ 'id' => absint( $data['id'] ) ], $formats, [ '%d' ] );
            return absint( $data['id'] );
        }

        $wpdb->insert( $table, $fields, $formats );
        return $wpdb->insert_id;
    }

    public static function delete_ad( $id ) {
        global $wpdb;
        $id = absint( $id );
        $wpdb->delete( self::tbl( 'ads' ),       [ 'id'     => $id ], [ '%d' ] );
        $wpdb->delete( self::tbl( 'group_ads' ),  [ 'ad_id' => $id ], [ '%d' ] );
    }

    /* ════════════════════════════════════════
       グループ CRUD
    ════════════════════════════════════════ */

    public static function get_group( $id ) {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM ' . self::tbl( 'groups' ) . ' WHERE id = %d', absint( $id ) )
        );
    }

    public static function get_groups() {
        global $wpdb;
        return $wpdb->get_results( 'SELECT * FROM ' . self::tbl( 'groups' ) . ' ORDER BY created_at DESC' );
    }

    public static function save_group( $data ) {
        global $wpdb;
        $table = self::tbl( 'groups' );

        $allowed = [ 'random', 'sequential', 'weighted' ];
        $fields  = [
            'name'         => sanitize_text_field( $data['name'] ?? '' ),
            'display_type' => in_array( $data['display_type'] ?? 'random', $allowed, true ) ? $data['display_type'] : 'random',
        ];
        $formats = [ '%s', '%s' ];

        if ( ! empty( $data['id'] ) ) {
            $group_id = absint( $data['id'] );
            $wpdb->update( $table, $fields, [ 'id' => $group_id ], $formats, [ '%d' ] );
        } else {
            $wpdb->insert( $table, $fields, $formats );
            $group_id = $wpdb->insert_id;
        }

        if ( isset( $data['ad_ids'] ) ) {
            self::set_group_ads( $group_id, (array) $data['ad_ids'] );
        }

        return $group_id;
    }

    public static function delete_group( $id ) {
        global $wpdb;
        $id = absint( $id );
        $wpdb->delete( self::tbl( 'groups' ),    [ 'id'       => $id ], [ '%d' ] );
        $wpdb->delete( self::tbl( 'group_ads' ),  [ 'group_id' => $id ], [ '%d' ] );
    }

    /** グループ内の有効な広告（フロントエンド用） */
    public static function get_group_ads( $group_id ) {
        global $wpdb;
        $ads_tbl = self::tbl( 'ads' );
        $ga_tbl  = self::tbl( 'group_ads' );
        $today   = current_time( 'Y-m-d' );

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT a.*, ga.sort_order
             FROM {$ads_tbl} a
             INNER JOIN {$ga_tbl} ga ON a.id = ga.ad_id
             WHERE ga.group_id = %d
               AND a.status = 'active'
               AND (a.start_date IS NULL OR a.start_date <= %s)
               AND (a.end_date   IS NULL OR a.end_date   >= %s)
             ORDER BY ga.sort_order ASC",
            absint( $group_id ), $today, $today
        ) );
    }

    /** グループ内のad_idリスト（管理画面用、全ステータス） */
    public static function get_group_ad_ids( $group_id ) {
        global $wpdb;
        $ga_tbl = self::tbl( 'group_ads' );
        return $wpdb->get_col( $wpdb->prepare(
            "SELECT ad_id FROM {$ga_tbl} WHERE group_id = %d ORDER BY sort_order ASC",
            absint( $group_id )
        ) );
    }

    public static function set_group_ads( $group_id, $ad_ids ) {
        global $wpdb;
        $ga_tbl   = self::tbl( 'group_ads' );
        $group_id = absint( $group_id );

        $wpdb->delete( $ga_tbl, [ 'group_id' => $group_id ], [ '%d' ] );

        foreach ( $ad_ids as $order => $ad_id ) {
            $ad_id = absint( $ad_id );
            if ( $ad_id > 0 ) {
                $wpdb->insert( $ga_tbl, [
                    'group_id'   => $group_id,
                    'ad_id'      => $ad_id,
                    'sort_order' => (int) $order,
                ], [ '%d', '%d', '%d' ] );
            }
        }
    }

    /* ════════════════════════════════════════
       統計計測（AdRotate準拠：IP重複除外 + グループ記録）
    ════════════════════════════════════════ */

    /**
     * @param int $ad_id
     * @param int $group_id
     * @param int $timer_sec  同一IPの重複除外秒数
     */
    public static function log_impression( $ad_id, $group_id = 0, $timer_sec = 3600 ) {
        global $wpdb;
        $ad_id    = absint( $ad_id );
        $group_id = absint( $group_id );
        $now      = current_time( 'timestamp' );
        $today    = current_time( 'Y-m-d' );
        $ip       = self::get_ip();

        if ( ! self::is_human() || $ip === 'unknown' ) return;

        // 同IP・同広告の直近インプレッションチェック
        $threshold    = $now - $timer_sec;
        $last_timer   = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT timer FROM " . self::tbl( 'tracker' ) . "
             WHERE ipaddress = %s AND ad_id = %d AND stat = 'i'
             ORDER BY timer DESC LIMIT 1",
            $ip, $ad_id
        ) );

        if ( $last_timer >= $threshold ) return; // 重複

        // 統計を加算
        $stats_tbl = self::tbl( 'stats' );
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$stats_tbl} (ad_id, group_id, stat_date, impressions, clicks)
             VALUES (%d, %d, %s, 1, 0)
             ON DUPLICATE KEY UPDATE impressions = impressions + 1",
            $ad_id, $group_id, $today
        ) );

        // トラッカー記録
        $wpdb->insert( self::tbl( 'tracker' ), [
            'ipaddress' => $ip,
            'timer'     => $now,
            'ad_id'     => $ad_id,
            'group_id'  => $group_id,
            'stat'      => 'i',
        ], [ '%s', '%d', '%d', '%d', '%s' ] );
    }

    /**
     * @param int $ad_id
     * @param int $group_id
     * @param int $timer_sec  同一IPの重複除外秒数
     */
    public static function log_click( $ad_id, $group_id = 0, $timer_sec = 300 ) {
        global $wpdb;
        $ad_id    = absint( $ad_id );
        $group_id = absint( $group_id );
        $now      = current_time( 'timestamp' );
        $today    = current_time( 'Y-m-d' );
        $ip       = self::get_ip();

        if ( ! self::is_human() || $ip === 'unknown' ) return;

        $threshold  = $now - $timer_sec;
        $last_timer = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT timer FROM " . self::tbl( 'tracker' ) . "
             WHERE ipaddress = %s AND ad_id = %d AND stat = 'c'
             ORDER BY timer DESC LIMIT 1",
            $ip, $ad_id
        ) );

        if ( $last_timer >= $threshold ) return;

        $stats_tbl = self::tbl( 'stats' );
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$stats_tbl} (ad_id, group_id, stat_date, impressions, clicks)
             VALUES (%d, %d, %s, 0, 1)
             ON DUPLICATE KEY UPDATE clicks = clicks + 1",
            $ad_id, $group_id, $today
        ) );

        $wpdb->insert( self::tbl( 'tracker' ), [
            'ipaddress' => $ip,
            'timer'     => $now,
            'ad_id'     => $ad_id,
            'group_id'  => $group_id,
            'stat'      => 'c',
        ], [ '%s', '%d', '%d', '%d', '%s' ] );
    }

    /* ────────────── 統計クエリ ────────────── */

    /** 広告別の日別統計 */
    public static function get_ad_stats( $ad_id, $days = 30 ) {
        global $wpdb;
        $tbl = self::tbl( 'stats' );
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT stat_date,
                    SUM(impressions) AS impressions,
                    SUM(clicks)      AS clicks
             FROM {$tbl}
             WHERE ad_id = %d
               AND stat_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             GROUP BY stat_date
             ORDER BY stat_date ASC",
            absint( $ad_id ), absint( $days )
        ) );
    }

    /** 全広告合計の日別推移 */
    public static function get_daily_totals( $days = 30 ) {
        global $wpdb;
        $tbl = self::tbl( 'stats' );
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT stat_date,
                    SUM(impressions) AS impressions,
                    SUM(clicks)      AS clicks
             FROM {$tbl}
             WHERE stat_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             GROUP BY stat_date
             ORDER BY stat_date ASC",
            absint( $days )
        ) );
    }

    /** 広告別集計サマリー */
    public static function get_summary( $days = 7 ) {
        global $wpdb;
        $ads_tbl   = self::tbl( 'ads' );
        $stats_tbl = self::tbl( 'stats' );
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT a.id, a.title, a.image_url, a.status,
                    COALESCE(SUM(s.impressions), 0) AS total_impressions,
                    COALESCE(SUM(s.clicks),      0) AS total_clicks
             FROM {$ads_tbl} a
             LEFT JOIN {$stats_tbl} s
                    ON a.id = s.ad_id
                   AND s.stat_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
             GROUP BY a.id
             ORDER BY total_impressions DESC",
            absint( $days )
        ) );
    }

    /** ダッシュボード KPI */
    public static function get_kpi( $days = 7 ) {
        global $wpdb;
        $tbl = self::tbl( 'stats' );
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT COALESCE(SUM(impressions), 0) AS impressions,
                    COALESCE(SUM(clicks),      0) AS clicks
             FROM {$tbl}
             WHERE stat_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)",
            absint( $days )
        ) );
    }

    /** 古いトラッカーデータを削除 */
    public static function purge_tracker( $days = 90 ) {
        global $wpdb;
        $threshold = current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS );
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM " . self::tbl( 'tracker' ) . " WHERE timer < %d",
            $threshold
        ) );
    }

    /* ════════════════════════════════════════
       ユーティリティ
    ════════════════════════════════════════ */

    /** IPアドレス取得（Cloudflare・プロキシ考慮） */
    public static function get_ip() {
        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR',
        ];
        foreach ( $headers as $h ) {
            if ( ! empty( $_SERVER[ $h ] ) ) {
                $ip = explode( ',', $_SERVER[ $h ] )[0];
                $ip = trim( $ip );
                if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                    return $ip;
                }
            }
        }
        return 'unknown';
    }

    /** ボット判定（User-Agentで簡易検出） */
    public static function is_human() {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ( empty( $ua ) ) return false;

        $bots = [
            'bot', 'spider', 'crawl', 'slurp', 'curl', 'wget',
            'google', 'bing', 'baidu', 'yandex', 'duckduck',
            'facebook', 'twitterbot', 'linkedinbot', 'pinterest',
            'semrush', 'ahrefs', 'mj12bot', 'dotbot', 'archive',
        ];
        $ua_lower = strtolower( $ua );
        foreach ( $bots as $bot ) {
            if ( strpos( $ua_lower, $bot ) !== false ) return false;
        }
        return true;
    }
}
