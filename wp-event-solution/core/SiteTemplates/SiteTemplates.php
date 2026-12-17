<?php
/**
 * Eventin's rules for a Site Templates import.
 *
 * @package Eventin\SiteTemplates
 */

namespace Eventin\SiteTemplates;

defined( 'ABSPATH' ) || exit;

use Eventin\Interfaces\HookableInterface;
use Eventin\Vendor\Arraytics\ThemeManager\Manager;
use WP_Post;

/**
 * Registers Eventin with the Theme Manager SDK and adds the product rules:
 * demo category and tag IDs follow the import, and events with bookings are
 * never removed.
 */
class SiteTemplates implements HookableInterface {

    /**
     * SDK product name; prefixes its routes, options and hooks.
     */
    const PRODUCT = 'eventin';

    /**
     * Elementor widget settings that hold event term IDs.
     */
    const TERM_KEYS = [ 'etn_event_cat', 'etn_event_tag' ];

    /**
     * Register with the SDK and hook the product rules.
     *
     * @return void
     */
    public function register_hooks(): void {
        if ( ! class_exists( Manager::class ) ) {
            return;
        }
        $manager = Manager::register(
            [
                'product'      => self::PRODUCT,
                'catalog_url'  => 'https://demo-themewinter.com/site-templates/eventin.json',
                'host_version' => \Wpeventin::version(),
            ]
        );

        if ( is_wp_error( $manager ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only under WP_DEBUG; the page just stays empty.
                error_log( 'Eventin Site Templates: ' . $manager->get_error_message() );
            }
            return;
        }

        add_action( self::PRODUCT . '_tm_remap', [ $this, 'remap' ], 10, 2 );
        add_filter( self::PRODUCT . '_tm_keep_item', [ $this, 'keep_item' ], 10, 2 );
        // None of Eventin's templates set site options, so a catalog entry that tries to is refused.
        add_filter( self::PRODUCT . '_tm_allowed_options', '__return_empty_array' );
    }

    /**
     * Point the demo's category and tag IDs at the terms this run created.
     *
     * @param array $map Keys post (source ID to new ID), term, url.
     * @param mixed $run The SDK run.
     * @return void
     */
    public function remap( $map, $run ) {
        $terms = isset( $map['term'] ) ? array_map( 'intval', (array) $map['term'] ) : [];
        $posts = isset( $map['post'] ) ? (array) $map['post'] : [];
        if ( ! $terms ) {
            return;
        }

        foreach ( $posts as $post_id ) {
            $post_id = (int) $post_id;
            // The run label, not the map, decides: a customer post is never rewritten.
            if ( get_post_meta( $post_id, '_' . self::PRODUCT . '_tm_run', true ) !== $run->id() ) {
                continue;
            }

            $data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
            if ( is_array( $data ) && $this->fix_tree( $data, $terms ) ) {
                update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
            }
        }
    }

    /**
     * Keep a demo event that took a booking, even when nobody edited it.
     *
     * @param bool  $keep Whether an earlier rule already keeps it.
     * @param mixed $item WP_Post or WP_Term the clean-up would remove.
     * @return bool
     */
    public function keep_item( $keep, $item ) {
        if ( $keep || ! $item instanceof WP_Post || 'etn' !== $item->post_type ) {
            return (bool) $keep;
        }

        global $wpdb;

        // A booking is an etn-order post whose event_id meta points at the event.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-off check during clean-up, nothing to cache.
        $found = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT m.post_id FROM {$wpdb->postmeta} m
                INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'etn-order'
                WHERE m.meta_key = 'event_id' AND m.meta_value = %s LIMIT 1",
                (string) $item->ID
            )
        );

        return (bool) $found;
    }

    /**
     * Fix term IDs anywhere in decoded Elementor data; repeater rows sit deeper.
     *
     * @param array $data  Decoded data, changed in place.
     * @param int[] $terms Source term ID to new term ID.
     * @return bool Whether anything changed.
     */
    private function fix_tree( array &$data, array $terms ) {
        $changed = false;
        foreach ( $data as $key => &$value ) {
            $before = $value;
            if ( is_array( $value ) && in_array( $key, self::TERM_KEYS, true ) ) {
                $value = $this->fix_ids( $value, $terms );
            } elseif ( is_array( $value ) ) {
                $this->fix_tree( $value, $terms );
            }
            $changed = $changed || $before !== $value;
        }
        unset( $value );
        return $changed;
    }

    /**
     * Map each ID through the run's terms, keeping its type; an ID the run did not import stays.
     *
     * @param array $ids   Term IDs as ints or digit strings.
     * @param int[] $terms Source term ID to new term ID.
     * @return array
     */
    private function fix_ids( array $ids, array $terms ) {
        foreach ( $ids as &$id ) {
            if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && isset( $terms[ (int) $id ] ) ) {
                $id = is_int( $id ) ? $terms[ (int) $id ] : (string) $terms[ (int) $id ];
            }
        }
        unset( $id );
        return $ids;
    }
}
