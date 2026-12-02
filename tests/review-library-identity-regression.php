<?php
/**
 * Behavior checks for the Review Library columns and the artwork census.
 *
 * Both read the Review identity, year and score. They must read them through
 * the Review metadata layer, so a value row that still holds an old reference
 * string shows the real value. No field plugin is loaded; the tripwire
 * functions below throw if runtime code calls one.
 *
 * Run with: php tests/review-library-identity-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['lunara_review_library_test'] = array(
	'checks'     => 0,
	'post_types' => array( 10 => 'review', 11 => 'review', 12 => 'review', 13 => 'review', 20 => 'movie' ),
	'meta'       => array(
		// Review 10: plain value rows.
		10 => array(
			'_lunara_imdb_title_id'   => 'tt1234567',
			'_lunara_year'            => '2019',
			'_lunara_score'           => '4.5',
			'_lunara_review_movie_id' => 20,
			'debrief_status'          => 'ready',
		),
		// Review 11: the value rows hold old reference strings. The real
		// values are in the unprefixed rows.
		11 => array(
			'_lunara_imdb_title_id' => 'field_lunara_imdb_title_id',
			'lunara_imdb_title_id'  => 'tt7654321',
			'_lunara_year'          => 'field_lunara_year',
			'lunara_year'           => '1994',
			'_lunara_score'         => 'field_lunara_score',
			'lunara_score'          => '5',
		),
		// Review 12: reference strings and nothing else.
		12 => array(
			'_lunara_imdb_title_id' => 'field_lunara_imdb_title_id',
			'_lunara_year'          => 'field_lunara_year',
			'_lunara_score'         => 'field_lunara_score',
		),
		// Review 13: never filled.
		13 => array(),
		20 => array( 'imdb_title_id' => 'tt1234567' ),
	),
);

// Tripwire: these screens must work with no field plugin, so none may be called.
function get_field() { throw new LogicException( 'get_field() was called.' ); }
function update_field() { throw new LogicException( 'update_field() was called.' ); }
function acf_add_local_field_group() { throw new LogicException( 'acf_add_local_field_group() was called.' ); }
// Neither screen writes while it reads.
function update_post_meta() { throw new LogicException( 'update_post_meta() was called.' ); }
function delete_post_meta() { throw new LogicException( 'delete_post_meta() was called.' ); }

function __( $text ) { return $text; }
function esc_html__( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ) { return (string) $url; }
function wp_kses_post( $html ) { return (string) $html; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function get_post_type( $post_id ) { return $GLOBALS['lunara_review_library_test']['post_types'][ $post_id ] ?? ''; }
function get_post_meta( $post_id, $key ) { return $GLOBALS['lunara_review_library_test']['meta'][ $post_id ][ $key ] ?? ''; }
function get_the_post_thumbnail() { return ''; }
function get_post_thumbnail_id() { return 0; }
function wp_get_attachment_image_url() { return false; }
function get_edit_post_link( $post_id ) { return 'https://example.test/wp-admin/post.php?post=' . absint( $post_id ) . '&action=edit'; }

// Reviews for the census; Movies by identity for the artwork resolver.
function get_posts( $args ) {
	$ids = array();
	foreach ( $GLOBALS['lunara_review_library_test']['post_types'] as $post_id => $post_type ) {
		if ( $post_type !== ( $args['post_type'] ?? '' ) ) {
			continue;
		}
		if ( ! isset( $args['meta_query'] ) ) {
			$ids[] = $post_id;
			continue;
		}
		foreach ( $args['meta_query'] as $condition ) {
			if ( is_array( $condition ) && (string) get_post_meta( $post_id, $condition['key'] ) === (string) $condition['value'] ) {
				$ids[] = $post_id;
				break;
			}
		}
	}
	return $ids;
}

function lunara_review_library_same( $expected, $actual, $message ) {
	++$GLOBALS['lunara_review_library_test']['checks'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function lunara_review_library_cell( $column, $review_id ) {
	ob_start();
	Lunara_Review_Admin::column_content( $column, $review_id );
	return trim( html_entity_decode( strip_tags( str_replace( '<br>', ' ', (string) ob_get_clean() ) ), ENT_QUOTES, 'UTF-8' ) );
}

function lunara_review_library_links( $column, $review_id ) {
	ob_start();
	Lunara_Review_Admin::column_content( $column, $review_id );
	preg_match_all( '/href="([^"]+)"/', (string) ob_get_clean(), $found );
	return $found[1];
}

require dirname( __DIR__ ) . '/includes/class-lunara-review-admin.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-image-studio.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-artwork-backfill.php';

$before = serialize( $GLOBALS['lunara_review_library_test']['meta'] );

// The Film Identity column.
lunara_review_library_same( '2019 tt1234567 Open Film Dossier', lunara_review_library_cell( 'lunara_review_identity', 10 ), 'A plain Review shows its year, its IMDb ID and its Film Dossier.' );
lunara_review_library_same(
	array( 'https://www.imdb.com/title/tt1234567/', 'https://example.test/wp-admin/post.php?post=20&amp;action=edit' ),
	lunara_review_library_links( 'lunara_review_identity', 10 ),
	'The IMDb ID links to IMDb and the Film Dossier to its editor.'
);
lunara_review_library_same( '1994 tt7654321', lunara_review_library_cell( 'lunara_review_identity', 11 ), 'A Review whose rows hold old reference strings shows the real year and IMDb ID.' );
lunara_review_library_same( array( 'https://www.imdb.com/title/tt7654321/' ), lunara_review_library_links( 'lunara_review_identity', 11 ), 'Its IMDb link uses the real ID.' );
lunara_review_library_same( 'IMDb ID needed', lunara_review_library_cell( 'lunara_review_identity', 12 ), 'A reference string is never shown as a year or an IMDb ID.' );
lunara_review_library_same( 'IMDb ID needed', lunara_review_library_cell( 'lunara_review_identity', 13 ), 'An empty Review asks for its IMDb ID.' );

// The Score column.
lunara_review_library_same( '4.5/5', lunara_review_library_cell( 'lunara_review_score', 10 ), 'A plain Review shows its score.' );
lunara_review_library_same( '5/5', lunara_review_library_cell( 'lunara_review_score', 11 ), 'A Review whose score row holds an old reference string shows the real score.' );
lunara_review_library_same( '—', lunara_review_library_cell( 'lunara_review_score', 12 ), 'A reference string is never shown as a score.' );
lunara_review_library_same( '—', lunara_review_library_cell( 'lunara_review_score', 13 ), 'An empty Review shows no score.' );

// The Debrief column reads the Studio status key.
lunara_review_library_same( 'Ready', lunara_review_library_cell( 'lunara_review_debrief', 10 ), 'A saved Studio status is shown.' );
lunara_review_library_same( 'Incomplete', lunara_review_library_cell( 'lunara_review_debrief', 13 ), 'A Review with no saved status is Incomplete.' );

// The artwork census counts identity the same way.
$census = Lunara_Review_Artwork_Backfill::census();
lunara_review_library_same( 4, $census['total'], 'The census counts every Review.' );
lunara_review_library_same( 2, $census['identity_ready'], 'A Review whose identity row holds an old reference string still counts as identified.' );
lunara_review_library_same( 2, $census['missing_identity'], 'A reference string alone and an empty row both count as missing identity.' );

lunara_review_library_same( $before, serialize( $GLOBALS['lunara_review_library_test']['meta'] ), 'Reading the Review Library must not write or migrate anything.' );

echo 'Review Library identity regression checks passed (' . $GLOBALS['lunara_review_library_test']['checks'] . " checks).\n";
