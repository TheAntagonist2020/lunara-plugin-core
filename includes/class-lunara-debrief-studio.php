<?php
/**
 * Review-owned Debrief Studio administration.
 *
 * A native meta box on the Review editor. It reads and writes the same eight
 * post meta keys the Studio has always used, through the Debrief contract.
 * It needs no field plugin. This screen is private admin UI.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-lunara-debrief-contract.php';
require_once __DIR__ . '/class-lunara-review-readiness.php';
require_once __DIR__ . '/class-lunara-form-copy.php';

final class Lunara_Debrief_Studio {

    const META_BOX_ID   = 'lunara_debrief_studio';
    const NONCE_ACTION  = 'lunara_debrief_studio_save';
    const NONCE_NAME    = 'lunara_debrief_studio_nonce';
    const FIELD_NAME    = 'lunara_debrief_studio';
    const COPY_NAME     = 'lunara_debrief_studio_copy';
    const SEARCH_ACTION = 'lunara_debrief_studio_movie_search';
    const MOVIE_HOOK    = 'lunara_debrief_studio_movie_field';
    const SEARCH_LIMIT  = 12;

    /**
     * Whether the structured Studio can replace the legacy text inputs.
     *
     * The Studio needs Film Dossiers to pick from, and nothing else.
     *
     * @return bool
     */
    public static function is_available() {
        return function_exists( 'post_type_exists' ) && post_type_exists( 'movie' );
    }

    /**
     * Register admin-only Studio hooks.
     */
    public static function init() {
        add_action( 'add_meta_boxes_review', array( __CLASS__, 'add_meta_box' ) );
        add_action( 'save_post_review', array( __CLASS__, 'save' ), 20, 2 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'wp_ajax_' . self::SEARCH_ACTION, array( __CLASS__, 'ajax_movie_search' ) );
        add_action( 'admin_notices', array( __CLASS__, 'render_held_notice' ) );
    }

    /**
     * Add the Studio box to the Review editor.
     */
    public static function add_meta_box() {
        if ( ! self::is_available() ) {
            return;
        }

        add_meta_box(
            self::META_BOX_ID,
            __( 'Debrief Studio', 'lunara-core' ),
            array( __CLASS__, 'render_meta_box' ),
            'review',
            'normal',
            'high'
        );

        // WordPress's own Custom Fields box lists the Studio keys and posts
        // every one back on each save, through the registered sanitizers.
        remove_meta_box( 'postcustom', 'review', 'normal' );
    }

    /**
     * Load Studio assets only on Review edit screens.
     *
     * @param string $hook Admin hook suffix.
     */
    public static function enqueue_assets( $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || 'review' !== $screen->post_type ) {
            return;
        }

        $path    = LUNARA_CORE_DIR . 'assets/css/lunara-debrief-studio.css';
        $version = file_exists( $path ) ? (string) filemtime( $path ) : LUNARA_CORE_VERSION;

        wp_enqueue_style(
            'lunara-core-debrief-studio',
            LUNARA_CORE_URL . 'assets/css/lunara-debrief-studio.css',
            array(),
            $version
        );

        if ( ! self::is_available() ) {
            return;
        }

        $js_path = LUNARA_CORE_DIR . 'assets/js/lunara-debrief-studio.js';
        wp_enqueue_script(
            'lunara-core-debrief-studio',
            LUNARA_CORE_URL . 'assets/js/lunara-debrief-studio.js',
            array(),
            file_exists( $js_path ) ? (string) filemtime( $js_path ) : LUNARA_CORE_VERSION,
            true
        );
        wp_localize_script(
            'lunara-core-debrief-studio',
            'LunaraDebriefStudio',
            array(
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'action'   => self::SEARCH_ACTION,
                'nonce'    => wp_create_nonce( self::SEARCH_ACTION ),
                'reviewId' => self::current_review_id(),
                'strings'  => array(
                    'tooShort'  => __( 'Type at least two characters, or an IMDb title ID.', 'lunara-core' ),
                    'searching' => __( 'Searching Film Dossiers...', 'lunara-core' ),
                    'none'      => __( 'No Film Dossier matches. Check the spelling, or import the film below.', 'lunara-core' ),
                    'found'     => __( 'Choose a film from the list.', 'lunara-core' ),
                    'selected'  => __( 'Selected. Update the Review to save it.', 'lunara-core' ),
                    'failed'    => __( 'The search could not be completed. Refresh the editor and try again.', 'lunara-core' ),
                    'draft'     => __( 'Draft', 'lunara-core' ),
                ),
            )
        );
    }

    /**
     * Render the Studio.
     *
     * @param WP_Post $post Current Review.
     */
    public static function render_meta_box( $post ) {
        $review_id = is_object( $post ) && isset( $post->ID ) ? absint( $post->ID ) : 0;
        $values    = self::stored_values( $review_id );
        $roles     = Lunara_Debrief_Contract::roles();
        $sections  = array();

        foreach ( Lunara_Debrief_Contract::studio_fields() as $field ) {
            $sections[ $field['section'] ][] = $field;
        }

        wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

        echo '<div class="lunara-debrief-studio" data-lunara-copy="' . esc_attr( self::COPY_NAME ) . '" data-lunara-debrief-studio data-review-id="' . esc_attr( $review_id ) . '">';
        foreach ( $sections as $section => $fields ) {
            if ( 'overview' === $section ) {
                $title = __( 'Overview', 'lunara-core' );
            } elseif ( 'preview' === $section ) {
                $title = __( 'Preview and Readiness', 'lunara-core' );
            } else {
                $title = isset( $roles[ $section ]['label'] ) ? $roles[ $section ]['label'] : '';
            }

            echo '<section class="lunara-debrief-section lunara-debrief-section-' . esc_attr( $section ) . '" data-lunara-debrief-section="' . esc_attr( $section ) . '">';
            echo '<h3 class="lunara-debrief-section-title">' . esc_html( $title ) . '</h3>';
            echo '<div class="lunara-debrief-section-body">';
            foreach ( $fields as $field ) {
                self::render_field( $field, $review_id, $values );
            }
            echo '</div>';
            echo '</section>';
        }
        echo '</div>';

        Lunara_Form_Copy::flush( self::COPY_NAME );
    }

    /**
     * Render one Studio field as a plain input.
     *
     * The wrapper keeps the field key in data-key. The Review Intake script
     * finds the reason inputs and the preview by that key. Each control
     * also adds its hidden copy. See Lunara_Form_Copy.
     *
     * @param array<string,mixed> $field     Field definition.
     * @param int                 $review_id Review ID.
     * @param array<string,mixed> $values    Stored values by field name.
     */
    private static function render_field( $field, $review_id, $values ) {
        $name    = (string) $field['name'];
        $type    = (string) $field['type'];
        $id      = 'lunara-debrief-' . $name;
        $input   = self::FIELD_NAME . '[' . $name . ']';
        $copy    = self::COPY_NAME . '[' . $name . ']';
        $value   = isset( $values[ $name ] ) ? $values[ $name ] : '';
        $role    = isset( $field['role'] ) ? (string) $field['role'] : '';
        $classes = array( 'lunara-debrief-field', 'lunara-debrief-field-' . $type );
        if ( '' !== $role ) {
            $classes[] = 'lunara-debrief-role-' . $role;
        }

        echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-key="' . esc_attr( $field['key'] ) . '" data-name="' . esc_attr( $name ) . '"';
        if ( 'movie' === $type ) {
            echo ' data-lunara-debrief-film-field data-role="' . esc_attr( $role ) . '"';
        }
        echo '>';

        if ( 'summary' === $type ) {
            echo '<span class="lunara-debrief-label">' . esc_html( $field['label'] ) . '</span>';
            self::render_source_summary( $review_id );
        } elseif ( 'preview' === $type ) {
            echo '<span class="lunara-debrief-label">' . esc_html( $field['label'] ) . '</span>';
            echo '<div class="lunara-debrief-preview-slot" data-lunara-debrief-preview>';
            self::render_preview( $review_id );
            echo '</div>';
        } elseif ( 'select' === $type ) {
            $current = (string) $value;
            if ( 'debrief_status' === $name ) {
                $current = Lunara_Debrief_Contract::normalize_status( $current );
            }
            $current = '' !== $current ? $current : (string) $field['default'];
            $options = '';
            foreach ( $field['choices'] as $choice => $choice_label ) {
                $options .= '<option value="' . esc_attr( $choice ) . '"' . ( (string) $choice === $current ? ' selected' : '' ) . '>' . esc_html( $choice_label ) . '</option>';
            }
            echo '<label class="lunara-debrief-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
            echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" autocomplete="off">' . $options . '</select>';
            Lunara_Form_Copy::select( $copy, $options );
        } elseif ( 'textarea' === $type ) {
            echo '<label class="lunara-debrief-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
            echo '<textarea id="' . esc_attr( $id ) . '" class="widefat" name="' . esc_attr( $input ) . '" rows="' . esc_attr( isset( $field['rows'] ) ? absint( $field['rows'] ) : 3 ) . '" autocomplete="off">' . esc_textarea( (string) $value ) . '</textarea>';
            Lunara_Form_Copy::textarea( $copy, $value );
        } elseif ( 'movie' === $type ) {
            $named    = absint( $value ) ? '' : self::film_named_in_note( $review_id, $role, $values );
            $retained = $review_id ? Lunara_Debrief_Contract::parse_pairing_text( Lunara_Debrief_Contract::legacy_note( $review_id, $role ) ) : array();
            if ( $retained ) {
                // A note with more than one ID names its film with the first.
                $retained['imdb_id'] = Lunara_Debrief_Contract::normalize_imdb_title_id( $retained['raw'] );
            }
            self::render_movie_picker( $field, $id, $input, $copy, absint( $value ), $named, $retained );
        }

        if ( ! empty( $field['instructions'] ) ) {
            echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>';
        }

        if ( 'movie' === $type ) {
            /**
             * Fires under one Studio film picker.
             *
             * The private Movie importer prints its launcher here.
             *
             * @param array<string,mixed> $field Field with key, name and role.
             */
            do_action(
                self::MOVIE_HOOK,
                array(
                    'key'       => $field['key'],
                    'name'      => $name,
                    'role'      => $role,
                    'review_id' => $review_id,
                )
            );
        }

        echo '</div>';
    }

    /**
     * Render one searchable Film Dossier picker.
     *
     * The select holds the saved value and works with no script. The search
     * box has no name and no form owner, so it is never submitted and the
     * Enter key cannot save the Review.
     *
     * @param array<string,mixed> $field     Field definition.
     * @param string              $id        Element ID of the select.
     * @param string              $input     Input name.
     * @param string              $copy      Name of the hidden copy.
     * @param int                 $movie_id  Saved Movie ID.
     * @param string              $named     Film that the note names, when none is saved.
     * @param array<string,mixed> $retained  Parsed retained note. The readiness panel reads
     *                                       its film and reason while the Studio note is empty.
     */
    private static function render_movie_picker( $field, $id, $input, $copy, $movie_id, $named = '', $retained = array() ) {
        $search_id  = $id . '-search';
        $results_id = $id . '-results';
        $choice     = $movie_id ? self::movie_choice( $movie_id ) : array();

        /* translators: %s: film title and year, with its IMDb title ID. */
        $none    = '' !== $named ? sprintf( __( 'From the note: %s', 'lunara-core' ), $named ) : __( 'No film selected', 'lunara-core' );
        $options = '<option value="">' . esc_html( $none ) . '</option>';
        if ( ! empty( $choice ) ) {
            $options .= '<option value="' . esc_attr( $choice['id'] ) . '"'
                . ' data-status="' . esc_attr( (string) $choice['status'] ) . '"'
                . ' data-imdb-id="' . esc_attr( (string) $choice['imdb_title_id'] ) . '"'
                . ' data-public="' . ( ! empty( $choice['public'] ) ? '1' : '0' ) . '"'
                . ' selected>' . esc_html( $choice['label'] ) . '</option>';
        } elseif ( $movie_id ) {
            // Show a stored link the box cannot name, so the editor sees
            // it. The readiness check reports it.
            /* translators: %d: post ID. */
            $options .= '<option value="' . esc_attr( $movie_id ) . '" data-status="missing" data-imdb-id="" data-public="0" selected>' . esc_html( sprintf( __( 'Missing Film Dossier #%d', 'lunara-core' ), $movie_id ) ) . '</option>';
        }

        $retained_attributes = ! empty( $retained['imdb_id'] ) ? ' data-retained-imdb-id="' . esc_attr( $retained['imdb_id'] ) . '" data-retained-title="' . esc_attr( $retained['title'] ) . '" data-retained-year="' . esc_attr( $retained['year'] ) . '"' : '';
        $retained_attributes .= ! empty( $retained['reason'] ) ? ' data-retained-reason="1"' : '';

        echo '<label class="lunara-debrief-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
        echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" autocomplete="off" data-lunara-debrief-movie' . $retained_attributes . '>' . $options . '</select>';
        Lunara_Form_Copy::select( $copy, $options );

        echo '<label class="lunara-debrief-label lunara-debrief-search-label" for="' . esc_attr( $search_id ) . '">' . esc_html__( 'Find a Film Dossier', 'lunara-core' ) . '</label>';
        echo '<input type="search" id="' . esc_attr( $search_id ) . '" class="regular-text" form="' . esc_attr( $id . '-detached' ) . '" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'Title or IMDb ID, for example tt0068646', 'lunara-core' ) . '" aria-controls="' . esc_attr( $results_id ) . '" data-lunara-debrief-movie-search>';
        echo '<p class="lunara-debrief-search-status" role="status" aria-live="polite" aria-atomic="true" data-lunara-debrief-movie-status></p>';
        echo '<ul id="' . esc_attr( $results_id ) . '" class="lunara-debrief-results" hidden data-lunara-debrief-movie-results></ul>';
    }

    /**
     * Name the film of one role that only the note gives.
     *
     * @param int                 $review_id Review ID.
     * @param string              $role      Canonical role.
     * @param array<string,mixed> $values    Stored values by field name.
     * @return string Empty when the note names no film.
     */
    private static function film_named_in_note( $review_id, $role, $values ) {
        $roles = Lunara_Debrief_Contract::roles();
        if ( ! $review_id || ! isset( $roles[ $role ] ) ) {
            return '';
        }

        $film = Lunara_Debrief_Contract::companion_film( $review_id, $role, 0, $values[ $roles[ $role ]['reason_field'] ] ?? '' );
        if ( ! Lunara_Debrief_Contract::is_named_film( $film ) ) {
            return '';
        }

        $label = Lunara_Debrief_Contract::film_label( $film );
        return $label === $film['imdb_title_id'] ? $label : $label . ', ' . $film['imdb_title_id'];
    }

    /**
     * Describe one Movie for the picker.
     *
     * @param int $movie_id Movie post ID.
     * @return array<string,mixed> Empty when the post is not a Movie.
     */
    public static function movie_choice( $movie_id ) {
        $movie_id = absint( $movie_id );
        if ( ! $movie_id || 'movie' !== get_post_type( $movie_id ) ) {
            return array();
        }

        $film   = Lunara_Debrief_Contract::movie_reference( $movie_id );
        $status = function_exists( 'get_post_status' ) ? (string) get_post_status( $movie_id ) : '';
        $title  = trim( html_entity_decode( strip_tags( (string) $film['title'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $title ) {
            /* translators: %d: Movie post ID. */
            $title = sprintf( __( 'Untitled Film Dossier #%d', 'lunara-core' ), $movie_id );
        }

        $label = $title . ( '' !== (string) $film['year'] ? ' (' . $film['year'] . ')' : '' );
        if ( 'publish' !== $status && '' !== $status ) {
            $label .= ' - ' . ( 'draft' === $status ? __( 'Draft', 'lunara-core' ) : ucfirst( $status ) );
        }

        return array(
            'id'            => $movie_id,
            'title'         => $title,
            'year'          => (string) $film['year'],
            'imdb_title_id' => (string) $film['imdb_title_id'],
            'status'        => $status,
            'public'        => Lunara_Debrief_Contract::is_public_film_reference( $movie_id ),
            'label'         => $label,
        );
    }

    /**
     * Search published and draft Film Dossiers by title or IMDb ID.
     *
     * @param mixed $term Search text.
     * @return array<int,array<string,mixed>>
     */
    public static function search_movies( $term ) {
        $term = is_scalar( $term ) ? trim( (string) $term ) : '';
        $imdb = Lunara_Debrief_Contract::normalize_imdb_title_id( $term );
        if ( '' === $imdb && strlen( $term ) < 2 ) {
            return array();
        }

        $args = array(
            'post_type'              => 'movie',
            'post_status'            => array( 'publish', 'draft' ),
            'posts_per_page'         => self::SEARCH_LIMIT,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        );
        if ( '' !== $imdb ) {
            $args['meta_query'] = array(
                'relation' => 'OR',
                array(
                    'key'   => 'imdb_title_id',
                    'value' => $imdb,
                ),
                array(
                    'key'   => '_lunara_entity_id',
                    'value' => $imdb,
                ),
            );
        } else {
            $args['s'] = $term;
        }

        $ids    = get_posts( $args );
        $movies = array();
        foreach ( is_array( $ids ) ? $ids : array() as $movie_id ) {
            $movie_id = is_object( $movie_id ) && isset( $movie_id->ID ) ? absint( $movie_id->ID ) : absint( $movie_id );
            if ( ! $movie_id || ! current_user_can( 'read_post', $movie_id ) ) {
                continue;
            }
            $choice = self::movie_choice( $movie_id );
            if ( ! empty( $choice ) ) {
                $movies[] = $choice;
            }
        }

        return $movies;
    }

    /**
     * Answer the picker's search request.
     *
     * Requires the search nonce and the right to edit the Review being
     * edited. It only reads.
     */
    public static function ajax_movie_search() {
        check_ajax_referer( self::SEARCH_ACTION, 'nonce' );

        $review_id = isset( $_POST['review_id'] ) && is_scalar( $_POST['review_id'] ) ? absint( wp_unslash( $_POST['review_id'] ) ) : 0;
        if ( ! $review_id || 'review' !== get_post_type( $review_id ) || ! current_user_can( 'edit_post', $review_id ) || ! self::is_available() ) {
            wp_send_json_error( array( 'message' => __( 'You cannot search Film Dossiers for this Review.', 'lunara-core' ) ), 403 );
            return;
        }

        $term = isset( $_POST['term'] ) && is_scalar( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
        wp_send_json_success( array( 'movies' => self::search_movies( $term ) ) );
    }

    /**
     * Save the Studio fields.
     *
     * Returns at once when the Studio nonce is absent. A programmatic
     * wp_update_post() fires save_post with no form, and must change nothing.
     *
     * The box prints a hidden copy of every control (Lunara_Form_Copy).
     * Only a control the editor changed is cleaned and written. A control
     * that comes back as its copy did is left exactly as it is stored,
     * whatever is stored by then. A form without the copies is not complete
     * and saves nothing.
     *
     * A native save cannot block the Review save. When the editor changed
     * the Studio and Ready or Published fails validation, the Debrief is
     * stored as Incomplete and the editor gets a notice that lists what is
     * missing. When the editor changed nothing in the Studio, the stored
     * status stays as it is and the notice is only a warning.
     *
     * @param int          $post_id Review ID.
     * @param WP_Post|null $post    Saved Review.
     */
    public static function save( $post_id, $post = null ) {
        if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! is_scalar( $_POST[ self::NONCE_NAME ] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        $post_id = absint( $post_id );
        if ( ! $post_id
            || ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) )
            || ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) )
        ) {
            return;
        }

        // The form belongs to one Review. A save of any other Review in the
        // same request, for example one made by code, must not take its values.
        if ( ! isset( $_POST['post_ID'] ) || ! is_scalar( $_POST['post_ID'] ) || absint( wp_unslash( $_POST['post_ID'] ) ) !== $post_id ) {
            return;
        }

        // Review Intake strips a pasted inline Debrief with its own
        // wp_update_post(). That fires this hook a second time with the same
        // form. The form was handled already, and its values are older than
        // the fields the harvest has just filled.
        if ( class_exists( 'Lunara_Review_Draft_Import_Admin', false ) && Lunara_Review_Draft_Import_Admin::is_harvesting() ) {
            return;
        }

        $post_type = is_object( $post ) && isset( $post->post_type ) ? $post->post_type : get_post_type( $post_id );
        if ( 'review' !== $post_type || ! current_user_can( 'edit_post', $post_id ) || ! self::is_available() ) {
            return;
        }
        if ( ! isset( $_POST[ self::FIELD_NAME ] ) || ! is_array( $_POST[ self::FIELD_NAME ] ) ) {
            return;
        }

        $copies = Lunara_Form_Copy::posted( self::COPY_NAME );
        if ( null === $copies ) {
            return;
        }

        $raw     = wp_unslash( $_POST[ self::FIELD_NAME ] );
        $stored  = self::stored_values( $post_id );
        $changed = self::changed_submission( $raw, $copies );

        // A Review with no stored status shows Incomplete. Once the editor
        // changes the Studio, the status they saw is stored with the rest.
        if ( ! empty( $changed ) && '' === (string) $stored['debrief_status'] && ! isset( $changed['debrief_status'] ) ) {
            $submitted = self::sanitize_submission( $raw );
            if ( isset( $submitted['debrief_status'] ) ) {
                $changed['debrief_status'] = $submitted['debrief_status'];
            }
        }

        $source_imdb = isset( $_POST['lunara_imdb_title_id'] ) && is_scalar( $_POST['lunara_imdb_title_id'] )
            ? sanitize_text_field( wp_unslash( $_POST['lunara_imdb_title_id'] ) )
            : null;
        $check    = self::validate_values( $post_id, array_merge( $stored, $changed ), $source_imdb );
        $messages = array();
        foreach ( $check['errors'] as $error ) {
            $messages[] = $error['message'];
        }

        // Hold the status only when the editor changed the Studio in this
        // save. An untouched Studio keeps its stored status.
        $held = ! empty( $changed ) && ! empty( $messages );
        if ( $held ) {
            $changed['debrief_status'] = Lunara_Debrief_Contract::STATUS_INCOMPLETE;
        }

        foreach ( $changed as $name => $value ) {
            if ( (string) $value === (string) $stored[ $name ] ) {
                continue;
            }
            if ( ! Lunara_Debrief_Contract::write_field( $post_id, $name, $value ) ) {
                $held       = true;
                $messages[] = __( 'A Debrief field could not be saved. Update the Review again.', 'lunara-core' );
            }
        }

        if ( empty( $messages ) ) {
            delete_transient( self::notice_key( $post_id ) );
            return;
        }

        set_transient(
            self::notice_key( $post_id ),
            array(
                'requested' => $check['status'],
                'held'      => $held,
                'messages'  => array_values( array_unique( $messages ) ),
            ),
            300
        );
    }

    /**
     * The submitted Studio fields the editor changed, sanitized.
     *
     * A control that came back as its hidden copy did was not changed. It
     * is not returned, so it is never cleaned and never written.
     *
     * @param mixed               $raw    Unslashed submission.
     * @param array<string,mixed> $copies Unslashed hidden copies, from Lunara_Form_Copy::posted().
     * @return array<string,mixed>
     */
    public static function changed_submission( $raw, $copies ) {
        $changed = array();
        if ( ! is_array( $raw ) ) {
            return $changed;
        }

        foreach ( self::sanitize_submission( $raw ) as $name => $value ) {
            if ( ! Lunara_Form_Copy::is_untouched( $raw, $copies, $name, self::COPY_NAME ) ) {
                $changed[ $name ] = $value;
            }
        }

        return $changed;
    }

    /**
     * Sanitize the submitted Studio fields. Only submitted fields return.
     *
     * A film value must be the ID of a Movie post, or it becomes none.
     *
     * @param mixed $raw Unslashed submission.
     * @return array<string,mixed>
     */
    public static function sanitize_submission( $raw ) {
        $values = array();
        if ( ! is_array( $raw ) ) {
            return $values;
        }

        foreach ( Lunara_Debrief_Contract::storage_fields() as $name => $definition ) {
            if ( ! array_key_exists( $name, $raw ) || ! is_scalar( $raw[ $name ] ) ) {
                continue;
            }

            $value = Lunara_Entity_Meta::sanitize_value( $raw[ $name ], $definition );
            if ( 'id' === $definition['type'] ) {
                $value = absint( $value );
                if ( $value && 'movie' !== get_post_type( $value ) ) {
                    $value = 0;
                }
            }
            $values[ $name ] = $value;
        }

        return $values;
    }

    /**
     * Check Studio values against the Debrief contract.
     *
     * Incomplete work has no errors. Ready and Published need exactly three
     * companion films, each with a reason, and a reviewed film. A film is the
     * chosen Film Dossier, or the film that the note names with its IMDb
     * title ID.
     *
     * @param int                 $review_id   Review ID.
     * @param array<string,mixed> $values      Studio values by field name.
     * @param string|null         $source_imdb Submitted Review IMDb ID. Null reads the saved one.
     * @return array<string,mixed> status, errors (field, key, message), validation.
     */
    public static function validate_values( $review_id, $values, $source_imdb = null ) {
        $review_id = absint( $review_id );
        $values    = is_array( $values ) ? $values : array();
        $status    = sanitize_key( (string) ( $values['debrief_status'] ?? Lunara_Debrief_Contract::STATUS_INCOMPLETE ) );
        $known     = Lunara_Debrief_Contract::normalize_status( $status );
        if ( '' !== $known ) {
            $status = $known;
        } elseif ( '' === $status ) {
            $status = Lunara_Debrief_Contract::STATUS_INCOMPLETE;
        }

        if ( null === $source_imdb ) {
            $source_imdb = Lunara_Review_Metadata::read( $review_id, '_lunara_imdb_title_id' );
        }
        $source_imdb = Lunara_Debrief_Contract::normalize_imdb_title_id( $source_imdb );
        $source      = Lunara_Debrief_Contract::public_movie_reference_by_imdb( $source_imdb, $review_id );
        if ( ! $source['movie_id'] && '' !== $source_imdb ) {
            $source['imdb_title_id'] = $source_imdb;
        }

        $pairings = array();
        foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
            $reason = sanitize_textarea_field( (string) ( $values[ $definition['reason_field'] ] ?? '' ) );
            $legacy = Lunara_Debrief_Contract::legacy_note( $review_id, $role );
            $film   = Lunara_Debrief_Contract::companion_film( $review_id, $role, absint( $values[ $definition['movie_field'] ] ?? 0 ), $reason );
            if ( '' === $reason ) {
                $reason = Lunara_Debrief_Contract::parse_pairing_text( $legacy )['reason'];
            }

            $pairings[] = array(
                'role'             => $role,
                'film'             => $film,
                'editorial_reason' => $reason,
                'legacy_value'     => $legacy,
            );
        }

        $result = Lunara_Debrief_Contract::validate(
            array(
                'status'        => $status,
                'review_id'     => $review_id,
                'reviewed_film' => $source,
                'pairings'      => $pairings,
            )
        );

        $names  = array();
        foreach ( Lunara_Debrief_Contract::storage_fields() as $name => $definition ) {
            $names[ $definition['key'] ] = $name;
        }

        $errors = array();
        foreach ( $result['errors'] as $issue ) {
            $field_key = self::field_key_for_issue( $issue );
            $errors[]  = array(
                'field'   => isset( $names[ $field_key ] ) ? $names[ $field_key ] : '',
                'key'     => $field_key,
                'code'    => (string) ( $issue['code'] ?? '' ),
                'message' => (string) ( $issue['message'] ?? '' ),
            );
        }

        return array(
            'status'     => $status,
            'errors'     => $errors,
            'validation' => $result,
        );
    }

    /**
     * Tell the editor what is missing from a Ready or Published Debrief.
     *
     * The notice says whether the status was held as Incomplete or left as
     * it was.
     */
    public static function render_held_notice() {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen || 'review' !== $screen->post_type || 'post' !== ( $screen->base ?? '' ) ) {
            return;
        }

        $review_id = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
        if ( ! $review_id || ! current_user_can( 'edit_post', $review_id ) ) {
            return;
        }

        $notice = get_transient( self::notice_key( $review_id ) );
        if ( ! is_array( $notice ) || empty( $notice['messages'] ) || ! is_array( $notice['messages'] ) ) {
            return;
        }
        delete_transient( self::notice_key( $review_id ) );

        echo '<div class="notice notice-warning is-dismissible lunara-debrief-held-notice">';
        if ( ! isset( $notice['held'] ) || $notice['held'] ) {
            echo '<p><strong>' . esc_html__( 'The Debrief was saved as Incomplete.', 'lunara-core' ) . '</strong> ';
            echo esc_html__( 'The Review itself was saved. Fix these in Debrief Studio, then choose the status again.', 'lunara-core' ) . '</p>';
        } else {
            echo '<p><strong>' . esc_html__( 'The Debrief needs attention.', 'lunara-core' ) . '</strong> ';
            echo esc_html__( 'The Review was saved and the Debrief status was not changed. Fix these in Debrief Studio:', 'lunara-core' ) . '</p>';
        }
        echo '<ul class="ul-disc">';
        foreach ( $notice['messages'] as $message ) {
            if ( is_scalar( $message ) && '' !== trim( (string) $message ) ) {
                echo '<li>' . esc_html( (string) $message ) . '</li>';
            }
        }
        echo '</ul>';
        echo '</div>';
    }

    /**
     * Render the source-film summary in the Studio overview.
     *
     * @param int $review_id Review ID. 0 reads the current editor request.
     */
    public static function render_source_summary( $review_id = 0 ) {
        $review_id = is_scalar( $review_id ) ? absint( $review_id ) : 0;
        $review_id = $review_id ? $review_id : self::current_review_id();
        if ( ! $review_id ) {
            echo '<div class="lunara-debrief-source is-pending">';
            echo '<strong>' . esc_html__( 'Source film pending', 'lunara-core' ) . '</strong>';
            echo '<span>' . esc_html__( 'Save the Review with its IMDb title ID to connect the canonical film entity.', 'lunara-core' ) . '</span>';
            echo '</div>';
            return;
        }

        $record = Lunara_Debrief_Contract::record_from_review( $review_id );
        $film   = $record['reviewed_film'];
        $title  = trim( (string) $film['title'] );
        $year   = trim( (string) $film['year'] );
        $imdb   = trim( (string) $film['imdb_title_id'] );
        $public = Lunara_Debrief_Contract::is_public_film_reference( $film );

        echo '<div class="lunara-debrief-source' . ( $public ? ' is-linked' : ' is-pending' ) . '">';
        echo '<span class="lunara-debrief-source-mark" aria-hidden="true">D</span>';
        echo '<div class="lunara-debrief-source-copy">';
        echo '<strong>' . esc_html( '' !== $title ? $title : __( 'Canonical film not linked yet', 'lunara-core' ) ) . '</strong>';
        echo '<span>';
        if ( '' !== $year ) {
            echo esc_html( $year ) . ' · ';
        }
        echo esc_html( '' !== $imdb ? $imdb : __( 'Add a valid IMDb title ID in Review metadata', 'lunara-core' ) );
        echo '</span>';
        echo '</div>';
        if ( $public && function_exists( 'get_edit_post_link' ) ) {
            $edit_link = get_edit_post_link( $film['movie_id'] );
            if ( $edit_link ) {
                echo '<a class="button button-secondary" href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Open Film Record', 'lunara-core' ) . '</a>';
            }
        }
        echo '</div>';
    }

    /**
     * Render the saved Debrief preview and readiness report.
     *
     * @param int $review_id Review ID. 0 reads the current editor request.
     */
    public static function render_preview( $review_id = 0 ) {
        $review_id = is_scalar( $review_id ) ? absint( $review_id ) : 0;
        $review_id = $review_id ? $review_id : self::current_review_id();
        if ( ! $review_id ) {
            echo '<p class="description">' . esc_html__( 'Save the Review once to activate the Debrief preview.', 'lunara-core' ) . '</p>';
            return;
        }

        $record     = Lunara_Debrief_Contract::record_from_review( $review_id );
        $validation = Lunara_Debrief_Contract::validate( $record );
        $status     = $record['status'];
        $uses_legacy_fallback = self::uses_legacy_pairing_fallback( $review_id );

        echo '<div class="lunara-debrief-readiness">';
        echo '<div class="lunara-debrief-readiness-head">';
        echo '<div>';
        echo '<span class="lunara-debrief-eyebrow">' . esc_html__( 'Saved Preview', 'lunara-core' ) . '</span>';
        echo '<h3>' . esc_html__( 'What should I watch now?', 'lunara-core' ) . '</h3>';
        echo '</div>';
        echo '<span class="lunara-debrief-status is-' . esc_attr( $status ) . '">' . esc_html( ucfirst( $status ) ) . '</span>';
        echo '</div>';

        if ( $validation['complete'] ) {
            echo '<p class="lunara-debrief-readiness-note is-complete">' . esc_html__( 'All three companion films and editorial reasons are complete.', 'lunara-core' ) . '</p>';
        } else {
            $issues = array_merge( $validation['errors'], $validation['warnings'] );
            echo '<div class="lunara-debrief-readiness-note is-incomplete">';
            echo '<strong>' . esc_html__( 'Still needed before Ready:', 'lunara-core' ) . '</strong>';
            echo '<ul>';
            foreach ( $issues as $issue ) {
                echo '<li>' . esc_html( $issue['message'] ) . '</li>';
            }
            echo '</ul>';
            echo '</div>';
        }

        // One calm line. A film without a Film Dossier is not a missing film.
        $without_dossier = array_column( $validation['advisories'], 'film' );
        if ( ! empty( $without_dossier ) ) {
            echo '<p class="lunara-debrief-readiness-note is-advisory">';
            /* translators: %s: list of film titles. */
            echo esc_html( sprintf( __( 'No Film Dossier yet for %s. This does not block Ready.', 'lunara-core' ), implode( ', ', $without_dossier ) ) );
            echo '</p>';
        }

        if ( $uses_legacy_fallback ) {
            echo '<p class="lunara-debrief-readiness-note is-legacy">';
            echo esc_html__( 'This read-only preview is using retained legacy pairing fields wherever Debrief Studio is still empty. Nothing is migrated or overwritten here.', 'lunara-core' );
            echo '</p>';
        }

        $press = Lunara_Review_Readiness::evaluate( $review_id, array( 'debrief_record' => $record ) );
        echo '<div class="lunara-debrief-press-readiness is-' . ( $press['ready'] ? 'ready' : 'attention' ) . '" data-lunara-debrief-press-readiness>';
        echo '<div class="lunara-debrief-press-readiness-head">';
        echo '<strong>' . esc_html__( 'Press & Debrief Readiness', 'lunara-core' ) . '</strong>';
        echo '<span>' . esc_html( sprintf( __( '%1$d of %2$d required checks ready', 'lunara-core' ), $press['passed_required'], $press['total_required'] ) ) . '</span>';
        echo '</div>';
        echo '<ul class="lunara-debrief-press-readiness-list">';
        foreach ( $press['checks'] as $check ) {
            echo '<li class="is-' . esc_attr( $check['status'] ) . '" data-check="' . esc_attr( $check['key'] ) . '">';
            echo '<strong>' . esc_html( $check['label'] ) . ':</strong> ';
            echo esc_html( $check['summary'] );
            echo '</li>';
        }
        echo '</ul>';
        echo '</div>';

        echo self::pairing_preview_html( $review_id, $record['pairings'] );
        echo '<p class="description lunara-debrief-preview-caption">' . esc_html__( 'This preview reflects saved fields. Update the Review to refresh it.', 'lunara-core' ) . '</p>';
        echo '</div>';
    }

    /**
     * Build the shared rich Pair It With preview for Studio and draft import.
     *
     * This is deliberately read-only. It may consume theme enrichment helpers
     * when available, but it always has a local Core fallback.
     *
     * @param int          $review_id Owning Review ID.
     * @param array<mixed> $pairings Canonical or importer pairing rows.
     * @return string
     */
    public static function pairing_preview_html( $review_id, $pairings ) {
        $review_id       = absint( $review_id );
        $by_role         = array();
        $oscars_resolved = array();

        foreach ( is_array( $pairings ) ? $pairings : array() as $key => $pairing ) {
            $had_oscars = is_array( $pairing ) && isset( $pairing['oscars'] ) && is_array( $pairing['oscars'] );
            if ( ! is_array( $pairing ) ) {
                $pairing = array( 'legacy_value' => (string) $pairing );
            }

            $fallback_role = is_string( $key ) ? $key : '';
            $normalized    = Lunara_Debrief_Contract::normalize_pairing( $pairing, $fallback_role );
            $role          = $normalized['role'];
            if ( '' === $role || isset( $by_role[ $role ] ) ) {
                continue;
            }

            $film = $normalized['film'];
            if ( ! empty( $film['movie_id'] ) ) {
                $canonical = Lunara_Debrief_Contract::movie_reference( $film['movie_id'], $review_id );
                if ( ! empty( $canonical['movie_id'] ) ) {
                    $film = $canonical;
                }
            } elseif ( ! empty( $film['imdb_title_id'] ) ) {
                $canonical = Lunara_Debrief_Contract::public_movie_reference_by_imdb( $film['imdb_title_id'], $review_id );
                if ( ! empty( $canonical['movie_id'] ) ) {
                    $film = $canonical;
                }
            }

            $normalized['film']       = $film;
            $by_role[ $role ]         = $normalized;
            $oscars_resolved[ $role ] = $had_oscars && '' !== (string) ( $film['imdb_title_id'] ?? '' );
        }

        foreach ( array_keys( Lunara_Debrief_Contract::roles() ) as $role ) {
            if ( ! isset( $by_role[ $role ] ) ) {
                $by_role[ $role ] = Lunara_Debrief_Contract::empty_pairing( $role );
            }
        }

        ob_start();
        echo '<div class="lunara-pair-preview">';
        echo '<div class="lunara-pair-preview-head">';
        echo '<strong>' . esc_html__( 'Pair It With Preview', 'lunara-core' ) . '</strong>';
        echo '<span>' . esc_html__( 'Read-only check for title, poster, IMDb link, and Oscar Ledger status.', 'lunara-core' ) . '</span>';
        echo '</div>';
        echo '<div class="lunara-pair-preview-grid">';
        foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
            self::render_rich_pairing_card( $review_id, $definition['label'], $by_role[ $role ], ! empty( $oscars_resolved[ $role ] ) );
        }
        echo '</div>';
        echo '</div>';
        return (string) ob_get_clean();
    }

    /**
     * Render one rich pairing card using only local data and optional helpers.
     *
     * @param int                 $review_id       Review ID.
     * @param string              $role_label      Human role label.
     * @param array<string,mixed> $pairing         Normalized pairing.
     * @param bool                $oscars_resolved Whether pairing already resolved oscars_summary() for its IMDb ID.
     */
    private static function render_rich_pairing_card( $review_id, $role_label, $pairing, $oscars_resolved = false ) {
        $film      = $pairing['film'];
        $movie_id  = absint( $film['movie_id'] ?? 0 );
        $raw       = self::pairing_display_value( $pairing );
        $enriched  = function_exists( 'lunara_parse_pair_it_with_value' )
            ? lunara_parse_pair_it_with_value( $raw, $review_id )
            : array();
        $title     = trim( (string) ( $film['title'] ?? '' ) );
        $title     = '' !== $title ? $title : trim( (string) ( $enriched['title'] ?? '' ) );
        $year      = trim( (string) ( $film['year'] ?? '' ) );
        $year      = '' !== $year ? $year : trim( (string) ( $enriched['year'] ?? '' ) );
        $imdb_id   = Lunara_Debrief_Contract::normalize_imdb_title_id( $film['imdb_title_id'] ?? '' );
        $imdb_id   = '' !== $imdb_id ? $imdb_id : Lunara_Debrief_Contract::normalize_imdb_title_id( $enriched['tt'] ?? '' );
        $reason    = trim( (string) ( $pairing['editorial_reason'] ?? '' ) );
        $reason    = '' !== $reason ? $reason : trim( (string) ( $enriched['note'] ?? '' ) );
        $warnings  = isset( $enriched['warnings'] ) && is_array( $enriched['warnings'] ) ? $enriched['warnings'] : array();
        $poster    = trim( (string) ( $enriched['poster_html'] ?? '' ) );
        $imdb_href = '' !== $imdb_id ? 'https://www.imdb.com/title/' . $imdb_id . '/' : '';
        $internal  = trim( (string) ( $enriched['internal_href'] ?? '' ) );
        $permalink = trim( (string) ( $film['permalink'] ?? '' ) );

        if ( '' === $internal && '' !== $imdb_id && function_exists( 'lunara_get_internal_title_reference_url' ) ) {
            $internal = (string) lunara_get_internal_title_reference_url( $imdb_id, $review_id );
        }

        if ( '' === $poster && $movie_id && function_exists( 'get_post_thumbnail_id' ) && function_exists( 'wp_get_attachment_image' ) ) {
            $poster_id = absint( get_post_thumbnail_id( $movie_id ) );
            if ( $poster_id ) {
                $poster = wp_get_attachment_image(
                    $poster_id,
                    'medium',
                    false,
                    array(
                        'class'    => 'lunara-pair-preview-thumb',
                        'loading'  => 'lazy',
                        'decoding' => 'async',
                        'alt'      => '' !== $title ? $title . ' poster' : '',
                    )
                );
            }
        }

        $oscars = isset( $pairing['oscars'] ) && is_array( $pairing['oscars'] )
            ? $pairing['oscars']
            : Lunara_Debrief_Contract::empty_oscars_summary();
        if ( ! $oscars_resolved && empty( $oscars['available'] ) && '' !== $imdb_id ) {
            $oscars = Lunara_Debrief_Contract::oscars_summary( $imdb_id );
        }
        if ( empty( $oscars['available'] ) && isset( $enriched['counts'] ) && is_array( $enriched['counts'] ) ) {
            $oscars = Lunara_Debrief_Contract::normalize_oscars_summary( $enriched['counts'], $imdb_id );
        }
        $noms = absint( $oscars['nominations'] ?? 0 );
        $wins = absint( $oscars['wins'] ?? 0 );

        $title_href = '' !== $internal ? $internal : ( '' !== $permalink ? $permalink : $imdb_href );
        $link_type  = '';
        if ( '' !== $internal ) {
            $enriched_type = trim( (string) ( $enriched['title_href_type'] ?? '' ) );
            $link_type = in_array( $enriched_type, array( 'review', 'oscar' ), true )
                ? $enriched_type
                : ( false !== strpos( $internal, '/reviews/' ) ? 'review' : 'oscar' );
        } elseif ( '' !== $permalink ) {
            $link_type = 'film';
        } elseif ( '' !== $imdb_href ) {
            $link_type = 'imdb';
        }

        $is_empty = '' === $title && '' === $imdb_id && '' === $reason;
        $classes  = array( 'lunara-pair-preview-card' );
        $classes[] = $is_empty ? 'is-empty' : ( empty( $warnings ) ? 'is-ready' : 'is-warning' );

        echo '<article class="' . esc_attr( implode( ' ', $classes ) ) . '">';
        echo '<div class="lunara-pair-preview-media">';
        echo '' !== $poster ? wp_kses_post( $poster ) : esc_html__( 'No poster', 'lunara-core' );
        echo '</div>';
        echo '<div>';
        echo '<p class="lunara-pair-preview-role">' . esc_html( $role_label ) . '</p>';
        echo '<p class="lunara-pair-preview-title">';
        $display_title = '' !== $title ? $title . ( '' !== $year ? ' (' . $year . ')' : '' ) : __( 'Not filled yet', 'lunara-core' );
        if ( '' !== $title_href && ! $is_empty ) {
            echo '<a href="' . esc_url( $title_href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $display_title ) . '</a>';
        } else {
            echo esc_html( $display_title );
        }
        echo '</p>';
        if ( '' !== $reason ) {
            echo '<p class="lunara-pair-preview-note">' . esc_html( $reason ) . '</p>';
        }
        echo '<div class="lunara-pair-preview-chips">';
        if ( '' !== $imdb_id ) {
            echo '<a class="lunara-pair-preview-chip" href="' . esc_url( $imdb_href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( strtoupper( $imdb_id ) ) . '</a>';
        }
        if ( '' !== $poster ) {
            echo '<span class="lunara-pair-preview-chip">' . esc_html__( 'Poster ready', 'lunara-core' ) . '</span>';
        }
        if ( $noms > 0 || $wins > 0 ) {
            $oscars_label = sprintf( __( 'Oscar Ledger: %1$d noms / %2$d wins', 'lunara-core' ), $noms, $wins );
            if ( ! empty( $oscars['url'] ) ) {
                echo '<a class="lunara-pair-preview-chip" href="' . esc_url( $oscars['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $oscars_label ) . '</a>';
            } else {
                echo '<span class="lunara-pair-preview-chip">' . esc_html( $oscars_label ) . '</span>';
            }
        } elseif ( '' !== $imdb_id ) {
            echo '<span class="lunara-pair-preview-chip is-muted">' . esc_html__( 'No Oscar Ledger data', 'lunara-core' ) . '</span>';
        }
        if ( 'review' === $link_type ) {
            echo '<span class="lunara-pair-preview-chip">' . esc_html__( 'Links to Lunara Film review', 'lunara-core' ) . '</span>';
        } elseif ( 'oscar' === $link_type ) {
            echo '<span class="lunara-pair-preview-chip">' . esc_html__( 'Links to Oscar page', 'lunara-core' ) . '</span>';
        } elseif ( 'film' === $link_type ) {
            echo '<span class="lunara-pair-preview-chip">' . esc_html__( 'Links to Lunara Film dossier', 'lunara-core' ) . '</span>';
        } elseif ( 'imdb' === $link_type ) {
            echo '<span class="lunara-pair-preview-chip is-muted">' . esc_html__( 'IMDb fallback', 'lunara-core' ) . '</span>';
        }
        echo '</div>';
        if ( ! empty( $warnings ) ) {
            echo '<ul class="lunara-pair-preview-warnings">';
            foreach ( $warnings as $warning ) {
                echo '<li>' . esc_html( $warning ) . '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
        echo '</article>';
    }

    /** Build one theme-compatible pairing value from canonical fields. */
    private static function pairing_display_value( $pairing ) {
        $film   = $pairing['film'];
        $title  = trim( (string) ( $film['title'] ?? '' ) );
        $year   = trim( (string) ( $film['year'] ?? '' ) );
        $imdb   = Lunara_Debrief_Contract::normalize_imdb_title_id( $film['imdb_title_id'] ?? '' );
        $reason = trim( (string) ( $pairing['editorial_reason'] ?? '' ) );
        if ( ! empty( $pairing['legacy_value'] ) && ( '' === $title || '' === $imdb || '' === $reason ) ) {
            return trim( (string) $pairing['legacy_value'] );
        }

        $value  = $title . ( '' !== $year ? ' (' . $year . ')' : '' );
        $value .= '' !== $reason ? ' — ' . $reason : '';
        $value .= '' !== $imdb ? ' | IMDb: ' . $imdb : '';
        return trim( $value );
    }

    /** Whether saved canonical fields are currently falling back to legacy. */
    private static function uses_legacy_pairing_fallback( $review_id ) {
        foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
            if ( '' === Lunara_Debrief_Contract::legacy_note( $review_id, $role ) ) {
                continue;
            }

            $reason = trim( (string) Lunara_Debrief_Contract::read_field( $review_id, $definition['reason_field'] ) );
            if ( '' === $reason || (
                ! Lunara_Debrief_Contract::read_field( $review_id, $definition['movie_field'] )
                && '' === Lunara_Debrief_Contract::normalize_imdb_title_id( $reason )
            ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The eight stored Studio values of one Review.
     *
     * @param int $review_id Review ID.
     * @return array<string,mixed>
     */
    private static function stored_values( $review_id ) {
        $values = array();
        foreach ( array_keys( Lunara_Debrief_Contract::storage_fields() ) as $name ) {
            $values[ $name ] = $review_id ? Lunara_Debrief_Contract::read_field( $review_id, $name ) : '';
        }

        return $values;
    }

    /**
     * Name of the short-lived notice for one Review and the current user.
     *
     * @param int $review_id Review ID.
     * @return string
     */
    private static function notice_key( $review_id ) {
        $user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
        return 'lunara_debrief_held_' . absint( $review_id ) . '_' . $user_id;
    }

    /**
     * Map a validation issue to the field key an editor should fix.
     *
     * @param array<string,string> $issue Validation issue.
     * @return string
     */
    private static function field_key_for_issue( $issue ) {
        $path = (string) ( $issue['path'] ?? '' );
        if ( 'status' === $path || 'reviewed_film' === $path || 0 === strpos( $path, 'pairings' ) && false === strpos( $path, '.' ) ) {
            return Lunara_Debrief_Contract::FIELD_STATUS_KEY;
        }

        foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
            if ( false === strpos( $path, 'pairings.' . $role ) ) {
                continue;
            }

            return false !== strpos( $path, 'editorial_reason' )
                ? $definition['reason_field_key']
                : $definition['movie_field_key'];
        }

        return Lunara_Debrief_Contract::FIELD_STATUS_KEY;
    }

    /**
     * Current Review ID in the editor request.
     *
     * @return int
     */
    private static function current_review_id() {
        if ( isset( $_POST['post_ID'] ) && is_scalar( $_POST['post_ID'] ) ) {
            return absint( wp_unslash( $_POST['post_ID'] ) );
        }
        if ( isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) {
            return absint( wp_unslash( $_GET['post'] ) );
        }

        global $post;
        return is_object( $post ) && isset( $post->ID ) ? absint( $post->ID ) : 0;
    }
}
