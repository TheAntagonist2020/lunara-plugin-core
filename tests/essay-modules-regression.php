<?php
/**
 * Behavior checks for the native Essay Builder (Lunara_Essays): the reader,
 * the writer and the editor box.
 *
 * Journal entry 70 is a fixture in the stored shape existing essays have:
 * ordered layout names in "essay_modules", one row per value named
 * essay_modules_{i}_{sub}, and the "_name" reference rows.
 *
 * Run with: php tests/essay-modules-regression.php
 */

require __DIR__ . '/meta-box-fixture.php';

$GLOBALS['lunara_box_test']['post_types'] = array(
	70  => 'journal',
	71  => 'post',
	72  => 'review',
	73  => 'journal',
	74  => 'post',
	75  => 'journal',
	20  => 'movie',
	301 => 'attachment',
	302 => 'attachment',
);
$GLOBALS['lunara_box_test']['images']     = array( 301, 302 );

$GLOBALS['lunara_box_test']['meta'] = array(
	70 => array(
		'essay_modules'                => array( 'prose', 'pullquote', 'inset_frame', 'video_spread', 'cinema_banner' ),
		'_essay_modules'               => 'field_lunara_essay_modules',
		'essay_modules_0_text'         => "<p>First <em>passage</em>.</p>\r\n\r\nSecond paragraph with \"quotes\" and a \\ backslash.",
		'_essay_modules_0_text'        => 'field_lunara_essay_prose_text',
		'essay_modules_1_quote'        => "Cinema is a matter of what's in the frame.\r\nAnd what's out.",
		'_essay_modules_1_quote'       => 'field_lunara_essay_pullquote_quote',
		'essay_modules_1_attribution'  => 'Martin Scorsese',
		'_essay_modules_1_attribution' => 'field_lunara_essay_pullquote_attribution',
		'essay_modules_2_image'        => '301',
		'_essay_modules_2_image'       => 'field_lunara_essay_inset_image',
		'essay_modules_2_caption'      => 'A still from the set',
		'_essay_modules_2_caption'     => 'field_lunara_essay_inset_caption',
		'essay_modules_2_side'         => 'left',
		'_essay_modules_2_side'        => 'field_lunara_essay_inset_side',
		'essay_modules_3_video'        => 'https://www.youtube.com/watch?v=abc123&t=10',
		'_essay_modules_3_video'       => 'field_lunara_essay_video_embed',
		'essay_modules_3_note'         => 'The trailer',
		'_essay_modules_3_note'        => 'field_lunara_essay_video_note',
		'essay_modules_4_image'        => '302',
		'_essay_modules_4_image'       => 'field_lunara_essay_banner_image',
		'essay_modules_4_kicker'       => 'CODA',
		'_essay_modules_4_kicker'      => 'field_lunara_essay_banner_kicker',
		'essay_modules_4_title'        => 'The last shot',
		'_essay_modules_4_title'       => 'field_lunara_essay_banner_title',
		'_thumbnail_id'                => '900',
		'journal_dek'                  => 'Owned by another plugin',
	),
	// Post 74 holds full rows in the parent key, and one unknown layout.
	74 => array(
		'essay_modules' => array(
			array( 'acf_fc_layout' => 'pullquote', 'quote' => 'Inline quote', 'attribution' => array( 'not text' ) ),
			array( 'layout' => 'marquee', 'text' => 'Unknown layout' ),
			array( 'layout' => 'prose', 'text' => 'Inline prose' ),
		),
	),
	// Journal 75 has an unknown layout between two known ones. Its values
	// keep their stored positions.
	75 => array(
		'essay_modules'        => array( 'prose', 'marquee', 'prose' ),
		'essay_modules_0_text' => 'Before',
		'essay_modules_1_text' => 'Belongs to the unknown layout',
		'essay_modules_2_text' => 'After',
	),
);

require dirname( __DIR__ ) . '/includes/class-lunara-entity-admin.php';
require dirname( __DIR__ ) . '/includes/class-lunara-essays.php';

function lunara_essay_meta( $post_id ) {
	return $GLOBALS['lunara_box_test']['meta'][ $post_id ] ?? array();
}

/**
 * An independent reader of the stored shape, written the way the theme
 * reads it: layout names in order, then essay_modules_{i}_{sub}.
 */
function lunara_essay_stored_shape( $post_id ) {
	$subs = array(
		'prose'         => array( 'text' ),
		'pullquote'     => array( 'quote', 'attribution' ),
		'inset_frame'   => array( 'image', 'caption', 'side' ),
		'video_spread'  => array( 'video', 'note' ),
		'cinema_banner' => array( 'image', 'kicker', 'title' ),
	);
	$rows = array();
	foreach ( (array) get_post_meta( $post_id, 'essay_modules' ) as $index => $layout ) {
		$row = array( 'layout' => $layout );
		foreach ( $subs[ $layout ] as $sub ) {
			$row[ $sub ] = get_post_meta( $post_id, 'essay_modules_' . $index . '_' . $sub );
		}
		$rows[] = $row;
	}
	return $rows;
}

function lunara_essay_form( $post_id ) {
	$form            = lunara_box_form( lunara_box_render( array( 'Lunara_Essays', 'render_meta_box' ), lunara_box_post( $post_id ) ) );
	$form['post_ID'] = (string) $post_id;
	return $form;
}

function lunara_essay_save( $post_id, $form ) {
	lunara_box_reset_writes();
	lunara_box_submit( $form );
	Lunara_Essays::save( $post_id, lunara_box_post( $post_id ) );
	$_POST = array();
}

$fixture = array(
	array( 'layout' => 'prose', 'text' => "<p>First <em>passage</em>.</p>\r\n\r\nSecond paragraph with \"quotes\" and a \\ backslash." ),
	array( 'layout' => 'pullquote', 'quote' => "Cinema is a matter of what's in the frame.\r\nAnd what's out.", 'attribution' => 'Martin Scorsese' ),
	array( 'layout' => 'inset_frame', 'image' => '301', 'caption' => 'A still from the set', 'side' => 'left' ),
	array( 'layout' => 'video_spread', 'video' => 'https://www.youtube.com/watch?v=abc123&t=10', 'note' => 'The trailer' ),
	array( 'layout' => 'cinema_banner', 'image' => '302', 'kicker' => 'CODA', 'title' => 'The last shot' ),
);

// 1. The reader returns the stored essay in order, from either shape, and writes nothing.
$before = serialize( $GLOBALS['lunara_box_test']['meta'] );
lunara_box_same( $fixture, Lunara_Essays::get_modules( 70 ), 'The stored shape reads as ordered rows with a layout and its values.' );
lunara_box_same( $fixture, lunara_get_essay_modules( 70 ), 'The global helper returns the same rows.' );
lunara_box_same( array( 'prose', 'pullquote', 'inset_frame', 'video_spread', 'cinema_banner' ), array_keys( Lunara_Essays::layouts() ), 'The five layouts keep their stored names.' );
lunara_box_same(
	array(
		array( 'layout' => 'pullquote', 'quote' => 'Inline quote', 'attribution' => '' ),
		array( 'layout' => 'prose', 'text' => 'Inline prose' ),
	),
	Lunara_Essays::get_modules( 74 ),
	'Full rows in the parent key read as well; an unknown layout is skipped and a value that is not text reads as empty.'
);
lunara_box_same(
	array( array( 'layout' => 'prose', 'text' => 'Before' ), array( 'layout' => 'prose', 'text' => 'After' ) ),
	Lunara_Essays::get_modules( 75 ),
	'A module after an unknown layout still reads the values at its own stored position.'
);
lunara_box_same( array(), Lunara_Essays::get_modules( 71 ), 'A post with no essay returns an empty list.' );
lunara_box_same( array(), Lunara_Essays::get_modules( 0 ), 'No post returns an empty list.' );
lunara_box_same( $before, serialize( $GLOBALS['lunara_box_test']['meta'] ), 'Reading never writes or migrates.' );
lunara_box_same( array(), lunara_box_writes(), 'Reading logs no write.' );

// 2. Writer round trip against the fixture: writing back what was read keeps every stored row.
$before = lunara_essay_meta( 70 );
lunara_box_true( Lunara_Essays::set_modules( 70, Lunara_Essays::get_modules( 70 ), false ), 'Writing the stored essay back succeeds.' );
lunara_box_same( $before, lunara_essay_meta( 70 ), 'Writing back what was read leaves the stored shape exactly as it was, reference rows included.' );
lunara_box_same( $fixture, lunara_essay_stored_shape( 70 ), 'An independent reader of the stored shape sees the same essay.' );

// A new essay is written in the same shape.
$new = array(
	array( 'layout' => 'pullquote', 'quote' => "It's \"alive\" \\ still", 'attribution' => 'A voice' ),
	array( 'layout' => 'marquee', 'text' => 'Unknown layouts are dropped' ),
	array( 'layout' => 'inset_frame', 'image' => '301', 'caption' => '', 'side' => 'sideways' ),
	array( 'layout' => 'prose', 'text' => '' ),
	array( 'layout' => 'video_spread', 'video' => 'javascript:alert(1)', 'note' => 'Kept without a video' ),
	array( 'layout' => 'video_spread', 'video' => 'the trailer on the studio site', 'note' => 'Words are not an address' ),
);
lunara_box_true( Lunara_Essays::set_modules( 71, $new ), 'A new essay saves.' );
lunara_box_same( array( 'pullquote', 'inset_frame', 'video_spread', 'video_spread' ), get_post_meta( 71, 'essay_modules' ), 'The parent row holds the ordered layout names; an unknown layout and an empty module are dropped.' );
lunara_box_same( 'field_lunara_essay_modules', get_post_meta( 71, '_essay_modules' ), 'The parent reference row is written.' );
lunara_box_same(
	array(
		array( 'layout' => 'pullquote', 'quote' => "It's \"alive\" \\ still", 'attribution' => 'A voice' ),
		array( 'layout' => 'inset_frame', 'image' => '301', 'caption' => '', 'side' => 'right' ),
		array( 'layout' => 'video_spread', 'video' => '', 'note' => 'Kept without a video' ),
		array( 'layout' => 'video_spread', 'video' => '', 'note' => 'Words are not an address' ),
	),
	lunara_essay_stored_shape( 71 ),
	'Values land in essay_modules_{i}_{sub}: quotes and a backslash intact, an unknown side set to the default, a script address and plain words cleared.'
);
lunara_box_same( lunara_essay_stored_shape( 71 ), Lunara_Essays::get_modules( 71 ), 'The native reader returns what the writer stored.' );
lunara_box_true( ! Lunara_Essays::set_modules( 20, $new ), 'A post type without essays refuses the write.' );
lunara_box_same( array(), lunara_essay_meta( 20 ), 'A refused write stores nothing.' );

// Prose is filtered like post content unless the caller says the author may post any HTML.
Lunara_Essays::set_modules( 72, array( array( 'layout' => 'prose', 'text' => '<p>Kept</p><script>alert(1)</script>' ) ) );
lunara_box_same( '<p>Kept</p>', get_post_meta( 72, 'essay_modules_0_text' ), 'Prose is filtered by default.' );
Lunara_Essays::set_modules( 72, array( array( 'layout' => 'prose', 'text' => '<p>Kept</p><script>alert(1)</script>' ) ), false );
lunara_box_same( '<p>Kept</p><script>alert(1)</script>', get_post_meta( 72, 'essay_modules_0_text' ), 'An author who may post unfiltered HTML keeps it.' );

// The cap is twenty modules.
$many = array();
for ( $i = 1; $i <= 25; $i++ ) {
	$many[] = array( 'layout' => 'prose', 'text' => 'Passage ' . $i );
}
Lunara_Essays::set_modules( 73, $many );
lunara_box_same( 20, count( Lunara_Essays::get_modules( 73 ) ), 'An essay is cut at twenty modules.' );
lunara_box_same( 'Passage 20', get_post_meta( 73, 'essay_modules_19_text' ), 'The twentieth module is the last one stored.' );
lunara_box_same( '', get_post_meta( 73, 'essay_modules_20_text' ), 'Nothing is stored past the cap.' );

// 3. The box: hooks, and the screens it appears on.
$GLOBALS['lunara_box_test']['translations'] = 0;
Lunara_Essays::init();
lunara_box_same( 0, $GLOBALS['lunara_box_test']['translations'], 'Hooking the box while plugins load translates nothing.' );
$actions = $GLOBALS['lunara_box_test']['actions'];
// WordPress adds its own Custom Fields box first. It lists every module
// value and posts each one back on each save.
foreach ( array( 'journal', 'post', 'review', 'page' ) as $post_type ) {
	add_meta_box( 'postcustom', 'Custom Fields', 'post_custom_meta_box', $post_type, 'normal', 'core' );
}
foreach ( array( 'journal', 'post', 'review' ) as $post_type ) {
	lunara_box_true( isset( $actions[ 'add_meta_boxes_' . $post_type ], $actions[ 'save_post_' . $post_type ] ), "The Essay Builder box and its save handler are hooked on {$post_type}." );
	foreach ( $actions[ 'add_meta_boxes_' . $post_type ] as $callback ) {
		call_user_func( $callback, (object) array( 'post_type' => $post_type ) );
	}
}
foreach ( $actions['add_meta_boxes_post'] as $callback ) {
	call_user_func( $callback, (object) array( 'post_type' => 'page' ) );
}
foreach ( array( 'journal', 'post', 'review' ) as $post_type ) {
	lunara_box_same( array( Lunara_Essays::META_BOX_ID ), array_keys( $GLOBALS['lunara_box_test']['meta_boxes'][ $post_type ] ), "The {$post_type} screen gets the Essay Builder box, and the Custom Fields box is gone." );
}
lunara_box_same( array( 'postcustom' ), array_keys( $GLOBALS['lunara_box_test']['meta_boxes']['page'] ), 'A screen with no Essay Builder gets nothing and keeps its Custom Fields box.' );
foreach ( array_keys( $actions ) as $hook ) {
	lunara_box_true( 0 !== strpos( $hook, 'acf/' ), 'No field-plugin hook may be registered: ' . $hook );
}

// 4. The box shows the stored essay, and an untouched save writes nothing.
$form = lunara_essay_form( 70 );
lunara_box_same( 'valid:lunara_essay_modules_save', $form['lunara_essay_modules_nonce'], 'The box carries its own nonce.' );
lunara_box_same( $fixture, array_values( $form['lunara_essay_modules'] ), 'The box shows every stored module with its values, in order.' );
lunara_box_same( $form['lunara_essay_modules'], $form['lunara_essay_modules_copy'], 'Every control is printed with a hidden copy that posts the same value.' );
lunara_box_same( '1', $form['lunara_essay_modules_copy_end'], 'The copies end with the marker that says the form is complete.' );
$before = lunara_essay_meta( 70 );
lunara_essay_save( 70, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched essay save writes nothing.' );
lunara_box_same( $before, lunara_essay_meta( 70 ), 'An untouched essay save leaves every row as it was.' );

// A browser sends textarea line breaks as CRLF. An essay stored with plain
// line feeds is still untouched when its box is saved as shown.
$GLOBALS['lunara_box_test']['post_types'][76] = 'post';
$GLOBALS['lunara_box_test']['meta'][76]       = array(
	'essay_modules'        => array( 'prose', 'pullquote' ),
	'essay_modules_0_text' => "Line one.\n\nLine two.",
	'essay_modules_1_quote' => "First line\nSecond line",
	'essay_modules_1_attribution' => '',
);
$before = lunara_essay_meta( 76 );
lunara_essay_save( 76, lunara_essay_form( 76 ) );
lunara_box_same( array(), lunara_box_writes(), 'A line-ending difference alone is not a change.' );
lunara_box_same( $before, lunara_essay_meta( 76 ), 'The essay stored with plain line feeds is left as it was.' );

// Text stored with two leading line breaks, and a one-line value stored
// with an entity, do not come back from a browser byte for byte. An
// untouched save still writes nothing.
$GLOBALS['lunara_box_test']['post_types'][77] = 'post';
$GLOBALS['lunara_box_test']['meta'][77]       = array(
	'essay_modules'               => array( 'prose', 'pullquote', 'video_spread' ),
	'essay_modules_0_text'        => "\n\n<p>Starts after a blank line.</p>",
	'essay_modules_1_quote'       => "\r\n\r\nQuote after two line breaks.",
	'essay_modules_1_attribution' => 'Tom &amp; Jerry',
	'essay_modules_2_video'       => 'https://example.test/watch?v=1',
	'essay_modules_2_note'        => 'It&#8217;s a note',
);
$odd_form = lunara_essay_form( 77 );
lunara_box_same( "\r\n<p>Starts after a blank line.</p>", $odd_form['lunara_essay_modules'][0]['text'], 'A browser posts one leading line break fewer.' );
lunara_box_same( 'Tom & Jerry', $odd_form['lunara_essay_modules'][1]['attribution'], 'A browser posts a stored entity back decoded.' );
$odd_before = lunara_essay_meta( 77 );
lunara_essay_save( 77, $odd_form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched essay with leading line breaks and entities writes nothing.' );
lunara_box_same( $odd_before, lunara_essay_meta( 77 ), 'Its stored text is left as it was.' );

// Editing one module leaves those values in the other modules as stored.
$odd_form['lunara_essay_modules'][2]['video'] = 'https://example.test/watch?v=2';
lunara_essay_save( 77, $odd_form );
$odd_before['essay_modules_2_video'] = 'https://example.test/watch?v=2';
$odd_before['_essay_modules']        = Lunara_Essays::FIELD_KEY;
lunara_box_same( $odd_before, lunara_essay_meta( 77 ), 'An edit of one address keeps the leading line breaks and the entities beside it, byte for byte.' );

// A form that was loaded before another writer changed the essay. The
// editor updates the older form without touching the box. Nothing goes back.
$stale_form                                        = lunara_essay_form( 77 );
$GLOBALS['lunara_box_test']['meta'][77]['essay_modules']        = array( 'prose', 'pullquote', 'video_spread', 'prose' );
$GLOBALS['lunara_box_test']['meta'][77]['essay_modules_0_text'] = 'Rewritten by another writer.';
$GLOBALS['lunara_box_test']['meta'][77]['essay_modules_3_text'] = 'Added by another writer.';
$newer = lunara_essay_meta( 77 );
lunara_essay_save( 77, $stale_form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched older form writes nothing.' );
lunara_box_same( $newer, lunara_essay_meta( 77 ), 'The essay another writer stored after the form was loaded is still there.' );

// A module the script added, with nothing typed in it, is not an edit.
$stale_form['lunara_essay_modules']['n4'] = array( 'layout' => 'inset_frame', 'image' => '', 'caption' => '', 'side' => 'left' );
lunara_essay_save( 77, $stale_form );
lunara_box_same( array(), lunara_box_writes(), 'An added module with no content writes nothing.' );

// A real edit in the older form is saved. The stored essay is no longer the
// one the box printed, so the other values are taken as posted and cleaned.
$stale_form['lunara_essay_modules'][1]['quote'] = 'A new quote.';
lunara_essay_save( 77, $stale_form );
lunara_box_same( 'A new quote.', get_post_meta( 77, 'essay_modules_1_quote' ), 'An edit made in the older form is saved.' );
lunara_box_same( array( 'prose', 'pullquote', 'video_spread' ), get_post_meta( 77, 'essay_modules' ), 'The essay is then the one the editor saw and edited.' );

// A form that is not complete saves nothing. The copies and their end
// marker are the last thing the box prints.
$odd_before = lunara_essay_meta( 77 );
$cut    = lunara_essay_form( 77 );
unset( $cut['lunara_essay_modules_copy_end'], $cut['lunara_essay_modules'] );
lunara_essay_save( 77, $cut );
$cut = lunara_essay_form( 77 );
unset( $cut['lunara_essay_modules_copy'], $cut['lunara_essay_modules_copy_end'], $cut['lunara_essay_modules'][1] );
lunara_essay_save( 77, $cut );
lunara_box_same( array(), lunara_box_writes(), 'A form without the copies writes nothing.' );
lunara_box_same( $odd_before, lunara_essay_meta( 77 ), 'A form that is not complete leaves the essay as it was.' );

// 5. Round trip through the box: reorder, edit, remove and add.
$modules = array_values( $form['lunara_essay_modules'] );
$form['lunara_essay_modules'] = array(
	'4'  => $modules[4],
	'0'  => array( 'layout' => 'prose', 'text' => "Rewritten passage.\r\n\r\nIt's \"new\" \\ text." ),
	'n5' => array( 'layout' => 'pullquote', 'quote' => 'Added quote', 'attribution' => '' ),
	'3'  => $modules[3],
);
lunara_essay_save( 70, $form );
$expected = array(
	array( 'layout' => 'cinema_banner', 'image' => '302', 'kicker' => 'CODA', 'title' => 'The last shot' ),
	array( 'layout' => 'prose', 'text' => "Rewritten passage.\r\n\r\nIt's \"new\" \\ text." ),
	array( 'layout' => 'pullquote', 'quote' => 'Added quote', 'attribution' => '' ),
	array( 'layout' => 'video_spread', 'video' => 'https://www.youtube.com/watch?v=abc123&t=10', 'note' => 'The trailer' ),
);
lunara_box_same( $expected, lunara_essay_stored_shape( 70 ), 'An independent reader sees the modules in the new order, with the edit and the addition.' );
lunara_box_same( $expected, Lunara_Essays::get_modules( 70 ), 'The native reader returns the same essay.' );
$after = lunara_essay_meta( 70 );
foreach ( array_keys( $after ) as $key ) {
	if ( preg_match( '/^_?essay_modules_(\d+)_(\w+)$/', $key, $match ) ) {
		$layout = $expected[ (int) $match[1] ]['layout'] ?? '';
		lunara_box_true( '' !== $layout && array_key_exists( $match[2], $expected[ (int) $match[1] ] ), 'No value or reference of an old layout may stay at a reused position: ' . $key );
	}
}
lunara_box_same( '900', get_post_meta( 70, '_thumbnail_id' ), 'Meta the box does not own is untouched.' );
lunara_box_same( 'Owned by another plugin', get_post_meta( 70, 'journal_dek' ), 'Another plugin\'s field is untouched.' );
lunara_box_same( $expected, array_values( lunara_essay_form( 70 )['lunara_essay_modules'] ), 'The box shows the saved essay again.' );
lunara_essay_save( 70, lunara_essay_form( 70 ) );
lunara_box_same( array(), lunara_box_writes(), 'The saved essay, submitted untouched, writes nothing.' );

// 6. A save with no nonce, a wrong nonce, another post, a revision or no capability changes nothing.
$changed                         = lunara_essay_form( 70 );
$changed['lunara_essay_modules'] = array( array( 'layout' => 'prose', 'text' => 'Intruder' ) );
$before                          = lunara_essay_meta( 70 );

$no_nonce = $changed;
unset( $no_nonce['lunara_essay_modules_nonce'] );
lunara_essay_save( 70, $no_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A save with no box nonce writes nothing. A programmatic update has no form.' );
lunara_box_same( $before, lunara_essay_meta( 70 ), 'A save with no box nonce leaves the essay intact.' );

$bad_nonce                               = $changed;
$bad_nonce['lunara_essay_modules_nonce'] = 'valid:lunara_entity_fields_save';
lunara_essay_save( 70, $bad_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A save with another box\'s nonce writes nothing.' );

lunara_box_reset_writes();
lunara_box_submit( $changed );
Lunara_Essays::save( 73, lunara_box_post( 73 ) );
$_POST = array();
lunara_box_same( array(), lunara_box_writes(), 'A second post saved in the same request does not take the form values.' );

$GLOBALS['lunara_box_test']['revisions'] = array( 70 );
lunara_essay_save( 70, $changed );
lunara_box_same( array(), lunara_box_writes(), 'A revision save writes nothing.' );
$GLOBALS['lunara_box_test']['revisions'] = array();

$GLOBALS['lunara_box_test']['caps']['edit_post'] = false;
lunara_essay_save( 70, $changed );
lunara_box_same( array(), lunara_box_writes(), 'A user who cannot edit the post writes nothing.' );
$GLOBALS['lunara_box_test']['caps'] = array();
lunara_box_same( $before, lunara_essay_meta( 70 ), 'None of the refused saves changed the essay.' );

// 7. The post content rule for prose follows the user.
$GLOBALS['lunara_box_test']['caps']['unfiltered_html'] = false;
$form                                                  = lunara_essay_form( 72 );
$form['lunara_essay_modules']                          = array( array( 'layout' => 'prose', 'text' => '<p>Editor text</p><script>alert(2)</script>' ) );
lunara_essay_save( 72, $form );
lunara_box_same( '<p>Editor text</p>', get_post_meta( 72, 'essay_modules_0_text' ), 'A user who may not post unfiltered HTML has prose filtered.' );
$GLOBALS['lunara_box_test']['caps'] = array();

// 8. An empty list deletes the module rows it owned and nothing else.
$form = lunara_essay_form( 70 );
unset( $form['lunara_essay_modules'] );
$before = lunara_essay_meta( 70 );
lunara_essay_save( 70, $form );
$after = lunara_essay_meta( 70 );
lunara_box_same( array(), Lunara_Essays::get_modules( 70 ), 'An emptied essay reads back as no modules.' );
lunara_box_same(
	array( 'essay_modules' => '', '_essay_modules' => 'field_lunara_essay_modules', '_thumbnail_id' => '900', 'journal_dek' => 'Owned by another plugin' ),
	$after,
	'Emptying the essay deletes every module value and reference, keeps the empty parent row, and touches nothing else.'
);

// A post that never had an essay stores nothing when its empty box is saved.
$GLOBALS['lunara_box_test']['post_types'][1073] = 'post';
$form = lunara_essay_form( 1073 );
lunara_essay_save( 1073, $form );
lunara_box_same( array(), lunara_box_writes(), 'An empty box on a post with no essay writes nothing.' );
lunara_box_same( array(), lunara_essay_meta( 1073 ), 'A post with no essay gains no rows.' );

// 8b. Older data that today's rules would refuse. Journal 76 has a video
// address with no scheme, prose and a caption the text cleaner would change,
// and a module with nothing in it. The user here may not post unfiltered
// HTML, so every new value would be cleaned.
$GLOBALS['lunara_box_test']['post_types'][76]            = 'journal';
$GLOBALS['lunara_box_test']['caps']['unfiltered_html']   = false;
$GLOBALS['lunara_box_test']['meta'][76]                  = array(
	'essay_modules'               => array( 'prose', 'video_spread', 'prose', 'pullquote', 'prose' ),
	'essay_modules_0_text'        => "\nFast & loose <3 <script>stored()</script>",
	'essay_modules_1_video'       => 'youtu.be/dQw4w9WgXcQ',
	'essay_modules_1_note'        => '',
	'essay_modules_2_text'        => '',
	'essay_modules_3_quote'       => "Runs < 90 minutes, a 50%deal.\nSecond line. ",
	'essay_modules_3_attribution' => 'Tom  &amp; Jerry',
	'essay_modules_4_text'        => 'Last passage.',
);
$form   = lunara_essay_form( 76 );
$before = lunara_essay_meta( 76 );
lunara_box_same( 'youtu.be/dQw4w9WgXcQ', $form['lunara_essay_modules'][1]['video'], 'A stored address with no scheme is shown, not blanked.' );
lunara_essay_save( 76, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched essay with older data writes nothing.' );
lunara_box_same( $before, lunara_essay_meta( 76 ), 'An untouched essay with older data keeps every module, in place.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_essay_notice_76_7'] ), 'An untouched essay leaves no notice.' );

// Editing the last passage writes that passage. The modules before it keep
// their stored text, and the video module is not dropped.
$form                                    = lunara_essay_form( 76 );
$form['lunara_essay_modules'][4]['text'] = 'Last passage, edited.';
lunara_essay_save( 76, $form );
$after = lunara_essay_stored_shape( 76 );
lunara_box_same( array( 'prose', 'video_spread', 'pullquote', 'prose' ), array_column( $after, 'layout' ), 'An edit keeps the video module. Only the module that was already empty is dropped.' );
lunara_box_same( "\nFast & loose <3 <script>stored()</script>", $after[0]['text'], 'Stored prose beside the edit keeps its stored text.' );
lunara_box_same( 'youtu.be/dQw4w9WgXcQ', $after[1]['video'], 'The stored address with no scheme is still there.' );
lunara_box_same( "Runs < 90 minutes, a 50%deal.\nSecond line. ", $after[2]['quote'], 'A stored quote beside the edit keeps its text and line breaks.' );
lunara_box_same( 'Tom  &amp; Jerry', $after[2]['attribution'], 'A stored attribution beside the edit keeps its text.' );
lunara_box_same( 'Last passage, edited.', $after[3]['text'], 'The edited passage is stored.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_essay_notice_76_7'] ), 'A clean edit leaves no notice.' );

// A newly typed address with no scheme is not saved, and the editor is told.
$form                                     = lunara_essay_form( 76 );
$form['lunara_essay_modules'][1]['video'] = 'vimeo.com/123';
$form['lunara_essay_modules'][1]['note']  = 'A note keeps the module.';
$form['lunara_essay_modules']['n9']       = array( 'layout' => 'prose', 'text' => 'New <script>typed()</script>passage.' );
lunara_essay_save( 76, $form );
$after = lunara_essay_stored_shape( 76 );
lunara_box_same( '', $after[1]['video'], 'A typed address with no scheme is not stored.' );
lunara_box_same( 'A note keeps the module.', $after[1]['note'], 'The rest of that module is stored.' );
lunara_box_same( 'New passage.', $after[4]['text'], 'New prose is still filtered for this user.' );
lunara_box_same( "\nFast & loose <3 <script>stored()</script>", $after[0]['text'], 'Stored prose is not filtered again by another edit.' );
$notice = $GLOBALS['lunara_box_test']['transients']['lunara_essay_notice_76_7'] ?? array();
lunara_box_same( 1, count( $notice ), 'The refused address leaves one message.' );
lunara_box_true( false !== strpos( (string) ( $notice[0] ?? '' ), 'https://' ), 'The message says what an address must start with.' );

// The notice is shown once, on the edit screen of that post type.
$GLOBALS['lunara_box_test']['screen'] = (object) array( 'post_type' => 'movie', 'base' => 'post' );
$_GET                                 = array( 'post' => '76' );
lunara_box_same( '', lunara_box_render( function () { Lunara_Essays::render_notice(); }, null ), 'Another edit screen does not show the essay notice.' );
$GLOBALS['lunara_box_test']['screen'] = (object) array( 'post_type' => 'journal', 'base' => 'post' );
$notice_html                          = lunara_box_render( function () { Lunara_Essays::render_notice(); }, null );
lunara_box_same( 1, ( new DOMXPath( lunara_box_dom( $notice_html ) ) )->query( '//li' )->length, 'The edit screen lists the refused address.' );
lunara_box_same( '', lunara_box_render( function () { Lunara_Essays::render_notice(); }, null ), 'The notice is shown once.' );
$_GET = array();

// A write that does not read back is reported to the editor.
$form                                    = lunara_essay_form( 76 );
$form['lunara_essay_modules'][0]['text'] = 'This write fails.';
$GLOBALS['lunara_box_test']['fail_key']  = 'essay_modules_0_text';
lunara_essay_save( 76, $form );
$GLOBALS['lunara_box_test']['fail_key'] = '';
$notice                                 = $GLOBALS['lunara_box_test']['transients']['lunara_essay_notice_76_7'] ?? array();
lunara_box_same( 1, count( $notice ), 'A failed essay write leaves one message.' );
lunara_box_true( false !== strpos( (string) ( $notice[0] ?? '' ), 'could not be saved' ), 'The message says the essay could not be saved.' );
unset( $GLOBALS['lunara_box_test']['transients']['lunara_essay_notice_76_7'] );
$GLOBALS['lunara_box_test']['caps'] = array();

// 9. Assets load only on the three edit screens.
function lunara_essay_enqueued( $hook, $post_type ) {
	$GLOBALS['lunara_box_test']['enqueued'] = array();
	$GLOBALS['lunara_box_test']['screen']   = (object) array( 'post_type' => $post_type, 'base' => 'post' );
	Lunara_Essays::enqueue_assets( $hook );
	return array_column( $GLOBALS['lunara_box_test']['enqueued'], 0 );
}
foreach ( array( 'journal', 'post', 'review' ) as $post_type ) {
	lunara_box_same( array( 'media', 'style', 'script', 'data' ), lunara_essay_enqueued( 'post.php', $post_type ), "The {$post_type} edit screen loads the Media Library, the stylesheet and the script." );
}
lunara_box_same( array(), lunara_essay_enqueued( 'post.php', 'page' ), 'Another edit screen loads nothing.' );
lunara_box_same( array(), lunara_essay_enqueued( 'edit.php', 'journal' ), 'The Journal list loads nothing.' );

// On the public site the class registers no hook at all. The reader still works.
$GLOBALS['lunara_box_test']['actions']  = array();
$GLOBALS['lunara_box_test']['is_admin'] = false;
Lunara_Essays::init();
lunara_box_same( array(), $GLOBALS['lunara_box_test']['actions'], 'A public request registers no editor hook.' );
lunara_box_same( 4, count( Lunara_Essays::get_modules( 71 ) ), 'A public request still reads the essay.' );

// 10. An autosave changes nothing. Checked last: the constant cannot be removed.
define( 'DOING_AUTOSAVE', true );
$form                         = lunara_essay_form( 71 );
$form['lunara_essay_modules'] = array( array( 'layout' => 'prose', 'text' => 'Autosaved' ) );
$before                       = lunara_essay_meta( 71 );
lunara_essay_save( 71, $form );
lunara_box_same( array(), lunara_box_writes(), 'An autosave writes nothing.' );
lunara_box_same( $before, lunara_essay_meta( 71 ), 'An autosave leaves the essay intact.' );

echo 'Essay modules regression checks passed (' . $GLOBALS['lunara_box_test']['checks'] . " assertions).\n";
