<?php
/**
 * Lunara Entity Graph — Phase 1 (Design Spec 2.0 §4).
 *
 * Treats movies, people, and award results as distinct entities so the site
 * can grow a real knowledge graph: movie profiles, talent pages with
 * auto-built filmographies, and ledger entries wiring films into award
 * categories, years, and win states.
 *
 * This class registers the content models. Their fields are plain post meta:
 * Lunara_Entity_Meta holds the schema and Lunara_Entity_Admin prints the
 * editor boxes. No field plugin is involved.
 *
 * Reversible: add_filter( 'lunara_enable_entity_graph', '__return_false' )
 * hides the whole graph again without touching stored content.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Lunara_Entities {

    /**
     * Wire registrations. Called once from the Lunara_Core bootstrap.
     */
    public static function init() {
        if ( ! apply_filters( 'lunara_enable_entity_graph', true ) ) {
            return;
        }

        add_action( 'init', array( __CLASS__, 'register_post_types' ), 5 );
        add_action( 'init', array( __CLASS__, 'register_taxonomies' ), 15 );
        add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
    }

    /**
     * Register the three entity post types.
     *
     * Note: `movie` adopts the orphaned rows already present in the database
     * (the type existed in an earlier build) — registering the same slug
     * makes that content editable again instead of stranding it.
     */
    public static function register_post_types() {
        register_post_type(
            'movie',
            array(
                'labels' => array(
                    'name'          => __( 'Film Dossiers', 'lunara-core' ),
                    'singular_name' => __( 'Film Dossier', 'lunara-core' ),
                    'add_new_item'  => __( 'Add New Film Dossier', 'lunara-core' ),
                    'edit_item'     => __( 'Edit Film Dossier', 'lunara-core' ),
                    'menu_name'     => __( 'Film Dossiers', 'lunara-core' ),
                ),
                'description'  => __( 'Core film entities: metadata, relationships, and award history.', 'lunara-core' ),
                'public'       => true,
                'has_archive'  => true,
                'rewrite'      => array( 'slug' => 'film' ),
                'menu_icon'    => 'dashicons-video-alt2',
                'menu_position' => 21,
                'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
                'show_in_rest' => true,
            )
        );

        register_post_type(
            'person',
            array(
                'labels' => array(
                    'name'          => __( 'Talent', 'lunara-core' ),
                    'singular_name' => __( 'Talent Profile', 'lunara-core' ),
                    'add_new_item'  => __( 'Add New Talent Profile', 'lunara-core' ),
                    'edit_item'     => __( 'Edit Talent Profile', 'lunara-core' ),
                    'menu_name'     => __( 'Talent', 'lunara-core' ),
                ),
                'description'  => __( 'Talent entities: directors, actors, and craftspeople.', 'lunara-core' ),
                'public'       => true,
                'has_archive'  => true,
                'rewrite'      => array( 'slug' => 'talent' ),
                'menu_icon'    => 'dashicons-groups',
                'menu_position' => 22,
                'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
                'show_in_rest' => true,
            )
        );

        // Relational join node: movie × category × ceremony × win state.
        // Not public — it renders THROUGH movie/person surfaces, never alone.
        register_post_type(
            'ledger_entry',
            array(
                'labels' => array(
                    'name'          => __( 'Ledger Entries', 'lunara-core' ),
                    'singular_name' => __( 'Ledger Entry', 'lunara-core' ),
                    'add_new_item'  => __( 'Add New Ledger Entry', 'lunara-core' ),
                    'edit_item'     => __( 'Edit Ledger Entry', 'lunara-core' ),
                    'menu_name'     => __( 'Oscar Ledger Entries', 'lunara-core' ),
                ),
                'description'  => __( 'Join nodes wiring movies into award categories, years, and win states.', 'lunara-core' ),
                'public'       => false,
                'show_ui'      => true,
                'menu_icon'    => 'dashicons-awards',
                'menu_position' => 23,
                'supports'     => array( 'title' ),
                'show_in_rest' => true,
            )
        );
    }

    /**
     * Studio / distributor taxonomy (spec §4A) — press contacts, campaign
     * priorities, and studio index collections hang off these terms later.
     */
    public static function register_taxonomies() {
        register_taxonomy(
            'lunara_studio',
            array( 'movie' ),
            array(
                'labels' => array(
                    'name'          => __( 'Studios', 'lunara-core' ),
                    'singular_name' => __( 'Studio', 'lunara-core' ),
                ),
                'public'       => true,
                'hierarchical' => false,
                'show_in_rest' => true,
                'rewrite'      => array( 'slug' => 'studio' ),
            )
        );
    }

    /**
     * One-time rewrite flush per plugin version, so new permalinks work
     * after a GitHub deploy (where the activation hook never re-runs).
     */
    public static function maybe_flush_rewrites() {
        if ( get_option( 'lunara_core_rewrite_version' ) !== LUNARA_CORE_VERSION ) {
            flush_rewrite_rules();
            update_option( 'lunara_core_rewrite_version', LUNARA_CORE_VERSION );
        }
    }
}
