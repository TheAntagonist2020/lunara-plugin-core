<?php
/**
 * Behavior checks for the write rules of the Review fields and for the one
 * repair of the stored values.
 *
 * The meta functions below follow the order of WordPress itself: unslash, the
 * sanitizer of the post type, the filter that can stop the write, the write.
 *
 * Run with: php tests/review-field-guard-regression.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$hooks  = array();
$meta   = array();
$posts  = array();
$option = array();
$events = array();
$checks = 0;

function __( $text ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['hooks'][ $hook ][ $priority ][] = array( $callback, $accepted ); }
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) { add_filter( $hook, $callback, $priority, $accepted ); }
function apply_filters( $hook, $value, ...$args ) {
	$by_priority = $GLOBALS['hooks'][ $hook ] ?? array();
	ksort( $by_priority );
	foreach ( $by_priority as $callbacks ) {
		foreach ( $callbacks as $item ) { $value = call_user_func_array( $item[0], array_slice( array_merge( array( $value ), $args ), 0, $item[1] ) ); }
	}
	return $value;
}
function do_action( $hook ) { apply_filters( $hook, null ); }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
function sanitize_text_field( $value ) { return is_scalar( $value ) ? trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ) : ''; }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function esc_url_raw( $value ) { $value = trim( (string) $value ); return '' === $value || preg_match( '#^https?://#', $value ) ? $value : 'http://' . $value; }
function get_post_type( $id ) { return $GLOBALS['posts'][ $id ]['type'] ?? ''; }
function get_post_status( $id ) { return $GLOBALS['posts'][ $id ]['status'] ?? ''; }
function get_the_title( $id ) { return $GLOBALS['posts'][ $id ]['title'] ?? ''; }
function get_permalink( $id ) { return 'https://example.test/' . $id . '/'; }
function get_posts() { return array(); }
function metadata_exists( $type, $id, $key ) { return array_key_exists( $key, $GLOBALS['meta'][ $id ] ?? array() ); }
function get_metadata( $type, $id, $key, $single ) {
	if ( $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	return array_merge( metadata_exists( $type, $id, $key ) ? array( $GLOBALS['meta'][ $id ][ $key ] ) : array(), $GLOBALS['second_rows'][ $id ][ $key ] ?? array() );
}
function get_metadata_by_mid( $type, $meta_id ) { return 'post' === $type && isset( $GLOBALS['rows'][ $meta_id ] ) ? (object) array( 'meta_id' => $meta_id, 'meta_key' => $GLOBALS['rows'][ $meta_id ] ) : false; }
function get_post_meta( $id, $key, $single = true ) { return get_metadata( 'post', $id, $key, true ); }
function delete_metadata( $type, $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); return true; }
function update_metadata( $type, $id, $key, $value ) {
	$value = wp_unslash( $value );
	$hook  = 'sanitize_post_meta_' . $key;
	$hook .= isset( $GLOBALS['hooks'][ $hook . '_for_' . get_post_type( $id ) ] ) ? '_for_' . get_post_type( $id ) : '';
	$value = apply_filters( $hook, $value, $key, 'post', get_post_type( $id ) );
	$check = apply_filters( metadata_exists( 'post', $id, $key ) ? 'update_post_metadata' : 'add_post_metadata', null, $id, $key, $value, '' );
	if ( null !== $check ) { return (bool) $check; }
	$GLOBALS['meta'][ $id ][ $key ] = $value;
	return true;
}
function update_post_meta( $id, $key, $value ) { return update_metadata( 'post', $id, $key, $value ); }
function get_option( $name, $default = false ) { return $GLOBALS['option'][ $name ] ?? $default; }
function update_option( $name, $value ) { $GLOBALS['option'][ $name ] = $value; return true; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['events'][] = $hook; return true; }

final class Guard_Test_Wpdb {
	public $postmeta   = 'postmeta';
	public $last_error = '';
	public $fails      = 0;
	private $args    = array();
	public function prepare( $sql, $args ) { $this->args = $args; return $sql; }
	public function get_col( $sql ) {
		$this->last_error = $this->fails-- > 0 ? 'Lock wait timeout exceeded' : '';
		if ( $this->last_error ) { return array(); }
		$after = $this->args[0];
		$limit = end( $this->args );
		$keys  = array_slice( $this->args, 1, -1 );
		$found = array();
		foreach ( $GLOBALS['meta'] as $id => $rows ) {
			if ( $id > $after && array_intersect( $keys, array_keys( $rows ) ) ) { $found[] = (string) $id; }
		}
		sort( $found, SORT_NUMERIC );
		return array_slice( $found, 0, $limit );
	}
}
$wpdb = new Guard_Test_Wpdb();

function guard_same( $expected, $actual, $message ) {
	++$GLOBALS['checks'];
	if ( $expected !== $actual ) { throw new RuntimeException( $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) ); }
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-field-guard.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-field-repair.php';

// The sanitizers that the theme and this plugin register. The score one turns
// every text into a number.
add_filter( 'sanitize_post_meta__lunara_score_for_review', static function ( $value ) { return '' === $value ? '' : (float) $value; } );
add_filter( 'sanitize_post_meta__lunara_review_hero_banner_for_review', 'esc_url_raw' );
add_filter( 'sanitize_post_meta__lunara_year_for_review', 'sanitize_text_field' );
add_filter( 'sanitize_post_meta__lunara_theme_echo_for_review', 'sanitize_text_field' );
Lunara_Review_Field_Guard::init();

// 1. A field plugin whose field is named "lunara_year" writes its value row
// and then its reference row. The reference must not land on the real value.
$posts[7] = array( 'type' => 'review', 'status' => 'draft', 'title' => 'Review' );
$real     = array(
	'_lunara_score'                       => 4.5,
	'_lunara_year'                        => '1973',
	'_lunara_imdb_title_id'               => 'tt0072962',
	'_lunara_where'                       => 'Criterion Channel',
	'_lunara_theme_echo'                  => 'Echo Film (1998) tt0000021 It asks the same question.',
	'_lunara_review_hero_banner'          => 'https://example.test/hero.jpg',
	'_lunara_review_hero_banner_caption'  => 'A field_lunara_year sign in the scene.',
);
foreach ( $real as $key => $value ) { update_post_meta( 7, $key, wp_slash( $value ) ); }
guard_same( $real, $meta[7], 'Real values are stored as they are.' );
foreach ( Lunara_Review_Metadata::fields() as $field_key => $definition ) {
	update_post_meta( 7, $definition['name'], 'value of the field plugin' );
	$before = $meta[7];
	foreach ( array( $field_key, 'http://' . $field_key, 'https://' . $field_key, 'field_5f2a91c0d7e11' ) as $reference ) {
		guard_same( false, update_post_meta( 7, $definition['meta'], $reference ), 'The name of a field must be refused: ' . $definition['meta'] . ' = ' . $reference );
	}
	guard_same( $before, $meta[7], 'A refused write must leave every row as it was: ' . $definition['meta'] );
	guard_same( true, update_post_meta( 7, '_' . $definition['meta'], $field_key ), 'The marker row of this plugin may hold the name of its field.' );
}
guard_same( $real, array_intersect_key( $meta[7], $real ), 'After the save of a field plugin every real value is still there.' );
guard_same( true, update_post_meta( 7, '_lunara_score', '3.5' ), 'The next real value is stored.' );
guard_same( 3.5, $meta[7]['_lunara_score'], 'A refused write must not block the write after it.' );
guard_same( true, update_post_meta( 7, 'some_other_key', 'field_abc' ), 'Other keys are not touched.' );
guard_same( false, Lunara_Review_Metadata::write( 7, '_lunara_year', 'field_lunara_imdb_title_id' ), 'The writer of this plugin refuses the name of any field.' );

// 2. Only the period directly after an IMDb ID goes away, for every writer.
$notes = array(
	'F for Fake (1973) tt0072962. Welles builds a film. It lies.' => 'F for Fake (1973) tt0072962 Welles builds a film. It lies.',
	'F for Fake (1973) tt0072962 Welles builds a film.'           => 'F for Fake (1973) tt0072962 Welles builds a film.',
	"F for Fake (1973) tt0072962.\nWelles builds a film."         => "F for Fake (1973) tt0072962\nWelles builds a film.",
	'Sunset Blvd. (1950) | It knows the cost. | IMDB: tt0043014.' => 'Sunset Blvd. (1950) | It knows the cost. | IMDB: tt0043014',
	'Echo Film (1998) tt0000021... and then silence.'             => 'Echo Film (1998) tt0000021... and then silence.',
	'https://www.imdb.com/title/tt0000021.html is no note.'       => 'https://www.imdb.com/title/tt0000021.html is no note.',
	'A note that ends with a period.'                             => 'A note that ends with a period.',
);
foreach ( $notes as $raw => $expected ) {
	foreach ( Lunara_Review_Field_Guard::IMDB_KEYS as $key ) {
		guard_same( $expected, Lunara_Review_Field_Guard::clean_imdb_text( $raw, $key ), 'The rule must change only the period after an ID: ' . $raw );
	}
}
update_post_meta( 7, 'theme_echo_note', 'F for Fake (1973) tt0072962. Welles builds a film.' );
guard_same( 'F for Fake (1973) tt0072962 Welles builds a film.', $meta[7]['theme_echo_note'], 'The rule holds for a writer that knows nothing of it.' );
guard_same( true, Lunara_Debrief_Contract::write_field( 7, 'theme_echo_note', 'Echo Film (1998) tt0000021. It asks.' ), 'The Studio save must not report a cleaned note as a failed write.' );
guard_same( 'Echo Film (1998) tt0000021 It asks.', $meta[7]['theme_echo_note'], 'The Studio stores the cleaned note.' );
guard_same( true, Lunara_Review_Metadata::write( 7, '_lunara_career_context', 'Career Film (2001) tt0000023. It refines.' ), 'The Review Details save must not report a cleaned note as a failed write.' );
guard_same( 'Career Film (2001) tt0000023 It refines.', $meta[7]['_lunara_career_context'], 'The Review Details save stores the cleaned note.' );
guard_same( true, Lunara_Review_Metadata::write( 7, '_lunara_imdb_title_id', 'tt0072962.' ), 'A copied ID with a period is accepted.' );
guard_same( 'tt0072962', $meta[7]['_lunara_imdb_title_id'], 'The ID of the Review is stored without the period.' );

// A write that names a row by its ID follows the same rule.
$rows = array( 501 => '_lunara_year', 502 => 'an_other_key' );
guard_same( array( false, null, null ), array( apply_filters( 'update_post_metadata_by_mid', null, 501, 'field_lunara_year', false ), apply_filters( 'update_post_metadata_by_mid', null, 501, '1973', false ), apply_filters( 'update_post_metadata_by_mid', null, 502, 'field_lunara_year', false ) ), 'A Review field refuses a field name by row ID too, and nothing else is refused.' );

// 3. The repair. Stored values from before the rules are set directly.
$three  = static function ( $extra = array() ) {
	return array_merge(
		array(
			'_lunara_imdb_title_id'   => 'tt0000030',
			'_lunara_theme_echo'      => 'Echo Film (1998) tt0000021. It asks the same question.',
			'theme_echo_note'         => 'Echo Film (1998) tt0000021. It asks the same question.',
			'_lunara_counter_program' => "Counter \"Film\" (2015) tt0000022. It's a comedy \\ a dare.",
			'counter_program_note'    => "Counter \"Film\" (2015) tt0000022. It's a comedy \\ a dare.",
			'_lunara_craft_mirror'    => 'Career Film (2001) tt0000023 It refines.',
			'career_context_note'     => 'Career Film (2001) tt0000023 It refines.',
		),
		$extra
	);
};
$meta      = array();
$posts[20] = array( 'type' => 'review', 'status' => 'publish', 'title' => 'Complete' );
$meta[20]  = $three( array( 'debrief_status' => 'complete' ) );
$posts[21] = array( 'type' => 'review', 'status' => 'publish', 'title' => 'Held by the old fault' );
$meta[21]  = $three( array( 'debrief_status' => 'incomplete' ) );
$posts[22] = array( 'type' => 'review', 'status' => 'draft', 'title' => 'Draft that the editor keeps open' );
$meta[22]  = $three( array( 'debrief_status' => 'incomplete' ) );
$posts[23] = array( 'type' => 'review', 'status' => 'publish', 'title' => 'One film is missing' );
$meta[23]  = $three( array( 'debrief_status' => 'complete', '_lunara_theme_echo' => '', 'theme_echo_note' => '' ) );
$posts[24] = array( 'type' => 'review', 'status' => 'draft', 'title' => 'Field names' );
$meta[24]  = array(
	'_lunara_year'                       => 'field_lunara_year',
	'lunara_year'                        => '1973',
	'_lunara_review_hero_banner'         => 'http://field_lunara_review_hero_banner',
	'_lunara_review_hero_banner_caption' => 'field_lunara_review_hero_banner_caption',
);
$posts[25] = array( 'type' => 'revision', 'status' => 'inherit', 'title' => 'Field names' );
$meta[25]  = array( '_lunara_review_hero_banner' => 'http://field_lunara_review_hero_banner', 'theme_echo_note' => 'Echo Film (1998) tt0000021. Not touched in a revision.' );
$posts[26] = array( 'type' => 'movie', 'status' => 'publish', 'title' => 'A film' );
$meta[26]  = array( 'imdb_title_id' => 'tt0000021.' );
$posts[27]       = array( 'type' => 'review', 'status' => 'publish', 'title' => 'Two rows of one field' );
$meta[27]        = array( '_lunara_year' => 'field_lunara_year' );
$second_rows[27] = array( '_lunara_year' => array( '1973' ) );
for ( $id = 100; $id < 100 + Lunara_Review_Field_Repair::BATCH; $id++ ) {
	$posts[ $id ] = array( 'type' => 'review', 'status' => 'publish', 'title' => 'Review ' . $id );
	$meta[ $id ]  = $three( array( 'debrief_status' => 'ready' ) );
}
$before = $meta;

Lunara_Review_Field_Repair::init();
do_action( 'init' );
do_action( 'init' );
guard_same( array( Lunara_Review_Field_Repair::HOOK ), $events, 'The repair is scheduled one time.' );
guard_same( $before, $meta, 'The request that schedules the repair changes nothing.' );
for ( $step = 0; $step < 5 && $events; $step++ ) {
	array_shift( $events );
	if ( 1 === $step ) {
		// The database gives no answer one time: the step waits, and then it starts again.
		$wpdb->fails = 1;
		do_action( Lunara_Review_Field_Repair::HOOK );
		guard_same( 'running', $option[ Lunara_Review_Field_Repair::OPTION ]['state'], 'A failed query is not the end of the repair.' );
		$option[ Lunara_Review_Field_Repair::OPTION ]['next'] -= 1000;
		do_action( 'init' );
		guard_same( array( Lunara_Review_Field_Repair::HOOK ), $events, 'The step that got no answer is scheduled again.' );
		array_shift( $events );
	}
	do_action( Lunara_Review_Field_Repair::HOOK );
}
guard_same( 2, $step, 'Two steps repair all posts, and then no event is left.' );
$state = $option[ Lunara_Review_Field_Repair::OPTION ];
guard_same( array( 'done', array( 27 ) ), array( $state['state'], $state['failed'] ), 'The option reports the end, and the post that a person has to look at.' );
guard_same( $before[27], array_intersect_key( $meta[27], $before[27] ), 'A post with two rows of one field stays as it was.' );

guard_same( 'Echo Film (1998) tt0000021 It asks the same question.', $meta[20]['_lunara_theme_echo'], 'The period after the ID is gone.' );
guard_same( $meta[20]['_lunara_theme_echo'], $meta[20]['theme_echo_note'], 'The note and its twin stay equal.' );
guard_same( "Counter \"Film\" (2015) tt0000022 It's a comedy \\ a dare.", $meta[20]['_lunara_counter_program'], 'Quotes and backslashes stay as they were.' );
guard_same( array( 'ready', 'ready', 'incomplete', 'incomplete' ), array( $meta[20]['debrief_status'], $meta[21]['debrief_status'], $meta[22]['debrief_status'], $meta[23]['debrief_status'] ), 'A published Review with three films is Ready. A draft keeps the choice of its editor. A missing film stays Incomplete.' );
guard_same( array( '_lunara_year' => '1973', 'lunara_year' => '1973' ), array_diff_key( $meta[24], array( Lunara_Review_Field_Repair::BACKUP_KEY => 1 ) ), 'A field name becomes the real value, or goes away when there is none.' );
guard_same( array( 'theme_echo_note' => $before[25]['theme_echo_note'] ), array_diff_key( $meta[25], array( Lunara_Review_Field_Repair::BACKUP_KEY => 1 ) ), 'A revision loses its field names and keeps its text.' );
guard_same( $before[26], $meta[26], 'A film is not touched.' );

// Each change can be taken back with the old values of its post.
foreach ( $before as $id => $rows ) {
	$restored = $meta[ $id ];
	$backup   = $restored[ Lunara_Review_Field_Repair::BACKUP_KEY ] ?? array();
	unset( $restored[ Lunara_Review_Field_Repair::BACKUP_KEY ] );
	foreach ( $backup as $key => $value ) { $restored[ $key ] = $value; }
	ksort( $rows );
	ksort( $restored );
	guard_same( $rows, $restored, 'The hidden row must give back post ' . $id . ' as it was.' );
}

$repaired = $meta;
do_action( 'init' );
do_action( Lunara_Review_Field_Repair::HOOK );
guard_same( array( array(), $repaired ), array( $events, $meta ), 'A finished repair never runs again.' );

echo "Review field guard: {$checks} checks passed.\n";
