<?php
defined( 'ABSPATH' ) || exit;
$tag = isset( $tag ) && in_array( $tag, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ], true ) ? $tag : 'h2';
?>
<div class="<?php echo esc_attr( $container_class ); ?> ">
    <div class="eventin-block-container">
        <<?php echo tag_escape( $tag ); ?> class="etn-event-entry-title"><?php echo esc_html( $event->get_title() ); ?>
        </<?php echo tag_escape( $tag ); ?>>
    </div>
</div>