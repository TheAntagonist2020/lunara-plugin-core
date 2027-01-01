<?php
/**
 * Canonical Debrief data contract.
 *
 * This module is deliberately hook-free. It defines the Review-owned Debrief
 * shape, normalizes existing relational fields, and validates readiness while
 * the current editor and public renderer continue unchanged.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-lunara-review-metadata.php';
require_once __DIR__ . '/class-lunara-entity-meta.php';

final class Lunara_Debrief_Contract {

    const VERSION = 1;

    const STATUS_INCOMPLETE = 'incomplete';
    const STATUS_READY      = 'ready';
    const STATUS_PUBLISHED  = 'published';

    /**
     * Older words for a status. The Database Engine plugin writes "complete"
     * when all three notes are there. That is the state called Ready here.
     */
    const STATUS_ALIASES = array( 'complete' => 'ready' );

    const ROLE_THEME_ECHO      = 'theme_echo';
    const ROLE_COUNTER_PROGRAM = 'counter_program';
    const ROLE_CAREER_CONTEXT  = 'career_context';

    const FIELD_STATUS_KEY         = 'field_lunara_review_debrief_status';
    const FIELD_EDITOR_NOTE_KEY    = 'field_lunara_review_debrief_editor_note';
    const FIELD_SOURCE_SUMMARY_KEY = 'field_lunara_review_debrief_source_summary';
    const FIELD_PREVIEW_KEY        = 'field_lunara_review_debrief_preview';

    /**
     * Ordered role definitions and their stored relation and legacy sources.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function roles() {
        return array(
            self::ROLE_THEME_ECHO => array(
                'label'            => __( 'Theme Echo', 'lunara-core' ),
                'movie_field'      => 'theme_echo_movie',
                'movie_field_key'  => 'field_lunara_review_theme_echo_movie',
                'reason_field'     => 'theme_echo_note',
                'reason_field_key' => 'field_lunara_review_theme_echo_note',
                'legacy_meta_keys' => array( '_lunara_theme_echo' ),
            ),
            self::ROLE_COUNTER_PROGRAM => array(
                'label'            => __( 'Counter Program', 'lunara-core' ),
                'movie_field'      => 'counter_program_movie',
                'movie_field_key'  => 'field_lunara_review_counter_program_movie',
                'reason_field'     => 'counter_program_note',
                'reason_field_key' => 'field_lunara_review_counter_program_note',
                'legacy_meta_keys' => array( '_lunara_counter_program' ),
            ),
            self::ROLE_CAREER_CONTEXT => array(
                'label'            => __( 'Career Context', 'lunara-core' ),
                'movie_field'      => 'career_context_movie',
                'movie_field_key'  => 'field_lunara_review_career_context_movie',
                'reason_field'     => 'career_context_note',
                'reason_field_key' => 'field_lunara_review_career_context_note',
                'legacy_meta_keys' => array( '_lunara_career_context', '_lunara_craft_mirror' ),
            ),
        );
    }

    /**
     * Supported Debrief readiness states.
     *
     * @return array<int,string>
     */
    public static function statuses() {
        return array(
            self::STATUS_INCOMPLETE,
            self::STATUS_READY,
            self::STATUS_PUBLISHED,
        );
    }

    /**
     * Read a stored or submitted status.
     *
     * @param mixed $status Raw status.
     * @return string One of statuses(), or an empty string when not recognized.
     */
    public static function normalize_status( $status ) {
        $status = is_scalar( $status ) && ! is_bool( $status ) ? strtolower( trim( (string) $status ) ) : '';
        $status = self::STATUS_ALIASES[ $status ] ?? $status;

        return in_array( $status, self::statuses(), true ) ? $status : '';
    }

    /**
     * Native fields of the Review-owned Debrief Studio.
     *
     * The movie and note names are the meta keys already in the database, so
     * the Studio reads and writes existing data with no migration. "key" is
     * the historical field key. It is kept as data: it names the field in
     * the editor markup and it is the value of the "_name" reference row.
     *
     * Types: summary and preview only display. select, textarea and movie
     * are stored.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function studio_fields() {
        $fields = array(
            array(
                'key'     => self::FIELD_SOURCE_SUMMARY_KEY,
                'label'   => __( 'Reviewed Film', 'lunara-core' ),
                'name'    => 'debrief_source_summary',
                'type'    => 'summary',
                'section' => 'overview',
            ),
            array(
                'key'     => self::FIELD_STATUS_KEY,
                'label'   => __( 'Debrief Readiness', 'lunara-core' ),
                'name'    => 'debrief_status',
                'type'    => 'select',
                'section' => 'overview',
                'choices' => array(
                    self::STATUS_INCOMPLETE => __( 'Incomplete - keep editing', 'lunara-core' ),
                    self::STATUS_READY      => __( 'Ready - all three pairings approved', 'lunara-core' ),
                    self::STATUS_PUBLISHED  => __( 'Published - editorially locked', 'lunara-core' ),
                ),
                'aliases' => self::STATUS_ALIASES,
                'default' => self::STATUS_INCOMPLETE,
            ),
            array(
                'key'          => self::FIELD_EDITOR_NOTE_KEY,
                'label'        => __( 'Private Editor Note', 'lunara-core' ),
                'name'         => 'debrief_editor_note',
                'type'         => 'textarea',
                'section'      => 'overview',
                'rows'         => 2,
                'instructions' => __( 'Optional internal context. This is never rendered publicly.', 'lunara-core' ),
            ),
        );

        $role_instructions = array(
            self::ROLE_THEME_ECHO      => __( 'Choose the film that carries forward the reviewed film\'s central theme or emotional current.', 'lunara-core' ),
            self::ROLE_COUNTER_PROGRAM => __( 'Choose a purposeful contrast that changes the temperature, perspective, or argument.', 'lunara-core' ),
            self::ROLE_CAREER_CONTEXT  => __( 'Choose the film that deepens the filmmaker, performer, craft, movement, or awards lineage.', 'lunara-core' ),
        );

        foreach ( self::roles() as $role => $definition ) {
            $fields[] = array(
                'key'          => $definition['movie_field_key'],
                'label'        => sprintf( __( '%s Film', 'lunara-core' ), $definition['label'] ),
                'name'         => $definition['movie_field'],
                'type'         => 'movie',
                'section'      => $role,
                'role'         => $role,
                'post_type'    => 'movie',
                'post_status'  => array( 'publish', 'draft' ),
                'instructions' => $role_instructions[ $role ] . ' ' . __( 'A film without a Film Dossier counts too: name it in the reason, with its IMDb ID.', 'lunara-core' ),
            );
            $fields[] = array(
                'key'          => $definition['reason_field_key'],
                'label'        => __( 'Editorial Reason', 'lunara-core' ),
                'name'         => $definition['reason_field'],
                'type'         => 'textarea',
                'section'      => $role,
                'role'         => $role,
                'rows'         => 4,
                'instructions' => __( 'Explain why this pairing belongs here. This reason appears with the film.', 'lunara-core' ),
            );
        }

        $fields[] = array(
            'key'     => self::FIELD_PREVIEW_KEY,
            'label'   => __( 'Saved Debrief Preview', 'lunara-core' ),
            'name'    => 'debrief_preview',
            'type'    => 'preview',
            'section' => 'preview',
        );

        return $fields;
    }

    /**
     * The eight stored Studio fields, keyed by meta key.
     *
     * This is the storage map Lunara_Entity_Meta registers for the Review
     * post type. The private editor note stays out of the REST API, and so
     * do the other Studio keys.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function storage_fields() {
        $stored = array();
        foreach ( self::studio_fields() as $field ) {
            if ( ! in_array( $field['type'], array( 'select', 'textarea', 'movie' ), true ) ) {
                continue;
            }

            $definition = array(
                'type'  => 'movie' === $field['type'] ? 'id' : $field['type'],
                'key'   => $field['key'],
                'label' => $field['label'],
                'rest'  => false,
            );
            foreach ( array( 'choices', 'aliases', 'default', 'post_type', 'role' ) as $extra ) {
                if ( isset( $field[ $extra ] ) ) {
                    $definition[ $extra ] = $field[ $extra ];
                }
            }
            $stored[ $field['name'] ] = $definition;
        }

        return $stored;
    }

    /**
     * Read one stored Studio field from post meta.
     *
     * A movie field returns an integer ID, 0 for none. The status returns
     * the stored state, or an empty string when none was ever saved. A note
     * returns its text.
     *
     * @param int    $review_id Review post ID.
     * @param string $name      Field name, for example "theme_echo_note".
     * @return int|string
     */
    public static function read_field( $review_id, $name ) {
        $fields    = self::storage_fields();
        $review_id = (int) $review_id;
        if ( $review_id <= 0 || ! is_string( $name ) || ! isset( $fields[ $name ] ) || ! function_exists( 'get_post_meta' ) ) {
            return '';
        }

        return Lunara_Entity_Meta::read_typed( $review_id, $name, $fields[ $name ] );
    }

    /**
     * Write one stored Studio field, its reference row, and read both back.
     *
     * The value is sanitized for its type first. An unknown status becomes
     * Incomplete. A caller checks the user and the nonce before this.
     *
     * @param int    $review_id Review post ID.
     * @param string $name      Field name.
     * @param mixed  $value     New value.
     * @return bool True only when the stored value is the sanitized value.
     */
    public static function write_field( $review_id, $name, $value ) {
        $fields    = self::storage_fields();
        $review_id = (int) $review_id;
        if ( $review_id <= 0 || ! is_string( $name ) || ! isset( $fields[ $name ] ) ) {
            return false;
        }
        if ( function_exists( 'get_post_type' ) && 'review' !== get_post_type( $review_id ) ) {
            return false;
        }

        if ( class_exists( 'Lunara_Review_Field_Guard', false ) ) {
            $value = Lunara_Review_Field_Guard::clean_imdb_text( $value, $name );
        }

        return Lunara_Entity_Meta::write_typed( $review_id, $name, $fields[ $name ], $value );
    }

    /**
     * Normalize a role or legacy role label to the canonical key.
     *
     * @param mixed $role Raw role value.
     * @return string
     */
    public static function normalize_role( $role ) {
        if ( ! is_scalar( $role ) || is_bool( $role ) ) {
            return '';
        }

        $role = strtolower( trim( (string) $role ) );
        $role = str_replace( array( ' ', '-' ), '_', $role );
        $role = preg_replace( '/[^a-z0-9_]/', '', $role );

        $aliases = array(
            'echo'            => self::ROLE_THEME_ECHO,
            'theme'           => self::ROLE_THEME_ECHO,
            'theme_echo'      => self::ROLE_THEME_ECHO,
            'counter'         => self::ROLE_COUNTER_PROGRAM,
            'counterprogram'  => self::ROLE_COUNTER_PROGRAM,
            'counter_program' => self::ROLE_COUNTER_PROGRAM,
            'context'         => self::ROLE_CAREER_CONTEXT,
            'craft'           => self::ROLE_CAREER_CONTEXT,
            'craft_mirror'    => self::ROLE_CAREER_CONTEXT,
            'career'          => self::ROLE_CAREER_CONTEXT,
            'career_context'  => self::ROLE_CAREER_CONTEXT,
        );

        return isset( $aliases[ $role ] ) ? $aliases[ $role ] : '';
    }

    /**
     * Extract and normalize an IMDb title ID without making a remote request.
     *
     * @param mixed $value Raw ID, URL, or text containing an ID.
     * @return string
     */
    public static function normalize_imdb_title_id( $value ) {
        if ( ! is_scalar( $value ) || is_bool( $value ) ) {
            return '';
        }

        $value = strtolower( trim( (string) $value ) );

        if ( preg_match( '/\b(tt\d{6,10})\b/', $value, $matches ) ) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Parse the pairing text used by Review drafts and retained legacy fields.
     *
     * The editor has historically accepted several human-friendly forms:
     * bracketed IDs, bare IDs followed by a period, full IMDb URLs, and IDs
     * placed after the editorial reason. This parser normalizes those forms
     * without making a remote request or writing post state.
     *
     * @param mixed $value Raw pairing text.
     * @return array<string,mixed>
     */
    public static function parse_pairing_text( $value ) {
        $raw  = trim( (string) $value );
        $text = html_entity_decode( strip_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
        $out  = array(
            'raw'     => $raw,
            'valid'   => false,
            'title'   => '',
            'year'    => 0,
            'imdb_id' => '',
            'reason'  => '',
            'errors'  => array(),
        );

        if ( '' === $text ) {
            $out['errors'][] = 'empty_pairing';
            return $out;
        }

        preg_match_all( '/\btt\d{6,10}\b/i', $text, $id_matches );
        $imdb_ids = array_values( array_unique( array_map( 'strtolower', $id_matches[0] ?? array() ) ) );
        if ( 1 !== count( $imdb_ids ) ) {
            $out['errors'][] = count( $imdb_ids ) > 1 ? 'multiple_imdb_ids' : 'missing_imdb_id';
        } else {
            $out['imdb_id'] = $imdb_ids[0];
        }

        // The IMDb ID parts the film from the reason when no plain "(Year)"
        // does: "Pinocchio (Disney, 1940) tt0032910 The reason". A year that
        // comes after the ID belongs to the reason.
        $has_year = preg_match( '/^(.*?)\s*\((\d{4})\)(.*)$/u', $text, $parts );
        if ( '' !== $out['imdb_id'] && ( ! $has_year || '' !== self::normalize_imdb_title_id( $parts[1] ) ) ) {
            return self::split_pairing_at_id( $text, $out );
        }
        if ( ! $has_year ) {
            $out['errors'][] = 'missing_title_year';
            return $out;
        }

        $out['title'] = trim( $parts[1] );
        $out['year']  = (int) $parts[2];
        $tail         = (string) $parts[3];

        foreach ( $imdb_ids as $imdb_id ) {
            $quoted = preg_quote( $imdb_id, '/' );
            $tail   = preg_replace( '/(?:\|\s*)?imdb(?:\s+(?:title\s*)?id)?\s*:?\s*[\[(]?\s*' . $quoted . '\s*[\])]?/iu', ' ', $tail );
            $tail   = preg_replace( '#https?://(?:www\.)?imdb\.com/title/' . $quoted . '/?#iu', ' ', $tail );
            $tail   = preg_replace( '/\[\s*' . $quoted . '\s*\]/iu', ' ', (string) $tail );
            $tail   = preg_replace( '/\(\s*' . $quoted . '\s*\)/iu', ' ', (string) $tail );
            $tail   = preg_replace( '/\b' . $quoted . '\b/iu', ' ', (string) $tail );
        }

        $tail = preg_replace( '/\[\s*\]|\(\s*\)/u', ' ', (string) $tail );
        $tail = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $tail ) );
        $tail = preg_replace( '/(?:\s*\|\s*)+$/u', '', (string) $tail );
        $tail = preg_replace( '/^(?:(?:\||--+|[-\x{2013}\x{2014}.:;])\s*)+/u', '', (string) $tail );
        $out['reason'] = trim( (string) $tail );

        if ( '' === $out['title'] ) {
            $out['errors'][] = 'missing_title';
        }
        if ( '' === $out['reason'] ) {
            $out['errors'][] = 'missing_reason';
        }

        $out['errors'] = array_values( array_unique( $out['errors'] ) );
        $out['valid']  = empty( $out['errors'] );
        return $out;
    }

    /**
     * Parse a pairing text whose film and reason are parted by the IMDb ID.
     *
     * @param string              $text One line of plain text with one ID.
     * @param array<string,mixed> $out  Result with the ID.
     * @return array<string,mixed>
     */
    private static function split_pairing_at_id( $text, $out ) {
        $around = '#[\s|\[(]*(?:imdb(?:\s+(?:title\s*)?id)?\s*:?\s*)?[\[(]?\s*(?:https?://(?:www\.)?imdb\.com/title/)?\b' . $out['imdb_id'] . '\b/?\s*[\])]*#iu';
        $halves = preg_split( $around, $text, 2 );
        $title  = trim( (string) preg_replace( '/\(\s*\)/u', '', (string) $halves[0] ) );
        $reason = trim( (string) preg_replace( '/^(?:(?:\||--+|[-\x{2013}\x{2014}.:;])\s*)+/u', '', trim( (string) ( $halves[1] ?? '' ) ) ) );

        // "Title - Reason | tt1234567": the ID stands at the end.
        if ( '' === $reason && preg_match( '/^(.+?)\s+(?:--+|[-\x{2013}\x{2014}|])\s+(.+)$/u', $title, $ends ) ) {
            $title  = $ends[1];
            $reason = $ends[2];
        }

        if ( preg_match( '/^(.*?)\s*\([^()]*?(\d{4})[^()]*\)$/u', trim( $title ), $dated ) ) {
            $title       = $dated[1];
            $out['year'] = (int) $dated[2];
        } else {
            $out['errors'][] = 'missing_title_year';
        }

        $out['title']  = (string) preg_replace( '/[\s|.,:;\x{2013}\x{2014}-]+$/u', '', $title );
        $out['reason'] = trim( (string) preg_replace( '/(?:\s*\|\s*)+$/u', '', $reason ) );
        if ( '' === $out['title'] ) {
            $out['errors'][] = 'missing_title';
        }
        if ( '' === $out['reason'] ) {
            $out['errors'][] = 'missing_reason';
        }

        $out['valid'] = empty( $out['errors'] );
        return $out;
    }

    /**
     * The reason in a note, without the film and the IMDb ID that it names.
     *
     * "F for Fake (1973) tt0072962" names a film and gives no reason. A
     * sentence that ends with an ID is a reason.
     *
     * @param mixed $note Note text.
     * @return string
     */
    public static function reason_text( $note ) {
        $note   = trim( (string) $note );
        $parsed = self::parse_pairing_text( $note );

        if ( '' === $parsed['imdb_id'] || '' === $parsed['reason'] && '' !== $parsed['title'] && ! $parsed['year'] ) {
            return $note;
        }

        return $parsed['reason'];
    }

    /**
     * Empty normalized film reference.
     *
     * @return array<string,mixed>
     */
    public static function empty_film_reference() {
        return array(
            'movie_id'      => 0,
            'review_id'     => 0,
            'imdb_title_id' => '',
            'title'         => '',
            'year'          => '',
            'permalink'     => '',
        );
    }

    /**
     * Normalize a film relationship or lightweight film snapshot.
     *
     * @param mixed $reference Movie ID, post object, string, or array.
     * @return array<string,mixed>
     */
    public static function normalize_film_reference( $reference ) {
        $film = self::empty_film_reference();

        if ( is_object( $reference ) ) {
            $reference = get_object_vars( $reference );
        }

        if ( is_numeric( $reference ) ) {
            $film['movie_id'] = absint( $reference );
            return $film;
        }

        if ( is_string( $reference ) ) {
            $film['imdb_title_id'] = self::normalize_imdb_title_id( $reference );
            if ( '' === $film['imdb_title_id'] ) {
                $film['title'] = trim( $reference );
            }
            return $film;
        }

        if ( ! is_array( $reference ) ) {
            return $film;
        }

        $movie_id = self::first_value( $reference, array( 'movie_id', 'post_id', 'ID', 'id' ) );
        $review_id = self::first_value( $reference, array( 'review_id' ) );
        $imdb_id   = self::first_value( $reference, array( 'imdb_title_id', 'imdb_id', 'tt' ) );
        $title     = self::first_value( $reference, array( 'title', 'post_title' ) );
        $year      = self::first_value( $reference, array( 'year', 'release_year' ) );
        $permalink = self::first_value( $reference, array( 'permalink', 'url' ) );

        $film['movie_id']      = absint( $movie_id );
        $film['review_id']     = absint( $review_id );
        $film['imdb_title_id'] = self::normalize_imdb_title_id( $imdb_id );
        $film['title']         = trim( (string) $title );
        $film['year']          = self::normalize_year( $year );
        $film['permalink']     = is_string( $permalink ) ? trim( $permalink ) : '';

        return $film;
    }

    /**
     * Empty normalized Oscars Ledger summary payload.
     *
     * @return array<string,mixed>
     */
    public static function empty_oscars_summary() {
        return array(
            'available'   => false,
            'nominations' => 0,
            'wins'        => 0,
            'ceremonies'  => 0,
            'url'         => '',
        );
    }

    /**
     * Normalize an Oscars summary payload from a filter, API, or legacy helper.
     *
     * @param mixed  $summary Raw summary array.
     * @param string $imdb_id Optional IMDb title ID for URL fallback.
     * @return array<string,mixed>
     */
    public static function normalize_oscars_summary( $summary, $imdb_id = '' ) {
        if ( ! is_array( $summary ) ) {
            return self::empty_oscars_summary();
        }

        $tt          = self::normalize_imdb_title_id( $imdb_id );
        $nominations = self::non_negative_count( $summary['nominations'] ?? ( $summary['noms'] ?? 0 ) );
        $wins        = self::non_negative_count( $summary['wins'] ?? 0 );
        $ceremonies  = self::non_negative_count( $summary['ceremonies'] ?? 0 );
        $available   = array_key_exists( 'available', $summary )
            ? (bool) $summary['available']
            : ( $nominations > 0 || $wins > 0 || $ceremonies > 0 );
        $url         = isset( $summary['url'] ) && is_string( $summary['url'] ) ? trim( $summary['url'] ) : '';

        if ( '' === $url && $available && '' !== $tt ) {
            $url = function_exists( 'home_url' )
                ? home_url( '/oscars/title/' . $tt . '/' )
                : '/oscars/title/' . $tt . '/';
        }

        return array(
            'available'   => $available,
            'nominations' => $nominations,
            'wins'        => $wins,
            'ceremonies'  => $ceremonies,
            'url'         => $url,
        );
    }

    /**
     * Coerce a numeric scalar to a non-negative integer count.
     *
     * Rejects booleans, non-scalars, non-finite values, and negatives so
     * malformed payloads never fabricate positive Oscars counts.
     *
     * @param mixed $value Raw count value.
     * @return int
     */
    private static function non_negative_count( $value ) {
        if ( is_bool( $value ) ) {
            return 0;
        }
        if ( is_int( $value ) || is_float( $value ) ) {
            return is_finite( (float) $value ) && $value > 0 ? (int) $value : 0;
        }
        if ( is_string( $value ) ) {
            $trimmed = trim( $value );
            if ( '' !== $trimmed && is_numeric( $trimmed ) ) {
                $numeric = (float) $trimmed;
                return is_finite( $numeric ) && $numeric > 0 ? (int) $numeric : 0;
            }
        }

        return 0;
    }

    /**
     * Resolve read-only Oscars Ledger summary counts for one IMDb title ID.
     *
     * Resolution order:
     * 1. `lunara_debrief_oscars_summary` filter (when an array is returned)
     * 2. `AAT_Read_API::entity_summary( $tt )`
     * 3. `lunara_get_oscar_ledger_counts( $tt )` legacy adapter
     * 4. Deterministic empty fallback with zero DB or remote calls.
     *
     * @param mixed $imdb_id Raw IMDb title ID.
     * @return array<string,mixed>
     */
    public static function oscars_summary( $imdb_id ) {
        $tt = self::normalize_imdb_title_id( $imdb_id );
        if ( '' === $tt ) {
            return self::empty_oscars_summary();
        }

        if ( function_exists( 'apply_filters' ) ) {
            $filtered = apply_filters( 'lunara_debrief_oscars_summary', null, $tt );
            if ( is_array( $filtered ) ) {
                return self::normalize_oscars_summary( $filtered, $tt );
            }
        }

        if ( class_exists( 'AAT_Read_API' ) && method_exists( 'AAT_Read_API', 'entity_summary' ) ) {
            $summary = AAT_Read_API::entity_summary( $tt );
            if ( is_array( $summary ) ) {
                return self::normalize_oscars_summary( $summary, $tt );
            }
        }

        if ( function_exists( 'lunara_get_oscar_ledger_counts' ) ) {
            $counts = lunara_get_oscar_ledger_counts( $tt );
            if ( is_array( $counts ) ) {
                return self::normalize_oscars_summary( $counts, $tt );
            }
        }

        return self::empty_oscars_summary();
    }

    /**
     * Empty normalized pairing for one fixed role.
     *
     * @param string $role Canonical role.
     * @return array<string,mixed>
     */
    public static function empty_pairing( $role ) {
        return array(
            'role'             => self::normalize_role( $role ),
            'film'             => self::empty_film_reference(),
            'editorial_reason' => '',
            'legacy_value'     => '',
            'oscars'           => self::empty_oscars_summary(),
        );
    }

    /**
     * Normalize one pairing row.
     *
     * @param mixed  $pairing      Raw pairing row.
     * @param string $fallback_role Role supplied by an associative array key.
     * @return array<string,mixed>
     */
    public static function normalize_pairing( $pairing, $fallback_role = '' ) {
        if ( ! is_array( $pairing ) ) {
            $pairing = array();
        }

        $role = self::normalize_role( self::first_value( $pairing, array( 'role', 'pairing_role' ) ) );
        if ( '' === $role ) {
            $role = self::normalize_role( $fallback_role );
        }

        $film = self::first_value( $pairing, array( 'film', 'companion_film' ) );
        if ( null === $film ) {
            $film = array(
                'movie_id'      => self::first_value( $pairing, array( 'movie_id' ) ),
                'review_id'     => self::first_value( $pairing, array( 'review_id' ) ),
                'imdb_title_id' => self::first_value( $pairing, array( 'imdb_title_id', 'imdb_id', 'tt' ) ),
                'title'         => self::first_value( $pairing, array( 'title' ) ),
                'year'          => self::first_value( $pairing, array( 'year' ) ),
            );
        }

        $normalized_film = self::normalize_film_reference( $film );
        $oscars          = isset( $pairing['oscars'] ) && is_array( $pairing['oscars'] )
            ? self::normalize_oscars_summary( $pairing['oscars'], $normalized_film['imdb_title_id'] )
            : self::empty_oscars_summary();

        return array(
            'role'             => $role,
            'film'             => $normalized_film,
            'editorial_reason' => trim( (string) self::first_value( $pairing, array( 'editorial_reason', 'reason', 'note' ) ) ),
            'legacy_value'     => trim( (string) self::first_value( $pairing, array( 'legacy_value' ) ) ),
            'oscars'           => $oscars,
        );
    }

    /**
     * Normalize a complete Review-owned Debrief record.
     *
     * The fixed field names may be passed directly; callers do not have to
     * construct a pairings array.
     *
     * @param mixed $record Raw record.
     * @return array<string,mixed>
     */
    public static function normalize_record( $record ) {
        if ( ! is_array( $record ) ) {
            $record = array();
        }

        $status = self::normalize_status( $record['status'] ?? '' );
        if ( '' === $status ) {
            $status = self::STATUS_INCOMPLETE;
        }

        $by_role = array();
        foreach ( self::raw_pairings( $record ) as $key => $pairing ) {
            $normalized = self::normalize_pairing( $pairing, is_string( $key ) ? $key : '' );
            if ( '' !== $normalized['role'] && ! isset( $by_role[ $normalized['role'] ] ) ) {
                $by_role[ $normalized['role'] ] = $normalized;
            }
        }

        $pairings = array();
        foreach ( array_keys( self::roles() ) as $role ) {
            $pairings[] = isset( $by_role[ $role ] ) ? $by_role[ $role ] : self::empty_pairing( $role );
        }

        $reviewed_film = $record['reviewed_film'] ?? ( $record['debrief_reviewed_film'] ?? array() );
        if ( empty( $reviewed_film ) && ! empty( $record['review_id'] ) ) {
            $reviewed_film = array( 'review_id' => $record['review_id'] );
        }

        return array(
            'contract_version' => self::VERSION,
            'status'           => $status,
            'review_id'        => absint( $record['review_id'] ?? 0 ),
            'reviewed_film'    => self::normalize_film_reference( $reviewed_film ),
            'pairings'         => $pairings,
            'editor_note'      => trim( (string) ( $record['editor_note'] ?? ( $record['debrief_editor_note'] ?? '' ) ) ),
        );
    }

    /**
     * Validate a Debrief record without writing data or changing publication.
     *
     * Incomplete records remain editable: missing requirements are warnings.
     * Ready and published records treat the same requirements as errors.
     *
     * An IMDb title ID names a film. A film that has one but no published
     * Film Dossier is an advisory: it is not missing, and it never blocks the
     * editor. Only a caller that forces strict validation, because it renders
     * the Movie records themselves, needs the published Dossier.
     *
     * @param mixed     $record Raw record.
     * @param bool|null $strict Force strict validation or infer from status.
     * @return array<string,mixed>
     */
    public static function validate( $record, $strict = null ) {
        $raw        = is_array( $record ) ? $record : array();
        $normalized = self::normalize_record( $raw );
        $errors     = array();
        $warnings   = array();
        $advisories = array();
        $complete   = true;
        $renders    = true === $strict;

        $raw_status = trim( (string) ( $raw['status'] ?? '' ) );
        if ( '' !== $raw_status && '' === self::normalize_status( $raw_status ) ) {
            $errors[] = self::issue( 'invalid_status', 'status', __( 'Debrief status is not recognized.', 'lunara-core' ) );
        }

        if ( null === $strict ) {
            $strict = in_array( $normalized['status'], array( self::STATUS_READY, self::STATUS_PUBLISHED ), true );
        }
        $strict = (bool) $strict;

        $role_counts = array_fill_keys( array_keys( self::roles() ), 0 );
        foreach ( self::raw_pairings( $raw ) as $key => $pairing ) {
            $row_role = is_array( $pairing )
                ? self::first_value( $pairing, array( 'role', 'pairing_role' ) )
                : '';
            $role = self::normalize_role( $row_role );
            if ( '' === $role && is_string( $key ) ) {
                $role = self::normalize_role( $key );
            }

            if ( '' === $role ) {
                $complete   = false;
                $errors[]   = self::issue( 'invalid_role', 'pairings', __( 'A Debrief pairing has an invalid role.', 'lunara-core' ) );
                continue;
            }

            ++$role_counts[ $role ];
        }

        foreach ( self::roles() as $role => $definition ) {
            if ( 1 !== $role_counts[ $role ] ) {
                $complete = false;
                $issue    = self::issue(
                    $role_counts[ $role ] > 1 ? 'duplicate_role' : 'missing_role',
                    'pairings.' . $role,
                    sprintf(
                        /* translators: %s: Debrief role label. */
                        __( 'Debrief must contain exactly one %s pairing.', 'lunara-core' ),
                        $definition['label']
                    )
                );
                self::push_issue( $strict, $issue, $errors, $warnings );
            }
        }

        $source_identities = self::film_identity_keys( $normalized['reviewed_film'] );
        if ( empty( $source_identities ) ) {
            $complete = false;
            self::push_issue(
                $strict,
                self::issue( 'missing_reviewed_film', 'reviewed_film', __( 'Debrief needs a reviewed film identity.', 'lunara-core' ) ),
                $errors,
                $warnings
            );
        } elseif ( ! $renders && self::is_named_film( $normalized['reviewed_film'] ) ) {
            if ( ! self::is_public_film_reference( $normalized['reviewed_film'] ) ) {
                $advisories[] = self::dossier_advisory( 'reviewed_film_without_dossier', 'reviewed_film', $normalized['reviewed_film'] );
            }
        } elseif ( ! self::is_public_film_reference( $normalized['reviewed_film'] ) ) {
            $complete = false;
            self::push_issue(
                $strict,
                self::issue(
                    'unrenderable_reviewed_film',
                    'reviewed_film',
                    __( 'The reviewed film must resolve to a published, publicly renderable Movie record.', 'lunara-core' )
                ),
                $errors,
                $warnings
            );
        }

        $seen_films = array();
        foreach ( $normalized['pairings'] as $index => $pairing ) {
            $identities = self::film_identity_keys( $pairing['film'] );
            $identity   = reset( $identities );
            $path       = 'pairings.' . $pairing['role'];

            if ( empty( $identities ) ) {
                $complete = false;
                self::push_issue(
                    $strict,
                    self::issue( 'missing_companion_film', $path . '.film', __( 'Choose a companion film.', 'lunara-core' ) ),
                    $errors,
                    $warnings
                );
            } else {
                if ( ! $renders && self::is_named_film( $pairing['film'] ) ) {
                    if ( ! self::is_public_film_reference( $pairing['film'] ) ) {
                        $advisories[] = self::dossier_advisory( 'companion_film_without_dossier', $path . '.film', $pairing['film'] );
                    }
                } elseif ( ! self::is_public_film_reference( $pairing['film'] ) ) {
                    $complete = false;
                    $only_title = ! $renders && ! $pairing['film']['movie_id'] && '' !== $pairing['film']['title'];
                    self::push_issue(
                        $strict,
                        self::issue(
                            'unrenderable_companion_film',
                            $path . '.film',
                            $only_title
                                /* translators: %s: film title and year. */
                                ? sprintf( __( 'The note names %s without an IMDb ID. Write the ID after the year, or choose the film.', 'lunara-core' ), self::film_label( $pairing['film'] ) )
                                : __( 'Choose a published Movie with a title, IMDb ID, and public permalink.', 'lunara-core' )
                        ),
                        $errors,
                        $warnings
                    );
                }

                $note_imdb = self::other_film_in_note( $pairing );
                if ( '' !== $note_imdb ) {
                    $complete = false;
                    self::push_issue(
                        $strict,
                        self::issue(
                            'companion_film_mismatch',
                            $path . '.film',
                            sprintf(
                                /* translators: 1: chosen film, 2: its IMDb title ID, 3: IMDb title ID in the note. */
                                __( 'The chosen film is %1$s (%2$s), but the note names %3$s. Choose the film of the note, or correct the note.', 'lunara-core' ),
                                self::film_label( $pairing['film'] ),
                                $pairing['film']['imdb_title_id'],
                                $note_imdb
                            )
                        ),
                        $errors,
                        $warnings
                    );
                }

                $duplicate_identities = array_intersect( $identities, array_keys( $seen_films ) );
                if ( ! empty( $duplicate_identities ) ) {
                    $complete = false;
                    self::push_issue(
                        $strict,
                        self::issue( 'duplicate_companion_film', $path . '.film', __( 'Each companion film must be unique.', 'lunara-core' ) ),
                        $errors,
                        $warnings
                    );
                }

                if ( ! empty( array_intersect( $identities, $source_identities ) ) ) {
                    $complete = false;
                    self::push_issue(
                        $strict,
                        self::issue( 'reviewed_film_reused', $path . '.film', __( 'The reviewed film cannot pair with itself.', 'lunara-core' ) ),
                        $errors,
                        $warnings
                    );
                }

                foreach ( $identities as $identity_key ) {
                    $seen_films[ $identity_key ] = $index;
                }
            }

            if ( '' === self::reason_text( $pairing['editorial_reason'] ) ) {
                $complete = false;
                self::push_issue(
                    $strict,
                    self::issue( 'missing_editorial_reason', $path . '.editorial_reason', __( 'Every companion film needs an editorial reason.', 'lunara-core' ) ),
                    $errors,
                    $warnings
                );
            }
        }

        return array(
            'valid'      => empty( $errors ),
            'complete'   => $complete && empty( $errors ),
            'strict'     => $strict,
            'record'     => $normalized,
            'errors'     => $errors,
            'warnings'   => $warnings,
            'advisories' => $advisories,
        );
    }

    /**
     * Say that a named film has no published Film Dossier.
     *
     * @param string              $code Stable code.
     * @param string              $path Path in the record.
     * @param array<string,mixed> $film Normalized film reference.
     * @return array<string,string>
     */
    private static function dossier_advisory( $code, $path, $film ) {
        // The Review stores no title for its own film, only the IMDb ID.
        $label = 'reviewed_film' === $path && '' === trim( $film['title'] ) ? __( 'the reviewed film', 'lunara-core' ) : self::film_label( $film );
        /* translators: %s: film title, or its IMDb title ID. */
        $issue = self::issue( $code, $path, sprintf( __( '%s has no published Film Dossier yet. Its IMDb ID names it.', 'lunara-core' ), ucfirst( $label ) ) );

        return array_merge( $issue, array( 'film' => $label ) );
    }

    /**
     * Whether a film reference carries the identity of one real film.
     *
     * @param mixed $film Raw or normalized film reference.
     * @return bool
     */
    public static function is_named_film( $film ) {
        $film = self::normalize_film_reference( $film );
        return '' !== $film['imdb_title_id'];
    }

    /**
     * Name a film for an editor: title and year, or else its IMDb title ID.
     *
     * @param mixed $film Raw or normalized film reference.
     * @return string
     */
    public static function film_label( $film ) {
        $film  = self::normalize_film_reference( $film );
        $title = trim( html_entity_decode( strip_tags( $film['title'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $title ) {
            return $film['imdb_title_id'];
        }

        return $title . ( '' !== $film['year'] ? ' (' . $film['year'] . ')' : '' );
    }

    /**
     * The IMDb title ID in a pairing's note, when it is not the chosen film.
     *
     * A reason that was taken from the retained note lost its ID, so the
     * retained note is read for it. A reason can mention another film by ID,
     * so only the film at the start of the note counts, and a note that holds
     * the chosen film's ID anywhere agrees.
     *
     * @param array<string,mixed> $pairing Normalized pairing.
     * @return string Empty when the note agrees, or names no film.
     */
    public static function other_film_in_note( $pairing ) {
        $chosen = $pairing['film']['imdb_title_id'];
        $note   = (string) $pairing['editorial_reason'];
        if ( '' === self::normalize_imdb_title_id( $note ) && '' !== $pairing['legacy_value'] && self::parse_pairing_text( $pairing['legacy_value'] )['reason'] === $note ) {
            $note = (string) $pairing['legacy_value'];
        }
        if ( '' === $chosen || preg_match( '/\b' . $chosen . '\b/i', $note ) ) {
            return '';
        }

        $note = html_entity_decode( strip_tags( $note ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return preg_match( '#^\s*(?:[^()]*(?:\([^()]*\)[^()]*?)*\([^()]*\d{4}[^()]*\))?[\s|\[(]*(?:\)\s*)?(?:imdb\s*:?\s*)?(?:https?://(?:www\.)?imdb\.com/title/)?(tt\d{6,10})\b#iu', $note, $start ) ? strtolower( $start[1] ) : '';
    }

    /**
     * The film of a note that gives a title and a year but no IMDb ID.
     *
     * "Paris, Texas (1984) A drifter walks." names a film. "Made after Thief
     * (1981), and colder." only mentions one.
     *
     * @param mixed $note Note text.
     * @return array<string,mixed> Title and year. Empty when the note names no film this way.
     */
    private static function film_without_id( $note ) {
        $note = trim( html_entity_decode( strip_tags( (string) $note ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' !== self::normalize_imdb_title_id( $note ) || ! preg_match( '/^(.{1,100}?)\s*\((\d{4})\)\s*(?:$|[.:;|\x{2013}\x{2014}-]|\p{Lu})/u', $note, $parts ) ) {
            return array();
        }

        return array( 'title' => $parts[1], 'year' => $parts[2] );
    }

    /**
     * Read the film that a pairing note names.
     *
     * A note starts with "Title (Year) tt1234567". The IMDb title ID is the
     * identity, because two films can share one title. The matching Film
     * Dossier is used when there is one.
     *
     * @param mixed $note      Note text.
     * @param int   $review_id Optional owning Review ID.
     * @return array<string,mixed> Empty film reference when the note has no ID.
     */
    public static function film_from_note( $note, $review_id = 0 ) {
        $imdb_id = self::normalize_imdb_title_id( $note );
        if ( '' === $imdb_id ) {
            return self::empty_film_reference();
        }

        $film = self::public_movie_reference_by_imdb( $imdb_id, $review_id );
        if ( $film['movie_id'] ) {
            return $film;
        }

        $parsed = self::parse_pairing_text( $note );
        $title  = $parsed['title'];
        if ( '' === $title ) {
            $before = preg_split( '/\b' . $imdb_id . '\b/i', html_entity_decode( strip_tags( (string) $note ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 2 );
            $title  = trim( $before[0], " \t\n\r|[(-.,:;" );
        }

        return self::normalize_film_reference(
            array(
                'imdb_title_id' => $imdb_id,
                'title'         => $title,
                'year'          => $parsed['year'],
            )
        );
    }

    /**
     * Resolve the film of one role: the chosen Film Dossier, or else the film
     * its note names.
     *
     * @param int    $review_id Review post ID.
     * @param string $role      Canonical role.
     * @param int    $movie_id  Chosen Movie post ID, or 0.
     * @param mixed  $reason    Editorial reason of the same role.
     * @return array<string,mixed>
     */
    public static function companion_film( $review_id, $role, $movie_id, $reason = '' ) {
        $film = absint( $movie_id ) ? self::film_reference_from_movie( $movie_id ) : self::empty_film_reference();
        if ( $film['movie_id'] ) {
            return $film;
        }

        $film = self::film_from_note( $reason, $review_id );
        if ( '' !== $film['imdb_title_id'] ) {
            return $film;
        }

        // The retained note answers for a note that names no film. It does not
        // answer for a note about another film.
        // A Film Dossier can spell its title in another way ("Sunset Blvd."), so the title in the retained note counts too.
        $retained = self::legacy_note( $review_id, $role );
        $film     = self::film_from_note( $retained, $review_id );
        $named    = self::film_without_id( $reason );
        $titles   = array_map( array( __CLASS__, 'normalize_title' ), array( $film['title'], self::parse_pairing_text( $retained )['title'] ) );
        if ( $named && ( '' === $film['imdb_title_id'] || ! in_array( self::normalize_title( $named['title'] ), $titles, true ) || ( '' !== $film['year'] && 1 < abs( (int) $film['year'] - (int) $named['year'] ) ) ) ) {
            return self::normalize_film_reference( $named );
        }

        return '' !== $film['imdb_title_id'] ? $film : self::normalize_film_reference( array( 'movie_id' => $movie_id ) );
    }

    /**
     * The retained note of one role, from before the Studio fields.
     *
     * Career Context has two fields. A rewrite of the Reviews saved its third
     * note only as `_lunara_craft_mirror`, and `_lunara_career_context` kept
     * the older one. The older one also stands in the Review text from before
     * the rewrite. The public page reads it the same way (the Theme's
     * lunara_career_context_field()).
     *
     * @param int    $review_id Review post ID.
     * @param string $role      Canonical role.
     * @return string
     */
    public static function legacy_note( $review_id, $role ) {
        $roles = self::roles();
        $notes = array();
        foreach ( isset( $roles[ $role ] ) ? $roles[ $role ]['legacy_meta_keys'] : array() as $meta_key ) {
            $candidate = trim( (string) Lunara_Review_Metadata::read( $review_id, $meta_key ) );
            if ( '' !== $candidate ) {
                $notes[] = $candidate;
            }
        }
        if ( 2 > count( $notes ) || $notes[0] === $notes[1] ) {
            return $notes[0] ?? '';
        }

        // Letters and digits only: the older text has tags, entities and other quotation marks.
        $letters = static function ( $text ) {
            return is_string( $text ) ? (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
        };
        $first  = $letters( $notes[0] );
        $before = $letters( get_post_meta( $review_id, '_lunara_engine_prepush_backup', true ) );

        return '' !== $first && false !== strpos( $before, $first ) ? $notes[1] : $notes[0];
    }

    /**
     * Read the existing fixed relational fields into the canonical contract.
     *
     * This is a read-only adapter. It does not migrate or update post meta.
     *
     * @param int $review_id Review post ID.
     * @return array<string,mixed>
     */
    public static function record_from_review( $review_id ) {
        $review_id = absint( $review_id );
        if ( ! $review_id || ! function_exists( 'get_post_meta' ) ) {
            return self::normalize_record( array() );
        }

        $review_imdb   = self::normalize_imdb_title_id( Lunara_Review_Metadata::read( $review_id, '_lunara_imdb_title_id' ) );
        $reviewed_film = self::public_movie_reference_by_imdb( $review_imdb, $review_id );
        if ( ! $reviewed_film['movie_id'] ) {
            $reviewed_film['review_id']     = $review_id;
            $reviewed_film['imdb_title_id'] = $review_imdb;
            $reviewed_film['year']          = self::normalize_year( Lunara_Review_Metadata::read( $review_id, '_lunara_year' ) );
        }

        $pairings = array();
        foreach ( self::roles() as $role => $definition ) {
            $relationship_id = absint( get_post_meta( $review_id, $definition['movie_field'], true ) );
            $reason          = (string) get_post_meta( $review_id, $definition['reason_field'], true );
            $legacy_value    = self::legacy_note( $review_id, $role );
            $legacy          = self::parse_pairing_text( $legacy_value );
            $film            = self::companion_film( $review_id, $role, $relationship_id, $reason );

            if ( '' === trim( $reason ) && '' !== $legacy['reason'] ) {
                $reason = $legacy['reason'];
            }

            $pairings[] = array(
                'role'             => $role,
                'film'             => $film,
                'editorial_reason' => $reason,
                'legacy_value'     => $legacy_value,
                'oscars'           => self::oscars_summary( $film['imdb_title_id'] ),
            );
        }

        return self::normalize_record(
            array(
                'status'        => get_post_meta( $review_id, 'debrief_status', true ),
                'review_id'     => $review_id,
                'reviewed_film' => $reviewed_film,
                'pairings'      => $pairings,
                'editor_note'   => get_post_meta( $review_id, 'debrief_editor_note', true ),
            )
        );
    }

    /**
     * Stable identity used for duplicate and self-pairing validation.
     *
     * @param mixed $film Raw or normalized film reference.
     * @return string
     */
    public static function film_identity( $film ) {
        $identities = self::film_identity_keys( $film );
        return empty( $identities ) ? '' : reset( $identities );
    }

    /**
     * Every stable identity carried by a film reference.
     *
     * @param mixed $film Raw or normalized film reference.
     * @return array<int,string>
     */
    public static function film_identity_keys( $film ) {
        $film       = self::normalize_film_reference( $film );
        $identities = array();

        if ( $film['movie_id'] > 0 ) {
            $identities[] = 'movie:' . $film['movie_id'];
        }
        if ( '' !== $film['imdb_title_id'] ) {
            $identities[] = 'imdb:' . $film['imdb_title_id'];
        }

        if ( empty( $identities ) && '' !== $film['title'] ) {
            $normalized_title = self::normalize_title( $film['title'] );
            if ( '' !== $normalized_title ) {
                $identities[] = 'title:' . $normalized_title . '|' . $film['year'];
            }
        }

        if ( empty( $identities ) && $film['review_id'] > 0 ) {
            $identities[] = 'review:' . $film['review_id'];
        }

        return array_values( array_unique( $identities ) );
    }

    /**
     * Read a lightweight local movie reference for Studio validation/preview.
     *
     * @param int $movie_id Movie post ID.
     * @param int $review_id Optional owning Review ID.
     * @return array<string,mixed>
     */
    public static function movie_reference( $movie_id, $review_id = 0 ) {
        return self::film_reference_from_movie( $movie_id, $review_id );
    }

    /**
     * Whether a film reference can be rendered on a public Debrief.
     *
     * The Movie post is always re-read locally so callers cannot make a draft,
     * stale snapshot, or incomplete entity appear public by supplying fields.
     *
     * @param mixed $reference Movie ID or film reference.
     * @return bool
     */
    public static function is_public_film_reference( $reference ) {
        $film     = self::normalize_film_reference( $reference );
        $movie_id = absint( $film['movie_id'] );

        if ( ! $movie_id
            || ! function_exists( 'get_post_type' )
            || ! function_exists( 'get_post_status' )
            || 'movie' !== get_post_type( $movie_id )
            || 'publish' !== get_post_status( $movie_id )
        ) {
            return false;
        }

        $canonical = self::film_reference_from_movie( $movie_id, $film['review_id'] );

        return '' !== $canonical['title']
            && '' !== $canonical['imdb_title_id']
            && '' !== $canonical['permalink'];
    }

    /**
     * Read a public-renderable local Movie reference.
     *
     * @param int $movie_id Movie post ID.
     * @param int $review_id Optional owning Review ID.
     * @return array<string,mixed>
     */
    public static function public_movie_reference( $movie_id, $review_id = 0 ) {
        $film = self::film_reference_from_movie( $movie_id, $review_id );
        return self::is_public_film_reference( $film ) ? $film : self::empty_film_reference();
    }

    /**
     * Resolve a normalized IMDb title ID to a public-renderable local Movie.
     *
     * @param mixed $imdb_id Raw IMDb ID.
     * @param int   $review_id Optional owning Review ID.
     * @return array<string,mixed>
     */
    public static function public_movie_reference_by_imdb( $imdb_id, $review_id = 0 ) {
        $movie_id = self::find_movie_id_by_imdb( $imdb_id, true );
        return $movie_id ? self::public_movie_reference( $movie_id, $review_id ) : self::empty_film_reference();
    }

    /**
     * Convert fixed field input into raw rows for normalization/validation.
     *
     * @param array<string,mixed> $record Raw record.
     * @return array<mixed>
     */
    private static function raw_pairings( $record ) {
        if ( isset( $record['pairings'] ) && is_array( $record['pairings'] ) ) {
            return $record['pairings'];
        }

        $pairings = array();
        foreach ( self::roles() as $role => $definition ) {
            $legacy_value = '';
            foreach ( $definition['legacy_meta_keys'] as $meta_key ) {
                if ( isset( $record[ $meta_key ] ) && '' !== trim( (string) $record[ $meta_key ] ) ) {
                    $legacy_value = $record[ $meta_key ];
                    break;
                }
            }

            $pairings[ $role ] = array(
                'role'             => $role,
                'movie_id'         => $record[ $definition['movie_field'] ] ?? 0,
                'editorial_reason' => $record[ $definition['reason_field'] ] ?? '',
                'legacy_value'     => $legacy_value,
            );
        }

        return $pairings;
    }

    /**
     * Resolve the first present array value.
     *
     * @param array<string,mixed> $values Candidate data.
     * @param array<int,string>   $keys Candidate keys.
     * @return mixed|null
     */
    private static function first_value( $values, $keys ) {
        foreach ( $keys as $key ) {
            if ( array_key_exists( $key, $values ) ) {
                return $values[ $key ];
            }
        }

        return null;
    }

    /**
     * Normalize a year to four digits.
     *
     * @param mixed $year Raw year.
     * @return string
     */
    private static function normalize_year( $year ) {
        if ( preg_match( '/\b(18|19|20|21)\d{2}\b/', (string) $year, $matches ) ) {
            return $matches[0];
        }

        return '';
    }

    /**
     * Normalize a title for fallback identity comparisons.
     *
     * @param string $title Film title.
     * @return string
     */
    private static function normalize_title( $title ) {
        $title = strtolower( trim( (string) $title ) );
        $title = preg_replace( '/[^a-z0-9]+/', ' ', $title );
        return trim( preg_replace( '/\s+/', ' ', $title ) );
    }

    /**
     * Build a validation issue.
     *
     * @param string $code Issue code.
     * @param string $path Contract path.
     * @param string $message Human-readable message.
     * @return array<string,string>
     */
    private static function issue( $code, $path, $message ) {
        return array(
            'code'    => $code,
            'path'    => $path,
            'message' => $message,
        );
    }

    /**
     * Route a completeness issue to errors or warnings.
     *
     * @param bool                   $strict Strict validation flag.
     * @param array<string,string>   $issue Issue payload.
     * @param array<int,mixed>       $errors Error list.
     * @param array<int,mixed>       $warnings Warning list.
     */
    private static function push_issue( $strict, $issue, &$errors, &$warnings ) {
        if ( $strict ) {
            $errors[] = $issue;
        } else {
            $warnings[] = $issue;
        }
    }

    /**
     * Read a canonical local movie reference.
     *
     * @param int $movie_id Movie post ID.
     * @param int $review_id Optional owning Review ID.
     * @return array<string,mixed>
     */
    private static function film_reference_from_movie( $movie_id, $review_id = 0 ) {
        $movie_id = absint( $movie_id );
        if ( ! $movie_id || ( function_exists( 'get_post_type' ) && 'movie' !== get_post_type( $movie_id ) ) ) {
            return self::empty_film_reference();
        }

        $imdb_id = self::normalize_imdb_title_id( get_post_meta( $movie_id, 'imdb_title_id', true ) );
        if ( '' === $imdb_id ) {
            $imdb_id = self::normalize_imdb_title_id( get_post_meta( $movie_id, '_lunara_entity_id', true ) );
        }

        $permalink = function_exists( 'get_permalink' ) ? get_permalink( $movie_id ) : '';

        return self::normalize_film_reference(
            array(
                'movie_id'      => $movie_id,
                'review_id'     => $review_id,
                'imdb_title_id' => $imdb_id,
                'title'         => function_exists( 'get_the_title' ) ? get_the_title( $movie_id ) : '',
                'year'          => get_post_meta( $movie_id, 'release_year', true ),
                'permalink'     => is_string( $permalink ) ? $permalink : '',
            )
        );
    }

    /**
     * Find a local movie entity by IMDb bridge ID.
     *
     * @param mixed $imdb_id Raw IMDb ID.
     * @param bool  $published_only Restrict lookup to public Movie posts.
     * @return int
     */
    private static function find_movie_id_by_imdb( $imdb_id, $published_only = false ) {
        $imdb_id = self::normalize_imdb_title_id( $imdb_id );
        if ( '' === $imdb_id || ! function_exists( 'get_posts' ) ) {
            return 0;
        }

        $movie_ids = get_posts(
            array(
                'post_type'              => 'movie',
                'post_status'            => $published_only ? array( 'publish' ) : array( 'publish', 'draft', 'pending', 'private' ),
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'meta_query'             => array(
                    'relation' => 'OR',
                    array(
                        'key'   => 'imdb_title_id',
                        'value' => $imdb_id,
                    ),
                    array(
                        'key'   => '_lunara_entity_id',
                        'value' => $imdb_id,
                    ),
                ),
            )
        );

        if ( empty( $movie_ids ) ) {
            return 0;
        }

        $movie = reset( $movie_ids );
        return is_object( $movie ) && isset( $movie->ID ) ? absint( $movie->ID ) : absint( $movie );
    }
}

if ( ! function_exists( 'lunara_debrief_contract_roles' ) ) {
    function lunara_debrief_contract_roles() {
        return Lunara_Debrief_Contract::roles();
    }
}

if ( ! function_exists( 'lunara_debrief_normalize_record' ) ) {
    function lunara_debrief_normalize_record( $record ) {
        return Lunara_Debrief_Contract::normalize_record( $record );
    }
}

if ( ! function_exists( 'lunara_debrief_validate_record' ) ) {
    function lunara_debrief_validate_record( $record, $strict = null ) {
        return Lunara_Debrief_Contract::validate( $record, $strict );
    }
}

if ( ! function_exists( 'lunara_debrief_get_review_record' ) ) {
    function lunara_debrief_get_review_record( $review_id ) {
        return Lunara_Debrief_Contract::record_from_review( $review_id );
    }
}

if ( ! function_exists( 'lunara_debrief_is_public_film_reference' ) ) {
    function lunara_debrief_is_public_film_reference( $reference ) {
        return Lunara_Debrief_Contract::is_public_film_reference( $reference );
    }
}

if ( ! function_exists( 'lunara_debrief_get_public_movie_reference' ) ) {
    function lunara_debrief_get_public_movie_reference( $movie_id, $review_id = 0 ) {
        return Lunara_Debrief_Contract::public_movie_reference( $movie_id, $review_id );
    }
}

if ( ! function_exists( 'lunara_debrief_get_oscars_summary' ) ) {
    function lunara_debrief_get_oscars_summary( $imdb_id ) {
        return Lunara_Debrief_Contract::oscars_summary( $imdb_id );
    }
}
