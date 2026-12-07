<?php
/**
 * A hidden second copy of every control in a native editor box.
 *
 * A box prints each control twice: the control the editor sees, and a hidden
 * copy under a second name that nothing touches. The copy is the same kind
 * of control with the same content, so a browser treats both the same way.
 * The two post the same value until the editor changes the visible one.
 *
 * A save handler compares the two posted values. An equal pair normally
 * leaves the stored field alone. The editor also marks controls it changes,
 * so setting a control back to its original value after an earlier save on
 * the same page still records the edit.
 *
 * In a list the editor did change, a cell that came back as its copy did
 * keeps the stored value it was printed from. See printed().
 *
 * The copies are printed together after the last control of the box, with
 * an end marker last. A form that arrives without the marker is not
 * complete, and nothing from that box is saved.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Lunara_Form_Copy {

    /** Name the copies of the Review Controls box share. */
    const REVIEW_CONTROLS = 'lunara_review_copy';

    /** Name the copies of the Review Details box share. */
    const REVIEW_DETAILS = 'lunara_review_details_copy';

    /**
     * Copies waiting to be printed by flush().
     *
     * @var string
     */
    private static $html = '';

    /**
     * Add the copy of a one-line input.
     *
     * @param string $name  Name of the copy.
     * @param mixed  $value The same value the visible input holds.
     * @param string $type  The same input type: text, date or hidden.
     */
    public static function input( $name, $value, $type = 'text' ) {
        self::$html .= '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" autocomplete="off" tabindex="-1">';
    }

    /**
     * Add the copy of a text area.
     *
     * @param string $name  Name of the copy.
     * @param mixed  $value The same value the visible text area holds.
     */
    public static function textarea( $name, $value ) {
        self::$html .= '<textarea name="' . esc_attr( $name ) . '" autocomplete="off" tabindex="-1">' . esc_textarea( (string) $value ) . '</textarea>';
    }

    /**
     * Add the copy of a select.
     *
     * @param string $name    Name of the copy.
     * @param string $options The option markup of the visible select, already escaped.
     */
    public static function select( $name, $options ) {
        self::$html .= '<select name="' . esc_attr( $name ) . '" autocomplete="off" tabindex="-1">' . $options . '</select>';
    }

    /**
     * Add the copy of a tick box.
     *
     * @param string $name    Name of the copy.
     * @param mixed  $value   The same value the visible tick box holds.
     * @param bool   $checked Whether the visible tick box is ticked.
     */
    public static function checkbox( $name, $value, $checked ) {
        self::$html .= '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $checked ? ' checked' : '' ) . ' autocomplete="off" tabindex="-1">';
    }

    /**
     * Add the fingerprint of a stored list the box printed.
     *
     * In a list the editor changed, a cell that came back as its copy did
     * keeps its stored value. That is only safe while the stored list is
     * still the one the box printed. is_printed() checks it on save.
     *
     * @param string $name   Name of the fingerprint field.
     * @param mixed  $stored The stored list, as the box read it.
     */
    public static function printed( $name, $stored ) {
        self::$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::fingerprint( $stored ) ) . '">';
    }

    /**
     * Whether the stored list is still the one the box printed.
     *
     * @param mixed $posted Unslashed posted fingerprint.
     * @param mixed $stored The stored list, read the same way.
     * @return bool
     */
    public static function is_printed( $posted, $stored ) {
        return is_string( $posted ) && self::fingerprint( $stored ) === $posted;
    }

    /**
     * Put the stored value back into each cell the editor did not edit.
     *
     * For a row table or a module list the editor changed. A cell that
     * came back as its copy did was not edited. A browser does not post it
     * back byte for byte, so the stored value it was printed from takes its
     * place. A row keeps its posted key, which is its stored position, also
     * after a move. Call this only when is_printed() is true.
     *
     * @param array<int|string,mixed> $posted Unslashed posted rows.
     * @param array<int|string,mixed> $copies Unslashed hidden copies of the rows.
     * @param array<int,mixed>        $stored The stored rows the box printed.
     * @return array<int,mixed> Rows in posted order.
     */
    public static function with_stored_cells( $posted, $copies, $stored ) {
        $rows = array();

        foreach ( is_array( $posted ) ? $posted : array() as $key => $row ) {
            $copy = is_array( $copies ) && isset( $copies[ $key ] ) && is_array( $copies[ $key ] ) ? $copies[ $key ] : array();
            if ( is_array( $row ) && isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
                foreach ( $row as $cell => $value ) {
                    if ( array_key_exists( $cell, $copy ) && $copy[ $cell ] === $value && isset( $stored[ $key ][ $cell ] ) && is_scalar( $stored[ $key ][ $cell ] ) ) {
                        $row[ $cell ] = (string) $stored[ $key ][ $cell ];
                    }
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * A short fingerprint of a stored list.
     *
     * @param mixed $stored Stored list.
     * @return string
     */
    private static function fingerprint( $stored ) {
        return md5( serialize( $stored ) );
    }

    /**
     * Print the waiting copies and the end marker of one box.
     *
     * @param string $name Name the copies of the box share.
     */
    public static function flush( $name ) {
        echo '<div class="lunara-form-copy" hidden style="display:none" aria-hidden="true">';
        echo self::$html; // Each part was escaped when it was added.
        echo '<input type="hidden" name="' . esc_attr( $name . '_end' ) . '" value="1">';
        echo '</div>';
        self::$html = '';
    }

    /**
     * Whether the posted editor form belongs to this post.
     *
     * A save of any other post in the same request, for example one made
     * by code, must not take the form's values.
     *
     * @param int $post_id Post being saved.
     * @return bool
     */
    public static function is_form_of( $post_id ) {
        return isset( $_POST['post_ID'] ) && is_scalar( $_POST['post_ID'] ) && absint( wp_unslash( $_POST['post_ID'] ) ) === absint( $post_id );
    }

    /**
     * The posted copies of one box.
     *
     * @param string $name Name the copies of the box share.
     * @return array<int|string,mixed>|null Unslashed copies. Null when the form is not complete.
     */
    public static function posted( $name ) {
        if ( empty( $_POST[ $name . '_end' ] ) ) {
            return null;
        }

        return isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : array();
    }

    /**
     * Whether a control came back as its copy did and has no recorded edit.
     *
     * A control that posted nothing, such as an empty list of tick boxes,
     * is the same as a copy that posted nothing.
     *
     * @param array<int|string,mixed> $posted Unslashed posted values of the box.
     * @param array<int|string,mixed> $copies Copies from posted().
     * @param int|string              $key    Field name.
     * @param string                  $copy_name Name of the box's copies.
     * @return bool
     */
    public static function is_untouched( $posted, $copies, $key, $copy_name ) {
        if ( self::was_edited( $copy_name, $key ) ) {
            return false;
        }
        $value = is_array( $posted ) && array_key_exists( $key, $posted ) ? $posted[ $key ] : null;
        $copy  = is_array( $copies ) && array_key_exists( $key, $copies ) ? $copies[ $key ] : null;

        return $value === $copy;
    }

    /** Whether the editor interacted with this control since the form was drawn. */
    public static function was_edited( $copy_name, $key ) {
        $marker = $copy_name . '_edited';
        return isset( $_POST[ $marker ][ $key ] ) && '1' === $_POST[ $marker ][ $key ];
    }
}
