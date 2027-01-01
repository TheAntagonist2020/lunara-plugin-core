<?php
/**
 * Native editor boxes for Film Dossier, Talent Profile and Ledger Entry.
 *
 * Each box reads and writes the existing post meta through
 * Lunara_Entity_Meta. Nothing is migrated. No field plugin is needed.
 *
 * Save rules:
 * - A save with no box nonce changes nothing. A programmatic
 *   wp_update_post() fires save_post with no form.
 * - The box prints a hidden copy of every control (Lunara_Form_Copy). A
 *   control that comes back as its copy did was not edited. Its field is not
 *   cleaned, not checked and not written, so an older value that today's
 *   rules would refuse stays as it is and raises no warning. Most of this
 *   data is written by the Oscars Ledger graph builder. A form that was
 *   loaded before another writer changed the post cannot put the older
 *   values back.
 * - A form that arrives without the copies is not complete. Nothing is saved.
 * - An edited field is written only when its value changed.
 * - In an edited row table, a cell that is already stored keeps its stored
 *   value. In an edited list, a link that is already stored is kept.
 * - An empty row table deletes the rows it owned and nothing else.
 *
 * These screens are private admin UI.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-lunara-entity-meta.php';
require_once __DIR__ . '/class-lunara-form-copy.php';

final class Lunara_Entity_Admin {

    const NONCE_ACTION  = 'lunara_entity_fields_save';
    const NONCE_NAME    = 'lunara_entity_fields_nonce';
    const FIELD_NAME    = 'lunara_entity';
    const COPY_NAME     = 'lunara_entity_copy';
    const PRINTED_NAME  = 'lunara_entity_printed';
    const SEARCH_ACTION = 'lunara_entity_post_search';
    const SEARCH_LIMIT  = 12;
    const SCRIPT_HANDLE = 'lunara-core-meta-fields';

    /**
     * The three boxes, by post type.
     *
     * @return array<string,array<string,string>>
     */
    public static function boxes() {
        return array(
            'movie'        => array(
                'id'    => 'lunara_movie_fields',
                'title' => __( 'Film Dossier Details', 'lunara-core' ),
            ),
            'person'       => array(
                'id'    => 'lunara_person_fields',
                'title' => __( 'Talent Profile Details', 'lunara-core' ),
            ),
            'ledger_entry' => array(
                'id'    => 'lunara_ledger_entry_fields',
                'title' => __( 'Ledger Entry Details', 'lunara-core' ),
            ),
        );
    }

    /**
     * Post types that get a box.
     *
     * @return array<int,string>
     */
    public static function post_types() {
        return array( 'movie', 'person', 'ledger_entry' );
    }

    /**
     * Register admin-only hooks.
     *
     * This runs while plugins load. It must not translate anything yet, so
     * it does not touch the box titles.
     */
    public static function init() {
        foreach ( self::post_types() as $post_type ) {
            add_action( 'add_meta_boxes_' . $post_type, array( __CLASS__, 'add_meta_box' ) );
            add_action( 'save_post_' . $post_type, array( __CLASS__, 'save' ), 10, 2 );
        }
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'wp_ajax_' . self::SEARCH_ACTION, array( __CLASS__, 'ajax_post_search' ) );
        add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
    }

    /**
     * Add the box for the post being edited.
     *
     * @param WP_Post|null $post Post being edited.
     */
    public static function add_meta_box( $post = null ) {
        $post_type = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : '';
        $boxes     = self::boxes();
        if ( ! isset( $boxes[ $post_type ] ) ) {
            return;
        }

        add_meta_box(
            $boxes[ $post_type ]['id'],
            $boxes[ $post_type ]['title'],
            array( __CLASS__, 'render_meta_box' ),
            $post_type,
            'normal',
            'high'
        );

        // WordPress's own Custom Fields box lists these keys and posts every
        // one back on each save, through the registered sanitizers.
        remove_meta_box( 'postcustom', $post_type, 'normal' );
    }

    /**
     * Load the field script and stylesheet on the three edit screens only.
     *
     * @param string $hook Admin hook suffix.
     */
    public static function enqueue_assets( $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen    = get_current_screen();
        $post_type = $screen && isset( $screen->post_type ) ? (string) $screen->post_type : '';
        $boxes     = self::boxes();
        if ( ! isset( $boxes[ $post_type ] ) ) {
            return;
        }

        self::enqueue_field_assets( 'movie' === $post_type );
    }

    /**
     * Enqueue the shared field assets. The Essay Builder box uses them too.
     *
     * The caller has already checked the screen.
     *
     * @param bool $with_media Whether the screen has an image field.
     */
    public static function enqueue_field_assets( $with_media = false ) {
        if ( $with_media && function_exists( 'wp_enqueue_media' ) ) {
            wp_enqueue_media();
        }

        $css = LUNARA_CORE_DIR . 'assets/css/lunara-meta-fields.css';
        $js  = LUNARA_CORE_DIR . 'assets/js/lunara-meta-fields.js';

        wp_enqueue_style(
            self::SCRIPT_HANDLE,
            LUNARA_CORE_URL . 'assets/css/lunara-meta-fields.css',
            array(),
            file_exists( $css ) ? (string) filemtime( $css ) : LUNARA_CORE_VERSION
        );
        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            LUNARA_CORE_URL . 'assets/js/lunara-meta-fields.js',
            array(),
            file_exists( $js ) ? (string) filemtime( $js ) : LUNARA_CORE_VERSION,
            true
        );
        wp_localize_script(
            self::SCRIPT_HANDLE,
            'LunaraMetaFields',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'action'  => self::SEARCH_ACTION,
                'nonce'   => wp_create_nonce( self::SEARCH_ACTION ),
                'strings' => array(
                    'tooShort'    => __( 'Type at least two characters.', 'lunara-core' ),
                    'searching'   => __( 'Searching...', 'lunara-core' ),
                    'none'        => __( 'Nothing matches. Check the spelling.', 'lunara-core' ),
                    'found'       => __( 'Choose from the list.', 'lunara-core' ),
                    'added'       => __( 'Added. Update the post to save it.', 'lunara-core' ),
                    'already'     => __( 'That one is already in the list.', 'lunara-core' ),
                    'failed'      => __( 'The search could not be completed. Refresh the editor and try again.', 'lunara-core' ),
                    'rowAdded'    => __( 'Added. Update the post to save it.', 'lunara-core' ),
                    'rowRemoved'  => __( 'Removed. Update the post to save the change.', 'lunara-core' ),
                    'rowMoved'    => __( 'Moved. Update the post to save the order.', 'lunara-core' ),
                    'rowLimit'    => __( 'The limit is reached. Remove one before adding another.', 'lunara-core' ),
                    'moveUp'      => __( 'Up', 'lunara-core' ),
                    'moveDown'    => __( 'Down', 'lunara-core' ),
                    'remove'      => __( 'Remove', 'lunara-core' ),
                    'chooseImage' => __( 'Choose image', 'lunara-core' ),
                    'useImage'    => __( 'Use this image', 'lunara-core' ),
                ),
            )
        );
    }

    /**
     * Render the box for one entity.
     *
     * @param WP_Post $post Post being edited.
     */
    public static function render_meta_box( $post ) {
        $post_id   = is_object( $post ) && isset( $post->ID ) ? absint( $post->ID ) : 0;
        $post_type = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : '';
        $schema    = Lunara_Entity_Meta::schema();
        if ( ! isset( $schema[ $post_type ] ) ) {
            return;
        }

        wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

        echo '<div class="lunara-meta-fields lunara-meta-fields-' . esc_attr( $post_type ) . '" data-lunara-copy="' . esc_attr( self::COPY_NAME ) . '" data-lunara-meta-fields data-post-id="' . esc_attr( $post_id ) . '">';
        foreach ( $schema[ $post_type ] as $name => $definition ) {
            self::render_field( $post_id, $name, $definition );
        }
        echo '</div>';

        Lunara_Form_Copy::flush( self::COPY_NAME );
    }

    /**
     * Help text under a field.
     *
     * @return array<string,string>
     */
    private static function help() {
        return array(
            'release_year'      => __( 'Sorts the film across the Oscar Ledger and the search filters.', 'lunara-core' ),
            'directors'         => __( 'Talent pages build their filmographies from these links.', 'lunara-core' ),
            'principal_cast'    => __( 'Talent pages build their filmographies from these links.', 'lunara-core' ),
            'runtime'           => __( 'For example: 142 min.', 'lunara-core' ),
            'imdb_title_id'     => __( 'The film identity for Reviews, the Debrief, imports and Ledger links. For example: tt0068646.', 'lunara-core' ),
            'tmdb_movie_id'     => __( 'Second provider identity. An imported value can be edited.', 'lunara-core' ),
            'genres'            => __( 'Comma-separated. An import keeps your edits.', 'lunara-core' ),
            'countries'         => __( 'Comma-separated production countries.', 'lunara-core' ),
            'backdrop_image'    => __( 'A 16:9 Media Library image for the public Film and Debrief pages. The field holds the attachment ID.', 'lunara-core' ),
            'tmdb_backdrop_url' => __( 'Reference only. New imports copy the backdrop into the Media Library.', 'lunara-core' ),
            'where_to_watch'    => __( 'One row per provider. A link starts with https:// or http://. A blank row is ignored. Empty the table to remove every provider.', 'lunara-core' ),
            'tmdb_person_id'    => __( 'Links the profile to the portrait queue.', 'lunara-core' ),
            'person'            => __( 'Only for talent categories.', 'lunara-core' ),
            'category'          => __( 'For example: Best Picture.', 'lunara-core' ),
        );
    }

    /**
     * Render one field.
     *
     * Each control also adds its hidden copy. See Lunara_Form_Copy.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Field definition.
     */
    private static function render_field( $post_id, $name, $definition ) {
        $type        = (string) $definition['type'];
        $id          = 'lunara-entity-' . $name;
        $input       = self::FIELD_NAME . '[' . $name . ']';
        $copy        = self::COPY_NAME . '[' . $name . ']';
        $large_table = 'rows' === $type && $post_id && Lunara_Entity_Meta::has_oversized_rows( $post_id, $name );
        $value       = $post_id && ! $large_table ? Lunara_Entity_Meta::read_typed( $post_id, $name, $definition ) : self::blank_value( $definition );
        $label       = (string) $definition['label'];
        $help        = self::help();

        echo '<div class="lunara-meta-field lunara-meta-field-' . esc_attr( $type ) . '" data-name="' . esc_attr( $name ) . '">';

        if ( 'ids' === $type ) {
            self::render_multi_picker( $id, $input, $copy, $label, $definition, is_array( $value ) ? $value : array() );
        } elseif ( 'id' === $type && 'attachment' === ( isset( $definition['post_type'] ) ? $definition['post_type'] : '' ) ) {
            echo '<label class="lunara-meta-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
            self::render_image_input( $id, $input, absint( $value ), $label, $copy );
        } elseif ( 'id' === $type ) {
            self::render_single_picker( $id, $input, $copy, $label, $definition, absint( $value ) );
        } elseif ( 'choices' === $type ) {
            echo '<fieldset class="lunara-meta-choices"><legend class="lunara-meta-label">' . esc_html( $label ) . '</legend>';
            foreach ( $definition['choices'] as $choice => $choice_label ) {
                $choice_id = $id . '-' . $choice;
                $ticked    = in_array( (string) $choice, (array) $value, true );
                echo '<label for="' . esc_attr( $choice_id ) . '"><input type="checkbox" id="' . esc_attr( $choice_id ) . '" name="' . esc_attr( $input ) . '[]" value="' . esc_attr( $choice ) . '"' . ( $ticked ? ' checked' : '' ) . ' autocomplete="off"> ' . esc_html( $choice_label ) . '</label>';
                Lunara_Form_Copy::checkbox( $copy . '[]', $choice, $ticked );
            }
            echo '</fieldset>';
        } elseif ( 'bool' === $type ) {
            echo '<label class="lunara-meta-check" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="1"' . ( $value ? ' checked' : '' ) . ' autocomplete="off"> ' . esc_html( $label ) . '</label>';
            Lunara_Form_Copy::checkbox( $copy, '1', (bool) $value );
        } elseif ( 'rows' === $type ) {
            if ( $large_table ) {
                echo '<p><strong>' . esc_html( $label ) . '</strong></p><p class="description">' . esc_html( self::large_table_message() ) . '</p>';
            } else {
                self::render_rows( $id, $input, $copy, $label, $definition, is_array( $value ) ? $value : array() );
                Lunara_Form_Copy::printed( self::PRINTED_NAME . '[' . $name . ']', is_array( $value ) ? array_values( $value ) : array() );
            }
        } else {
            echo '<label class="lunara-meta-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
            self::render_scalar_input( $id, $input, $copy, $type, $value );
        }

        if ( ! $large_table && isset( $help[ $name ] ) ) {
            echo '<p class="description">' . esc_html( $help[ $name ] ) . '</p>';
        }
        echo '</div>';
    }

    /**
     * Render a text, number, date or URL input.
     *
     * Number and URL fields are text inputs with an input mode. A typed
     * input lets the browser refuse the whole post form when a stored value
     * does not fit. The save handler checks the value instead.
     *
     * @param string $id    Element ID.
     * @param string $input Input name.
     * @param string $copy  Name of the hidden copy.
     * @param string $type  Field type.
     * @param mixed  $value Stored value.
     */
    private static function render_scalar_input( $id, $input, $copy, $type, $value ) {
        $value = is_scalar( $value ) ? (string) $value : '';
        $kind  = 'text';
        $attrs = ' class="regular-text"';

        if ( 'ymd' === $type ) {
            // Stored as Ymd. A date input speaks Y-m-d.
            $value = preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $parts ) ? $parts[1] . '-' . $parts[2] . '-' . $parts[3] : '';
            $kind  = 'date';
            $attrs = '';
        } elseif ( 'number' === $type ) {
            $attrs = ' class="small-text" inputmode="numeric"';
        } elseif ( 'url' === $type ) {
            $attrs = ' class="large-text" inputmode="url" spellcheck="false"';
        }

        echo '<input type="' . esc_attr( $kind ) . '"' . $attrs . ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( $value ) . '" autocomplete="off">';
        Lunara_Form_Copy::input( $copy, $value, $kind );
    }

    /**
     * Render a Media Library image field.
     *
     * The input holds the attachment ID and works with no script. The
     * script shows the two buttons, opens the Media Library and updates the
     * preview.
     *
     * @param string $id            Element ID.
     * @param string $input         Input name.
     * @param int    $attachment_id Stored attachment ID.
     * @param string $label         Field label, for the button names.
     * @param string $copy          Name of the hidden copy. Empty prints none.
     */
    public static function render_image_input( $id, $input, $attachment_id, $label, $copy = '' ) {
        $attachment_id = absint( $attachment_id );
        if ( '' !== $copy ) {
            Lunara_Form_Copy::input( $copy, $attachment_id ? (string) $attachment_id : '' );
        }
        $img_attrs = array( 'alt' => '' );
        if ( $attachment_id && class_exists( 'Lunara_Image_Framing' ) && method_exists( 'Lunara_Image_Framing', 'img_style_attr' ) ) {
            $style = Lunara_Image_Framing::img_style_attr( $attachment_id );
            if ( '' !== $style ) {
                $img_attrs['style'] = $style;
            }
        }
        $preview = $attachment_id && function_exists( 'wp_get_attachment_image' )
            ? (string) wp_get_attachment_image( $attachment_id, 'medium', false, $img_attrs )
            : '';

        echo '<div class="lunara-meta-image" data-lunara-image>';
        echo '<div class="lunara-meta-image-preview" data-lunara-image-preview>' . wp_kses_post( $preview ) . '</div>';
        echo '<input type="text" class="small-text" inputmode="numeric" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( $attachment_id ? (string) $attachment_id : '' ) . '" autocomplete="off" data-lunara-image-id> ';
        /* translators: %s: field label. */
        echo '<button type="button" class="button" hidden data-lunara-image-choose aria-label="' . esc_attr( sprintf( __( 'Choose image: %s', 'lunara-core' ), $label ) ) . '">' . esc_html__( 'Choose image', 'lunara-core' ) . '</button> ';
        /* translators: %s: field label. */
        echo '<button type="button" class="button-link lunara-meta-remove" hidden data-lunara-image-clear aria-label="' . esc_attr( sprintf( __( 'Remove image: %s', 'lunara-core' ), $label ) ) . '">' . esc_html__( 'Remove image', 'lunara-core' ) . '</button>';
        if ( 'lunara-entity-backdrop_image' === $id ) {
            echo ' <a class="button lunara-meta-image-frame-link" href="#lunara-image-framing-studio">' . esc_html__( 'Frame & Crop in Lunara Film Studio', 'lunara-core' ) . '</a>';
        }
        echo '</div>';
    }

    /**
     * Render a picker that holds several posts, in order.
     *
     * Each picked post is a ticked checkbox, so the list saves with no
     * script. Untick one to remove it. The search box has no name and no
     * form owner, so it is never submitted and Enter cannot save the post.
     *
     * @param string              $id         Element ID.
     * @param string              $input      Input name.
     * @param string              $copy       Name of the hidden copy.
     * @param string              $label      Field label.
     * @param array<string,mixed> $definition Field definition.
     * @param array<int,int>      $ids        Stored post IDs.
     */
    private static function render_multi_picker( $id, $input, $copy, $label, $definition, $ids ) {
        $post_type = (string) $definition['post_type'];

        echo '<div class="lunara-meta-picker" data-lunara-picker data-multiple="1" data-post-type="' . esc_attr( $post_type ) . '" data-input-name="' . esc_attr( $input . '[]' ) . '">';
        echo '<span class="lunara-meta-label" id="' . esc_attr( $id . '-label' ) . '">' . esc_html( $label ) . '</span>';
        echo '<ul class="lunara-meta-picked" data-lunara-picker-list data-lunara-sortable aria-labelledby="' . esc_attr( $id . '-label' ) . '">';
        foreach ( $ids as $picked_id ) {
            $picked_id = absint( $picked_id );
            if ( ! $picked_id ) {
                continue;
            }
            $choice = self::post_choice( $picked_id, $post_type );
            /* translators: %d: post ID. */
            $text = empty( $choice ) ? sprintf( __( 'Missing post #%d', 'lunara-core' ), $picked_id ) : $choice['label'];
            echo '<li data-lunara-picker-item><label><input type="checkbox" name="' . esc_attr( $input . '[]' ) . '" value="' . esc_attr( $picked_id ) . '" checked autocomplete="off"> <span data-lunara-picker-item-label>' . esc_html( $text ) . '</span></label> <span data-lunara-row-tools></span></li>';
            Lunara_Form_Copy::checkbox( $copy . '[]', $picked_id, true );
        }
        echo '</ul>';
        echo '<p class="description">' . esc_html__( 'Untick a name to remove it when you save.', 'lunara-core' ) . '</p>';
        self::render_search( $id, $post_type );
        echo '</div>';
    }

    /**
     * Render a picker that holds one post.
     *
     * The select holds the saved value and works with no script.
     *
     * @param string              $id         Element ID.
     * @param string              $input      Input name.
     * @param string              $copy       Name of the hidden copy.
     * @param string              $label      Field label.
     * @param array<string,mixed> $definition Field definition.
     * @param int                 $picked_id  Stored post ID.
     */
    private static function render_single_picker( $id, $input, $copy, $label, $definition, $picked_id ) {
        $post_type = (string) $definition['post_type'];
        $choice    = $picked_id ? self::post_choice( $picked_id, $post_type ) : array();

        $options = '<option value="">' . esc_html__( 'None selected', 'lunara-core' ) . '</option>';
        if ( ! empty( $choice ) ) {
            $options .= '<option value="' . esc_attr( $choice['id'] ) . '" selected>' . esc_html( $choice['label'] ) . '</option>';
        } elseif ( $picked_id ) {
            // Show a stored link the box cannot name, so the editor sees it.
            /* translators: %d: post ID. */
            $options .= '<option value="' . esc_attr( $picked_id ) . '" selected>' . esc_html( sprintf( __( 'Missing post #%d', 'lunara-core' ), $picked_id ) ) . '</option>';
        }

        echo '<div class="lunara-meta-picker" data-lunara-picker data-post-type="' . esc_attr( $post_type ) . '">';
        echo '<label class="lunara-meta-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
        echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" autocomplete="off" data-lunara-picker-select>' . $options . '</select>';
        Lunara_Form_Copy::select( $copy, $options );
        self::render_search( $id, $post_type );
        echo '</div>';
    }

    /**
     * Render the search box, its status line and its result list.
     *
     * @param string $id        Element ID of the field.
     * @param string $post_type Post type to search.
     */
    private static function render_search( $id, $post_type ) {
        $search_id  = $id . '-search';
        $results_id = $id . '-results';
        $label      = 'person' === $post_type ? __( 'Find a Talent Profile', 'lunara-core' ) : __( 'Find a Film Dossier', 'lunara-core' );
        $hint       = 'person' === $post_type ? __( 'Name, or an IMDb name ID', 'lunara-core' ) : __( 'Title, or an IMDb title ID', 'lunara-core' );

        echo '<label class="lunara-meta-label lunara-meta-search-label" for="' . esc_attr( $search_id ) . '">' . esc_html( $label ) . '</label>';
        echo '<input type="search" id="' . esc_attr( $search_id ) . '" class="regular-text" form="' . esc_attr( $id . '-detached' ) . '" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( $hint ) . '" aria-controls="' . esc_attr( $results_id ) . '" data-lunara-picker-search>';
        echo '<p class="lunara-meta-status" role="status" aria-live="polite" aria-atomic="true" data-lunara-picker-status></p>';
        echo '<ul id="' . esc_attr( $results_id ) . '" class="lunara-meta-results" hidden data-lunara-picker-results></ul>';
    }

    /**
     * Render a row table.
     *
     * One blank row is always printed, so a row can be added with no
     * script. A blank row is dropped on save.
     *
     * @param string                         $id         Element ID.
     * @param string                         $input      Input name.
     * @param string                         $copy       Name of the hidden copy.
     * @param string                         $label      Field label.
     * @param array<string,mixed>            $definition Row-list definition.
     * @param array<int,array<string,mixed>> $rows       Stored rows.
     */
    private static function render_rows( $id, $input, $copy, $label, $definition, $rows ) {
        $subs   = $definition['sub_fields'];
        $rows   = array_values( $rows );
        $rows[] = array();

        echo '<div class="lunara-meta-rows" data-lunara-rows data-next-index="' . esc_attr( count( $rows ) ) . '" data-max="' . esc_attr( Lunara_Entity_Meta::MAX_ROWS ) . '">';
        echo '<span class="lunara-meta-label" id="' . esc_attr( $id . '-label' ) . '">' . esc_html( $label ) . '</span>';
        echo '<table class="widefat striped" aria-labelledby="' . esc_attr( $id . '-label' ) . '"><thead><tr>';
        foreach ( $subs as $sub_definition ) {
            echo '<th scope="col">' . esc_html( $sub_definition['label'] ) . '</th>';
        }
        echo '<th scope="col">' . esc_html__( 'Row', 'lunara-core' ) . '</th>';
        echo '</tr></thead><tbody data-lunara-rows-body data-lunara-sortable>';
        foreach ( $rows as $index => $row ) {
            self::render_row( $input, (string) $index, $subs, is_array( $row ) ? $row : array(), $copy );
        }
        echo '</tbody></table>';
        echo '<p><button type="button" class="button" hidden data-lunara-rows-add>' . esc_html__( 'Add provider', 'lunara-core' ) . '</button> ';
        echo '<span class="lunara-meta-status" role="status" aria-live="polite" data-lunara-rows-status></span></p>';
        echo '<template data-lunara-rows-template="">';
        self::render_row( $input, '__INDEX__', $subs, array() );
        echo '</template>';
        echo '</div>';
    }

    /**
     * Render one table row.
     *
     * @param string                            $input Input name of the table.
     * @param string                            $index Row index, or the template placeholder.
     * @param array<string,array<string,mixed>> $subs  Sub-field definitions.
     * @param array<string,mixed>               $row   Stored row.
     * @param string                            $copy  Name of the table's hidden copy. Empty prints none.
     */
    private static function render_row( $input, $index, $subs, $row, $copy = '' ) {
        echo '<tr data-lunara-row>';
        foreach ( $subs as $sub => $sub_definition ) {
            $name      = $input . '[' . $index . '][' . $sub . ']';
            $copy_name = $copy . '[' . $index . '][' . $sub . ']';
            $value     = isset( $row[ $sub ] ) && is_scalar( $row[ $sub ] ) ? (string) $row[ $sub ] : '';
            echo '<td>';
            if ( 'select' === $sub_definition['type'] ) {
                $options = '<option value="">' . esc_html__( 'Choose', 'lunara-core' ) . '</option>';
                foreach ( $sub_definition['choices'] as $choice => $choice_label ) {
                    $options .= '<option value="' . esc_attr( $choice ) . '"' . ( (string) $choice === $value ? ' selected' : '' ) . '>' . esc_html( $choice_label ) . '</option>';
                }
                echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $sub_definition['label'] ) . '" autocomplete="off">' . $options . '</select>';
                if ( '' !== $copy ) {
                    Lunara_Form_Copy::select( $copy_name, $options );
                }
            } else {
                $mode = 'url' === $sub_definition['type'] ? ' inputmode="url" spellcheck="false"' : '';
                echo '<input type="text" class="widefat" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $sub_definition['label'] ) . '" autocomplete="off"' . $mode . '>';
                if ( '' !== $copy ) {
                    Lunara_Form_Copy::input( $copy_name, $value );
                }
            }
            echo '</td>';
        }
        // The script puts the move and remove buttons here.
        echo '<td class="lunara-meta-row-tools" data-lunara-row-tools></td>';
        echo '</tr>';
    }

    /**
     * Describe one post for a picker.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Expected post type.
     * @return array<string,mixed> Empty when the post is not of that type.
     */
    public static function post_choice( $post_id, $post_type ) {
        $post_id = absint( $post_id );
        if ( ! $post_id || '' === $post_type || $post_type !== get_post_type( $post_id ) ) {
            return array();
        }

        $title = function_exists( 'get_the_title' ) ? (string) get_the_title( $post_id ) : '';
        $title = trim( html_entity_decode( strip_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $title ) {
            /* translators: %d: post ID. */
            $title = sprintf( __( 'Untitled #%d', 'lunara-core' ), $post_id );
        }

        $label = $title;
        if ( 'movie' === $post_type ) {
            $year = (string) Lunara_Entity_Meta::get( $post_id, 'release_year' );
            if ( '' !== $year ) {
                $label .= ' (' . $year . ')';
            }
        }

        $status = function_exists( 'get_post_status' ) ? (string) get_post_status( $post_id ) : '';
        if ( '' !== $status && 'publish' !== $status ) {
            $label .= ' - ' . ( 'draft' === $status ? __( 'Draft', 'lunara-core' ) : ucfirst( $status ) );
        }

        return array(
            'id'     => $post_id,
            'label'  => $label,
            'status' => $status,
        );
    }

    /**
     * Search Film Dossiers or Talent Profiles by title or IMDb identity.
     *
     * @param string $post_type "movie" or "person".
     * @param mixed  $term      Search text.
     * @return array<int,array<string,mixed>>
     */
    public static function search_posts( $post_type, $term ) {
        $term = is_scalar( $term ) ? trim( (string) $term ) : '';
        if ( ! in_array( $post_type, array( 'movie', 'person' ), true ) || strlen( $term ) < 2 ) {
            return array();
        }

        $args = array(
            'post_type'              => $post_type,
            'post_status'            => array( 'publish', 'draft' ),
            'posts_per_page'         => self::SEARCH_LIMIT,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        );

        $prefix = 'movie' === $post_type ? 'tt' : 'nm';
        // A copied ID can end with the period of its sentence.
        if ( preg_match( '/^(' . $prefix . '\d{6,9})\.?$/i', $term, $match ) ) {
            $identity   = strtolower( $match[1] );
            $meta_query = array(
                'relation' => 'OR',
                array(
                    'key'   => '_lunara_entity_id',
                    'value' => $identity,
                ),
            );
            if ( 'movie' === $post_type ) {
                $meta_query[] = array(
                    'key'   => 'imdb_title_id',
                    'value' => $identity,
                );
            }
            $args['meta_query'] = $meta_query;
        } else {
            $args['s'] = $term;
        }

        $found   = get_posts( $args );
        $choices = array();
        foreach ( is_array( $found ) ? $found : array() as $found_id ) {
            $found_id = is_object( $found_id ) && isset( $found_id->ID ) ? absint( $found_id->ID ) : absint( $found_id );
            if ( ! $found_id || ! current_user_can( 'read_post', $found_id ) ) {
                continue;
            }
            $choice = self::post_choice( $found_id, $post_type );
            if ( ! empty( $choice ) ) {
                $choices[] = $choice;
            }
        }

        return $choices;
    }

    /**
     * Answer a picker's search request.
     *
     * Requires the search nonce and the right to edit the post being
     * edited. It only reads.
     */
    public static function ajax_post_search() {
        check_ajax_referer( self::SEARCH_ACTION, 'nonce' );

        $post_id   = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        $post_type = isset( $_POST['post_type'] ) && is_scalar( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
        $boxes     = self::boxes();

        if ( ! $post_id
            || ! isset( $boxes[ (string) get_post_type( $post_id ) ] )
            || ! current_user_can( 'edit_post', $post_id )
            || ! in_array( $post_type, array( 'movie', 'person' ), true )
        ) {
            wp_send_json_error( array( 'message' => __( 'You cannot search from this screen.', 'lunara-core' ) ), 403 );
            return;
        }

        $term = isset( $_POST['term'] ) && is_scalar( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
        wp_send_json_success( array( 'posts' => self::search_posts( $post_type, $term ) ) );
    }

    /**
     * Save the box.
     *
     * @param int          $post_id Post ID.
     * @param WP_Post|null $post    Saved post.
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

        // The form belongs to one post. A save of any other post in the same
        // request, for example one made by code, must not take its values.
        if ( ! isset( $_POST['post_ID'] ) || ! is_scalar( $_POST['post_ID'] ) || absint( wp_unslash( $_POST['post_ID'] ) ) !== $post_id ) {
            return;
        }

        $post_type = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : (string) get_post_type( $post_id );
        $schema    = Lunara_Entity_Meta::schema();
        $boxes     = self::boxes();
        if ( ! isset( $boxes[ $post_type ], $schema[ $post_type ] ) || ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // The hidden copies are the last thing the box prints. Without them
        // the form is not complete, and nothing can be told from it.
        $copies = Lunara_Form_Copy::posted( self::COPY_NAME );
        if ( null === $copies ) {
            return;
        }
        $raw = isset( $_POST[ self::FIELD_NAME ] ) && is_array( $_POST[ self::FIELD_NAME ] )
            ? wp_unslash( $_POST[ self::FIELD_NAME ] )
            : array();

        $messages = array();
        foreach ( $schema[ $post_type ] as $name => $definition ) {
            $message = self::save_field( $post_id, $name, $definition, $raw, $copies );
            if ( '' !== $message ) {
                $messages[] = $message;
            }
        }

        if ( empty( $messages ) ) {
            delete_transient( self::notice_key( $post_id ) );
            return;
        }

        set_transient( self::notice_key( $post_id ), array_values( array_unique( $messages ) ), 300 );
    }

    /**
     * Save one posted field.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Field definition.
     * @param array<string,mixed> $raw        Unslashed submission.
     * @param array<string,mixed> $copies     Unslashed hidden copies.
     * @return string A message for the editor, or '' when all is well.
     */
    private static function save_field( $post_id, $name, $definition, $raw, $copies ) {
        $type  = (string) $definition['type'];
        $label = (string) $definition['label'];

        if ( 'rows' === $type ) {
            $rows = self::filled_rows( isset( $raw[ $name ] ) ? $raw[ $name ] : null );
            $copy = isset( $copies[ $name ] ) ? $copies[ $name ] : null;
            if ( self::filled_rows( $copy ) === $rows && ! Lunara_Form_Copy::was_edited( self::COPY_NAME, $name ) ) {
                return '';
            }
            if ( Lunara_Entity_Meta::has_oversized_rows( $post_id, $name ) ) {
                return self::large_table_message();
            }

            // The table was edited. While the stored table is still the one
            // the box printed, each cell the editor did not edit keeps its
            // stored value.
            $stored  = Lunara_Entity_Meta::get_rows( $post_id, $name );
            $printed = isset( $_POST[ self::PRINTED_NAME ][ $name ] ) ? wp_unslash( $_POST[ self::PRINTED_NAME ][ $name ] ) : null;
            $rows    = Lunara_Form_Copy::is_printed( $printed, $stored ) ? Lunara_Form_Copy::with_stored_cells( $rows, $copy, $stored ) : array_values( $rows );

            return self::save_rows( $post_id, $name, $definition, $rows );
        }

        // The control came back as its copy did. It was not edited.
        if ( Lunara_Form_Copy::is_untouched( $raw, $copies, $name, self::COPY_NAME ) ) {
            return '';
        }

        // A list and a tick box post nothing when they are empty. A text
        // input always posts. If it is missing, leave the field alone.
        $posted = array_key_exists( $name, $raw );
        if ( ! $posted && ! in_array( $type, array( 'ids', 'choices', 'bool' ), true ) ) {
            return '';
        }

        $submitted = $posted ? $raw[ $name ] : self::blank_value( $definition );
        if ( in_array( $type, array( 'ids', 'choices' ), true ) ? ! is_array( $submitted ) : ! is_scalar( $submitted ) ) {
            return '';
        }

        $clean = Lunara_Entity_Meta::sanitize_value( $submitted, $definition );

        if ( 'ids' === $type ) {
            // A new link must be a post of the right type. A link that is
            // already stored is kept, also when its post is gone. The
            // editor removes it by unticking it.
            $stored = array_map( 'strval', (array) Lunara_Entity_Meta::read_typed( $post_id, $name, $definition ) );
            $kept   = array();
            foreach ( $clean as $related_id ) {
                if ( in_array( (string) $related_id, $stored, true ) || $definition['post_type'] === get_post_type( (int) $related_id ) ) {
                    $kept[] = $related_id;
                }
            }
            $clean = $kept;
        } elseif ( 'id' === $type && '' !== $clean ) {
            $expected = (string) $definition['post_type'];
            $valid    = 'attachment' === $expected
                ? ( function_exists( 'wp_attachment_is_image' ) && wp_attachment_is_image( (int) $clean ) )
                : $expected === get_post_type( (int) $clean );
            if ( ! $valid ) {
                return 'attachment' === $expected
                    /* translators: %s: field label. */
                    ? sprintf( __( '%s must be the ID of a Media Library image. The old value was kept.', 'lunara-core' ), $label )
                    /* translators: %s: field label. */
                    : sprintf( __( '%s must be chosen from the list. The old value was kept.', 'lunara-core' ), $label );
            }
        } elseif ( in_array( $type, array( 'ymd', 'url', 'number' ), true ) && '' === $clean && '' !== trim( (string) $submitted ) ) {
            /* translators: %s: field label. */
            return sprintf( __( '%s was not understood. The old value was kept.', 'lunara-core' ), $label );
        } elseif ( 'imdb_title_id' === $name && '' !== $clean ) {
            $clean = preg_match( '/^(tt\d{6,9})\.?$/i', $clean, $match ) ? strtolower( $match[1] ) : '';
            if ( '' === $clean ) {
                /* translators: %s: field label. */
                return sprintf( __( '%s must look like tt0068646. The old value was kept.', 'lunara-core' ), $label );
            }
        }

        if ( self::is_stored( $post_id, $name, $type, $clean ) ) {
            return '';
        }

        /* translators: %s: field label. */
        return Lunara_Entity_Meta::set( $post_id, $name, $clean ) ? '' : sprintf( __( '%s could not be saved. Update the post again.', 'lunara-core' ), $label );
    }

    /**
     * The posted rows that hold a value, under their posted keys.
     *
     * The box always prints one blank row, and the script can add more. A
     * blank row is not an edit.
     *
     * @param mixed $rows Unslashed posted rows, or their hidden copies.
     * @return array<int|string,array<string,mixed>>
     */
    private static function filled_rows( $rows ) {
        $filled = array();
        foreach ( is_array( $rows ) ? $rows : array() as $key => $row ) {
            if ( is_array( $row ) && '' !== implode( '', array_filter( $row, 'is_scalar' ) ) ) {
                $filled[ $key ] = $row;
            }
        }

        return $filled;
    }

    private static function large_table_message() {
        return __( 'This table exceeds the editor row limit. All saved rows are preserved.', 'lunara-core' );
    }

    /**
     * Save the edited row table.
     *
     * A cell that is already stored keeps its stored value. Only a new or
     * changed cell is cleaned. The table is written only when a row changed.
     *
     * @param int                            $post_id    Post ID.
     * @param string                         $name       Field name.
     * @param array<string,mixed>            $definition Row-list definition.
     * @param array<int,mixed>               $submitted  Unslashed posted rows, in posted order.
     * @return string A message for the editor, or '' when all is well.
     */
    private static function save_rows( $post_id, $name, $definition, $submitted ) {
        $label  = (string) $definition['label'];
        $stored = Lunara_Entity_Meta::get_rows( $post_id, $name );
        $clean  = Lunara_Entity_Meta::sanitize_rows( $submitted, $definition, $stored );

        // A typed link that is not a web address is not saved. Its cell
        // stays empty. Tell the editor. A link that is already stored is
        // never refused.
        $refused = '';
        foreach ( $definition['sub_fields'] as $sub => $sub_definition ) {
            if ( 'url' !== $sub_definition['type'] ) {
                continue;
            }
            $known = array();
            foreach ( $stored as $stored_row ) {
                $known[] = $stored_row[ $sub ];
            }
            foreach ( $submitted as $row ) {
                $typed = is_array( $row ) && isset( $row[ $sub ] ) && is_scalar( $row[ $sub ] ) ? (string) $row[ $sub ] : '';
                if ( '' !== trim( $typed ) && ! in_array( $typed, $known, true ) && '' === Lunara_Entity_Meta::sanitize_url( $typed ) ) {
                    /* translators: %s: field label. */
                    $refused = sprintf( __( '%s: a link must start with https:// or http://. That link was not saved.', 'lunara-core' ), $label );
                }
            }
        }

        if ( $clean === $stored ) {
            return $refused;
        }

        if ( ! Lunara_Entity_Meta::set_rows( $post_id, $name, $clean ) ) {
            /* translators: %s: field label. */
            return sprintf( __( '%s could not be saved. Update the post again.', 'lunara-core' ), $label );
        }

        return $refused;
    }

    /**
     * Whether the stored row already holds this exact value.
     *
     * A relationship stored as integers is not the same as the string IDs
     * this class writes, so an edit of that list repairs that one post.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @param string $type    Field type.
     * @param mixed  $clean   Sanitized value.
     * @return bool
     */
    private static function is_stored( $post_id, $name, $type, $clean ) {
        $stored = get_post_meta( $post_id, $name, true );

        if ( is_array( $clean ) ) {
            // An empty list and a field that was never saved are the same.
            if ( empty( $clean ) && ( '' === $stored || array() === $stored ) ) {
                return true;
            }
            return is_array( $stored ) && array_values( $stored ) === array_values( $clean );
        }

        if ( 'bool' === $type && '0' === $clean && ( '' === $stored || false === $stored ) ) {
            return true;
        }

        return is_scalar( $stored ) && (string) $stored === (string) $clean;
    }

    /**
     * The value of a field that posted nothing.
     *
     * @param array<string,mixed> $definition Field definition.
     * @return mixed
     */
    private static function blank_value( $definition ) {
        $type = isset( $definition['type'] ) ? (string) $definition['type'] : 'text';
        if ( in_array( $type, array( 'ids', 'choices', 'rows' ), true ) ) {
            return array();
        }

        return 'bool' === $type ? '0' : '';
    }

    /**
     * Tell the editor which fields were refused.
     */
    public static function render_notice() {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();
        $boxes  = self::boxes();
        if ( ! $screen || ! isset( $boxes[ (string) $screen->post_type ] ) || 'post' !== ( isset( $screen->base ) ? $screen->base : '' ) ) {
            return;
        }

        $post_id = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $messages = get_transient( self::notice_key( $post_id ) );
        if ( ! is_array( $messages ) || empty( $messages ) ) {
            return;
        }
        delete_transient( self::notice_key( $post_id ) );

        echo '<div class="notice notice-warning is-dismissible lunara-meta-fields-notice">';
        echo '<p><strong>' . esc_html__( 'Some details were not saved.', 'lunara-core' ) . '</strong> ' . esc_html__( 'The rest of the post was saved.', 'lunara-core' ) . '</p>';
        echo '<ul class="ul-disc">';
        foreach ( $messages as $message ) {
            if ( is_scalar( $message ) && '' !== trim( (string) $message ) ) {
                echo '<li>' . esc_html( (string) $message ) . '</li>';
            }
        }
        echo '</ul></div>';
    }

    /**
     * Name of the short-lived notice for one post and the current user.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private static function notice_key( $post_id ) {
        $user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
        return 'lunara_entity_notice_' . absint( $post_id ) . '_' . $user_id;
    }
}
