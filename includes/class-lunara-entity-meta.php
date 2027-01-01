<?php
/**
 * Native storage for the fields a field plugin used to own.
 *
 * The meta keys and the stored shapes stay exactly as they are in the
 * database today. Nothing is migrated and nothing is renamed.
 *
 * Shapes this class reads and writes:
 * - A scalar field is one row named after the field.
 * - A relationship is one row holding an array of post IDs. IDs are stored
 *   as strings, because the theme finds a person's films with a LIKE on the
 *   quoted ID. A row that holds integer IDs is read as well, and a query on
 *   the quoted ID is widened to find it. No row is rewritten in bulk.
 * - A row list is a count in the parent key plus one row per cell, named
 *   parent_{i}_{sub}. A plain array in the parent key is also read.
 *
 * Every scalar and relationship write also stores "_name" => field key, as
 * the Oscars Ledger graph builder and the theme already do. No reader in
 * Lunara Film code needs a "_parent_{i}_{sub}" row, so a row list never
 * creates one. It deletes the ones that belong to a removed row.
 *
 * The fifteen "_lunara_*" Review keys are not in this schema. They belong to
 * Lunara_Review_Metadata and must not get a registered sanitizer.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Lunara_Entity_Meta {

    /** Maximum number of rows the native editor and row writer accept. */
    const MAX_ROWS = 100;

    /** Register the schema with WordPress, and the query normaliser. */
    public static function init() {
        add_action( 'init', array( __CLASS__, 'register' ), 30 );
        add_action( 'pre_get_posts', array( __CLASS__, 'normalize_relationship_query' ) );
    }

    /**
     * The fields, grouped by post type.
     *
     * Types: text, textarea, number, url, ymd, select, bool, id, ids,
     * choices, rows. "key" is the historical field key, kept as data.
     *
     * @return array<string,array<string,array<string,mixed>>>
     */
    public static function schema() {
        $schema = array(
            'movie'        => array(
                'release_year'      => array( 'type' => 'number', 'key' => 'field_lunara_movie_release_year', 'label' => __( 'Release Year', 'lunara-core' ) ),
                'directors'         => array( 'type' => 'ids', 'key' => 'field_lunara_movie_directors', 'label' => __( 'Director(s)', 'lunara-core' ), 'post_type' => 'person' ),
                'principal_cast'    => array( 'type' => 'ids', 'key' => 'field_lunara_movie_principal_cast', 'label' => __( 'Principal Cast', 'lunara-core' ), 'post_type' => 'person' ),
                'runtime'           => array( 'type' => 'text', 'key' => 'field_lunara_movie_runtime', 'label' => __( 'Runtime', 'lunara-core' ) ),
                'imdb_title_id'     => array( 'type' => 'text', 'key' => 'field_lunara_movie_imdb_title_id', 'label' => __( 'IMDb Title ID', 'lunara-core' ) ),
                'tmdb_movie_id'     => array( 'type' => 'number', 'key' => 'field_lunara_movie_tmdb_movie_id', 'label' => __( 'TMDB Movie ID', 'lunara-core' ) ),
                'original_title'    => array( 'type' => 'text', 'key' => 'field_lunara_movie_original_title', 'label' => __( 'Original Title', 'lunara-core' ) ),
                'release_date'      => array( 'type' => 'ymd', 'key' => 'field_lunara_movie_release_date', 'label' => __( 'Release Date', 'lunara-core' ) ),
                'genres'            => array( 'type' => 'text', 'key' => 'field_lunara_movie_genres', 'label' => __( 'Genres', 'lunara-core' ) ),
                'countries'         => array( 'type' => 'text', 'key' => 'field_lunara_movie_countries', 'label' => __( 'Countries', 'lunara-core' ) ),
                'content_rating'    => array( 'type' => 'text', 'key' => 'field_lunara_movie_content_rating', 'label' => __( 'Content Rating', 'lunara-core' ) ),
                'backdrop_image'    => array( 'type' => 'id', 'key' => 'field_lunara_movie_backdrop_image', 'label' => __( 'Backdrop Image', 'lunara-core' ), 'post_type' => 'attachment' ),
                'tmdb_backdrop_url' => array( 'type' => 'url', 'key' => 'field_lunara_movie_tmdb_backdrop_url', 'label' => __( 'Legacy TMDB Backdrop URL', 'lunara-core' ) ),
                'where_to_watch'    => array(
                    'type'       => 'rows',
                    'key'        => 'field_lunara_movie_where_to_watch',
                    'label'      => __( 'Where to Watch', 'lunara-core' ),
                    'rest'       => false,
                    'sub_fields' => array(
                        'provider_name' => array( 'type' => 'text', 'key' => 'field_lunara_movie_wtw_provider', 'label' => __( 'Provider Name', 'lunara-core' ) ),
                        'access_type'   => array(
                            'type'    => 'select',
                            'key'     => 'field_lunara_movie_wtw_access',
                            'label'   => __( 'Access Type', 'lunara-core' ),
                            'default' => '',
                            'choices' => array(
                                'stream' => __( 'Stream', 'lunara-core' ),
                                'rent'   => __( 'Rent', 'lunara-core' ),
                                'buy'    => __( 'Buy', 'lunara-core' ),
                            ),
                        ),
                        'url'           => array( 'type' => 'url', 'key' => 'field_lunara_movie_wtw_url', 'label' => __( 'Link URL', 'lunara-core' ) ),
                    ),
                ),
            ),
            'person'       => array(
                'roles'          => array(
                    'type'    => 'choices',
                    'key'     => 'field_lunara_person_roles',
                    'label'   => __( 'Primary Roles', 'lunara-core' ),
                    'choices' => array(
                        'director' => __( 'Director', 'lunara-core' ),
                        'actor'    => __( 'Actor', 'lunara-core' ),
                        'writer'   => __( 'Writer', 'lunara-core' ),
                        'craft'    => __( 'Craft / Below-the-line', 'lunara-core' ),
                    ),
                ),
                'tmdb_person_id' => array( 'type' => 'text', 'key' => 'field_lunara_person_tmdb_id', 'label' => __( 'TMDB Person ID', 'lunara-core' ) ),
            ),
            'ledger_entry' => array(
                'movie'           => array( 'type' => 'id', 'key' => 'field_lunara_ledger_movie', 'label' => __( 'Movie', 'lunara-core' ), 'post_type' => 'movie' ),
                'person'          => array( 'type' => 'id', 'key' => 'field_lunara_ledger_person', 'label' => __( 'Person (for talent categories)', 'lunara-core' ), 'post_type' => 'person' ),
                'category'        => array( 'type' => 'text', 'key' => 'field_lunara_ledger_category', 'label' => __( 'Award Category', 'lunara-core' ) ),
                'ceremony_number' => array( 'type' => 'number', 'key' => 'field_lunara_ledger_ceremony', 'label' => __( 'Ceremony Number', 'lunara-core' ) ),
                'ceremony_year'   => array( 'type' => 'number', 'key' => 'field_lunara_ledger_year', 'label' => __( 'Ceremony Year', 'lunara-core' ) ),
                'won'             => array( 'type' => 'bool', 'key' => 'field_lunara_ledger_won', 'label' => __( 'Won', 'lunara-core' ) ),
            ),
        );

        // The Debrief contract owns its eight Review keys. It is always
        // loaded in the plugin; a test may load this class alone.
        if ( class_exists( 'Lunara_Debrief_Contract', false ) ) {
            $schema['review'] = Lunara_Debrief_Contract::storage_fields();
        }

        return $schema;
    }

    /**
     * Register every field with WordPress.
     *
     * The sanitizer then runs for every writer of the key, not only for
     * this class. It keeps the stored shapes, and it turns integer IDs in a
     * relationship into the string IDs the theme's query needs.
     */
    public static function register() {
        if ( ! function_exists( 'register_post_meta' ) ) {
            return;
        }

        foreach ( self::schema() as $post_type => $fields ) {
            foreach ( $fields as $name => $definition ) {
                register_post_meta( $post_type, $name, self::registration_args( $definition ) );
            }
        }
    }

    /**
     * Build the register_post_meta arguments for one field.
     *
     * @param array<string,mixed> $definition Field definition.
     * @return array<string,mixed>
     */
    private static function registration_args( $definition ) {
        $types = array(
            'number'  => 'integer',
            'id'      => 'integer',
            'rows'    => 'integer',
            'bool'    => 'boolean',
            'ids'     => 'array',
            'choices' => 'array',
        );
        $type  = isset( $types[ $definition['type'] ] ) ? $types[ $definition['type'] ] : 'string';
        $rest  = ! isset( $definition['rest'] ) || (bool) $definition['rest'];

        if ( $rest && 'array' === $type ) {
            $rest = array(
                'schema' => array(
                    'type'  => 'array',
                    'items' => array( 'type' => 'string' ),
                ),
            );
        }

        return array(
            'type'              => $type,
            'single'            => true,
            'show_in_rest'      => $rest,
            'sanitize_callback' => array( __CLASS__, 'sanitize_registered' ),
            'auth_callback'     => array( __CLASS__, 'can_edit' ),
        );
    }

    /**
     * Meta capability check: the user must be able to edit that post.
     *
     * @param bool   $allowed  Value WordPress computed so far.
     * @param string $meta_key Meta key.
     * @param int    $post_id  Post ID.
     * @return bool
     */
    public static function can_edit( $allowed = false, $meta_key = '', $post_id = 0 ) {
        unset( $allowed, $meta_key );
        $post_id = (int) $post_id;
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Sanitizer WordPress calls for a registered key.
     *
     * @param mixed  $value          Raw value.
     * @param string $meta_key       Meta key.
     * @param string $object_type    Always "post" here.
     * @param string $object_subtype Post type.
     * @return mixed
     */
    public static function sanitize_registered( $value, $meta_key = '', $object_type = 'post', $object_subtype = '' ) {
        unset( $object_type );
        $schema = self::schema();
        if ( ! isset( $schema[ $object_subtype ][ $meta_key ] ) ) {
            return $value;
        }

        return self::sanitize_value( $value, $schema[ $object_subtype ][ $meta_key ] );
    }

    /**
     * Sanitize one value for its field type.
     *
     * @param mixed               $value      Raw value.
     * @param array<string,mixed> $definition Field definition.
     * @return mixed
     */
    public static function sanitize_value( $value, $definition ) {
        $type = isset( $definition['type'] ) ? $definition['type'] : 'text';

        switch ( $type ) {
            case 'number':
                return self::sanitize_number( $value );
            case 'id':
                return self::sanitize_id( $value );
            case 'ids':
                return self::sanitize_id_list( $value );
            case 'bool':
                return self::sanitize_flag( $value );
            case 'ymd':
                return self::sanitize_ymd( $value );
            case 'url':
                return self::sanitize_url( $value );
            case 'select':
                return self::sanitize_choice( $value, $definition );
            case 'choices':
                return self::sanitize_choices( $value, $definition );
            case 'textarea':
                return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
            case 'rows':
                // The parent key holds a count, or the plain array shape.
                if ( is_array( $value ) ) {
                    return self::sanitize_rows( $value, $definition );
                }
                return (string) self::stored_count( $value );
        }

        return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
    }

    /**
     * A whole number as a digit string, or an empty string.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public static function sanitize_number( $value ) {
        if ( ! is_scalar( $value ) || is_bool( $value ) ) {
            return '';
        }
        $value = trim( (string) $value );
        return is_numeric( $value ) ? (string) abs( (int) $value ) : '';
    }

    /**
     * One post ID as a digit string, or an empty string for none.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public static function sanitize_id( $value ) {
        if ( is_array( $value ) ) {
            $value = isset( $value['ID'] ) ? $value['ID'] : ( isset( $value['id'] ) ? $value['id'] : 0 );
        } elseif ( is_object( $value ) ) {
            $value = isset( $value->ID ) ? $value->ID : 0;
        }
        $id = is_scalar( $value ) ? abs( (int) $value ) : 0;
        return $id > 0 ? (string) $id : '';
    }

    /**
     * A relationship as a list of unique string IDs, in the given order.
     *
     * @param mixed $value Array of IDs, one ID, or a comma-separated string.
     * @return array<int,string>
     */
    public static function sanitize_id_list( $value ) {
        if ( is_string( $value ) && false !== strpos( $value, ',' ) ) {
            $value = explode( ',', $value );
        }
        if ( ! is_array( $value ) ) {
            $value = array( $value );
        }

        $ids = array();
        foreach ( $value as $item ) {
            $id = self::sanitize_id( $item );
            if ( '' !== $id && ! in_array( $id, $ids, true ) ) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * A date stored as Ymd. Accepts Y-m-d or Ymd.
     *
     * @param mixed $value Raw date.
     * @return string
     */
    public static function sanitize_ymd( $value ) {
        if ( ! is_scalar( $value ) ) {
            return '';
        }
        $value = trim( (string) $value );
        if ( ! preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/', $value, $parts ) ) {
            return '';
        }

        return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] )
            ? $parts[1] . $parts[2] . $parts[3]
            : '';
    }

    /**
     * An http or https URL, or an empty string.
     *
     * @param mixed $value Raw URL.
     * @return string
     */
    public static function sanitize_url( $value ) {
        if ( ! is_scalar( $value ) ) {
            return '';
        }
        // Check the scheme first. WordPress puts "http://" in front of any
        // text that has no scheme, which would turn stray words into a URL.
        $value = trim( (string) $value );
        if ( ! preg_match( '#^https?://#i', $value ) ) {
            return '';
        }

        $value = esc_url_raw( $value );
        return preg_match( '#^https?://#i', $value ) ? $value : '';
    }

    /**
     * A true/false field, stored as "1" or "0".
     *
     * @param mixed $value Raw flag.
     * @return string
     */
    private static function sanitize_flag( $value ) {
        if ( is_string( $value ) ) {
            $value = ! in_array( strtolower( trim( $value ) ), array( '', '0', 'false', 'no', 'off' ), true );
        }
        return $value ? '1' : '0';
    }

    /**
     * One value from a fixed list, or the field's default.
     *
     * @param mixed               $value      Raw value.
     * @param array<string,mixed> $definition Field definition.
     * @return string
     */
    private static function sanitize_choice( $value, $definition ) {
        $choices = isset( $definition['choices'] ) && is_array( $definition['choices'] ) ? $definition['choices'] : array();
        $default = isset( $definition['default'] ) ? (string) $definition['default'] : '';
        $value   = self::choice_key( $value, $definition );

        return array_key_exists( $value, $choices ) ? $value : $default;
    }

    /**
     * The key of one choice. An older word for it ("aliases") is accepted.
     *
     * @param mixed               $value      Raw value.
     * @param array<string,mixed> $definition Field definition.
     * @return string
     */
    private static function choice_key( $value, $definition ) {
        $value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

        return isset( $definition['aliases'][ $value ] ) ? $definition['aliases'][ $value ] : $value;
    }

    /**
     * Several values from a fixed list.
     *
     * @param mixed               $value      Raw values.
     * @param array<string,mixed> $definition Field definition.
     * @return array<int,string>
     */
    private static function sanitize_choices( $value, $definition ) {
        $choices = isset( $definition['choices'] ) && is_array( $definition['choices'] ) ? $definition['choices'] : array();
        $picked  = array();
        foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
            $item = is_scalar( $item ) ? sanitize_key( (string) $item ) : '';
            if ( array_key_exists( $item, $choices ) && ! in_array( $item, $picked, true ) ) {
                $picked[] = $item;
            }
        }

        return $picked;
    }

    /**
     * Clean a row list. A row with no values is dropped.
     *
     * A cell that already sits in the stored rows, in the same column, is
     * kept exactly as it is stored. Only a new or changed cell is cleaned.
     * So a save that edits one cell never rewrites the cells beside it, and
     * an older value that today's rules would refuse is not erased.
     *
     * @param mixed                           $rows       Raw rows.
     * @param array<string,mixed>             $definition Row-list definition.
     * @param array<int,array<string,string>> $stored     Rows as read_rows() returns them.
     * @return array<int,array<string,string>>
     */
    public static function sanitize_rows( $rows, $definition, $stored = array() ) {
        $sub_fields = isset( $definition['sub_fields'] ) && is_array( $definition['sub_fields'] ) ? $definition['sub_fields'] : array();
        $clean      = array();
        $kept       = self::stored_cells( $stored );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $clean_row = array();
            foreach ( $sub_fields as $sub => $sub_definition ) {
                $raw = isset( $row[ $sub ] ) ? $row[ $sub ] : '';
                if ( is_string( $raw ) && '' !== $raw && isset( $kept[ $sub ][ $raw ] ) ) {
                    $clean_row[ $sub ] = $raw;
                    continue;
                }
                $cell              = self::sanitize_value( $raw, $sub_definition );
                $clean_row[ $sub ] = is_scalar( $cell ) ? (string) $cell : '';
            }
            if ( '' !== trim( implode( '', $clean_row ) ) ) {
                $clean[] = $clean_row;
            }
        }

        return $clean;
    }

    /**
     * The stored cell values of a row list, by column.
     *
     * @param mixed $stored Rows as read_rows() returns them.
     * @return array<string,array<string,bool>> Column => value => true.
     */
    private static function stored_cells( $stored ) {
        $cells = array();
        foreach ( is_array( $stored ) ? $stored : array() as $row ) {
            foreach ( is_array( $row ) ? $row : array() as $sub => $value ) {
                if ( is_string( $value ) && '' !== trim( $value ) ) {
                    $cells[ $sub ][ $value ] = true;
                }
            }
        }

        return $cells;
    }

    /**
     * One stored cell, as a reader gets it.
     *
     * Stored text is returned as stored. The caller escapes it. A link is
     * returned as stored too, also when it has no scheme ("//host/path" or
     * "www.host/path"), because an older field accepted those. Only a link
     * with a scheme other than http or https reads as empty. A select reads
     * as empty when it holds an unknown value.
     *
     * @param mixed               $raw        Stored cell.
     * @param array<string,mixed> $definition Sub-field definition.
     * @return string
     */
    private static function read_cell( $raw, $definition ) {
        $value = is_scalar( $raw ) && ! is_bool( $raw ) ? (string) $raw : '';
        $type  = isset( $definition['type'] ) ? $definition['type'] : 'text';

        if ( 'select' === $type ) {
            return isset( $definition['choices'][ $value ] ) ? $value : '';
        }
        if ( 'url' === $type ) {
            $link = trim( $value );
            if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $link ) && ! preg_match( '#^https?://#i', $link ) ) {
                return '';
            }
        }

        return $value;
    }

    /**
     * Find the definition of a field on a post.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @return array<string,mixed>|null
     */
    public static function definition( $post_id, $name ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || ! is_string( $name ) || '' === $name || ! function_exists( 'get_post_type' ) ) {
            return null;
        }

        $post_type = (string) get_post_type( $post_id );
        $schema    = self::schema();

        return isset( $schema[ $post_type ][ $name ] ) ? $schema[ $post_type ][ $name ] : null;
    }

    /**
     * Read one field from post meta.
     *
     * Text, number, date, URL and select fields return a string. An ID field
     * returns an integer. A true/false field returns a boolean. A
     * relationship returns integer IDs. A row list returns rows. A select
     * that was never saved, or holds an unknown value, returns ''.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @return mixed Empty string when the post type has no such field.
     */
    public static function get( $post_id, $name ) {
        $definition = self::definition( $post_id, $name );
        return null === $definition ? '' : self::read_typed( (int) $post_id, $name, $definition );
    }

    /**
     * Read a relationship as a list of integer IDs.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @return array<int,int>
     */
    public static function get_ids( $post_id, $name ) {
        $definition = self::definition( $post_id, $name );
        if ( null === $definition || ! in_array( $definition['type'], array( 'ids', 'id' ), true ) ) {
            return array();
        }

        return array_map( 'intval', self::sanitize_id_list( get_post_meta( (int) $post_id, $name, true ) ) );
    }

    /**
     * Read a row list.
     *
     * Reads the stored count and the parent_{i}_{sub} rows. Also reads a
     * plain array of rows in the parent key. A row with no values is skipped.
     * Cells come back as stored, so the caller escapes them: esc_html() for
     * text and esc_url() for a link.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name, for example "where_to_watch".
     * @return array<int,array<string,string>>
     */
    public static function get_rows( $post_id, $name ) {
        $definition = self::definition( $post_id, $name );
        if ( null === $definition || 'rows' !== $definition['type'] ) {
            return array();
        }

        return self::read_rows( (int) $post_id, $name, $definition );
    }

    /** Whether the existing table is too large for the native editor to replace. */
    public static function has_oversized_rows( $post_id, $name ) {
        return self::stored_count( get_post_meta( $post_id, $name, true ) ) > self::MAX_ROWS;
    }

    /**
     * Write one field and read it back.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @param mixed  $value   New value.
     * @return bool True when the stored value is the sanitized value.
     */
    public static function set( $post_id, $name, $value ) {
        $definition = self::definition( $post_id, $name );
        return null !== $definition && self::write_typed( (int) $post_id, $name, $definition, $value );
    }

    /**
     * Write a relationship. IDs are stored as strings.
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @param mixed  $ids     Post IDs.
     * @return bool
     */
    public static function set_ids( $post_id, $name, $ids ) {
        $definition = self::definition( $post_id, $name );
        if ( null === $definition || 'ids' !== $definition['type'] ) {
            return false;
        }

        return self::write_typed( (int) $post_id, $name, $definition, $ids );
    }

    /**
     * Write a row list in the count-plus-rows shape and read it back.
     *
     * Rows that no longer exist are deleted, with their reference rows. A
     * cell that is already stored keeps its stored value. See sanitize_rows().
     *
     * @param int    $post_id Post ID.
     * @param string $name    Field name.
     * @param mixed  $rows    Rows keyed by sub-field name.
     * @return bool
     */
    public static function set_rows( $post_id, $name, $rows ) {
        $definition = self::definition( $post_id, $name );
        if ( null === $definition || 'rows' !== $definition['type'] ) {
            return false;
        }

        return self::write_rows( (int) $post_id, $name, $definition, $rows );
    }

    /**
     * Names of the relationship fields, across all post types.
     *
     * @return array<int,string>
     */
    public static function relationship_names() {
        // A plain list, not read from schema(): a query can run before
        // "init", and the schema labels must not be translated that early.
        return array( 'directors', 'principal_cast' );
    }

    /**
     * A meta query group that finds a post ID in a stored relationship.
     *
     * A relationship is one serialized array. Most rows hold the IDs as
     * strings, so the ID appears as "123" with its quotes. Some rows were
     * written with integer IDs and hold i:123; instead. This group matches
     * both, so the integer rows need no bulk rewrite.
     *
     * The second clause is a pattern, not a plain LIKE. In a serialized
     * array a key and a value look the same (i:1;), so the pattern walks the
     * key and value pairs from the start and only accepts the ID as a value.
     *
     * @param string $name       Relationship field name, for example "directors".
     * @param int    $related_id Post ID to find.
     * @return array<string|int,mixed> Empty when the ID is not positive.
     */
    public static function relationship_clause( $name, $related_id ) {
        $related_id = abs( (int) $related_id );
        $name       = is_string( $name ) ? $name : '';
        if ( $related_id <= 0 || '' === $name ) {
            return array();
        }

        return array(
            'relation'            => 'OR',
            // WP_Meta_Query drops a key that is not an array. It marks the
            // group so it is never expanded twice.
            'lunara_relationship' => true,
            array(
                'key'     => $name,
                'value'   => '"' . $related_id . '"',
                'compare' => 'LIKE',
            ),
            array(
                'key'     => $name,
                'value'   => self::integer_id_pattern( $related_id ),
                'compare' => 'REGEXP',
            ),
        );
    }

    /**
     * Pattern for a serialized array that holds this ID as an integer value.
     *
     * It uses only syntax that MySQL and MariaDB share, with no backslash.
     *
     * @param int $related_id Post ID.
     * @return string
     */
    public static function integer_id_pattern( $related_id ) {
        return '^a:[0-9]+:[{](i:[0-9]+;(i:[0-9]+|s:[0-9]+:"[^"]*");)*i:[0-9]+;i:' . abs( (int) $related_id ) . ';';
    }

    /**
     * Read-time repair for relationship queries.
     *
     * The theme and the Debrief suggestions find a person's films with a
     * LIKE on the quoted ID. That misses a row written with integer IDs.
     * Before a query runs, each such clause on a relationship field is
     * widened to match both stored shapes. Nothing is written.
     *
     * @param WP_Query $query Query about to run.
     */
    public static function normalize_relationship_query( $query ) {
        if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! method_exists( $query, 'set' ) ) {
            return;
        }

        $meta_query = $query->get( 'meta_query' );
        if ( ! is_array( $meta_query ) || empty( $meta_query ) ) {
            return;
        }

        $widened = self::widen_relationship_clauses( $meta_query, self::relationship_names(), 0 );
        if ( $widened !== $meta_query ) {
            $query->set( 'meta_query', $widened );
        }
    }

    /**
     * Widen the quoted-ID clauses in a meta query.
     *
     * @param array<string|int,mixed> $meta_query Meta query, or a nested group.
     * @param array<int,string>       $names      Relationship field names.
     * @param int                     $depth      Nesting depth so far.
     * @return array<string|int,mixed>
     */
    private static function widen_relationship_clauses( $meta_query, $names, $depth ) {
        if ( $depth > 5 || ! empty( $meta_query['lunara_relationship'] ) ) {
            return $meta_query;
        }

        foreach ( $meta_query as $index => $clause ) {
            if ( ! is_array( $clause ) ) {
                continue;
            }

            if ( ! isset( $clause['key'] ) ) {
                $meta_query[ $index ] = self::widen_relationship_clauses( $clause, $names, $depth + 1 );
                continue;
            }

            if ( is_string( $clause['key'] )
                && in_array( $clause['key'], $names, true )
                && isset( $clause['compare'], $clause['value'] )
                && is_string( $clause['compare'] )
                && 'LIKE' === strtoupper( $clause['compare'] )
                && is_string( $clause['value'] )
                && preg_match( '/^"([1-9][0-9]*)"$/', $clause['value'], $match )
            ) {
                $meta_query[ $index ] = self::relationship_clause( $clause['key'], (int) $match[1] );
            }
        }

        return $meta_query;
    }

    /**
     * Read a value with a known definition. No post type lookup.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Field definition.
     * @return mixed
     */
    public static function read_typed( $post_id, $name, $definition ) {
        $type = isset( $definition['type'] ) ? $definition['type'] : 'text';
        if ( 'rows' === $type ) {
            return self::read_rows( $post_id, $name, $definition );
        }

        $raw = get_post_meta( $post_id, $name, true );

        switch ( $type ) {
            case 'ids':
                return array_map( 'intval', self::sanitize_id_list( $raw ) );
            case 'id':
                return (int) self::sanitize_id( $raw );
            case 'bool':
                return '1' === self::sanitize_flag( $raw );
            case 'choices':
                return self::sanitize_choices( $raw, $definition );
            case 'select':
                // No default on read: an empty string means "never saved".
                $value = self::choice_key( $raw, $definition );
                return isset( $definition['choices'][ $value ] ) ? $value : '';
            case 'number':
                return self::sanitize_number( $raw );
            case 'ymd':
                return self::sanitize_ymd( $raw );
        }

        // Stored text is returned as stored. The caller escapes it.
        return is_scalar( $raw ) ? (string) $raw : '';
    }

    /**
     * Write a value with a known definition, then verify it.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Field definition.
     * @param mixed               $value      New value.
     * @return bool
     */
    public static function write_typed( $post_id, $name, $definition, $value ) {
        if ( isset( $definition['type'] ) && 'rows' === $definition['type'] ) {
            return self::write_rows( $post_id, $name, $definition, $value );
        }

        $clean = self::sanitize_value( $value, $definition );
        // update_post_meta() returns false for an unchanged value, so the
        // result is not a success signal. The readback is.
        update_post_meta( $post_id, $name, self::slash( $clean ) );
        if ( ! self::same( get_post_meta( $post_id, $name, true ), $clean ) ) {
            return false;
        }

        return self::write_reference( $post_id, $name, $definition );
    }

    /**
     * Read rows from either stored shape.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Row-list definition.
     * @return array<int,array<string,string>>
     */
    private static function read_rows( $post_id, $name, $definition ) {
        $raw  = get_post_meta( $post_id, $name, true );
        $rows = array();

        if ( is_array( $raw ) ) {
            $rows = array_filter( $raw, 'is_array' );
        } else {
            $count   = self::stored_count( $raw );
            $indices = $count ? range( 0, min( $count, self::MAX_ROWS ) - 1 ) : array();
            if ( $count > self::MAX_ROWS ) {
                $indices = self::existing_row_indices( $post_id, $name, $count );
            }
            foreach ( $indices as $index ) {
                $row = array();
                foreach ( array_keys( $definition['sub_fields'] ) as $sub ) {
                    $row[ $sub ] = get_post_meta( $post_id, $name . '_' . $index . '_' . $sub, true );
                }
                $rows[] = $row;
            }
        }

        // Reading does not clean. A stored cell is never dropped because
        // today's write rules would refuse it.
        $read = array();
        foreach ( $rows as $row ) {
            $cells = array();
            foreach ( $definition['sub_fields'] as $sub => $sub_definition ) {
                $cells[ $sub ] = self::read_cell( isset( $row[ $sub ] ) ? $row[ $sub ] : '', $sub_definition );
            }
            if ( '' !== trim( implode( '', $cells ) ) ) {
                $read[] = $cells;
            }
        }

        return $read;
    }

    /** Find the real rows of a large legacy table without iterating a corrupt count. */
    private static function existing_row_indices( $post_id, $name, $count ) {
        $pattern = '/^' . preg_quote( $name, '/' ) . '_([0-9]+)_/';
        $indices = array();
        foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
            if ( preg_match( $pattern, $key, $match ) && (int) $match[1] < $count ) {
                $indices[ (int) $match[1] ] = true;
            }
        }
        ksort( $indices, SORT_NUMERIC );
        return array_keys( $indices );
    }

    /**
     * Write rows as a count plus one meta row per cell.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Row-list definition.
     * @param mixed               $rows       New rows.
     * @return bool
     */
    private static function write_rows( $post_id, $name, $definition, $rows ) {
        $previous  = get_post_meta( $post_id, $name, true );
        if ( self::stored_count( $previous ) > self::MAX_ROWS ) {
            return false;
        }
        $clean = self::sanitize_rows( $rows, $definition, self::read_rows( $post_id, $name, $definition ) );
        if ( count( $clean ) > self::MAX_ROWS ) {
            return false;
        }
        $old_count = is_array( $previous ) ? 0 : self::stored_count( $previous );
        $subs      = array_keys( $definition['sub_fields'] );

        foreach ( $clean as $index => $row ) {
            foreach ( $subs as $sub ) {
                update_post_meta( $post_id, $name . '_' . $index . '_' . $sub, self::slash( $row[ $sub ] ) );
            }
        }

        // The count is written after the cells, so a reader never sees a
        // count that points at rows which are not there yet.
        update_post_meta( $post_id, $name, (string) count( $clean ) );

        for ( $index = count( $clean ); $index < $old_count; $index++ ) {
            foreach ( $subs as $sub ) {
                delete_post_meta( $post_id, $name . '_' . $index . '_' . $sub );
                delete_post_meta( $post_id, '_' . $name . '_' . $index . '_' . $sub );
            }
        }

        if ( self::read_rows( $post_id, $name, $definition ) !== $clean ) {
            return false;
        }

        return self::write_reference( $post_id, $name, $definition );
    }

    /**
     * Store "_name" => field key, the way the other writers do.
     *
     * @param int                 $post_id    Post ID.
     * @param string              $name       Field name.
     * @param array<string,mixed> $definition Field definition.
     * @return bool
     */
    private static function write_reference( $post_id, $name, $definition ) {
        $key = isset( $definition['key'] ) ? (string) $definition['key'] : '';
        if ( '' === $key ) {
            return true;
        }

        update_post_meta( $post_id, '_' . $name, $key );
        return $key === get_post_meta( $post_id, '_' . $name, true );
    }

    /**
     * Read the count from either stored shape.
     *
     * @param mixed $raw Stored parent value.
     * @return int
     */
    private static function stored_count( $raw ) {
        if ( is_array( $raw ) ) {
            return count( $raw );
        }
        if ( ! is_scalar( $raw ) || ! is_numeric( $raw ) ) {
            return 0;
        }

        return max( 0, (int) $raw );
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

    /**
     * Compare a stored value with the value that was written.
     *
     * @param mixed $stored   Value read back.
     * @param mixed $expected Sanitized value.
     * @return bool
     */
    private static function same( $stored, $expected ) {
        if ( is_array( $expected ) ) {
            return is_array( $stored ) && array_map( 'strval', array_values( $stored ) ) === array_map( 'strval', array_values( $expected ) );
        }

        return is_scalar( $stored ) && (string) $stored === (string) $expected;
    }
}
