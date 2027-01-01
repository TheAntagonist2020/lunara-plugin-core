<?php
/**
 * Write rules for the Review fields, whoever writes them.
 *
 * 1. A Review field never takes the name of a field as its value. A field
 *    plugin stores "field_lunara_year" in "_lunara_year" when one of its own
 *    fields is named "lunara_year". Such a write is refused, and the stored
 *    value stays.
 * 2. A Debrief note names its film by IMDb ID. A period directly after the ID
 *    is taken away, also in the Review's own ID. Nothing else changes.
 *
 * The rules are filters of WordPress itself, so they hold for the editor, the
 * REST API, a plugin and an agent.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Lunara_Review_Field_Guard {

    /** The fields that hold an IMDb ID in text: the Review's own, and its notes. */
    const IMDB_KEYS = array(
        '_lunara_imdb_title_id',
        '_lunara_theme_echo',
        '_lunara_counter_program',
        '_lunara_career_context',
        '_lunara_craft_mirror',
        'theme_echo_note',
        'counter_program_note',
        'career_context_note',
    );

    /**
     * Whether the value that WordPress sanitized last is a field name, by key.
     *
     * @var array<string,bool>
     */
    private static $raw_reference = array();

    public static function init() {
        // A number sanitizer turns "field_lunara_score" into 0 before the
        // filters below see it. So the value is looked at first, at 1.
        foreach ( Lunara_Review_Metadata::keys() as $key ) {
            add_filter( 'sanitize_post_meta_' . $key . '_for_review', array( __CLASS__, 'look_at_raw_value' ), 1, 2 );
        }
        add_filter( 'add_post_metadata', array( __CLASS__, 'refuse_field_reference' ), 10, 4 );
        add_filter( 'update_post_metadata', array( __CLASS__, 'refuse_field_reference' ), 10, 4 );
        add_filter( 'update_post_metadata_by_mid', array( __CLASS__, 'refuse_field_reference_by_mid' ), 10, 3 );

        // WordPress runs the sanitizer for the post type when there is one,
        // and only then. The registered sanitizers run first, at 10.
        foreach ( self::IMDB_KEYS as $key ) {
            add_filter( 'sanitize_post_meta_' . $key . '_for_review', array( __CLASS__, 'clean_imdb_text' ), 20, 2 );
        }
    }

    /**
     * Note whether the raw value is the name of a field.
     *
     * WordPress sanitizes a value directly before it asks whether the write
     * may happen, so this answer always belongs to that write.
     *
     * @param mixed  $value Raw value.
     * @param string $key   Meta key.
     * @return mixed The same value.
     */
    public static function look_at_raw_value( $value, $key ) {
        self::$raw_reference[ $key ] = Lunara_Review_Metadata::is_field_reference( $value );

        return $value;
    }

    /**
     * Refuse the name of a field as the value of a Review field.
     *
     * @param mixed  $check    Null, or the answer of an earlier filter.
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @param mixed  $value    New value.
     * @return mixed False stops the write. The stored value stays.
     */
    public static function refuse_field_reference( $check, $post_id, $meta_key, $value ) {
        unset( $post_id );
        if ( null !== $check || ! is_string( $meta_key ) || 0 !== strpos( $meta_key, '_lunara_' ) ) {
            return $check;
        }

        $raw_reference = ! empty( self::$raw_reference[ $meta_key ] );
        unset( self::$raw_reference[ $meta_key ] );
        if ( ! $raw_reference && ! Lunara_Review_Metadata::is_field_reference( $value ) ) {
            return $check;
        }

        return in_array( $meta_key, Lunara_Review_Metadata::keys(), true ) ? false : $check;
    }

    /**
     * The same rule for a write that names a row by its ID. WordPress asks
     * before it sanitizes the value, so the value is still the raw one.
     *
     * @param mixed $check   Null, or the answer of an earlier filter.
     * @param int   $meta_id Row ID.
     * @param mixed $value   New value.
     * @return mixed False stops the write. The stored value stays.
     */
    public static function refuse_field_reference_by_mid( $check, $meta_id, $value ) {
        if ( null !== $check || ! Lunara_Review_Metadata::is_field_reference( $value ) ) {
            return $check;
        }

        $row = get_metadata_by_mid( 'post', $meta_id );
        return $row && in_array( $row->meta_key, Lunara_Review_Metadata::keys(), true ) ? false : $check;
    }

    /**
     * Take away a period that stands directly after an IMDb title ID.
     *
     * "F for Fake (1973) tt0072962. Welles ..." becomes
     * "F for Fake (1973) tt0072962 Welles ...".
     *
     * @param mixed  $value Stored or new text.
     * @param string $key   Meta key. Any other key is returned as it is.
     * @return mixed
     */
    public static function clean_imdb_text( $value, $key ) {
        if ( ! is_string( $value ) || ! in_array( $key, self::IMDB_KEYS, true ) ) {
            return $value;
        }

        $clean = preg_replace( '/(\btt\d{6,10})\.(?=\s|$)/i', '$1', $value );

        return is_string( $clean ) ? $clean : $value;
    }
}
