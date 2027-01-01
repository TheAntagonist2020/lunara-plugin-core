<?php
/**
 * One repair of the stored Review fields, in small steps of a scheduled event.
 *
 * It does what Lunara_Review_Field_Guard does for a new value:
 *
 * 1. a Review field that holds the name of a field gets its real value, or is
 *    removed when no real value exists;
 * 2. a Debrief note loses the period directly after its IMDb ID.
 *
 * It also gives each published Review whose three films and reasons are there
 * the status Ready, in place of the older word "complete" or a status that an
 * earlier fault stored as Incomplete.
 *
 * It writes post meta only. The text of a Review and its "Updated" date do not
 * change. Before the first write to a post, the old values go into one hidden
 * row of that post (BACKUP_KEY). A key that did not exist is kept as null.
 *
 * The option lunara_review_field_repair shows the progress. When it says
 * "done", a later release can drop this file.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Lunara_Review_Field_Repair {

    const HOOK       = 'lunara_review_field_repair';
    const OPTION     = 'lunara_review_field_repair';
    const BACKUP_KEY = '_lunara_field_repair_backup';
    const BATCH      = 40;

    public static function init() {
        add_action( self::HOOK, array( __CLASS__, 'run' ) );
        add_action( 'init', array( __CLASS__, 'schedule' ), 99 );
    }

    /** Start the repair one time. */
    public static function schedule() {
        $state = get_option( self::OPTION );
        if ( is_array( $state ) && ( 'done' === ( $state['state'] ?? '' ) || time() < (int) ( $state['next'] ?? 0 ) + 600 ) ) {
            return;
        }

        // No state yet, or a step that stopped more than 10 minutes ago.
        $state         = is_array( $state ) ? $state : array( 'state' => 'running', 'last_id' => 0, 'posts' => 0, 'values' => 0, 'failed' => array() );
        $state['next'] = time() + 60;
        update_option( self::OPTION, $state, true );
        wp_schedule_single_event( $state['next'], self::HOOK );
    }

    /** Repair the next posts, then schedule the step after this one. */
    public static function run() {
        $state = get_option( self::OPTION );
        if ( ! is_array( $state ) || 'running' !== ( $state['state'] ?? '' ) ) {
            return;
        }

        global $wpdb;

        $post_ids = self::post_ids( (int) $state['last_id'] );
        if ( ! $post_ids && '' !== (string) $wpdb->last_error ) {
            return; // The database gave no answer. schedule() starts this step again after 10 minutes.
        }
        foreach ( $post_ids as $post_id ) {
            $changes = self::changes( $post_id );
            if ( $changes ) {
                ++$state['posts'];
                $state['values'] += count( $changes );
                if ( ! self::write( $post_id, $changes ) ) {
                    $state['failed'][] = $post_id;
                }
            }
            $state['last_id'] = $post_id;
        }

        if ( count( $post_ids ) < self::BATCH ) {
            $state['state'] = 'done';
            unset( $state['next'] );
            update_option( self::OPTION, $state, true );
            return;
        }

        $state['next'] = time() + 15;
        update_option( self::OPTION, $state, true );
        wp_schedule_single_event( $state['next'], self::HOOK );
    }

    /**
     * The next posts that hold one of the fields, in the order of their IDs.
     *
     * @param int $after Last repaired post ID.
     * @return int[]
     */
    private static function post_ids( $after ) {
        global $wpdb;

        $keys  = array_merge( Lunara_Review_Metadata::keys(), Lunara_Review_Field_Guard::IMDB_KEYS, array( 'debrief_status' ) );
        $keys  = array_values( array_unique( $keys ) );
        $marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks holds placeholders only.
        $sql = $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE post_id > %d AND meta_key IN ($marks) ORDER BY post_id LIMIT %d", array_merge( array( $after ), $keys, array( self::BATCH ) ) );

        return array_map( 'intval', $wpdb->get_col( $sql ) );
    }

    /**
     * What has to change in one post. It only reads.
     *
     * @param int $post_id Post ID. A revision can hold an old field name too.
     * @return array<string,string|null> New value by meta key. Null removes the row.
     */
    public static function changes( $post_id ) {
        $changes = array();
        foreach ( Lunara_Review_Metadata::keys() as $key ) {
            if ( Lunara_Review_Metadata::is_field_reference( get_metadata( 'post', $post_id, $key, true ) ) ) {
                $value           = Lunara_Review_Metadata::read( $post_id, $key );
                $changes[ $key ] = '' !== $value ? $value : null;
            }
        }

        if ( 'review' !== get_post_type( $post_id ) ) {
            return $changes;
        }

        foreach ( Lunara_Review_Field_Guard::IMDB_KEYS as $key ) {
            $stored = $changes[ $key ] ?? get_metadata( 'post', $post_id, $key, true );
            $clean  = Lunara_Review_Field_Guard::clean_imdb_text( $stored, $key );
            if ( $clean !== $stored ) {
                $changes[ $key ] = $clean;
            }
        }

        $status = get_metadata( 'post', $post_id, 'debrief_status', true );
        if ( 'complete' === $status || 'publish' === get_post_status( $post_id ) && in_array( $status, array( '', 'incomplete' ), true ) ) {
            $record           = Lunara_Debrief_Contract::record_from_review( $post_id );
            $record['status'] = Lunara_Debrief_Contract::STATUS_READY;
            $known            = Lunara_Debrief_Contract::validate( $record )['complete'] ? Lunara_Debrief_Contract::STATUS_READY : Lunara_Debrief_Contract::STATUS_INCOMPLETE;
            if ( $known !== $status ) {
                $changes['debrief_status'] = $known;
            }
        }

        return $changes;
    }

    /**
     * Keep the old values, then write the new ones and read them back.
     *
     * @param int                       $post_id Post ID.
     * @param array<string,string|null> $changes From changes().
     * @return bool
     */
    private static function write( $post_id, $changes ) {
        $backup = get_metadata( 'post', $post_id, self::BACKUP_KEY, true );
        $backup = is_array( $backup ) ? $backup : array();
        foreach ( array_keys( $changes ) as $key ) {
            // Two rows of one key: a write changes both, and the backup holds one. A person has to look.
            if ( 1 < count( (array) get_metadata( 'post', $post_id, $key, false ) ) ) {
                return false;
            }
            if ( ! array_key_exists( $key, $backup ) ) {
                $backup[ $key ] = metadata_exists( 'post', $post_id, $key ) ? get_metadata( 'post', $post_id, $key, true ) : null;
            }
        }
        update_metadata( 'post', $post_id, self::BACKUP_KEY, wp_slash( $backup ) );
        if ( get_metadata( 'post', $post_id, self::BACKUP_KEY, true ) !== $backup ) {
            return false;
        }

        $good = true;
        foreach ( $changes as $key => $value ) {
            if ( null === $value ) {
                delete_metadata( 'post', $post_id, $key );
                $good = $good && ! metadata_exists( 'post', $post_id, $key );
                continue;
            }
            update_metadata( 'post', $post_id, $key, wp_slash( $value ) );
            $good = $good && (string) get_metadata( 'post', $post_id, $key, true ) === $value;
        }

        return $good;
    }
}
