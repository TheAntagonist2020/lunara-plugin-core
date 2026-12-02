<?php
/**
 * Storage for the fifteen Review scalar keys ("_lunara_score" and the rest).
 *
 * A field plugin once wrote its reference string ("field_lunara_score") into
 * the same row as the value. Some Reviews still hold that string. Nothing is
 * repaired in bulk. read() resolves such a row when it is read and never
 * writes. write() stores the value in "_lunara_x" and the marker in
 * "__lunara_x". This class hooks nothing and calls no field plugin.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Lunara_Review_Metadata {
    /** The fifteen keys, by their historical field key. The key is data only. */
    public static function fields() {
        $fields = array(
            'lunara_score' => array( 'number', 'number' ),
            'lunara_year' => array( 'number', 'number' ),
            'lunara_imdb_title_id' => array( 'text', 'text' ),
            'lunara_where' => array( 'link', 'textarea' ),
            'lunara_theme_echo' => array( 'text', 'text' ),
            'lunara_counter_program' => array( 'text', 'text' ),
            'lunara_career_context' => array( 'text', 'text' ),
        );
        foreach ( array( 'hero_banner', 'context_shot', 'visual_evidence', 'thematic_echo' ) as $slot ) {
            $fields[ 'lunara_review_' . $slot ] = array( 'image', 'url' );
            $fields[ 'lunara_review_' . $slot . '_caption' ] = array( 'text', 'text' );
        }
        $definitions = array();
        foreach ( $fields as $name => $types ) {
            $definitions[ 'field_' . $name ] = array( 'name' => $name, 'meta' => '_' . $name, 'source_type' => $types[0], 'type' => $types[1] );
        }
        return $definitions;
    }

    private static function is_review( $post_id ) {
        return is_numeric( $post_id ) && (int) $post_id > 0 && 'review' === get_post_type( (int) $post_id );
    }

    private static function key_for_meta( $key ) {
        foreach ( self::fields() as $field_key => $definition ) {
            if ( $definition['meta'] === $key ) { return $field_key; }
        }
        return '';
    }

    private static function is_old_reference( $value, $field_key, $definition ) {
        if ( ! is_scalar( $value ) ) { return false; }
        $value = trim( (string) $value );
        return $field_key === $value || ( 'url' === $definition['type'] && 'http://' . $field_key === $value );
    }

    /**
     * Whether the text is an http or https address.
     *
     * filter_var() accepts ASCII only. An upload can have an accented file
     * name, so the check runs on a copy with those bytes percent-encoded.
     * The stored address keeps its own bytes.
     */
    private static function is_web_address( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '#^https?://#i', $value ) ) { return false; }
        $ascii = preg_replace_callback( '/[^\x21-\x7E]/', array( __CLASS__, 'encode_byte' ), $value );
        return is_string( $ascii ) && false !== filter_var( $ascii, FILTER_VALIDATE_URL );
    }

    private static function encode_byte( $match ) {
        return rawurlencode( $match[0] );
    }

    /** Convert the two historical stored shapes without ever casting an array to text. */
    private static function normalize( $value, $definition ) {
        if ( 'url' === $definition['type'] ) {
            if ( is_array( $value ) ) { $value = $value['ID'] ?? $value['id'] ?? null; }
            if ( is_numeric( $value ) ) {
                if ( 0 === (int) $value ) { return ''; }
                if ( function_exists( 'wp_attachment_is_image' ) && ! wp_attachment_is_image( (int) $value ) ) { return null; }
                $value = wp_get_attachment_image_url( (int) $value, 'full' );
                if ( ! $value ) { return null; }
            }
            if ( ! is_scalar( $value ) ) { return null; }
            $value = trim( (string) $value );
            if ( '' === $value ) { return ''; }
            $value = esc_url_raw( $value );
            return self::is_web_address( $value ) ? $value : null;
        }
        if ( 'textarea' === $definition['type'] && is_array( $value ) ) {
            if ( array_diff( array_keys( $value ), array( 'title', 'url', 'target' ) ) ) { return null; }
            foreach ( $value as $part ) { if ( ! is_scalar( $part ) ) { return null; } }
            $title = sanitize_text_field( $value['title'] ?? '' );
            $url = esc_url_raw( $value['url'] ?? '' );
            if ( '' !== $url && ! self::is_web_address( $url ) ) { return null; }
            return '' !== $title && '' !== $url ? $title . ' | ' . $url : $title . $url;
        }
        return is_scalar( $value ) ? (string) $value : null;
    }

    /** Read the value, resolving an old reference string. Never writes. An explicit clear stays a clear. */
    public static function read( $post_id, $key ) {
        $value = get_post_meta( $post_id, $key, true );
        $field_key = self::key_for_meta( $key );
        if ( '' === $field_key ) { return is_scalar( $value ) ? (string) $value : ''; }
        $definition = self::fields()[ $field_key ];
        if ( self::is_old_reference( $value, $field_key, $definition ) ) {
            $value = get_post_meta( $post_id, $definition['name'], true );
            if ( self::is_old_reference( $value, $field_key, $definition ) ) { return ''; }
        }
        $normalized = self::normalize( $value, $definition );
        return null === $normalized ? '' : $normalized;
    }

    /** An explicit canonical clear or malformed value is not an import vacancy. */
    public static function is_empty( $post_id, $key ) {
        $raw = get_post_meta( $post_id, $key, true );
        if ( ! is_scalar( $raw ) ) { return false; }
        $field_key = self::key_for_meta( $key );
        if ( '' !== $field_key ) {
            if ( '' === (string) $raw && $field_key === get_post_meta( $post_id, '_' . $key, true ) ) { return false; }
            $definition = self::fields()[ $field_key ];
            if ( self::is_old_reference( $raw, $field_key, $definition ) && ! is_scalar( get_post_meta( $post_id, $definition['name'], true ) ) ) { return false; }
        }
        return '' === trim( self::read( $post_id, $key ) );
    }

    /**
     * Whether a posted form value is empty and the field already reads as empty.
     *
     * Such a field was not edited. Writing it would record a deliberate clear,
     * and an importer never fills a field that was cleared on purpose.
     * Emptying a field that holds a value is still a clear.
     */
    public static function is_unedited_empty( $post_id, $key, $posted ) {
        return is_scalar( $posted ) && '' === trim( (string) $posted ) && '' === trim( self::read( $post_id, $key ) );
    }

    /**
     * Whether the row read back after a write holds the value that was written.
     *
     * Another sanitizer can be registered for the same key. The theme stores a
     * score as a number, so "4.0" reads back as "4". A number field is
     * compared as a number. Every other field is compared as text.
     */
    private static function is_same_stored( $stored, $value, $definition ) {
        if ( ! is_scalar( $stored ) ) { return false; }
        if ( 'number' === $definition['type'] && is_numeric( $stored ) && is_numeric( $value ) ) {
            return (float) $stored === (float) $value;
        }
        return (string) $stored === $value;
    }

    /** Store the value and its separate marker row, then read both back. */
    public static function write( $post_id, $key, $value ) {
        $field_key = self::key_for_meta( $key );
        if ( '' === $field_key || ! self::is_review( $post_id ) ) { return false; }
        $definition = self::fields()[ $field_key ];
        if ( self::is_old_reference( $value, $field_key, $definition ) ) { return false; }
        $value = self::normalize( $value, $definition );
        if ( null === $value ) { return false; }
        $value = 'textarea' === $definition['type'] ? sanitize_textarea_field( $value ) : ( 'url' === $definition['type'] ? $value : sanitize_text_field( $value ) );
        update_post_meta( $post_id, $key, wp_slash( $value ) );
        if ( ! self::is_same_stored( get_post_meta( $post_id, $key, true ), $value, $definition ) ) { return false; }
        update_post_meta( $post_id, '_' . $key, $field_key );
        return $field_key === get_post_meta( $post_id, '_' . $key, true );
    }
}
