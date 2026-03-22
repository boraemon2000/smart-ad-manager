<?php
/**
 * Plugin Name: Smart Ad Manager
 * Plugin URI: https://github.com/
 * Description: バナー広告の入稿・管理・ランダム表示、インプレッション/クリック数の日別計測ができる広告管理プラグイン
 * Version: 1.0.0
 * Author: Smart Ad Manager
 * License: GPL2
 * Text Domain: smart-ad-manager
 */

defined( 'ABSPATH' ) || exit;

define( 'SAM_VERSION',     '1.0.0' );
define( 'SAM_DIR',         plugin_dir_path( __FILE__ ) );
define( 'SAM_URL',         plugin_dir_url( __FILE__ ) );
define( 'SAM_PLUGIN_FILE', __FILE__ );

/* ── 依存クラス読み込み ── */
require_once SAM_DIR . 'includes/class-sam-db.php';
require_once SAM_DIR . 'includes/class-sam-frontend.php';
require_once SAM_DIR . 'includes/class-sam-tracker.php';
require_once SAM_DIR . 'includes/class-sam-widget.php';

if ( is_admin() ) {
    require_once SAM_DIR . 'admin/class-sam-admin.php';
}

/* ── アクティベーション ── */
register_activation_hook( __FILE__, [ 'SAM_DB', 'create_tables' ] );

/* ── 初期化 ── */
add_action( 'plugins_loaded', function () {
    new SAM_Frontend();
    new SAM_Tracker();

    if ( is_admin() ) {
        new SAM_Admin();
    }

    add_action( 'widgets_init', function () {
        register_widget( 'SAM_Widget' );
    } );
} );
