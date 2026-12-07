<?php
/**
 * Browser fixture: the real Film Dossier box and the real Essay Builder box.
 *
 * Used by tests/meta-fields-browser.js.
 *
 *   php tests/fixtures/meta-fields-editor.php
 *     prints both boxes, rendered by the shipped PHP from stored rows.
 *
 *   php tests/fixtures/meta-fields-editor.php save < form-body
 *     reads the form body a browser posted, runs the real save handlers,
 *     and prints the stored result as JSON.
 */

require dirname( __DIR__ ) . '/meta-box-fixture.php';

$GLOBALS['lunara_box_test']['post_types'] = array(
	20  => 'movie',
	31  => 'person',
	32  => 'person',
	33  => 'person',
	70  => 'journal',
	301 => 'attachment',
	302 => 'attachment',
);
$GLOBALS['lunara_box_test']['titles']     = array(
	31 => 'Greta Gerwig',
	32 => 'Bong Joon Ho',
	33 => 'Saoirse Ronan',
);
$GLOBALS['lunara_box_test']['images']     = array( 301, 302 );
$GLOBALS['lunara_box_test']['meta']       = array(
	20 => array(
		'release_year'                   => '2019',
		'directors'                      => array( '32', '31' ),
		'backdrop_image'                 => '301',
		'where_to_watch'                 => '2',
		'where_to_watch_0_provider_name' => 'Criterion Channel',
		'where_to_watch_0_access_type'   => 'stream',
		'where_to_watch_0_url'           => 'https://example.test/criterion',
		'where_to_watch_1_provider_name' => 'Apple TV',
		'where_to_watch_1_access_type'   => 'rent',
		'where_to_watch_1_url'           => 'https://example.test/apple',
	),
	70 => array(
		'essay_modules'               => array( 'prose', 'pullquote', 'inset_frame' ),
		'essay_modules_0_text'        => '<p>Stored passage.</p>',
		'essay_modules_1_quote'       => 'Stored quote',
		'essay_modules_1_attribution' => 'A voice',
		'essay_modules_2_image'       => '302',
		'essay_modules_2_caption'     => 'Stored caption',
		'essay_modules_2_side'        => 'left',
	),
);

// A second set of stored rows: values a browser does not post back byte for
// byte, and values today's rules would refuse. LUNARA_FIXTURE_DATA=old-shapes.
if ( 'old-shapes' === getenv( 'LUNARA_FIXTURE_DATA' ) ) {
	$GLOBALS['lunara_box_test']['meta'] = array(
		20 => array(
			'release_year'                   => '2019',
			'release_date'                   => '1962',
			'genres'                         => 'Drama &amp; Romance,  Comedy ',
			'content_rating'                 => 'It&#8217;s PG <3 "100%ad-free"',
			'original_title'                 => "Cléo de 5 à 7 \\ <b>",
			'tmdb_backdrop_url'              => '//image.example.test/a.jpg',
			'directors'                      => array( 32, 31, 999 ),
			'backdrop_image'                 => '555',
			'where_to_watch'                 => '2',
			'where_to_watch_0_provider_name' => ' Barnes &amp; Noble ',
			'where_to_watch_0_access_type'   => 'buy',
			'where_to_watch_0_url'           => 'www.example.test/bn',
			'where_to_watch_1_provider_name' => 'Library',
			'where_to_watch_1_access_type'   => 'free',
			'where_to_watch_1_url'           => 'https://example.test/library',
		),
		70 => array(
			'essay_modules'               => array( 'prose', 'pullquote', 'video_spread' ),
			'essay_modules_0_text'        => "\n\n<p>Starts after a blank line.</p>\n<script>stored()</script> &amp; more ",
			'essay_modules_1_quote'       => "\r\n\r\nQuote after two line breaks.\n",
			'essay_modules_1_attribution' => 'Tom  &amp; Jerry',
			'essay_modules_2_video'       => 'youtu.be/dQw4w9WgXcQ',
			'essay_modules_2_note'        => 'It&#8217;s a note',
		),
	);
}

require dirname( __DIR__, 2 ) . '/includes/class-lunara-entity-admin.php';
require dirname( __DIR__, 2 ) . '/includes/class-lunara-essays.php';
Lunara_Entity_Meta::register();

if ( 'save' === ( $argv[1] ?? '' ) || 'save-sequence' === ( $argv[1] ?? '' ) ) {
	$input = (string) stream_get_contents( STDIN );
	$bodies = 'save-sequence' === $argv[1] ? json_decode( $input, true, 512, JSON_THROW_ON_ERROR ) : array( $input );
	$before = $GLOBALS['lunara_box_test']['meta'];
	foreach ( $bodies as $body ) {
		// PHP builds $_POST from the body in the order the browser sent it.
		parse_str( $body, $form );
		$_POST = wp_slash( array_merge( $form, array( 'post_ID' => '20' ) ) );
		Lunara_Entity_Admin::save( 20, lunara_box_post( 20 ) );
		$_POST = wp_slash( array_merge( $form, array( 'post_ID' => '70' ) ) );
		Lunara_Essays::save( 70, lunara_box_post( 70 ) );
	}
	$_POST = array();

	echo json_encode(
		array(
			'unchanged'      => $before === $GLOBALS['lunara_box_test']['meta'],
			'directors'      => get_post_meta( 20, 'directors' ),
			'backdrop_image' => get_post_meta( 20, 'backdrop_image' ),
			'where_to_watch' => Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ),
			'modules'        => Lunara_Essays::get_modules( 70 ),
			'writes'         => count( lunara_box_writes() ),
		)
	);
	return;
}

echo '<div id="lunara_movie_fields" class="postbox"><div class="inside">';
echo lunara_box_render( array( 'Lunara_Entity_Admin', 'render_meta_box' ), lunara_box_post( 20 ) );
echo '</div></div>';
echo '<div id="lunara_essay_builder" class="postbox"><div class="inside">';
echo lunara_box_render( array( 'Lunara_Essays', 'render_meta_box' ), lunara_box_post( 70 ) );
echo '</div></div>';
