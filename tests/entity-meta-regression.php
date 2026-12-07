<?php
/**
 * Behavior checks for native entity storage (Lunara_Entity_Meta).
 *
 * No field plugin is loaded. The tripwire functions below throw if any
 * runtime code calls one.
 *
 * Run with: php tests/entity-meta-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['lunara_entity_meta_test'] = array(
	'checks'     => 0,
	'post_types' => array(
		20 => 'movie',
		21 => 'movie',
		22 => 'movie',
		23 => 'movie',
		31 => 'person',
		40 => 'ledger_entry',
		99 => 'review',
		50 => 'post',
	),
	// Movie 20, person 31 and ledger entry 40 are stored the way the field
	// plugin left them: string values, string IDs, a row count with
	// parent_{i}_{sub} rows, and "_name" reference rows.
	'meta'       => array(
		20 => array(
			'release_year'                     => '2019',
			'_release_year'                    => 'field_lunara_movie_release_year',
			'imdb_title_id'                    => 'tt9032798',
			'_imdb_title_id'                   => 'field_lunara_movie_imdb_title_id',
			'runtime'                          => '142 min',
			'release_date'                     => '20240517',
			'directors'                        => array( '31', '32' ),
			'_directors'                       => 'field_lunara_movie_directors',
			'backdrop_image'                   => '202',
			'where_to_watch'                   => '2',
			'_where_to_watch'                  => 'field_lunara_movie_where_to_watch',
			'where_to_watch_0_provider_name'   => 'Criterion Channel',
			'_where_to_watch_0_provider_name'  => 'field_lunara_movie_wtw_provider',
			'where_to_watch_0_access_type'     => 'stream',
			'_where_to_watch_0_access_type'    => 'field_lunara_movie_wtw_access',
			'where_to_watch_0_url'             => 'https://example.test/criterion',
			'_where_to_watch_0_url'            => 'field_lunara_movie_wtw_url',
			'where_to_watch_1_provider_name'   => 'Apple TV',
			'_where_to_watch_1_provider_name'  => 'field_lunara_movie_wtw_provider',
			'where_to_watch_1_access_type'     => 'rent',
			'_where_to_watch_1_access_type'    => 'field_lunara_movie_wtw_access',
			'where_to_watch_1_url'             => 'https://example.test/apple',
			'_where_to_watch_1_url'            => 'field_lunara_movie_wtw_url',
		),
		// Movie 21 holds the plain array shape in the parent key.
		21 => array(
			'where_to_watch' => array(
				array( 'provider_name' => 'Mubi', 'access_type' => 'stream', 'url' => 'https://example.test/mubi' ),
				array( 'provider_name' => '', 'access_type' => '', 'url' => '' ),
				array( 'provider_name' => 'Somewhere', 'access_type' => 'borrow', 'url' => 'javascript:alert(1)' ),
			),
		),
		// Movie 22 holds a damaged count.
		22 => array(
			'where_to_watch'                 => '9999999',
			'where_to_watch_0_provider_name' => 'Only Row',
		),
		31 => array(
			'roles'          => array( 'director', 'writer' ),
			'tmdb_person_id' => '525',
		),
		40 => array(
			'movie'    => '20',
			'person'   => '31',
			'category' => 'Best Picture',
			'won'      => '1',
		),
	),
	'registered' => array(),
	'actions'    => array(),
	'can_edit'   => true,
	'fail_key'   => '',
);

// Field-plugin tripwire. CI runs this test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';

function __( $text ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function esc_url_raw( $value ) { return preg_match( '#^(https?:)?//#i', (string) $value ) ? (string) $value : ''; }
// Match WordPress's slashing boundary instead of hiding it.
function wp_unslash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_unslash', $value ); }
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_slash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_slash', $value ); }
	return is_string( $value ) ? addslashes( $value ) : $value;
}
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['lunara_entity_meta_test']['actions'][] = array( $hook, $callback, $priority ); }
function add_filter() {}
function current_user_can() { return $GLOBALS['lunara_entity_meta_test']['can_edit']; }
function get_post_type( $post_id ) { return $GLOBALS['lunara_entity_meta_test']['post_types'][ $post_id ] ?? ''; }
function register_post_meta( $post_type, $key, $args ) { $GLOBALS['lunara_entity_meta_test']['registered'][ $post_type ][ $key ] = $args; return true; }

function get_post_meta( $post_id, $key = '', $single = true ) {
	unset( $single );
	$meta = $GLOBALS['lunara_entity_meta_test']['meta'][ $post_id ] ?? array();
	return '' === $key ? $meta : ( $meta[ $key ] ?? '' );
}

// Like WordPress: strip slashes, run the registered sanitizer for this post
// type and key, then store.
function update_post_meta( $post_id, $key, $value ) {
	$value     = wp_unslash( $value );
	$post_type = get_post_type( $post_id );
	$args      = $GLOBALS['lunara_entity_meta_test']['registered'][ $post_type ][ $key ] ?? array();
	if ( isset( $args['sanitize_callback'] ) ) {
		$value = call_user_func( $args['sanitize_callback'], $value, $key, 'post', $post_type );
	}
	if ( $key === $GLOBALS['lunara_entity_meta_test']['fail_key'] ) {
		return false;
	}
	$GLOBALS['lunara_entity_meta_test']['meta'][ $post_id ][ $key ] = $value;
	return true;
}

function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['lunara_entity_meta_test']['meta'][ $post_id ][ $key ] );
	return true;
}

function lunara_entity_meta_same( $expected, $actual, $message ) {
	++$GLOBALS['lunara_entity_meta_test']['checks'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function lunara_entity_meta_true( $condition, $message ) {
	lunara_entity_meta_same( true, (bool) $condition, $message );
}

/**
 * An independent reader of the count-plus-rows shape. It is what the theme
 * and the other plugins already understand, written without the class.
 */
function lunara_entity_meta_row_shape( $post_id, $name, $subs ) {
	$rows = array();
	for ( $i = 0; $i < (int) get_post_meta( $post_id, $name ); $i++ ) {
		foreach ( $subs as $sub ) {
			$rows[ $i ][ $sub ] = get_post_meta( $post_id, $name . '_' . $i . '_' . $sub );
		}
	}
	return $rows;
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
lunara_entity_meta_true( class_exists( 'Lunara_Entity_Meta', false ), 'The Debrief contract must load native entity storage.' );

$subs = array( 'provider_name', 'access_type', 'url' );

// 1. Existing data reads with no migration and no write.
$before = serialize( $GLOBALS['lunara_entity_meta_test']['meta'] );
lunara_entity_meta_same( '2019', Lunara_Entity_Meta::get( 20, 'release_year' ), 'A stored number must read as its digits.' );
lunara_entity_meta_same( 'tt9032798', Lunara_Entity_Meta::get( 20, 'imdb_title_id' ), 'A stored text field must read as stored.' );
lunara_entity_meta_same( '142 min', Lunara_Entity_Meta::get( 20, 'runtime' ), 'Runtime text must read untouched.' );
lunara_entity_meta_same( '20240517', Lunara_Entity_Meta::get( 20, 'release_date' ), 'A stored Ymd date must read as Ymd.' );
lunara_entity_meta_same( 202, Lunara_Entity_Meta::get( 20, 'backdrop_image' ), 'An attachment field must read as an integer ID.' );
lunara_entity_meta_same( array( 31, 32 ), Lunara_Entity_Meta::get( 20, 'directors' ), 'A relationship must read as integer IDs.' );
lunara_entity_meta_same( array( 31, 32 ), Lunara_Entity_Meta::get_ids( 20, 'directors' ), 'get_ids() must return the same integer IDs.' );
lunara_entity_meta_same( array(), Lunara_Entity_Meta::get_ids( 20, 'principal_cast' ), 'A relationship that was never saved is an empty list.' );
lunara_entity_meta_same( array( 'director', 'writer' ), Lunara_Entity_Meta::get( 31, 'roles' ), 'Checkbox choices must read as a list.' );
lunara_entity_meta_same( true, Lunara_Entity_Meta::get( 40, 'won' ), 'A stored "1" must read as true.' );
lunara_entity_meta_same( 20, Lunara_Entity_Meta::get( 40, 'movie' ), 'A post link must read as an integer ID.' );
lunara_entity_meta_same(
	array(
		array( 'provider_name' => 'Criterion Channel', 'access_type' => 'stream', 'url' => 'https://example.test/criterion' ),
		array( 'provider_name' => 'Apple TV', 'access_type' => 'rent', 'url' => 'https://example.test/apple' ),
	),
	Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ),
	'The count-plus-rows shape must read as repeater-shaped rows.'
);
lunara_entity_meta_same( Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ), Lunara_Entity_Meta::get( 20, 'where_to_watch' ), 'get() on a row list must return the same rows.' );
lunara_entity_meta_same(
	array( array( 'provider_name' => 'Mubi', 'access_type' => 'stream', 'url' => 'https://example.test/mubi' ), array( 'provider_name' => 'Somewhere', 'access_type' => '', 'url' => '' ) ),
	Lunara_Entity_Meta::get_rows( 21, 'where_to_watch' ),
	'The plain array shape must read as the same rows: blank rows dropped, an unknown access type and an unsafe link cleared.'
);
lunara_entity_meta_same(
	array( array( 'provider_name' => 'Only Row', 'access_type' => '', 'url' => '' ) ),
	Lunara_Entity_Meta::get_rows( 22, 'where_to_watch' ),
	'A damaged count must return only the rows that actually exist.'
);
lunara_entity_meta_same( array(), Lunara_Entity_Meta::get_rows( 23, 'where_to_watch' ), 'A Movie with no rows must return an empty list.' );
lunara_entity_meta_same( array(), Lunara_Entity_Meta::get_rows( 20, 'runtime' ), 'get_rows() on a scalar field must return an empty list.' );
lunara_entity_meta_same( '', Lunara_Entity_Meta::get( 50, 'release_year' ), 'A post type outside the schema has no fields.' );
lunara_entity_meta_same( '', Lunara_Entity_Meta::get( 20, '_lunara_score' ), 'A Review scalar key is not an entity field.' );
lunara_entity_meta_same( $before, serialize( $GLOBALS['lunara_entity_meta_test']['meta'] ), 'Reading must never write or migrate stored data.' );

// 2. Scalar writes store the value and the "_name" reference, then verify.
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'release_year', 1994 ), 'A number must save.' );
lunara_entity_meta_same( '1994', get_post_meta( 23, 'release_year' ), 'A number is stored as digits.' );
lunara_entity_meta_same( 'field_lunara_movie_release_year', get_post_meta( 23, '_release_year' ), 'A scalar write keeps the reference row the other writers store.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'release_date', '1994-10-14' ), 'A Y-m-d date must save.' );
lunara_entity_meta_same( '19941014', get_post_meta( 23, 'release_date' ), 'A date is stored as Ymd.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'release_date', '1994-02-31' ), 'An impossible date saves as an empty date.' );
lunara_entity_meta_same( '', get_post_meta( 23, 'release_date' ), 'An impossible date must not be stored.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'original_title', 'L\'Été \\ "quoted"' ), 'Text with quotes and a backslash must save.' );
lunara_entity_meta_same( 'L\'Été \\ "quoted"', get_post_meta( 23, 'original_title' ), 'Text must survive WordPress slashing unchanged.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'backdrop_image', 204 ), 'The backdrop attachment must save.' );
lunara_entity_meta_same( 204, Lunara_Entity_Meta::get( 23, 'backdrop_image' ), 'The backdrop attachment must read back.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 23, 'tmdb_backdrop_url', 'javascript:alert(1)' ), 'An unsafe URL saves as an empty URL.' );
lunara_entity_meta_same( '', get_post_meta( 23, 'tmdb_backdrop_url' ), 'An unsafe URL must not be stored.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 40, 'won', false ), 'A false flag must save.' );
lunara_entity_meta_same( '0', get_post_meta( 40, 'won' ), 'A false flag is stored as "0".' );
lunara_entity_meta_true( Lunara_Entity_Meta::set( 31, 'roles', array( 'actor', 'producer', 'actor' ) ), 'Checkbox choices must save.' );
lunara_entity_meta_same( array( 'actor' ), get_post_meta( 31, 'roles' ), 'Only known, unique choices are stored.' );
lunara_entity_meta_true( ! Lunara_Entity_Meta::set( 50, 'release_year', 2000 ), 'A post type outside the schema must refuse the write.' );
lunara_entity_meta_true( ! Lunara_Entity_Meta::set( 23, 'not_a_field', 'x' ), 'An unknown field must refuse the write.' );
lunara_entity_meta_same( '', get_post_meta( 23, 'not_a_field' ), 'A refused write must store nothing.' );
$GLOBALS['lunara_entity_meta_test']['fail_key'] = 'genres';
lunara_entity_meta_true( ! Lunara_Entity_Meta::set( 23, 'genres', 'Drama' ), 'A write that does not read back must report failure.' );
lunara_entity_meta_same( '', get_post_meta( 23, '_genres' ), 'A failed write must not leave a reference row.' );
$GLOBALS['lunara_entity_meta_test']['fail_key'] = '';

// 3. Relationships are stored as string IDs, the shape the theme's query matches.
lunara_entity_meta_true( Lunara_Entity_Meta::set_ids( 23, 'directors', array( 31, '32', 31, 0, 'x' ) ), 'A relationship must save.' );
lunara_entity_meta_same( array( '31', '32' ), get_post_meta( 23, 'directors' ), 'Relationship IDs are stored as unique strings.' );
lunara_entity_meta_true( false !== strpos( serialize( get_post_meta( 23, 'directors' ) ), '"31"' ), 'The stored relationship must match a quoted-ID LIKE query.' );
lunara_entity_meta_same( array( 31, 32 ), Lunara_Entity_Meta::get_ids( 23, 'directors' ), 'A saved relationship must read back as integers.' );
lunara_entity_meta_true( ! Lunara_Entity_Meta::set_ids( 23, 'runtime', array( 31 ) ), 'set_ids() must refuse a field that is not a relationship.' );

// 4. Row lists are written in the shape existing readers already understand.
$new_rows = array(
	array( 'provider_name' => 'Netflix', 'access_type' => 'stream', 'url' => 'https://example.test/netflix' ),
	array( 'provider_name' => '', 'access_type' => '', 'url' => '' ),
	array( 'provider_name' => 'Unsafe', 'access_type' => 'borrow', 'url' => 'javascript:alert(1)' ),
);
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 23, 'where_to_watch', $new_rows ), 'A row list must save.' );
lunara_entity_meta_same( '2', get_post_meta( 23, 'where_to_watch' ), 'The parent key holds the row count; a blank row is not counted.' );
lunara_entity_meta_same(
	array(
		array( 'provider_name' => 'Netflix', 'access_type' => 'stream', 'url' => 'https://example.test/netflix' ),
		array( 'provider_name' => 'Unsafe', 'access_type' => '', 'url' => '' ),
	),
	lunara_entity_meta_row_shape( 23, 'where_to_watch', $subs ),
	'An independent count-plus-rows reader must see the saved rows.'
);
lunara_entity_meta_same( 'field_lunara_movie_where_to_watch', get_post_meta( 23, '_where_to_watch' ), 'The parent reference row is kept.' );
lunara_entity_meta_same( '', get_post_meta( 23, '_where_to_watch_0_url' ), 'No reader needs a per-cell reference row, so none is created.' );

// Shrinking the existing two-row Movie deletes the surplus row and its references.
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 20, 'where_to_watch', array( array( 'provider_name' => 'Kanopy', 'access_type' => 'stream', 'url' => 'https://example.test/kanopy' ) ) ), 'A shorter row list must save.' );
lunara_entity_meta_same( '1', get_post_meta( 20, 'where_to_watch' ), 'The count follows the new list.' );
lunara_entity_meta_same( 'Kanopy', get_post_meta( 20, 'where_to_watch_0_provider_name' ), 'The first row is replaced in place.' );
lunara_entity_meta_same( 'field_lunara_movie_wtw_provider', get_post_meta( 20, '_where_to_watch_0_provider_name' ), 'A reference row of a kept row stays as it was.' );
foreach ( $subs as $sub ) {
	lunara_entity_meta_true( ! array_key_exists( 'where_to_watch_1_' . $sub, $GLOBALS['lunara_entity_meta_test']['meta'][20] ), "The removed row's {$sub} cell must be deleted." );
	lunara_entity_meta_true( ! array_key_exists( '_where_to_watch_1_' . $sub, $GLOBALS['lunara_entity_meta_test']['meta'][20] ), "The removed row's {$sub} reference must be deleted." );
}
lunara_entity_meta_same( array( array( 'provider_name' => 'Kanopy', 'access_type' => 'stream', 'url' => 'https://example.test/kanopy' ) ), Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ), 'The shorter list must read back.' );

// Saving the plain-array Movie rewrites it once, into the one native shape.
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 21, 'where_to_watch', Lunara_Entity_Meta::get_rows( 21, 'where_to_watch' ) ), 'A plain array list must save in the row shape.' );
lunara_entity_meta_same( '2', get_post_meta( 21, 'where_to_watch' ), 'The plain array is replaced by a count.' );
lunara_entity_meta_same( 'Mubi', get_post_meta( 21, 'where_to_watch_0_provider_name' ), 'Its rows become parent_{i}_{sub} rows.' );

lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 20, 'where_to_watch', array() ), 'Clearing a row list must save.' );
lunara_entity_meta_same( '0', get_post_meta( 20, 'where_to_watch' ), 'An empty list is stored as a zero count.' );
lunara_entity_meta_true( ! array_key_exists( 'where_to_watch_0_url', $GLOBALS['lunara_entity_meta_test']['meta'][20] ), 'Clearing deletes every row.' );
lunara_entity_meta_true( ! Lunara_Entity_Meta::set_rows( 20, 'runtime', array() ), 'set_rows() must refuse a field that is not a row list.' );

// Rows from an older field are read as stored. A link with no scheme is not
// dropped, text keeps its bytes, and only a link with a scheme that is not
// http or https reads as empty. The caller escapes on output.
$GLOBALS['lunara_entity_meta_test']['post_types'][25] = 'movie';
$GLOBALS['lunara_entity_meta_test']['meta'][25]       = array(
	'where_to_watch'                 => '4',
	'where_to_watch_0_provider_name' => 'Criterion  & <Friends>',
	'where_to_watch_0_access_type'   => 'stream',
	'where_to_watch_0_url'           => 'https://example.test/criterion',
	'where_to_watch_1_provider_name' => 'Apple TV',
	'where_to_watch_1_access_type'   => 'rent',
	'where_to_watch_1_url'           => '//tv.apple.com/movie/the-godfather',
	'where_to_watch_2_provider_name' => 'Kanopy',
	'where_to_watch_2_access_type'   => 'borrow',
	'where_to_watch_2_url'           => 'www.kanopy.com/godfather',
	'where_to_watch_3_provider_name' => 'Script',
	'where_to_watch_3_access_type'   => 'buy',
	'where_to_watch_3_url'           => 'javascript:alert(1)',
);
$legacy_before = serialize( $GLOBALS['lunara_entity_meta_test']['meta'][25] );
$legacy_rows   = Lunara_Entity_Meta::get_rows( 25, 'where_to_watch' );
lunara_entity_meta_same(
	array(
		array( 'provider_name' => 'Criterion  & <Friends>', 'access_type' => 'stream', 'url' => 'https://example.test/criterion' ),
		array( 'provider_name' => 'Apple TV', 'access_type' => 'rent', 'url' => '//tv.apple.com/movie/the-godfather' ),
		array( 'provider_name' => 'Kanopy', 'access_type' => '', 'url' => 'www.kanopy.com/godfather' ),
		array( 'provider_name' => 'Script', 'access_type' => 'buy', 'url' => '' ),
	),
	$legacy_rows,
	'Stored rows read as stored: a link with no scheme is kept, an unknown access type and a script link read as empty.'
);
lunara_entity_meta_same( $legacy_before, serialize( $GLOBALS['lunara_entity_meta_test']['meta'][25] ), 'Reading rows never writes.' );

// Editing one cell writes that cell. Every other stored cell keeps its
// stored value, also one that today's write rules would refuse.
$edited_rows                     = $legacy_rows;
$edited_rows[0]['provider_name'] = 'The Criterion Channel';
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 25, 'where_to_watch', $edited_rows ), 'Rows with older links must save.' );
lunara_entity_meta_same( 'The Criterion Channel', get_post_meta( 25, 'where_to_watch_0_provider_name' ), 'The edited cell is stored.' );
lunara_entity_meta_same( '//tv.apple.com/movie/the-godfather', get_post_meta( 25, 'where_to_watch_1_url' ), 'A stored protocol-relative link beside the edit is not erased.' );
lunara_entity_meta_same( 'www.kanopy.com/godfather', get_post_meta( 25, 'where_to_watch_2_url' ), 'A stored link with no scheme beside the edit is not erased.' );
lunara_entity_meta_same( $edited_rows, Lunara_Entity_Meta::get_rows( 25, 'where_to_watch' ), 'The edited rows read back.' );
// A new link still has to be a web address.
$edited_rows[1]['url'] = 'www.example.test/new';
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 25, 'where_to_watch', $edited_rows ), 'Rows with a refused new link still save.' );
lunara_entity_meta_same( '', get_post_meta( 25, 'where_to_watch_1_url' ), 'A new link with no scheme is not stored.' );
lunara_entity_meta_same( 'www.kanopy.com/godfather', get_post_meta( 25, 'where_to_watch_2_url' ), 'The stored link in the next row is still there.' );

// 5. Registration: the sanitizer runs for every writer of a registered key.
Lunara_Entity_Meta::init();
lunara_entity_meta_same(
	array(
		array( 'init', array( 'Lunara_Entity_Meta', 'register' ), 30 ),
		array( 'pre_get_posts', array( 'Lunara_Entity_Meta', 'normalize_relationship_query' ), 10 ),
	),
	$GLOBALS['lunara_entity_meta_test']['actions'],
	'The schema registers on init, after the post types. The relationship query repair runs before each query.'
);
Lunara_Entity_Meta::register();
$registered = $GLOBALS['lunara_entity_meta_test']['registered'];
lunara_entity_meta_same( array( 'movie', 'person', 'ledger_entry', 'review' ), array_keys( $registered ), 'Film Dossier, Talent, Ledger Entry and Review fields must be registered.' );
lunara_entity_meta_same( 14, count( $registered['movie'] ), 'Every Film Dossier field must be registered.' );
lunara_entity_meta_same( array( 'roles', 'tmdb_person_id' ), array_keys( $registered['person'] ), 'Both Talent fields must be registered.' );
lunara_entity_meta_same( array( 'movie', 'person', 'category', 'ceremony_number', 'ceremony_year', 'won' ), array_keys( $registered['ledger_entry'] ), 'Every Ledger Entry field must be registered.' );
lunara_entity_meta_same(
	array( 'debrief_status', 'debrief_editor_note', 'theme_echo_movie', 'theme_echo_note', 'counter_program_movie', 'counter_program_note', 'career_context_movie', 'career_context_note' ),
	array_keys( $registered['review'] ),
	'The eight Debrief Studio keys must be registered on the Review.'
);
foreach ( Lunara_Review_Metadata::fields() as $definition ) {
	foreach ( $registered as $post_type => $fields ) {
		lunara_entity_meta_true( ! isset( $fields[ $definition['meta'] ] ) && ! isset( $fields[ $definition['name'] ] ), "The Review scalar key {$definition['meta']} must not get a registered sanitizer on {$post_type}." );
	}
}
foreach ( $registered as $post_type => $fields ) {
	foreach ( $fields as $key => $args ) {
		lunara_entity_meta_true( true === $args['single'] && is_callable( $args['sanitize_callback'] ) && is_callable( $args['auth_callback'] ), "{$post_type}.{$key} must be single, sanitized and capability-checked." );
		if ( 'array' === $args['type'] ) {
			lunara_entity_meta_same( 'string', $args['show_in_rest']['schema']['items']['type'] ?? '', "{$post_type}.{$key} must describe its array items for the REST API." );
		}
	}
}
foreach ( $registered['review'] as $key => $args ) {
	lunara_entity_meta_same( false, $args['show_in_rest'], "Debrief Studio key {$key} must stay out of the REST API." );
}
lunara_entity_meta_same( false, $registered['movie']['where_to_watch']['show_in_rest'], 'The row-count key must stay out of the REST API.' );

$auth = $registered['movie']['release_year']['auth_callback'];
lunara_entity_meta_true( call_user_func( $auth, false, 'release_year', 20, 7, 'edit_post_meta', array() ), 'A user who can edit the post may edit its fields.' );
$GLOBALS['lunara_entity_meta_test']['can_edit'] = false;
lunara_entity_meta_true( ! call_user_func( $auth, true, 'release_year', 20, 7, 'edit_post_meta', array() ), 'A user who cannot edit the post may not edit its fields.' );
$GLOBALS['lunara_entity_meta_test']['can_edit'] = true;
lunara_entity_meta_true( ! call_user_func( $auth, true, 'release_year', 0, 7, 'edit_post_meta', array() ), 'A field with no post is never editable.' );

// Another writer (the Oscars Ledger raw fallback) stores integers with a
// plain update_post_meta(). The registered sanitizer repairs the shape.
update_post_meta( 22, 'directors', array( 31, 32 ) );
lunara_entity_meta_same( array( '31', '32' ), get_post_meta( 22, 'directors' ), 'Integer relationship IDs from any writer are stored as strings.' );
update_post_meta( 22, 'release_year', 2019 );
lunara_entity_meta_same( '2019', get_post_meta( 22, 'release_year' ), 'A number from any writer keeps its stored shape.' );
update_post_meta( 22, 'release_year', '' );
lunara_entity_meta_same( '', get_post_meta( 22, 'release_year' ), 'An empty number stays empty.' );
update_post_meta( 22, 'runtime', '142 min' );
lunara_entity_meta_same( '142 min', get_post_meta( 22, 'runtime' ), 'Runtime text from any writer is untouched.' );
update_post_meta( 22, 'release_date', '20240517' );
lunara_entity_meta_same( '20240517', get_post_meta( 22, 'release_date' ), 'A Ymd date from any writer is untouched.' );
update_post_meta( 22, 'release_date', '2024-05-17' );
lunara_entity_meta_same( '20240517', get_post_meta( 22, 'release_date' ), 'A Y-m-d date from any writer is stored as Ymd.' );
update_post_meta( 40, 'won', 1 );
lunara_entity_meta_same( '1', get_post_meta( 40, 'won' ), 'A won flag from any writer is stored as "1".' );
update_post_meta( 40, 'movie', 20 );
lunara_entity_meta_same( '20', get_post_meta( 40, 'movie' ), 'A post link from any writer is stored as its ID.' );
update_post_meta( 22, 'where_to_watch', 3 );
lunara_entity_meta_same( '3', get_post_meta( 22, 'where_to_watch' ), 'A row count from any writer stays a count.' );
update_post_meta( 22, '_lunara_entity_id', 'tt0000022' );
lunara_entity_meta_same( 'tt0000022', get_post_meta( 22, '_lunara_entity_id' ), 'A key outside the schema is never sanitized here.' );

// With the sanitizer registered, the class still verifies its own writes.
lunara_entity_meta_true( Lunara_Entity_Meta::set( 22, 'imdb_title_id', 'tt0000022' ), 'A write must still verify once the sanitizer is registered.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set_ids( 22, 'principal_cast', array( 31 ) ), 'A relationship write must still verify once the sanitizer is registered.' );
lunara_entity_meta_true( Lunara_Entity_Meta::set_rows( 22, 'where_to_watch', $new_rows ), 'A row write must still verify once the sanitizer is registered.' );

// 6. The Debrief contract stores its Review fields through the same storage.
lunara_entity_meta_true( Lunara_Entity_Meta::set( 99, 'theme_echo_movie', 20 ), 'A Debrief Studio relation is an entity field on the Review.' );
lunara_entity_meta_same( 20, Lunara_Debrief_Contract::read_field( 99, 'theme_echo_movie' ), 'The contract reads the same row.' );
lunara_entity_meta_same( '', Lunara_Entity_Meta::get( 99, 'debrief_status' ), 'A status that was never saved reads as empty, not as a default.' );

// 7. The contract's own read_field() and write_field(): value, reference
// row and readback, for the eight Studio keys on a Review and nothing else.
$GLOBALS['lunara_entity_meta_test']['post_types'][98] = 'review';
$GLOBALS['lunara_entity_meta_test']['meta'][98] = array(
	// As the field plugin stored them: an integer relation, raw text.
	'counter_program_movie' => 21,
	'counter_program_note'  => 'Stored "raw" reason.',
	'debrief_status'        => 'ready',
);
lunara_entity_meta_same( 21, Lunara_Debrief_Contract::read_field( 98, 'counter_program_movie' ), 'An existing relation reads as an integer ID.' );
lunara_entity_meta_same( 'Stored "raw" reason.', Lunara_Debrief_Contract::read_field( 98, 'counter_program_note' ), 'An existing reason reads as stored.' );
lunara_entity_meta_same( 'ready', Lunara_Debrief_Contract::read_field( 98, 'debrief_status' ), 'An existing status reads as stored.' );
lunara_entity_meta_same( 0, Lunara_Debrief_Contract::read_field( 98, 'theme_echo_movie' ), 'A relation that was never saved reads as no film.' );
lunara_entity_meta_same( '', Lunara_Debrief_Contract::read_field( 98, 'theme_echo_note' ), 'A reason that was never saved reads as empty.' );
lunara_entity_meta_same( '', Lunara_Debrief_Contract::read_field( 98, '_lunara_score' ), 'A key outside the Studio is not readable here.' );
lunara_entity_meta_same( '', Lunara_Debrief_Contract::read_field( 0, 'theme_echo_note' ), 'No Review, no value.' );

lunara_entity_meta_true( Lunara_Debrief_Contract::write_field( 98, 'theme_echo_movie', 20 ), 'A relation must save.' );
lunara_entity_meta_same( '20', get_post_meta( 98, 'theme_echo_movie' ), 'A relation is stored as its ID.' );
lunara_entity_meta_same( 'field_lunara_review_theme_echo_movie', get_post_meta( 98, '_theme_echo_movie' ), 'A relation write stores its reference row.' );
lunara_entity_meta_true( Lunara_Debrief_Contract::write_field( 98, 'theme_echo_note', "It's a <b>reason</b> \\ kept.\nLine two." ), 'A reason must save.' );
lunara_entity_meta_same( "It's a reason \\ kept.\nLine two.", get_post_meta( 98, 'theme_echo_note' ), 'A reason keeps quotes, backslashes and line breaks, and loses markup.' );
lunara_entity_meta_true( Lunara_Debrief_Contract::write_field( 98, 'debrief_status', 'published' ), 'A known status must save.' );
lunara_entity_meta_same( 'published', get_post_meta( 98, 'debrief_status' ), 'A known status is stored.' );
lunara_entity_meta_true( Lunara_Debrief_Contract::write_field( 98, 'debrief_status', 'archived' ), 'An unknown status saves as the default.' );
lunara_entity_meta_same( Lunara_Debrief_Contract::STATUS_INCOMPLETE, get_post_meta( 98, 'debrief_status' ), 'An unknown status is stored as Incomplete.' );
lunara_entity_meta_true( Lunara_Debrief_Contract::write_field( 98, 'theme_echo_movie', 0 ), 'Clearing a relation must save.' );
lunara_entity_meta_same( '', get_post_meta( 98, 'theme_echo_movie' ), 'A cleared relation is stored as empty.' );
lunara_entity_meta_same( 0, Lunara_Debrief_Contract::read_field( 98, 'theme_echo_movie' ), 'A cleared relation reads as no film.' );

$before_refused = serialize( $GLOBALS['lunara_entity_meta_test']['meta'] );
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 20, 'theme_echo_note', 'On a Movie.' ), 'write_field() must refuse a post that is not a Review.' );
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 98, '_lunara_score', '5' ), 'write_field() must refuse a key outside the Studio.' );
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 98, 'release_year', '1999' ), 'write_field() must refuse another post type\'s field.' );
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 0, 'theme_echo_note', 'No Review.' ), 'write_field() must refuse a missing Review.' );
lunara_entity_meta_same( $before_refused, serialize( $GLOBALS['lunara_entity_meta_test']['meta'] ), 'A refused write must store nothing.' );

$GLOBALS['lunara_entity_meta_test']['fail_key'] = 'career_context_note';
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 98, 'career_context_note', 'Does not read back.' ), 'A write that does not read back must report failure.' );
lunara_entity_meta_same( '', get_post_meta( 98, '_career_context_note' ), 'A failed write must not leave a reference row.' );
$GLOBALS['lunara_entity_meta_test']['fail_key'] = '_career_context_note';
lunara_entity_meta_true( ! Lunara_Debrief_Contract::write_field( 98, 'career_context_note', 'Reference does not read back.' ), 'A reference row that does not read back must report failure.' );
$GLOBALS['lunara_entity_meta_test']['fail_key'] = '';

echo 'Entity meta regression checks passed (' . $GLOBALS['lunara_entity_meta_test']['checks'] . " checks).\n";
