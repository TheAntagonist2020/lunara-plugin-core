<?php
/**
 * Modular Essay Builder (Design Spec §12 / §19A).
 *
 * Essay modules sit on journal entries, posts and reviews: prose passages,
 * pull-quotes, inset frames, widescreen video spreads and cinematic banners.
 * The theme prints them after the main content (inc/essay-builder.php).
 *
 * This class is the native reader, writer and editor box. It needs no field
 * plugin. The stored shape is the one existing essays already have:
 *
 * - "essay_modules" holds the ordered layout names, for example
 *   array( 'prose', 'pullquote' ).
 * - Each value is its own row named essay_modules_{i}_{sub}, for example
 *   essay_modules_1_quote.
 * - "_essay_modules" holds the historical field key, kept as data.
 *
 * The writer creates no "_essay_modules_{i}_{sub}" row. No reader in Lunara
 * Film code needs one. It deletes the ones that belong to a removed value.
 *
 * Capped at 20 modules per essay (§19A performance guardrail).
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-lunara-form-copy.php';

final class Lunara_Essays {

    const META_KEY     = 'essay_modules';
    const FIELD_KEY    = 'field_lunara_essay_modules';
    const MAX_MODULES  = 20;
    const META_BOX_ID  = 'lunara_essay_builder';
    const NONCE_ACTION = 'lunara_essay_modules_save';
    const NONCE_NAME   = 'lunara_essay_modules_nonce';
    const FIELD_NAME   = 'lunara_essay_modules';
    const COPY_NAME    = 'lunara_essay_modules_copy';
    const PRINTED_NAME = 'lunara_essay_modules_printed';

    /**
     * Register the editor box. The reader needs no hook.
     */
    public static function init() {
        if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
            return;
        }

        foreach ( self::post_types() as $post_type ) {
            add_action( 'add_meta_boxes_' . $post_type, array( __CLASS__, 'add_meta_box' ) );
            add_action( 'save_post_' . $post_type, array( __CLASS__, 'save' ), 10, 2 );
        }
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
    }

    /**
     * Post types that can hold essay modules.
     *
     * @return array<int,string>
     */
    public static function post_types() {
        return array( 'journal', 'post', 'review' );
    }

    /**
     * The module palette.
     *
     * Sub-field types: html, textarea, text, image, select, url. "key" is
     * the historical field key, kept as data.
     *
     * @return array<string,array<string,mixed>> Layout name => definition.
     */
    public static function layouts() {
        return array(
            'prose'         => array(
                'label'      => __( 'Prose Passage', 'lunara-core' ),
                'sub_fields' => array(
                    'text' => array( 'type' => 'html', 'key' => 'field_lunara_essay_prose_text', 'label' => __( 'Text', 'lunara-core' ) ),
                ),
            ),
            'pullquote'     => array(
                'label'      => __( 'Pull-Quote', 'lunara-core' ),
                'sub_fields' => array(
                    'quote'       => array( 'type' => 'textarea', 'key' => 'field_lunara_essay_pullquote_quote', 'label' => __( 'Quote', 'lunara-core' ) ),
                    'attribution' => array( 'type' => 'text', 'key' => 'field_lunara_essay_pullquote_attribution', 'label' => __( 'Attribution', 'lunara-core' ), 'help' => __( 'Optional. A film, a voice, a year.', 'lunara-core' ) ),
                ),
            ),
            'inset_frame'   => array(
                'label'      => __( 'Inset Frame', 'lunara-core' ),
                'sub_fields' => array(
                    'image'   => array( 'type' => 'image', 'key' => 'field_lunara_essay_inset_image', 'label' => __( 'Image', 'lunara-core' ) ),
                    'caption' => array( 'type' => 'text', 'key' => 'field_lunara_essay_inset_caption', 'label' => __( 'Caption', 'lunara-core' ) ),
                    'side'    => array(
                        'type'    => 'select',
                        'key'     => 'field_lunara_essay_inset_side',
                        'label'   => __( 'Side', 'lunara-core' ),
                        'default' => 'right',
                        'choices' => array(
                            'right' => __( 'Right (text wraps left)', 'lunara-core' ),
                            'left'  => __( 'Left (text wraps right)', 'lunara-core' ),
                        ),
                    ),
                ),
            ),
            'video_spread'  => array(
                'label'      => __( 'Widescreen Video Spread', 'lunara-core' ),
                'sub_fields' => array(
                    'video' => array( 'type' => 'url', 'key' => 'field_lunara_essay_video_embed', 'label' => __( 'Video address', 'lunara-core' ), 'help' => __( 'The page address of the video, for example a YouTube or Vimeo link.', 'lunara-core' ) ),
                    'note'  => array( 'type' => 'text', 'key' => 'field_lunara_essay_video_note', 'label' => __( 'Note', 'lunara-core' ), 'help' => __( 'Optional caption under the spread.', 'lunara-core' ) ),
                ),
            ),
            'cinema_banner' => array(
                'label'      => __( 'Cinematic Banner', 'lunara-core' ),
                'sub_fields' => array(
                    'image'  => array( 'type' => 'image', 'key' => 'field_lunara_essay_banner_image', 'label' => __( 'Image (wide)', 'lunara-core' ) ),
                    'kicker' => array( 'type' => 'text', 'key' => 'field_lunara_essay_banner_kicker', 'label' => __( 'Kicker', 'lunara-core' ), 'help' => __( 'Optional uppercase label.', 'lunara-core' ) ),
                    'title'  => array( 'type' => 'text', 'key' => 'field_lunara_essay_banner_title', 'label' => __( 'Title', 'lunara-core' ), 'help' => __( 'Optional overlay line.', 'lunara-core' ) ),
                ),
            ),
        );
    }

    /**
     * Read the stored essay modules of a post, in order.
     *
     * Reads the ordered layout names and the essay_modules_{i}_{sub} rows.
     * A list of full rows, each with a layout name and its values, is read
     * as well. A module with an unknown layout is skipped. Reading never
     * writes.
     *
     * @param int $post_id Post ID.
     * @return array<int,array<string,string>> Rows with "layout" plus the sub-field values.
     */
    public static function get_modules( $post_id ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
            return array();
        }

        $stored = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $stored ) || empty( $stored ) ) {
            return array();
        }

        $layouts = self::layouts();
        $modules = array();

        foreach ( array_values( $stored ) as $index => $entry ) {
            $inline = is_array( $entry ) ? $entry : array();
            if ( is_array( $entry ) ) {
                $entry = isset( $entry['acf_fc_layout'] ) ? $entry['acf_fc_layout'] : ( isset( $entry['layout'] ) ? $entry['layout'] : '' );
            }

            $layout = is_scalar( $entry ) ? (string) $entry : '';
            if ( ! isset( $layouts[ $layout ] ) ) {
                continue;
            }

            $module = array( 'layout' => $layout );
            foreach ( array_keys( $layouts[ $layout ]['sub_fields'] ) as $sub ) {
                $value = array_key_exists( $sub, $inline )
                    ? $inline[ $sub ]
                    : get_post_meta( $post_id, self::META_KEY . '_' . $index . '_' . $sub, true );

                $module[ $sub ] = is_scalar( $value ) ? (string) $value : '';
            }

            $modules[] = $module;
        }

        return $modules;
    }

    /**
     * Clean a list of modules.
     *
     * A module with an unknown layout is dropped. So is a module with no
     * content at all. The list is cut at twenty.
     *
     * A value that is already stored on the post, byte for byte, in a module
     * of the same layout, is kept as it is. Only a new or changed value is
     * cleaned. So editing one module never rewrites the others, and an
     * older value that today's rules would refuse is not erased.
     *
     * @param mixed                           $modules     Rows with "layout" plus sub-field values.
     * @param bool                            $filter_html Whether prose is filtered like post content
     *                                                     for a user who may not post unfiltered HTML.
     * @param array<int,array<string,string>> $stored      Modules as get_modules() returns them.
     * @return array<int,array<string,string>>
     */
    public static function sanitize_modules( $modules, $filter_html = true, $stored = array() ) {
        $layouts = self::layouts();
        $clean   = array();
        $kept    = self::stored_values( $stored );

        foreach ( is_array( $modules ) ? $modules : array() as $module ) {
            if ( ! is_array( $module ) ) {
                continue;
            }

            $layout = isset( $module['layout'] ) ? $module['layout'] : ( isset( $module['acf_fc_layout'] ) ? $module['acf_fc_layout'] : '' );
            $layout = is_scalar( $layout ) ? sanitize_key( (string) $layout ) : '';
            if ( ! isset( $layouts[ $layout ] ) ) {
                continue;
            }

            $row     = array( 'layout' => $layout );
            $content = '';
            foreach ( $layouts[ $layout ]['sub_fields'] as $sub => $definition ) {
                $value       = isset( $module[ $sub ] ) && is_scalar( $module[ $sub ] ) ? (string) $module[ $sub ] : '';
                $row[ $sub ] = isset( $kept[ $layout ][ $sub ][ md5( $value ) ] )
                    ? $value
                    : self::sanitize_cell( $value, $definition, $filter_html );
                if ( 'select' !== $definition['type'] ) {
                    $content .= trim( $row[ $sub ] );
                }
            }

            if ( '' === $content ) {
                continue;
            }

            $clean[] = $row;
            if ( count( $clean ) >= self::MAX_MODULES ) {
                break;
            }
        }

        return $clean;
    }

    /**
     * The stored values of an essay, by layout and sub-field.
     *
     * @param mixed $stored Modules as get_modules() returns them.
     * @return array<string,array<string,array<string,bool>>> Layout => sub-field => md5 of the stored text => true.
     */
    private static function stored_values( $stored ) {
        $layouts = self::layouts();
        $values  = array();

        foreach ( is_array( $stored ) ? $stored : array() as $module ) {
            $layout = is_array( $module ) && isset( $module['layout'] ) ? (string) $module['layout'] : '';
            if ( ! isset( $layouts[ $layout ] ) ) {
                continue;
            }
            foreach ( array_keys( $layouts[ $layout ]['sub_fields'] ) as $sub ) {
                $value = isset( $module[ $sub ] ) && is_scalar( $module[ $sub ] ) ? (string) $module[ $sub ] : '';
                if ( '' !== trim( $value ) ) {
                    $values[ $layout ][ $sub ][ md5( $value ) ] = true;
                }
            }
        }

        return $values;
    }

    /**
     * Put the stored text back into each value the editor did not edit.
     *
     * A value that came back as its hidden copy did was not edited. A
     * browser does not post it back byte for byte, so the stored text it
     * was printed from takes its place. The module keeps its posted key,
     * which is its stored position, also after a move.
     *
     * @param array<int|string,mixed>         $submitted Unslashed posted modules.
     * @param array<int|string,mixed>         $copies    Unslashed hidden copies.
     * @param array<int,array<string,string>> $stored    Modules as get_modules() returns them, as the box printed them.
     * @return array<int,mixed> Modules in posted order.
     */
    private static function with_stored_values( $submitted, $copies, $stored ) {
        $modules = array();

        foreach ( $submitted as $key => $module ) {
            $copy = isset( $copies[ $key ] ) && is_array( $copies[ $key ] ) ? $copies[ $key ] : array();
            if ( is_array( $module ) && isset( $stored[ $key ], $module['layout'], $copy['layout'] ) && $module['layout'] === $copy['layout'] && $stored[ $key ]['layout'] === $module['layout'] ) {
                foreach ( $module as $sub => $value ) {
                    if ( 'layout' !== $sub && array_key_exists( $sub, $copy ) && $copy[ $sub ] === $value && isset( $stored[ $key ][ $sub ] ) ) {
                        $module[ $sub ] = $stored[ $key ][ $sub ];
                    }
                }
            }
            $modules[] = $module;
        }

        return $modules;
    }

    /**
     * The posted modules that hold content, under their posted keys.
     *
     * The script can add a module. A module with nothing typed in it is not
     * an edit.
     *
     * @param mixed $modules Unslashed posted modules, or their hidden copies.
     * @return array<int|string,array<string,mixed>>
     */
    private static function filled_modules( $modules ) {
        $layouts = self::layouts();
        $filled  = array();

        foreach ( is_array( $modules ) ? $modules : array() as $key => $module ) {
            $layout = is_array( $module ) && isset( $module['layout'] ) && is_scalar( $module['layout'] ) ? (string) $module['layout'] : '';
            if ( ! isset( $layouts[ $layout ] ) ) {
                $filled[ $key ] = $module;
                continue;
            }
            foreach ( $layouts[ $layout ]['sub_fields'] as $sub => $definition ) {
                if ( 'select' !== $definition['type'] && isset( $module[ $sub ] ) && ( ! is_scalar( $module[ $sub ] ) || '' !== trim( (string) $module[ $sub ] ) ) ) {
                    $filled[ $key ] = $module;
                    break;
                }
            }
        }

        return $filled;
    }

    /**
     * Clean one value for its sub-field type.
     *
     * @param string              $value       Raw value.
     * @param array<string,mixed> $definition  Sub-field definition.
     * @param bool                $filter_html Whether to filter prose.
     * @return string
     */
    private static function sanitize_cell( $value, $definition, $filter_html ) {
        switch ( $definition['type'] ) {
            case 'html':
                return $filter_html ? wp_kses_post( $value ) : $value;
            case 'textarea':
                return sanitize_textarea_field( $value );
            case 'image':
                $id = abs( (int) $value );
                return $id > 0 ? (string) $id : '';
            case 'select':
                $value = sanitize_key( $value );
                return isset( $definition['choices'][ $value ] ) ? $value : (string) $definition['default'];
            case 'url':
                // Check the scheme first. WordPress puts "http://" in front
                // of any text that has no scheme.
                $value = trim( $value );
                if ( ! preg_match( '#^https?://#i', $value ) ) {
                    return '';
                }
                $value = esc_url_raw( $value );
                return preg_match( '#^https?://#i', $value ) ? $value : '';
        }

        return sanitize_text_field( $value );
    }

    /**
     * Write the modules of a post in the stored shape and read them back.
     *
     * Values of a module that no longer exists are deleted. So are values
     * left behind when the layout at a position changed. Nothing else on
     * the post is touched. A value that is already stored keeps its stored
     * text. See sanitize_modules().
     *
     * @param int   $post_id     Post ID.
     * @param mixed $modules     Rows with "layout" plus sub-field values.
     * @param bool  $filter_html Whether prose is filtered. See sanitize_modules().
     * @return bool True when the stored modules are the cleaned modules.
     */
    public static function set_modules( $post_id, $modules, $filter_html = true ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || ! in_array( (string) get_post_type( $post_id ), self::post_types(), true ) ) {
            return false;
        }

        $clean    = self::sanitize_modules( $modules, $filter_html, self::get_modules( $post_id ) );
        $layouts  = self::layouts();
        $previous = get_post_meta( $post_id, self::META_KEY, true );
        // An old count far above the cap is damaged data. Do not loop on it.
        $old_count = is_array( $previous ) ? min( count( $previous ), self::MAX_MODULES * 5 ) : 0;

        $all_subs = array();
        foreach ( $layouts as $layout ) {
            $all_subs = array_merge( $all_subs, array_keys( $layout['sub_fields'] ) );
        }
        $all_subs = array_values( array_unique( $all_subs ) );

        $order = array();
        foreach ( $clean as $index => $module ) {
            $order[] = $module['layout'];
            foreach ( $all_subs as $sub ) {
                $cell = self::META_KEY . '_' . $index . '_' . $sub;
                if ( array_key_exists( $sub, $module ) ) {
                    update_post_meta( $post_id, $cell, self::slash( $module[ $sub ] ) );
                } else {
                    delete_post_meta( $post_id, $cell );
                    delete_post_meta( $post_id, '_' . $cell );
                }
            }
        }

        // The order is written after the values, so a reader never sees a
        // module whose values are not there yet. An empty essay stores an
        // empty value, as it always has.
        update_post_meta( $post_id, self::META_KEY, empty( $order ) ? '' : $order );

        for ( $index = count( $clean ); $index < $old_count; $index++ ) {
            foreach ( $all_subs as $sub ) {
                $cell = self::META_KEY . '_' . $index . '_' . $sub;
                delete_post_meta( $post_id, $cell );
                delete_post_meta( $post_id, '_' . $cell );
            }
        }

        if ( self::get_modules( $post_id ) !== $clean ) {
            return false;
        }

        update_post_meta( $post_id, '_' . self::META_KEY, self::FIELD_KEY );
        return self::FIELD_KEY === get_post_meta( $post_id, '_' . self::META_KEY, true );
    }

    /**
     * Add the Essay Builder box.
     *
     * @param WP_Post|null $post Post being edited.
     */
    public static function add_meta_box( $post = null ) {
        $post_type = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : '';
        if ( ! in_array( $post_type, self::post_types(), true ) ) {
            return;
        }

        add_meta_box(
            self::META_BOX_ID,
            __( 'Essay Builder', 'lunara-core' ),
            array( __CLASS__, 'render_meta_box' ),
            $post_type,
            'normal',
            'default'
        );

        // WordPress's own Custom Fields box lists every module value and
        // posts each one back on each save.
        remove_meta_box( 'postcustom', $post_type, 'normal' );
    }

    /**
     * Load the shared field assets on the three edit screens only.
     *
     * @param string $hook Admin hook suffix.
     */
    public static function enqueue_assets( $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || ! in_array( (string) $screen->post_type, self::post_types(), true ) || ! class_exists( 'Lunara_Entity_Admin' ) ) {
            return;
        }

        Lunara_Entity_Admin::enqueue_field_assets( true );
    }

    /**
     * Render the Essay Builder box.
     *
     * Stored modules can be edited with no script. The script adds the
     * buttons that add, move and remove a module. Empty every field of a
     * module to remove it without the script.
     *
     * @param WP_Post $post Post being edited.
     */
    public static function render_meta_box( $post ) {
        $post_id = is_object( $post ) && isset( $post->ID ) ? absint( $post->ID ) : 0;
        $modules = $post_id ? self::get_modules( $post_id ) : array();
        $layouts = self::layouts();

        wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

        echo '<div class="lunara-meta-fields lunara-essay-builder" data-lunara-rows data-next-index="' . esc_attr( count( $modules ) ) . '" data-max="' . esc_attr( self::MAX_MODULES ) . '">';
        echo '<p class="description">' . esc_html__( 'Modules print after the main text, in this order. They show on the site only. Use Preview to see them.', 'lunara-core' ) . '</p>';
        echo '<ol class="lunara-essay-modules" data-lunara-rows-body data-lunara-sortable>';
        foreach ( $modules as $index => $module ) {
            self::render_module( (string) $index, $module['layout'], $layouts[ $module['layout'] ], $module, true );
        }
        echo '</ol>';

        echo '<p class="lunara-essay-add" hidden data-lunara-rows-controls>';
        echo '<label class="lunara-meta-label" for="lunara-essay-add-layout">' . esc_html__( 'Add a module', 'lunara-core' ) . '</label> ';
        echo '<select id="lunara-essay-add-layout" data-lunara-rows-kind>';
        foreach ( $layouts as $layout => $definition ) {
            echo '<option value="' . esc_attr( $layout ) . '">' . esc_html( $definition['label'] ) . '</option>';
        }
        echo '</select> ';
        echo '<button type="button" class="button" data-lunara-rows-add>' . esc_html__( 'Add module', 'lunara-core' ) . '</button> ';
        echo '<span class="lunara-meta-status" role="status" aria-live="polite" data-lunara-rows-status></span>';
        echo '</p>';

        foreach ( $layouts as $layout => $definition ) {
            echo '<template data-lunara-rows-template="' . esc_attr( $layout ) . '">';
            self::render_module( '__INDEX__', $layout, $definition, array() );
            echo '</template>';
        }
        echo '</div>';

        Lunara_Form_Copy::printed( self::PRINTED_NAME, $modules );
        Lunara_Form_Copy::flush( self::COPY_NAME );
    }

    /**
     * Render one module card.
     *
     * A stored module also adds a hidden copy of each control. See
     * Lunara_Form_Copy. A template for a new module adds none.
     *
     * @param string              $index      Position, or the template placeholder.
     * @param string              $layout     Layout name.
     * @param array<string,mixed> $definition Layout definition.
     * @param array<string,mixed> $module     Stored values.
     * @param bool                $with_copy  Whether to add the hidden copies.
     */
    private static function render_module( $index, $layout, $definition, $module, $with_copy = false ) {
        $base    = self::FIELD_NAME . '[' . $index . ']';
        $copy    = self::COPY_NAME . '[' . $index . ']';
        $id_base = 'lunara-essay-' . $index;

        echo '<li class="lunara-essay-module lunara-essay-module-' . esc_attr( $layout ) . '" data-lunara-row data-layout="' . esc_attr( $layout ) . '">';
        echo '<div class="lunara-essay-module-head"><strong>' . esc_html( $definition['label'] ) . '</strong> <span class="lunara-meta-row-tools" data-lunara-row-tools></span></div>';
        echo '<input type="hidden" name="' . esc_attr( $base . '[layout]' ) . '" value="' . esc_attr( $layout ) . '">';
        if ( $with_copy ) {
            Lunara_Form_Copy::input( $copy . '[layout]', $layout, 'hidden' );
        }

        foreach ( $definition['sub_fields'] as $sub => $field ) {
            $id        = $id_base . '-' . $sub;
            $name      = $base . '[' . $sub . ']';
            $copy_name = $copy . '[' . $sub . ']';
            $value     = isset( $module[ $sub ] ) && is_scalar( $module[ $sub ] ) ? (string) $module[ $sub ] : '';

            echo '<div class="lunara-meta-field lunara-meta-field-' . esc_attr( $field['type'] ) . '">';
            echo '<label class="lunara-meta-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';

            if ( 'html' === $field['type'] || 'textarea' === $field['type'] ) {
                $attrs = 'html' === $field['type'] ? ' class="widefat code" rows="10"' : ' class="widefat" rows="3"';
                echo '<textarea id="' . esc_attr( $id ) . '"' . $attrs . ' name="' . esc_attr( $name ) . '" autocomplete="off">' . esc_textarea( $value ) . '</textarea>';
                if ( $with_copy ) {
                    Lunara_Form_Copy::textarea( $copy_name, $value );
                }
                if ( 'html' === $field['type'] ) {
                    echo '<p class="description">' . esc_html__( 'Text or HTML. A blank line starts a new paragraph.', 'lunara-core' ) . '</p>';
                }
            } elseif ( 'image' === $field['type'] && class_exists( 'Lunara_Entity_Admin' ) ) {
                Lunara_Entity_Admin::render_image_input( $id, $name, absint( $value ), $field['label'], $with_copy ? $copy_name : '' );
                echo '<p class="description">' . esc_html__( 'The field holds the Media Library attachment ID.', 'lunara-core' ) . '</p>';
            } elseif ( 'select' === $field['type'] ) {
                $current = isset( $field['choices'][ $value ] ) ? $value : (string) $field['default'];
                $options = '';
                foreach ( $field['choices'] as $choice => $choice_label ) {
                    $options .= '<option value="' . esc_attr( $choice ) . '"' . ( (string) $choice === $current ? ' selected' : '' ) . '>' . esc_html( $choice_label ) . '</option>';
                }
                echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" autocomplete="off">' . $options . '</select>';
                if ( $with_copy ) {
                    Lunara_Form_Copy::select( $copy_name, $options );
                }
            } else {
                $mode = 'url' === $field['type'] ? ' inputmode="url" spellcheck="false"' : ( 'image' === $field['type'] ? ' inputmode="numeric"' : '' );
                echo '<input type="text" id="' . esc_attr( $id ) . '" class="widefat" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" autocomplete="off"' . $mode . '>';
                if ( $with_copy ) {
                    Lunara_Form_Copy::input( $copy_name, $value );
                }
            }

            if ( ! empty( $field['help'] ) ) {
                echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
            }
            echo '</div>';
        }

        echo '</li>';
    }

    /**
     * Save the Essay Builder box.
     *
     * Returns at once when the box nonce is absent. A programmatic
     * wp_update_post() fires save_post with no form, and must change
     * nothing. The box prints a hidden copy of every control
     * (Lunara_Form_Copy). An essay that comes back as its copy did was not
     * edited. It is not cleaned and not rewritten, whatever is stored by
     * then. A form without the copies is not complete and saves nothing. An
     * empty list deletes the module rows and nothing else. The editor is told when an address or the whole essay
     * could not be saved.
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
        if ( ! in_array( $post_type, self::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
        $copies = Lunara_Form_Copy::posted( self::COPY_NAME );
        if ( null === $copies ) {
            return;
        }

        $raw = isset( $_POST[ self::FIELD_NAME ] ) && is_array( $_POST[ self::FIELD_NAME ] )
            ? wp_unslash( $_POST[ self::FIELD_NAME ] )
            : array();
        if ( self::filled_modules( $raw ) === self::filled_modules( $copies ) ) {
            return;
        }

        // The essay was edited. While the stored essay is still the one the
        // box printed, each value the editor did not edit keeps its stored
        // text.
        $stored  = self::get_modules( $post_id );
        $printed = isset( $_POST[ self::PRINTED_NAME ] ) ? wp_unslash( $_POST[ self::PRINTED_NAME ] ) : null;
        $raw     = Lunara_Form_Copy::is_printed( $printed, $stored ) ? self::with_stored_values( $raw, $copies, $stored ) : array_values( $raw );

        // Prose follows the post content rule: a user who may post
        // unfiltered HTML keeps it, anyone else has it filtered.
        $filter_html = ! current_user_can( 'unfiltered_html' );
        $clean       = self::sanitize_modules( $raw, $filter_html, $stored );
        $messages    = self::refused_addresses( $raw, $stored );

        if ( $clean !== $stored && ! self::set_modules( $post_id, $clean, $filter_html ) ) {
            $messages[] = __( 'The essay modules could not be saved. Update the post again.', 'lunara-core' );
        }

        if ( empty( $messages ) ) {
            delete_transient( self::notice_key( $post_id ) );
            return;
        }

        set_transient( self::notice_key( $post_id ), array_values( array_unique( $messages ) ), 300 );
    }

    /**
     * Messages for typed addresses that were not saved.
     *
     * An address that is already stored is never refused.
     *
     * @param array<int|string,mixed>         $submitted Unslashed posted modules.
     * @param array<int,array<string,string>> $stored    Modules as get_modules() returns them.
     * @return array<int,string>
     */
    private static function refused_addresses( $submitted, $stored ) {
        $layouts  = self::layouts();
        $kept     = self::stored_values( $stored );
        $messages = array();

        foreach ( $submitted as $module ) {
            $layout = is_array( $module ) && isset( $module['layout'] ) && is_scalar( $module['layout'] ) ? (string) $module['layout'] : '';
            if ( ! isset( $layouts[ $layout ] ) ) {
                continue;
            }
            foreach ( $layouts[ $layout ]['sub_fields'] as $sub => $definition ) {
                if ( 'url' !== $definition['type'] || ! isset( $module[ $sub ] ) || ! is_scalar( $module[ $sub ] ) ) {
                    continue;
                }
                $typed = (string) $module[ $sub ];
                if ( '' === trim( $typed ) || isset( $kept[ $layout ][ $sub ][ md5( $typed ) ] ) ) {
                    continue;
                }
                if ( '' === self::sanitize_cell( $typed, $definition, true ) ) {
                    /* translators: 1: module name, 2: field label. */
                    $messages[] = sprintf( __( '%1$s: the %2$s must start with https:// or http://. That address was not saved.', 'lunara-core' ), $layouts[ $layout ]['label'], $definition['label'] );
                }
            }
        }

        return $messages;
    }

    /**
     * Tell the editor what the Essay Builder did not save.
     */
    public static function render_notice() {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || ! in_array( (string) $screen->post_type, self::post_types(), true ) || 'post' !== ( isset( $screen->base ) ? $screen->base : '' ) ) {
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

        echo '<div class="notice notice-warning is-dismissible lunara-essay-notice">';
        echo '<p><strong>' . esc_html__( 'Essay Builder: something was not saved.', 'lunara-core' ) . '</strong> ' . esc_html__( 'The rest of the post was saved.', 'lunara-core' ) . '</p>';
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
        return 'lunara_essay_notice_' . absint( $post_id ) . '_' . $user_id;
    }

    /**
     * WordPress strips slashes from a meta value on the way in.
     *
     * @param mixed $value Clean value.
     * @return mixed
     */
    private static function slash( $value ) {
        return function_exists( 'wp_slash' ) ? wp_slash( $value ) : $value;
    }
}

if ( ! function_exists( 'lunara_get_essay_modules' ) ) {
    /**
     * The stored essay modules of a post, in order.
     *
     * @param int $post_id Post ID.
     * @return array<int,array<string,string>> Rows with "layout" plus the sub-field values.
     */
    function lunara_get_essay_modules( $post_id ) {
        return Lunara_Essays::get_modules( $post_id );
    }
}
