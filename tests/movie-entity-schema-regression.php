<?php
/**
 * Dependency-free regression checks for the editable Movie entity schema.
 *
 * The content models are registered by Lunara_Entities. Their fields are
 * plain post meta, described by Lunara_Entity_Meta. No field plugin takes
 * part: the tripwire functions throw if any runtime code calls one.
 *
 * Run with: php tests/movie-entity-schema-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_VERSION', 'fixture' );

$GLOBALS['lunara_movie_schema_test'] = array(
	'post_types' => array(),
	'taxonomies' => array(),
	'hooks'      => array(),
	'registered' => array(),
);

require __DIR__ . '/field-plugin-tripwire-fixture.php';

function __( $text ) {
	return $text;
}

function apply_filters( $hook, $value ) {
	return $value;
}

function add_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['lunara_movie_schema_test']['hooks'][] = array( $hook, $callback, $priority );
}

function add_filter( $hook, $callback, $priority = 10 ) {
	$GLOBALS['lunara_movie_schema_test']['hooks'][] = array( $hook, $callback, $priority );
}

function register_post_type( $post_type, $args ) {
	$GLOBALS['lunara_movie_schema_test']['post_types'][ $post_type ] = $args;
}

function register_taxonomy( $taxonomy, $object_type, $args ) {
	$GLOBALS['lunara_movie_schema_test']['taxonomies'][ $taxonomy ] = $object_type;
}

function register_post_meta( $post_type, $key, $args ) {
	$GLOBALS['lunara_movie_schema_test']['registered'][ $post_type ][ $key ] = $args;
	return true;
}

function lunara_movie_schema_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true )
		);
	}
}

function lunara_movie_schema_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
require dirname( __DIR__ ) . '/includes/class-lunara-entities.php';

// Run the registration the way WordPress would: init() hooks, then each hook.
Lunara_Entities::init();
Lunara_Entity_Meta::init();
foreach ( $GLOBALS['lunara_movie_schema_test']['hooks'] as $hook ) {
	lunara_movie_schema_assert_true( 0 !== strpos( $hook[0], 'acf/' ), 'Entity registration must not hook a field plugin: ' . $hook[0] );
	if ( 'init' === $hook[0] && 'maybe_flush_rewrites' !== $hook[1][1] ) {
		call_user_func( $hook[1] );
	}
}

$movie_post_type = $GLOBALS['lunara_movie_schema_test']['post_types']['movie'] ?? array();
lunara_movie_schema_assert_same( true, $movie_post_type['show_in_rest'] ?? false, 'Movies must remain editable through the block editor and REST API.' );
lunara_movie_schema_assert_same( true, $movie_post_type['public'] ?? false, 'Movie dossiers must remain first-class public entities.' );
lunara_movie_schema_assert_true( in_array( 'editor', $movie_post_type['supports'] ?? array(), true ), 'Movie dossiers need an editable synopsis surface.' );
lunara_movie_schema_assert_true( in_array( 'thumbnail', $movie_post_type['supports'] ?? array(), true ), 'Movie dossiers need a local featured-poster destination.' );
lunara_movie_schema_assert_same( array( 'movie', 'person', 'ledger_entry' ), array_keys( $GLOBALS['lunara_movie_schema_test']['post_types'] ), 'The three entity post types must be registered.' );
lunara_movie_schema_assert_same( array( 'movie' ), $GLOBALS['lunara_movie_schema_test']['taxonomies']['lunara_studio'] ?? array(), 'Studios must stay attached to Movies.' );

// The fields the importer and the public surfaces rely on are native meta,
// registered on the Movie post type under their existing keys.
$movie_fields  = Lunara_Entity_Meta::schema()['movie'];
$movie_meta    = $GLOBALS['lunara_movie_schema_test']['registered']['movie'] ?? array();
$required_fields = array(
	'release_year',
	'directors',
	'principal_cast',
	'runtime',
	'imdb_title_id',
	'tmdb_movie_id',
	'original_title',
	'release_date',
	'genres',
	'countries',
	'content_rating',
	'backdrop_image',
	'tmdb_backdrop_url',
	'where_to_watch',
);

foreach ( $required_fields as $field_name ) {
	lunara_movie_schema_assert_true( isset( $movie_fields[ $field_name ] ), 'Movie schema is missing importer field: ' . $field_name );
	lunara_movie_schema_assert_true( isset( $movie_meta[ $field_name ] ), 'Movie field is not registered as native post meta: ' . $field_name );
	lunara_movie_schema_assert_same( true, $movie_meta[ $field_name ]['single'], 'Each Movie field is one meta row: ' . $field_name );
}

lunara_movie_schema_assert_same( array( 'ids', 'person' ), array( $movie_fields['directors']['type'], $movie_fields['directors']['post_type'] ), 'Directors must remain editable Person relationships.' );
lunara_movie_schema_assert_same( array( 'ids', 'person' ), array( $movie_fields['principal_cast']['type'], $movie_fields['principal_cast']['post_type'] ), 'Principal cast must remain editable Person relationships.' );
lunara_movie_schema_assert_same( array( 'id', 'attachment' ), array( $movie_fields['backdrop_image']['type'], $movie_fields['backdrop_image']['post_type'] ), 'Backdrop images must resolve to local Media Library attachment IDs.' );
lunara_movie_schema_assert_same( 'Legacy TMDB Backdrop URL', $movie_fields['tmdb_backdrop_url']['label'] ?? '', 'Remote backdrop URLs must remain clearly marked as legacy.' );
lunara_movie_schema_assert_same( array( 'provider_name', 'access_type', 'url' ), array_keys( $movie_fields['where_to_watch']['sub_fields'] ), 'Where to Watch keeps its three row fields.' );
lunara_movie_schema_assert_same( array( 'roles', 'tmdb_person_id' ), array_keys( $GLOBALS['lunara_movie_schema_test']['registered']['person'] ?? array() ), 'Talent fields are registered as native post meta.' );
lunara_movie_schema_assert_same( array( 'movie', 'person', 'category', 'ceremony_number', 'ceremony_year', 'won' ), array_keys( $GLOBALS['lunara_movie_schema_test']['registered']['ledger_entry'] ?? array() ), 'Ledger Entry fields are registered as native post meta.' );

// The sanitizer WordPress runs for every writer keeps relationship IDs as strings.
$sanitized = call_user_func( $movie_meta['directors']['sanitize_callback'], array( 31, '32', 31 ), 'directors', 'post', 'movie' );
lunara_movie_schema_assert_same( array( '31', '32' ), $sanitized, 'A raw writer that stores integer IDs must end up with string IDs.' );

echo "Movie entity schema regression checks passed.\n";
