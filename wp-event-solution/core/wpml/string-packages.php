<?php
/**
 * WPML string packages for text that post translation cannot reach:
 * ticket labels (`etn_ticket_name` doubles as an order identifier, so it is
 * never rewritten) and speaker/organizer profiles (WordPress users).
 */

defined( 'ABSPATH' ) || exit;

const ETN_WPML_TICKET_KIND    = 'Eventin Event Tickets';
const ETN_WPML_TICKET_SLUG    = 'eventin-event-tickets';
const ETN_WPML_SPEAKER_KIND   = 'Eventin Speakers';
const ETN_WPML_SPEAKER_SLUG   = 'eventin-speakers';
const ETN_WPML_SPEAKER_FIELDS = [
    'etn_speaker_designation' => 'LINE',
    'etn_speaker_summery'     => 'AREA',
    'etn_company_name'        => 'LINE',
];

add_filter( 'wpml_active_string_package_kinds', function ( $kinds ) {
    $kinds[ ETN_WPML_TICKET_SLUG ]  = [
        'title'  => ETN_WPML_TICKET_KIND,
        'slug'   => ETN_WPML_TICKET_SLUG,
        'plural' => ETN_WPML_TICKET_KIND,
    ];
    $kinds[ ETN_WPML_SPEAKER_SLUG ] = [
        'title'  => ETN_WPML_SPEAKER_KIND,
        'slug'   => ETN_WPML_SPEAKER_SLUG,
        'plural' => ETN_WPML_SPEAKER_KIND,
    ];
    return $kinds;
} );

/* ------------------------------ Tickets ------------------------------ */

function etn_wpml_ticket_package( $event_id ) {
    return [
        'kind'      => ETN_WPML_TICKET_KIND,
        'kind_slug' => ETN_WPML_TICKET_SLUG,
        'name'      => (int) $event_id,
        /* translators: 1: event title, 2: event ID */
        'title'     => sprintf( __( 'Tickets: %1$s (#%2$d)', 'wp-event-solution' ), get_the_title( $event_id ), $event_id ),
        'edit_link' => (string) get_edit_post_link( $event_id, 'raw' ),
        'view_link' => (string) get_permalink( $event_id ),
    ];
}

// String names are keyed by ticket slug so reordering tickets keeps translations.
function etn_wpml_ticket_string_name( $slug, $field ) {
    return 'ticket-' . sanitize_key( $slug ) . '-' . $field;
}

// Recurring occurrences copy the parent's tickets (same slugs), so they share its package.
function etn_wpml_ticket_package_owner( $event_id ) {
    $parent = (int) wp_get_post_parent_id( $event_id );
    $base   = $parent && 'etn' === get_post_type( $parent ) ? $parent : (int) $event_id;
    return (int) Etn_Wpml::original_id( $base, 'post_etn' );
}

add_action( 'added_post_meta', 'etn_wpml_register_ticket_strings', 20, 4 );
add_action( 'updated_post_meta', 'etn_wpml_register_ticket_strings', 20, 4 );
function etn_wpml_register_ticket_strings( $meta_id, $post_id, $meta_key, $meta_value ) {
    if ( 'etn_ticket_variations' !== $meta_key || ! Etn_Wpml::is_active() || 'etn' !== get_post_type( $post_id ) ) {
        return;
    }
    // Deferred: WPML copies meta onto a new translation before linking it to its
    // original, so the owner check is only reliable at the end of the request.
    static $queue = null;
    if ( null === $queue ) {
        $queue = [];
        add_action( 'shutdown', function () use ( &$queue ) {
            foreach ( array_keys( $queue ) as $id ) {
                etn_wpml_register_ticket_package( $id );
            }
        } );
    }
    $queue[ (int) $post_id ] = true;
}

function etn_wpml_register_ticket_package( $post_id ) {
    // Only the original top-level event owns the package: translations and
    // recurring occurrences reuse it. A stored signature on a non-owner marks a stray package to drop.
    if ( etn_wpml_ticket_package_owner( $post_id ) !== (int) $post_id ) {
        if ( get_post_meta( $post_id, '_etn_wpml_ticket_sig', true ) ) {
            do_action( 'wpml_delete_package', (int) $post_id, ETN_WPML_TICKET_SLUG );
            delete_post_meta( $post_id, '_etn_wpml_ticket_sig' );
        }
        return;
    }

    $texts = [];
    foreach ( (array) etn_safe_decode( get_post_meta( $post_id, 'etn_ticket_variations', true ) ) as $ticket ) {
        if ( ! is_array( $ticket ) || empty( $ticket['etn_ticket_slug'] ) ) {
            continue;
        }
        foreach ( [ 'name' => 'LINE', 'description' => 'AREA' ] as $field => $type ) {
            if ( ! empty( $ticket[ 'etn_ticket_' . $field ] ) && is_string( $ticket[ 'etn_ticket_' . $field ] ) ) {
                $texts[ etn_wpml_ticket_string_name( $ticket['etn_ticket_slug'], $field ) ] = [ $ticket[ 'etn_ticket_' . $field ], $type ];
            }
        }
    }

    // Stock/hold/sold-count writes hit this meta on every purchase; only re-register when text changes.
    // Signature is stored only with String Translation active, so enabling ST later still registers.
    $sig = md5( wp_json_encode( $texts ) );
    if ( defined( 'WPML_ST_VERSION' ) && get_post_meta( $post_id, '_etn_wpml_ticket_sig', true ) === $sig ) {
        return;
    }

    $package = etn_wpml_ticket_package( $post_id );
    $labels  = [
        'LINE' => __( 'Ticket name', 'wp-event-solution' ),
        'AREA' => __( 'Ticket description', 'wp-event-solution' ),
    ];
    do_action( 'wpml_start_string_package_registration', $package );
    foreach ( $texts as $name => [ $value, $type ] ) {
        do_action( 'wpml_register_string', $value, $name, $package, $labels[ $type ], $type );
    }
    do_action( 'wpml_delete_unused_package_strings', $package );

    if ( defined( 'WPML_ST_VERSION' ) ) {
        update_post_meta( $post_id, '_etn_wpml_ticket_sig', $sig );
    }
}

/**
 * Add etn_ticket_display_name / etn_ticket_display_description in the event's
 * own language. The REST call carries no lang, so switch to the post's language.
 */
add_filter( 'eventin_ticket_variations_display', 'etn_wpml_ticket_display_labels', 10, 2 );
function etn_wpml_ticket_display_labels( $tickets, $event_id ) {
    if ( ! Etn_Wpml::is_active() || ! is_array( $tickets ) ) {
        return $tickets;
    }
    $lang = Etn_Wpml::post_lang( $event_id );
    if ( ! $lang ) {
        return $tickets;
    }

    $package = [
        'kind'      => ETN_WPML_TICKET_KIND,
        'kind_slug' => ETN_WPML_TICKET_SLUG,
        'name'      => etn_wpml_ticket_package_owner( $event_id ),
    ];

    Etn_Wpml::switch_lang( $lang );
    foreach ( $tickets as &$ticket ) {
        if ( ! is_array( $ticket ) || empty( $ticket['etn_ticket_slug'] ) ) {
            continue;
        }
        foreach ( [ 'name', 'description' ] as $field ) {
            if ( ! empty( $ticket[ 'etn_ticket_' . $field ] ) ) {
                $ticket[ 'etn_ticket_display_' . $field ] = apply_filters( 'wpml_translate_string', $ticket[ 'etn_ticket_' . $field ], etn_wpml_ticket_string_name( $ticket['etn_ticket_slug'], $field ), $package );
            }
        }
    }
    unset( $ticket );
    Etn_Wpml::restore_lang();

    return $tickets;
}

add_action( 'before_delete_post', function ( $post_id ) {
    if ( Etn_Wpml::is_active() && 'etn' === get_post_type( $post_id ) && (int) Etn_Wpml::original_id( $post_id, 'post_etn' ) === (int) $post_id ) {
        do_action( 'wpml_delete_package', (int) $post_id, ETN_WPML_TICKET_SLUG );
    }
} );

/* ------------------------- Speakers / organizers ------------------------- */

function etn_wpml_speaker_package( $user_id ) {
    $user = get_userdata( $user_id );
    return [
        'kind'      => ETN_WPML_SPEAKER_KIND,
        'kind_slug' => ETN_WPML_SPEAKER_SLUG,
        'name'      => (int) $user_id,
        /* translators: 1: speaker name, 2: user ID */
        'title'     => sprintf( __( 'Speaker: %1$s (#%2$d)', 'wp-event-solution' ), $user ? $user->display_name : '', $user_id ),
        'edit_link' => '',
        'view_link' => '',
    ];
}

function etn_wpml_is_speaker_user( $user_id ) {
    $user = get_userdata( $user_id );
    return $user && array_intersect( [ 'etn-speaker', 'etn-organizer' ], (array) $user->roles );
}

// Several meta writes happen per save; register each user once at the end of the request.
function etn_wpml_queue_speaker( $user_id ) {
    static $queue = null;
    if ( null === $queue ) {
        $queue = [];
        add_action( 'shutdown', function () use ( &$queue ) {
            foreach ( array_keys( $queue ) as $id ) {
                etn_wpml_register_speaker_strings( $id );
            }
        } );
    }
    $queue[ (int) $user_id ] = true;
}

add_action( 'user_register', 'etn_wpml_queue_speaker_on_save' );
add_action( 'profile_update', 'etn_wpml_queue_speaker_on_save' );
function etn_wpml_queue_speaker_on_save( $user_id ) {
    if ( Etn_Wpml::is_active() ) {
        etn_wpml_queue_speaker( $user_id );
    }
}

add_action( 'added_user_meta', 'etn_wpml_queue_speaker_on_meta', 10, 3 );
add_action( 'updated_user_meta', 'etn_wpml_queue_speaker_on_meta', 10, 3 );
function etn_wpml_queue_speaker_on_meta( $meta_id, $user_id, $meta_key ) {
    if ( isset( ETN_WPML_SPEAKER_FIELDS[ $meta_key ] ) && Etn_Wpml::is_active() ) {
        etn_wpml_queue_speaker( $user_id );
    }
}

function etn_wpml_register_speaker_strings( $user_id ) {
    if ( ! etn_wpml_is_speaker_user( $user_id ) ) {
        return;
    }
    $package = etn_wpml_speaker_package( $user_id );

    do_action( 'wpml_start_string_package_registration', $package );
    do_action( 'wpml_register_string', get_userdata( $user_id )->display_name, 'display_name', $package, __( 'Name', 'wp-event-solution' ), 'LINE' );
    foreach ( ETN_WPML_SPEAKER_FIELDS as $key => $type ) {
        $value = etn_wpml_speaker_raw_meta( $user_id, $key );
        if ( is_string( $value ) && '' !== $value ) {
            do_action( 'wpml_register_string', $value, $key, $package, $key, $type );
        }
    }
    do_action( 'wpml_delete_unused_package_strings', $package );
}

add_action( 'delete_user', function ( $user_id ) {
    if ( Etn_Wpml::is_active() ) {
        do_action( 'wpml_delete_package', (int) $user_id, ETN_WPML_SPEAKER_SLUG );
    }
} );

/**
 * Translate on public front-end renders only. Admin screens and REST (the
 * speaker SPA does GET then PUT) must keep seeing the source text, or a save
 * would write the translation over the original.
 */
function etn_wpml_translate_speakers_now() {
    return Etn_Wpml::is_active()
        && ! is_admin()
        && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
        && Etn_Wpml::current_lang() !== Etn_Wpml::default_lang();
}

function etn_wpml_translate_speaker_string( $value, $user_id, $name ) {
    return apply_filters( 'wpml_translate_string', $value, $name, [
        'kind'      => ETN_WPML_SPEAKER_KIND,
        'kind_slug' => ETN_WPML_SPEAKER_SLUG,
        'name'      => (int) $user_id,
    ] );
}

function etn_wpml_speaker_raw_meta( $user_id, $key ) {
    remove_filter( 'get_user_metadata', 'etn_wpml_translate_speaker_meta', 10 );
    $value = get_user_meta( $user_id, $key, true );
    add_filter( 'get_user_metadata', 'etn_wpml_translate_speaker_meta', 10, 4 );
    return $value;
}

add_filter( 'get_user_metadata', 'etn_wpml_translate_speaker_meta', 10, 4 );
function etn_wpml_translate_speaker_meta( $value, $user_id, $meta_key, $single ) {
    if ( null !== $value || ! isset( ETN_WPML_SPEAKER_FIELDS[ $meta_key ] ) || ! etn_wpml_translate_speakers_now() ) {
        return $value;
    }
    $raw = etn_wpml_speaker_raw_meta( $user_id, $meta_key );
    if ( ! is_string( $raw ) || '' === $raw ) {
        return $value;
    }
    // get_metadata() unwraps index 0 when $single is true.
    return [ etn_wpml_translate_speaker_string( $raw, $user_id, $meta_key ) ];
}

add_filter( 'get_the_author_display_name', function ( $value, $user_id ) {
    return $user_id && etn_wpml_translate_speakers_now()
        ? etn_wpml_translate_speaker_string( $value, $user_id, 'display_name' )
        : $value;
}, 10, 2 );
