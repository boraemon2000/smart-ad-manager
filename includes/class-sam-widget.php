<?php
defined( 'ABSPATH' ) || exit;

/**
 * サイドバーウィジェット
 * 広告グループ または 個別広告 を表示できる
 */
class SAM_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'sam_widget',
            'Smart Ad Manager',
            [ 'description' => '広告バナーをサイドバーなどに表示します' ]
        );
    }

    /* ── フロントエンド表示 ── */
    public function widget( $args, $instance ) {
        echo $args['before_widget'];

        if ( ! empty( $instance['title'] ) ) {
            echo $args['before_title'] . esc_html( $instance['title'] ) . $args['after_title'];
        }

        $group_id = absint( $instance['group_id'] ?? 0 );
        $ad_id    = absint( $instance['ad_id']    ?? 0 );

        if ( $group_id ) {
            echo do_shortcode( "[sam_group id=\"{$group_id}\"]" );
        } elseif ( $ad_id ) {
            echo do_shortcode( "[sam_ad id=\"{$ad_id}\"]" );
        }

        echo $args['after_widget'];
    }

    /* ── 管理画面フォーム ── */
    public function form( $instance ) {
        $title    = esc_attr( $instance['title']    ?? '' );
        $group_id = absint( $instance['group_id']   ?? 0 );
        $ad_id    = absint( $instance['ad_id']      ?? 0 );

        $groups = SAM_DB::get_groups();
        $ads    = SAM_DB::get_ads();
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">タイトル（任意）:</label>
            <input class="widefat"
                   id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                   type="text"
                   value="<?php echo $title; ?>">
        </p>

        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'group_id' ) ); ?>">グループから表示:</label>
            <select class="widefat"
                    id="<?php echo esc_attr( $this->get_field_id( 'group_id' ) ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name( 'group_id' ) ); ?>">
                <option value="0">── グループを選択 ──</option>
                <?php foreach ( $groups as $g ) : ?>
                    <option value="<?php echo (int) $g->id; ?>" <?php selected( $group_id, $g->id ); ?>>
                        <?php echo esc_html( $g->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>

        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'ad_id' ) ); ?>">または個別広告:</label>
            <select class="widefat"
                    id="<?php echo esc_attr( $this->get_field_id( 'ad_id' ) ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name( 'ad_id' ) ); ?>">
                <option value="0">── 広告を選択 ──</option>
                <?php foreach ( $ads as $a ) : ?>
                    <option value="<?php echo (int) $a->id; ?>" <?php selected( $ad_id, $a->id ); ?>>
                        <?php echo esc_html( $a->title ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <p><small>グループを選択した場合、グループの設定が優先されます。</small></p>
        <?php
    }

    /* ── 値の保存 ── */
    public function update( $new_instance, $old_instance ) {
        return [
            'title'    => sanitize_text_field( $new_instance['title']    ?? '' ),
            'group_id' => absint( $new_instance['group_id'] ?? 0 ),
            'ad_id'    => absint( $new_instance['ad_id']    ?? 0 ),
        ];
    }
}
