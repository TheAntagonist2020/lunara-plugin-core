<?php
/**
 * Behavior checks for the native Film Dossier, Talent Profile and Ledger
 * Entry boxes (Lunara_Entity_Admin).
 *
 * Each case renders the real box, reads the form the way a browser would
 * submit it, changes it, and runs the real save handler.
 *
 * Run with: php tests/entity-admin-regression.php
 */

require __DIR__ . '/meta-box-fixture.php';

$GLOBALS['lunara_box_test']['post_types'] = array(
	20  => 'movie',
	24  => 'movie',
	25  => 'movie',
	26  => 'movie',
	31  => 'person',
	32  => 'person',
	33  => 'person',
	40  => 'ledger_entry',
	41  => 'ledger_entry',
	50  => 'post',
	99  => 'review',
	202 => 'attachment',
	204 => 'attachment',
	300 => 'attachment',
);
$GLOBALS['lunara_box_test']['titles']     = array(
	20 => 'Parasite',
	24 => 'Lady Bird',
	25 => 'Little Women',
	31 => 'Greta Gerwig',
	32 => 'Bong Joon Ho',
	33 => 'Saoirse Ronan',
);
$GLOBALS['lunara_box_test']['statuses']   = array( 25 => 'draft' );
$GLOBALS['lunara_box_test']['images']     = array( 202, 204 );

// Movie 20, person 31 and ledger entry 40 are stored the way the field
// plugin left them: string values, string IDs, a row count with
// parent_{i}_{sub} rows, and "_name" reference rows.
$GLOBALS['lunara_box_test']['meta'] = array(
	20 => array(
		'release_year'                    => '2019',
		'_release_year'                   => 'field_lunara_movie_release_year',
		'imdb_title_id'                   => 'tt6751668',
		'_imdb_title_id'                  => 'field_lunara_movie_imdb_title_id',
		'_lunara_entity_id'               => 'tt6751668',
		'runtime'                         => '132 min',
		'release_date'                    => '20240517',
		'genres'                          => 'Thriller, Drama',
		'directors'                       => array( '32', '31' ),
		'_directors'                      => 'field_lunara_movie_directors',
		'backdrop_image'                  => '202',
		'tmdb_backdrop_url'               => 'https://image.example.test/old.jpg',
		'where_to_watch'                  => '2',
		'_where_to_watch'                 => 'field_lunara_movie_where_to_watch',
		'where_to_watch_0_provider_name'  => 'Criterion Channel',
		'_where_to_watch_0_provider_name' => 'field_lunara_movie_wtw_provider',
		'where_to_watch_0_access_type'    => 'stream',
		'_where_to_watch_0_access_type'   => 'field_lunara_movie_wtw_access',
		'where_to_watch_0_url'            => 'https://example.test/criterion',
		'_where_to_watch_0_url'           => 'field_lunara_movie_wtw_url',
		'where_to_watch_1_provider_name'  => 'Apple TV',
		'_where_to_watch_1_provider_name' => 'field_lunara_movie_wtw_provider',
		'where_to_watch_1_access_type'    => 'rent',
		'_where_to_watch_1_access_type'   => 'field_lunara_movie_wtw_access',
		'where_to_watch_1_url'            => 'https://example.test/apple',
		'_where_to_watch_1_url'           => 'field_lunara_movie_wtw_url',
		'_thumbnail_id'                   => '501',
	),
	// Movie 24 holds integer IDs, the shape a raw writer left behind, and a
	// link to a post that no longer exists.
	24 => array(
		'directors'      => array( 31 ),
		'principal_cast' => array( 33, 999 ),
	),
	31 => array(
		'roles'          => array( 'director', 'writer' ),
		'_roles'         => 'field_lunara_person_roles',
		'tmdb_person_id' => '45400',
	),
	40 => array(
		'movie'           => '20',
		'person'          => '32',
		'category'        => 'Best Director',
		'ceremony_number' => '92',
		'ceremony_year'   => '2020',
		'won'             => '1',
	),
);

require dirname( __DIR__ ) . '/includes/class-lunara-entity-admin.php';
Lunara_Entity_Meta::register();

$subs = array( 'provider_name', 'access_type', 'url' );

/** An independent reader of the count-plus-rows shape. */
function lunara_entity_admin_row_shape( $post_id ) {
	$rows = array();
	for ( $i = 0; $i < (int) get_post_meta( $post_id, 'where_to_watch' ); $i++ ) {
		foreach ( array( 'provider_name', 'access_type', 'url' ) as $sub ) {
			$rows[ $i ][ $sub ] = get_post_meta( $post_id, 'where_to_watch_' . $i . '_' . $sub );
		}
	}
	return $rows;
}

/** Render the real box of a post and return the form a browser would send. */
function lunara_entity_admin_form( $post_id ) {
	$form            = lunara_box_form( lunara_box_render( array( 'Lunara_Entity_Admin', 'render_meta_box' ), lunara_box_post( $post_id ) ) );
	$form['post_ID'] = (string) $post_id;
	return $form;
}

/** Submit a form and run the real save handler for that post. */
function lunara_entity_admin_save( $post_id, $form ) {
	lunara_box_reset_writes();
	lunara_box_submit( $form );
	Lunara_Entity_Admin::save( $post_id, lunara_box_post( $post_id ) );
	$_POST = array();
}

function lunara_entity_admin_meta( $post_id ) {
	return $GLOBALS['lunara_box_test']['meta'][ $post_id ] ?? array();
}

/** Stored roles as text, for a message. */
function lunara_entity_admin_text( $roles ) {
	return (string) json_encode( $roles );
}

// 1. Hooks and boxes.
$GLOBALS['lunara_box_test']['translations'] = 0;
Lunara_Entity_Admin::init();
lunara_box_same( 0, $GLOBALS['lunara_box_test']['translations'], 'Hooking the boxes while plugins load translates nothing.' );
$actions = $GLOBALS['lunara_box_test']['actions'];
// WordPress adds its own Custom Fields box first, on a post type that
// supports custom fields. That box lists these keys and posts every one back
// on each save, through the registered sanitizers.
foreach ( array( 'movie', 'person', 'ledger_entry', 'post' ) as $post_type ) {
	add_meta_box( 'postcustom', 'Custom Fields', 'post_custom_meta_box', $post_type, 'normal', 'core' );
}
foreach ( array( 'movie', 'person', 'ledger_entry' ) as $post_type ) {
	lunara_box_true( isset( $actions[ 'add_meta_boxes_' . $post_type ], $actions[ 'save_post_' . $post_type ] ), "The {$post_type} box and its save handler must be hooked." );
	foreach ( $actions[ 'add_meta_boxes_' . $post_type ] as $callback ) {
		call_user_func( $callback, (object) array( 'post_type' => $post_type ) );
	}
}
foreach ( $actions['add_meta_boxes_movie'] as $callback ) {
	call_user_func( $callback, (object) array( 'post_type' => 'post' ) );
}
foreach ( array( 'movie', 'person', 'ledger_entry' ) as $post_type ) {
	lunara_box_same( array( Lunara_Entity_Admin::boxes()[ $post_type ]['id'] ), array_keys( $GLOBALS['lunara_box_test']['meta_boxes'][ $post_type ] ), "The {$post_type} screen gets exactly one box, and the Custom Fields box is gone." );
}
lunara_box_same( array( 'postcustom' ), array_keys( $GLOBALS['lunara_box_test']['meta_boxes']['post'] ), 'A screen with no entity box gets nothing and keeps its Custom Fields box.' );
$GLOBALS['lunara_box_test']['meta_boxes'] = array();
foreach ( array_keys( $actions ) as $hook ) {
	lunara_box_true( 0 !== strpos( $hook, 'acf/' ), 'No field-plugin hook may be registered: ' . $hook );
}

// 2. Film Dossier: the box shows the stored data, and an untouched save writes nothing.
$form   = lunara_entity_admin_form( 20 );
$fields = $form['lunara_entity'];
lunara_box_same( 'valid:lunara_entity_fields_save', $form['lunara_entity_fields_nonce'], 'The box carries its own nonce.' );
lunara_box_same( $form['lunara_entity'], $form['lunara_entity_copy'], 'Every Film Dossier control is printed with a hidden copy that posts the same value.' );
lunara_box_same( '1', $form['lunara_entity_copy_end'], 'The copies end with the marker that says the form is complete.' );
lunara_box_same( '2019', $fields['release_year'], 'The stored year is shown.' );
lunara_box_same( '2024-05-17', $fields['release_date'], 'A stored Ymd date is shown to the date input as Y-m-d.' );
lunara_box_same( array( '32', '31' ), $fields['directors'], 'Stored directors are ticked, in stored order.' );
lunara_box_true( ! isset( $fields['principal_cast'] ), 'An empty relationship posts nothing.' );
lunara_box_same( '202', $fields['backdrop_image'], 'The backdrop field holds the attachment ID.' );
lunara_box_same(
	array(
		array( 'provider_name' => 'Criterion Channel', 'access_type' => 'stream', 'url' => 'https://example.test/criterion' ),
		array( 'provider_name' => 'Apple TV', 'access_type' => 'rent', 'url' => 'https://example.test/apple' ),
		array( 'provider_name' => '', 'access_type' => '', 'url' => '' ),
	),
	array_values( $fields['where_to_watch'] ),
	'The table shows the stored rows and one blank row to add with.'
);

$before = lunara_entity_admin_meta( 20 );
lunara_entity_admin_save( 20, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched Film Dossier save writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 20 ), 'An untouched Film Dossier save leaves every row as it was.' );

// 3. Round trip: scalar edits, a reordered relationship, rows removed, edited and added.
$form                                   = lunara_entity_admin_form( 20 );
$form['lunara_entity']['release_year']  = '2020';
$form['lunara_entity']['runtime']       = '133 min';
$form['lunara_entity']['release_date']  = '2025-01-02';
$form['lunara_entity']['original_title'] = 'Gisaengchung \\ "L\'Été"';
$form['lunara_entity']['directors']     = array( '31', '32', '33', '20', 'x' );
$form['lunara_entity']['backdrop_image'] = '204';
$form['lunara_entity']['where_to_watch'] = array(
	'1'  => array( 'provider_name' => 'Apple TV+', 'access_type' => 'buy', 'url' => 'https://example.test/apple-plus' ),
	'n3' => array( 'provider_name' => "O'Brien \\ Co", 'access_type' => 'stream', 'url' => 'https://example.test/obrien' ),
	'2'  => array( 'provider_name' => '', 'access_type' => '', 'url' => '' ),
);
lunara_entity_admin_save( 20, $form );

lunara_box_same( '2020', get_post_meta( 20, 'release_year' ), 'An edited year is stored.' );
lunara_box_same( '133 min', get_post_meta( 20, 'runtime' ), 'Edited text is stored.' );
lunara_box_same( 'field_lunara_movie_runtime', get_post_meta( 20, '_runtime' ), 'A changed field gets the reference row the other writers store.' );
lunara_box_same( '20250102', get_post_meta( 20, 'release_date' ), 'The date input value is stored as Ymd.' );
lunara_box_same( 'Gisaengchung \\ "L\'Été"', get_post_meta( 20, 'original_title' ), 'Quotes and a backslash survive the slashing boundary.' );
lunara_box_same( array( '31', '32', '33' ), get_post_meta( 20, 'directors' ), 'Directors are stored as string IDs in the submitted order; a film and a non-ID are dropped.' );
lunara_box_same( '204', get_post_meta( 20, 'backdrop_image' ), 'A Media Library image is stored as the backdrop.' );
lunara_box_same(
	array(
		array( 'provider_name' => 'Apple TV+', 'access_type' => 'buy', 'url' => 'https://example.test/apple-plus' ),
		array( 'provider_name' => "O'Brien \\ Co", 'access_type' => 'stream', 'url' => 'https://example.test/obrien' ),
	),
	lunara_entity_admin_row_shape( 20 ),
	'An independent reader sees the removed row gone, the edited row and the added row, in form order.'
);
lunara_box_same( lunara_entity_admin_row_shape( 20 ), Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ), 'The native reader returns the same rows.' );
lunara_box_same( 'Thriller, Drama', get_post_meta( 20, 'genres' ), 'A field the editor did not change keeps its value.' );
lunara_box_true( ! in_array( array( 'update', 20, 'genres' ), lunara_box_writes(), true ), 'A field the editor did not change is not rewritten.' );
lunara_box_same( '501', get_post_meta( 20, '_thumbnail_id' ), 'Meta the box does not own is untouched.' );

// The box shows what was saved.
$fields = lunara_entity_admin_form( 20 )['lunara_entity'];
lunara_box_same( '2025-01-02', $fields['release_date'], 'The saved date is shown again.' );
lunara_box_same( array( '31', '32', '33' ), $fields['directors'], 'The saved directors are shown again.' );
lunara_box_same( "O'Brien \\ Co", array_values( $fields['where_to_watch'] )[1]['provider_name'], 'The saved provider is shown again, unescaped once.' );

// 4. Removing one row deletes that row's cells and references, and nothing else.
$form = lunara_entity_admin_form( 20 );
unset( $form['lunara_entity']['where_to_watch'][1] );
$before = lunara_entity_admin_meta( 20 );
lunara_entity_admin_save( 20, $form );
lunara_box_same( '1', get_post_meta( 20, 'where_to_watch' ), 'The count follows the shorter table.' );
$after = lunara_entity_admin_meta( 20 );
foreach ( $subs as $sub ) {
	lunara_box_true( ! array_key_exists( 'where_to_watch_1_' . $sub, $after ), "The removed row's {$sub} cell is deleted." );
	lunara_box_true( ! array_key_exists( '_where_to_watch_1_' . $sub, $after ), "The removed row's {$sub} reference is deleted." );
	unset( $before[ 'where_to_watch_1_' . $sub ], $before[ '_where_to_watch_1_' . $sub ] );
}
$before['where_to_watch'] = '1';
lunara_box_same( $before, $after, 'Removing a row changes that row and the count, and nothing else.' );

// 5. An empty table deletes the rows it owned and nothing else.
$form = lunara_entity_admin_form( 20 );
unset( $form['lunara_entity']['where_to_watch'] );
$before = lunara_entity_admin_meta( 20 );
lunara_entity_admin_save( 20, $form );
$after = lunara_entity_admin_meta( 20 );
lunara_box_same( '0', get_post_meta( 20, 'where_to_watch' ), 'An empty table stores a zero count.' );
lunara_box_same( array(), Lunara_Entity_Meta::get_rows( 20, 'where_to_watch' ), 'An empty table reads back as no rows.' );
foreach ( array_keys( $after ) as $key ) {
	lunara_box_true( 1 !== preg_match( '/^_?where_to_watch_\d+_/', $key ), 'No row cell or row reference may remain: ' . $key );
}
foreach ( $subs as $sub ) {
	unset( $before[ 'where_to_watch_0_' . $sub ], $before[ '_where_to_watch_0_' . $sub ] );
}
$before['where_to_watch'] = '0';
lunara_box_same( $before, $after, 'Emptying the table removes its own rows and touches nothing else.' );

// With no script, the one blank row is what an emptied table posts.
$GLOBALS['lunara_box_test']['meta'][26] = array(
	'where_to_watch'                 => '1',
	'where_to_watch_0_provider_name' => 'Mubi',
	'where_to_watch_0_access_type'   => 'stream',
	'where_to_watch_0_url'           => 'https://example.test/mubi',
	'genres'                         => 'Drama',
);
$form                                    = lunara_entity_admin_form( 26 );
$form['lunara_entity']['where_to_watch'] = array( array( 'provider_name' => '  ', 'access_type' => '', 'url' => '' ) );
lunara_entity_admin_save( 26, $form );
lunara_box_same(
	array( 'where_to_watch' => '0', 'genres' => 'Drama', '_where_to_watch' => 'field_lunara_movie_where_to_watch' ),
	lunara_entity_admin_meta( 26 ),
	'A table with only blank rows is an empty table.'
);

// 6. A save with no nonce, a wrong nonce, another post, a revision or no capability changes nothing.
$changed                                  = lunara_entity_admin_form( 20 );
$changed['lunara_entity']['release_year'] = '1999';
$changed['lunara_entity']['directors']    = array();
$changed['lunara_entity']['where_to_watch'] = array( array( 'provider_name' => 'Intruder', 'access_type' => 'stream', 'url' => 'https://example.test/x' ) );
$before                                   = lunara_entity_admin_meta( 20 );

$no_nonce = $changed;
unset( $no_nonce['lunara_entity_fields_nonce'] );
lunara_entity_admin_save( 20, $no_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A save with no box nonce writes nothing. A programmatic update has no form.' );
lunara_box_same( $before, lunara_entity_admin_meta( 20 ), 'A save with no box nonce leaves the data intact.' );

$bad_nonce                              = $changed;
$bad_nonce['lunara_entity_fields_nonce'] = 'valid:some_other_action';
lunara_entity_admin_save( 20, $bad_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A save with a wrong nonce writes nothing.' );

// Another Film Dossier saved by code during this request must not take the form's values.
lunara_box_reset_writes();
lunara_box_submit( $changed );
Lunara_Entity_Admin::save( 25, lunara_box_post( 25 ) );
$_POST = array();
lunara_box_same( array(), lunara_box_writes(), 'A second post saved in the same request does not take the form values.' );

$GLOBALS['lunara_box_test']['revisions'] = array( 20 );
lunara_entity_admin_save( 20, $changed );
lunara_box_same( array(), lunara_box_writes(), 'A revision save writes nothing.' );
$GLOBALS['lunara_box_test']['revisions'] = array();

$GLOBALS['lunara_box_test']['caps']['edit_post'] = false;
lunara_entity_admin_save( 20, $changed );
lunara_box_same( array(), lunara_box_writes(), 'A user who cannot edit the post writes nothing.' );
$GLOBALS['lunara_box_test']['caps'] = array();

// A Review saved with these fields in the request is not an entity.
lunara_box_reset_writes();
$review_form            = $changed;
$review_form['post_ID'] = '99';
lunara_box_submit( $review_form );
Lunara_Entity_Admin::save( 99, lunara_box_post( 99 ) );
$_POST = array();
lunara_box_same( array(), lunara_box_writes(), 'A post type without a box writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 20 ), 'None of the refused saves changed the Film Dossier.' );

// 7. A form that is not complete saves nothing. The copies and their end
// marker are the last thing the box prints, so a page that was cut short,
// or a form built without them, cannot empty a list or a table.
$before = lunara_entity_admin_meta( 20 );
$cut    = lunara_entity_admin_form( 20 );
unset( $cut['lunara_entity_copy_end'] );
$cut['lunara_entity']['runtime'] = '134 min';
unset( $cut['lunara_entity']['directors'], $cut['lunara_entity']['where_to_watch'] );
lunara_entity_admin_save( 20, $cut );
lunara_box_same( array(), lunara_box_writes(), 'A form without the end marker writes nothing.' );
$cut = lunara_entity_admin_form( 20 );
unset( $cut['lunara_entity_copy'], $cut['lunara_entity_copy_end'], $cut['lunara_entity']['directors'], $cut['lunara_entity']['where_to_watch'] );
lunara_entity_admin_save( 20, $cut );
lunara_box_same( array(), lunara_box_writes(), 'A form that ends before the copies writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 20 ), 'A form that is not complete leaves every row as it was.' );

// A field the form does not hold at all, neither control nor copy, is left alone.
$partial = lunara_entity_admin_form( 20 );
foreach ( array( 'genres', 'directors', 'where_to_watch', 'release_year' ) as $absent ) {
	unset( $partial['lunara_entity'][ $absent ], $partial['lunara_entity_copy'][ $absent ] );
}
$partial['lunara_entity']['runtime'] = '134 min';
lunara_entity_admin_save( 20, $partial );
lunara_box_same( array( array( 'update', 20, 'runtime' ), array( 'update', 20, '_runtime' ) ), lunara_box_writes(), 'Only the edited field and its reference row are written.' );
lunara_box_same( '134 min', get_post_meta( 20, 'runtime' ), 'The edited field is saved.' );
lunara_box_same( array( '31', '32', '33' ), get_post_meta( 20, 'directors' ), 'A relationship the form does not hold is not emptied.' );

// 8. A value that cannot be understood is refused, the old value stays, and the editor is told.
$form                                       = lunara_entity_admin_form( 20 );
$form['lunara_entity']['release_date']      = 'next spring';
$form['lunara_entity']['tmdb_backdrop_url'] = 'not a url';
$form['lunara_entity']['imdb_title_id']     = 'parasite';
$form['lunara_entity']['tmdb_movie_id']     = 'abc';
$form['lunara_entity']['backdrop_image']    = '300';
$form['lunara_entity']['countries']         = 'South Korea';
lunara_entity_admin_save( 20, $form );
lunara_box_same( '20250102', get_post_meta( 20, 'release_date' ), 'A date that is not a date keeps the old date.' );
lunara_box_same( 'https://image.example.test/old.jpg', get_post_meta( 20, 'tmdb_backdrop_url' ), 'Words that are not a web address keep the old URL.' );
lunara_box_same( 'tt6751668', get_post_meta( 20, 'imdb_title_id' ), 'A malformed IMDb ID keeps the old identity.' );
lunara_box_same( '204', get_post_meta( 20, 'backdrop_image' ), 'An attachment that is not an image keeps the old backdrop.' );
lunara_box_same( 'South Korea', get_post_meta( 20, 'countries' ), 'The valid fields of the same save are stored.' );
$notice = $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_20_7'] ?? array();
lunara_box_same( 5, count( $notice ), 'Each refused field leaves one message for the editor.' );

$GLOBALS['lunara_box_test']['screen'] = (object) array( 'post_type' => 'movie', 'base' => 'post' );
$_GET                                 = array( 'post' => '20' );
$notice_html                          = lunara_box_render( function () { Lunara_Entity_Admin::render_notice(); }, null );
$_GET                                 = array();
lunara_box_same( 5, ( new DOMXPath( lunara_box_dom( $notice_html ) ) )->query( '//li' )->length, 'The edit screen lists every refused field once.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_20_7'] ), 'The notice is shown once.' );

// A script address is refused the same way. In the table, a link that is
// not a web address is cleared and its row is kept.
$form                                       = lunara_entity_admin_form( 20 );
$form['lunara_entity']['tmdb_backdrop_url'] = 'javascript:alert(1)';
$form['lunara_entity']['where_to_watch']    = array(
	array( 'provider_name' => 'Words', 'access_type' => 'stream', 'url' => 'see the provider site' ),
	array( 'provider_name' => 'Script', 'access_type' => 'borrow', 'url' => 'javascript:alert(1)' ),
	array( 'provider_name' => 'Good', 'access_type' => 'buy', 'url' => 'https://example.test/good?a=1&b=2' ),
);
lunara_entity_admin_save( 20, $form );
lunara_box_same( 'https://image.example.test/old.jpg', get_post_meta( 20, 'tmdb_backdrop_url' ), 'A script address keeps the old URL.' );
lunara_box_same(
	array(
		array( 'provider_name' => 'Words', 'access_type' => 'stream', 'url' => '' ),
		array( 'provider_name' => 'Script', 'access_type' => '', 'url' => '' ),
		array( 'provider_name' => 'Good', 'access_type' => 'buy', 'url' => 'https://example.test/good?a=1&b=2' ),
	),
	lunara_entity_admin_row_shape( 20 ),
	'A row link must be a web address; an unknown access type is cleared; a good row is stored as typed.'
);
$form = lunara_entity_admin_form( 20 );
unset( $form['lunara_entity']['where_to_watch'] );
lunara_entity_admin_save( 20, $form );

// A valid identity is stored in lower case. An emptied image field clears the backdrop.
$form                                    = lunara_entity_admin_form( 20 );
$form['lunara_entity']['imdb_title_id']  = 'TT0068646';
$form['lunara_entity']['backdrop_image'] = '';
lunara_entity_admin_save( 20, $form );
lunara_box_same( 'tt0068646', get_post_meta( 20, 'imdb_title_id' ), 'A valid IMDb ID is stored in lower case.' );
lunara_box_same( '', get_post_meta( 20, 'backdrop_image' ), 'An emptied image field clears the backdrop.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_20_7'] ), 'A clean save leaves no notice.' );

// 9. Integer IDs from a raw writer are shown, and the edit screen save stores them as strings.
$form = lunara_entity_admin_form( 24 );
lunara_box_same( array( '31' ), $form['lunara_entity']['directors'], 'A relationship stored as integers is shown ticked.' );
lunara_box_same( array( '33', '999' ), $form['lunara_entity']['principal_cast'], 'A link to a missing post is still shown, so it is not lost unseen.' );
$before = lunara_entity_admin_meta( 24 );
lunara_entity_admin_save( 24, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched save of integer IDs and a missing post writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 24 ), 'The integer IDs and the link to the missing post stay as they are stored.' );

// Editing a list stores it as string IDs. A link that is already stored is
// kept, also when its post is gone. Unticking it removes it.
$form['lunara_entity']['directors']      = array( '31', '32' );
$form['lunara_entity']['principal_cast'] = array( '33', '999', '31', '20' );
lunara_entity_admin_save( 24, $form );
lunara_box_same( array( '31', '32' ), get_post_meta( 24, 'directors' ), 'An edited list is stored as string IDs.' );
lunara_box_true( false !== strpos( serialize( get_post_meta( 24, 'directors' ) ), '"31"' ), 'The saved relationship matches a quoted-ID query.' );
lunara_box_same( array( '33', '999', '31' ), get_post_meta( 24, 'principal_cast' ), 'Adding a name keeps the stored link to a missing post; a new link that is not a Talent Profile is refused.' );
$form                                    = lunara_entity_admin_form( 24 );
$form['lunara_entity']['principal_cast'] = array( '33', '31' );
lunara_entity_admin_save( 24, $form );
lunara_box_same( array( '33', '31' ), get_post_meta( 24, 'principal_cast' ), 'Unticking the missing post removes it.' );
$form = lunara_entity_admin_form( 24 );
lunara_entity_admin_save( 24, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched save after the edit writes nothing.' );

// 10. Talent Profile.
$form = lunara_entity_admin_form( 31 );
lunara_box_same( array( 'director', 'writer' ), $form['lunara_entity']['roles'], 'Stored roles are ticked.' );
lunara_box_same( '45400', $form['lunara_entity']['tmdb_person_id'], 'The stored TMDB ID is shown.' );
$before = lunara_entity_admin_meta( 31 );
lunara_entity_admin_save( 31, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched Talent Profile save writes nothing.' );

$form['lunara_entity']['roles']          = array( 'director', 'actor', 'producer' );
$form['lunara_entity']['tmdb_person_id'] = '1';
lunara_entity_admin_save( 31, $form );
lunara_box_same( array( 'director', 'actor' ), get_post_meta( 31, 'roles' ), 'Known roles are stored; an unknown one is dropped.' );
lunara_box_same( '1', get_post_meta( 31, 'tmdb_person_id' ), 'The TMDB ID is stored.' );
lunara_box_same( array( 'director', 'actor' ), lunara_entity_admin_form( 31 )['lunara_entity']['roles'], 'The saved roles are shown again.' );

$form = lunara_entity_admin_form( 31 );
unset( $form['lunara_entity']['roles'] );
lunara_entity_admin_save( 31, $form );
lunara_box_same( array(), get_post_meta( 31, 'roles' ), 'Unticking every role stores an empty list.' );

$no_nonce = lunara_entity_admin_form( 31 );
unset( $no_nonce['lunara_entity_fields_nonce'] );
$no_nonce['lunara_entity']['roles'] = array( 'craft' );
lunara_entity_admin_save( 31, $no_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A Talent Profile save with no nonce writes nothing.' );

// 11. Ledger Entry.
$form = lunara_entity_admin_form( 40 );
lunara_box_same( '20', $form['lunara_entity']['movie'], 'The stored film is the selected option.' );
lunara_box_same( '32', $form['lunara_entity']['person'], 'The stored person is the selected option.' );
lunara_box_same( '1', $form['lunara_entity']['won'], 'A stored win is ticked.' );
lunara_entity_admin_save( 40, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched Ledger Entry save writes nothing.' );

$form['lunara_entity']['movie']           = '25';
$form['lunara_entity']['person']          = '';
$form['lunara_entity']['category']        = 'Best Picture';
$form['lunara_entity']['ceremony_number'] = '96';
$form['lunara_entity']['ceremony_year']   = '2024';
unset( $form['lunara_entity']['won'] );
lunara_entity_admin_save( 40, $form );
lunara_box_same( 25, Lunara_Entity_Meta::get( 40, 'movie' ), 'The chosen film is stored.' );
lunara_box_same( '', get_post_meta( 40, 'person' ), 'Choosing no person clears the link.' );
lunara_box_same( 'Best Picture', get_post_meta( 40, 'category' ), 'The category is stored.' );
lunara_box_same( '96', get_post_meta( 40, 'ceremony_number' ), 'The ceremony number is stored.' );
lunara_box_same( '2024', get_post_meta( 40, 'ceremony_year' ), 'The ceremony year is stored.' );
lunara_box_same( '0', get_post_meta( 40, 'won' ), 'An unticked win is stored as "0".' );
$form = lunara_entity_admin_form( 40 );
lunara_box_same( '25', $form['lunara_entity']['movie'], 'The saved film is shown again.' );
lunara_box_true( ! isset( $form['lunara_entity']['won'] ), 'The saved loss is shown unticked.' );

$form['lunara_entity']['movie'] = '31';
lunara_entity_admin_save( 40, $form );
lunara_box_same( 25, Lunara_Entity_Meta::get( 40, 'movie' ), 'A film link that is not a Film Dossier is refused and the old link stays.' );
lunara_box_same( 1, count( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_40_7'] ?? array() ), 'The refused link leaves one message.' );

$no_nonce = lunara_entity_admin_form( 40 );
unset( $no_nonce['lunara_entity_fields_nonce'] );
$no_nonce['lunara_entity']['category'] = 'Overwritten';
lunara_entity_admin_save( 40, $no_nonce );
lunara_box_same( array(), lunara_box_writes(), 'A Ledger Entry save with no nonce writes nothing.' );

// A new Ledger Entry saved untouched stores no rows at all.
$form = lunara_entity_admin_form( 41 );
lunara_entity_admin_save( 41, $form );
lunara_box_same( array(), lunara_box_writes(), 'A new, untouched entry writes nothing, not even an empty flag.' );

// 11b. Older data that today's rules would refuse. An untouched save leaves
// every row as it is and tells the editor nothing, because nothing was
// edited. Film 27 has text the text cleaner would change, a backdrop whose
// attachment is gone, a link that is not a web address and table links with
// no scheme. Ledger Entry 42 links a film and a person that no longer exist.
$GLOBALS['lunara_box_test']['post_types'][27] = 'movie';
$GLOBALS['lunara_box_test']['post_types'][42] = 'ledger_entry';
$GLOBALS['lunara_box_test']['meta'][27]       = array(
	'original_title'                 => 'Léon & "Friends": 8½ <3',
	'genres'                         => 'Crime,  Drama',
	'release_year'                   => '1994',
	'backdrop_image'                 => '555',
	'tmdb_backdrop_url'              => 'image.example.test/old.jpg',
	'where_to_watch'                 => '3',
	'where_to_watch_0_provider_name' => 'Criterion Channel',
	'where_to_watch_0_access_type'   => 'stream',
	'where_to_watch_0_url'           => 'https://example.test/criterion',
	'where_to_watch_1_provider_name' => 'Apple TV',
	'where_to_watch_1_access_type'   => 'rent',
	'where_to_watch_1_url'           => '//tv.apple.com/movie/leon',
	'where_to_watch_2_provider_name' => 'Kanopy',
	'where_to_watch_2_access_type'   => 'stream',
	'where_to_watch_2_url'           => 'www.kanopy.com/leon',
);
$GLOBALS['lunara_box_test']['meta'][42]       = array(
	'movie'    => '777',
	'person'   => '888',
	'category' => 'Best  Director',
);

$form = lunara_entity_admin_form( 27 );
lunara_box_same( 'Léon & "Friends": 8½ <3', $form['lunara_entity']['original_title'], 'Stored text is shown as stored.' );
lunara_box_same( '//tv.apple.com/movie/leon', $form['lunara_entity']['where_to_watch'][1]['url'], 'A stored link with no scheme is shown, not blanked.' );
lunara_box_same( 'www.kanopy.com/leon', $form['lunara_entity']['where_to_watch'][2]['url'], 'A stored bare host link is shown, not blanked.' );
$before = lunara_entity_admin_meta( 27 );
lunara_entity_admin_save( 27, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched save of older data writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 27 ), 'An untouched save of older data leaves every row as it was.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_27_7'] ), 'An untouched save refuses nothing, so it leaves no notice.' );

$form   = lunara_entity_admin_form( 42 );
$before = lunara_entity_admin_meta( 42 );
lunara_entity_admin_save( 42, $form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched Ledger Entry with stale links writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 42 ), 'Its stale links stay for the editor to fix.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_42_7'] ), 'It leaves no notice either.' );

// Renaming one provider writes that one cell. The links beside it stay.
$form                                                       = lunara_entity_admin_form( 27 );
$form['lunara_entity']['where_to_watch'][0]['provider_name'] = 'The Criterion Channel';
lunara_entity_admin_save( 27, $form );
lunara_box_same( 'The Criterion Channel', get_post_meta( 27, 'where_to_watch_0_provider_name' ), 'The renamed provider is stored.' );
lunara_box_same( '//tv.apple.com/movie/leon', get_post_meta( 27, 'where_to_watch_1_url' ), 'Editing one row does not erase a stored link with no scheme in another row.' );
lunara_box_same( 'www.kanopy.com/leon', get_post_meta( 27, 'where_to_watch_2_url' ), 'Editing one row does not erase a stored bare host link in another row.' );
lunara_box_same( 'Léon & "Friends": 8½ <3', get_post_meta( 27, 'original_title' ), 'A text field beside the edit keeps its stored text.' );
lunara_box_same( 'Crime,  Drama', get_post_meta( 27, 'genres' ), 'Another text field beside the edit keeps its stored text.' );
lunara_box_same( '555', get_post_meta( 27, 'backdrop_image' ), 'The stale backdrop ID stays until the editor changes it.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_27_7'] ), 'A clean table edit leaves no notice.' );

// A newly typed link with no scheme is not saved, and the editor is told.
$form                                             = lunara_entity_admin_form( 27 );
$form['lunara_entity']['where_to_watch'][0]['url'] = 'www.criterion.com/leon';
lunara_entity_admin_save( 27, $form );
lunara_box_same( '', get_post_meta( 27, 'where_to_watch_0_url' ), 'A typed link with no scheme is not stored.' );
lunara_box_same( 'www.kanopy.com/leon', get_post_meta( 27, 'where_to_watch_2_url' ), 'The older link in another row is still there.' );
$notice = $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_27_7'] ?? array();
lunara_box_same( 1, count( $notice ), 'The refused link leaves one message.' );
lunara_box_true( false !== strpos( (string) ( $notice[0] ?? '' ), 'https://' ), 'The message says what a link must start with.' );

// A changed field is still checked. The stale backdrop is refused once the editor types another bad ID.
$form                                    = lunara_entity_admin_form( 27 );
$form['lunara_entity']['backdrop_image'] = '556';
lunara_entity_admin_save( 27, $form );
lunara_box_same( '555', get_post_meta( 27, 'backdrop_image' ), 'A changed backdrop that is not an image is refused and the old value stays.' );
lunara_box_same( 1, count( $GLOBALS['lunara_box_test']['transients']['lunara_entity_notice_27_7'] ?? array() ), 'The refused change leaves one message.' );

// 11c. Stored values a one-line input cannot show exactly. A literal entity
// reaches the browser decoded, and roles can be stored in another order, as
// labels, as one string or with a value the box has no tick box for. The
// control and its copy still post the same thing, so nothing is written.
$GLOBALS['lunara_box_test']['post_types'][28] = 'movie';
$GLOBALS['lunara_box_test']['post_types'][34] = 'person';
$GLOBALS['lunara_box_test']['post_types'][43] = 'ledger_entry';
$GLOBALS['lunara_box_test']['meta'][28]       = array(
	'genres'                         => 'Drama &amp; Romance',
	'content_rating'                 => 'It&#8217;s PG',
	'release_date'                   => '1962',
	'tmdb_backdrop_url'              => '//image.example.test/a.jpg',
	'where_to_watch'                 => '2',
	'where_to_watch_0_provider_name' => 'Barnes &amp; Noble',
	'where_to_watch_0_access_type'   => 'buy',
	'where_to_watch_0_url'           => 'https://example.test/bn',
	'where_to_watch_1_provider_name' => 'Library',
	'where_to_watch_1_access_type'   => 'free',
	'where_to_watch_1_url'           => 'https://example.test/library',
);
$GLOBALS['lunara_box_test']['meta'][43]       = array( 'category' => 'ART DIRECTION &amp; SET DECORATION', 'won' => '0' );
$form = lunara_entity_admin_form( 28 );
lunara_box_same( 'Drama & Romance', $form['lunara_entity']['genres'], 'A browser posts a stored entity back decoded.' );
foreach ( array( 28, 43 ) as $entity_id ) {
	$form   = lunara_entity_admin_form( $entity_id );
	$before = lunara_entity_admin_meta( $entity_id );
	lunara_entity_admin_save( $entity_id, $form );
	lunara_box_same( array(), lunara_box_writes(), "An untouched save of post {$entity_id} with stored entities writes nothing." );
	lunara_box_same( $before, lunara_entity_admin_meta( $entity_id ), "Post {$entity_id} keeps its stored entities, its odd date and its unknown access type." );
}
// Editing one cell of the table writes that cell. The cells beside it keep
// their stored text, also the one a browser posts back decoded.
$form                                                 = lunara_entity_admin_form( 28 );
$form['lunara_entity']['where_to_watch'][1]['url']    = 'https://example.test/library-two';
lunara_entity_admin_save( 28, $form );
lunara_box_same( 'https://example.test/library-two', get_post_meta( 28, 'where_to_watch_1_url' ), 'The edited link is stored.' );
lunara_box_same( 'Barnes &amp; Noble', get_post_meta( 28, 'where_to_watch_0_provider_name' ), 'A provider name with a stored entity keeps its stored text when another cell is edited.' );
lunara_box_same( 'Drama &amp; Romance', get_post_meta( 28, 'genres' ), 'A text field beside the edited table keeps its stored entity.' );
// When another writer changed the table after the form was loaded, the
// position of a cell no longer says which stored value it was. The posted
// text is then cleaned and saved as the editor saw it.
$form                                                 = lunara_entity_admin_form( 28 );
$GLOBALS['lunara_box_test']['meta'][28]['where_to_watch_0_provider_name'] = 'Changed &amp; stored later';
$form['lunara_entity']['where_to_watch'][1]['url']    = 'https://example.test/library-three';
lunara_entity_admin_save( 28, $form );
lunara_box_same( 'Barnes & Noble', get_post_meta( 28, 'where_to_watch_0_provider_name' ), 'An edited older table is saved as the editor saw it.' );
lunara_box_same( 'https://example.test/library-three', get_post_meta( 28, 'where_to_watch_1_url' ), 'The edit made in the older table is stored.' );

foreach ( array( array( 'actor', 'director' ), array( 'Director' ), array( 'director', 'producer' ), 'actor' ) as $stored_roles ) {
	$GLOBALS['lunara_box_test']['meta'][34] = array( 'roles' => $stored_roles );
	lunara_entity_admin_save( 34, lunara_entity_admin_form( 34 ) );
	lunara_box_same( array(), lunara_box_writes(), 'An untouched save leaves roles alone, however they are stored: ' . lunara_entity_admin_text( $stored_roles ) );
	lunara_box_same( $stored_roles, get_post_meta( 34, 'roles' ), 'The stored roles are unchanged: ' . lunara_entity_admin_text( $stored_roles ) );
}

// 11d. A form that was loaded before another writer changed the post. The
// graph builder, an import or a second tab stores newer values. The editor
// then updates the older form without touching the box. Nothing goes back.
$GLOBALS['lunara_box_test']['post_types'][29] = 'movie';
$GLOBALS['lunara_box_test']['meta'][29]       = array( 'directors' => array( '31' ), 'genres' => 'Drama' );
$stale_form                                   = lunara_entity_admin_form( 29 );
$GLOBALS['lunara_box_test']['meta'][29]       = array(
	'directors'                      => array( '31', '32' ),
	'principal_cast'                 => array( '33' ),
	'genres'                         => 'Drama',
	'release_year'                   => '1999',
	'runtime'                        => '110 min',
	'backdrop_image'                 => '202',
	'where_to_watch'                 => '1',
	'where_to_watch_0_provider_name' => 'Mubi',
	'where_to_watch_0_access_type'   => 'stream',
	'where_to_watch_0_url'           => 'https://example.test/mubi',
);
$newer = lunara_entity_admin_meta( 29 );
lunara_entity_admin_save( 29, $stale_form );
lunara_box_same( array(), lunara_box_writes(), 'An untouched older form writes nothing.' );
lunara_box_same( $newer, lunara_entity_admin_meta( 29 ), 'The values another writer stored after the form was loaded are all still there.' );

// One real edit in the older form writes that one field and nothing else.
$stale_form['lunara_entity']['genres'] = 'Drama, Mystery';
lunara_entity_admin_save( 29, $stale_form );
lunara_box_same( 'Drama, Mystery', get_post_meta( 29, 'genres' ), 'The field the editor changed in the older form is saved.' );
$newer['genres']  = 'Drama, Mystery';
$newer['_genres'] = get_post_meta( 29, '_genres' );
lunara_box_same( $newer, lunara_entity_admin_meta( 29 ), 'Every other field keeps the newer value.' );

// A blank row the script added, with nothing typed, is not an edit.
$stale_form                                              = lunara_entity_admin_form( 29 );
$stale_form['lunara_entity']['where_to_watch']['n5']     = array( 'provider_name' => '', 'access_type' => '', 'url' => '' );
$GLOBALS['lunara_box_test']['meta'][29]['where_to_watch_0_provider_name'] = 'Mubi UK';
lunara_entity_admin_save( 29, $stale_form );
lunara_box_same( array(), lunara_box_writes(), 'An added blank row writes nothing.' );
lunara_box_same( 'Mubi UK', get_post_meta( 29, 'where_to_watch_0_provider_name' ), 'The newer provider name is still there.' );

// The box markup parses cleanly: no stray quote and no broken attribute.
// An unknown tag (the <template> element) is the one thing this parser
// reports for valid markup, so that code is left out.
$table_html = lunara_box_render( array( 'Lunara_Entity_Admin', 'render_meta_box' ), lunara_box_post( 27 ) );
libxml_use_internal_errors( true );
libxml_clear_errors();
$table_document = new DOMDocument();
$table_document->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $table_html . '</body></html>' );
$markup_errors = array();
foreach ( libxml_get_errors() as $markup_error ) {
	if ( 801 !== (int) $markup_error->code ) {
		$markup_errors[] = trim( $markup_error->message ) . ' (line ' . $markup_error->line . ')';
	}
}
libxml_clear_errors();
lunara_box_same( array(), $markup_errors, 'The Film Dossier box markup has no parse error.' );
$table_node = ( new DOMXPath( $table_document ) )->query( '//div[@data-lunara-rows]' )->item( 0 );
lunara_box_same( (string) Lunara_Entity_Meta::MAX_ROWS, $table_node->getAttribute( 'data-max' ), 'The row limit reaches the script.' );

// 12. Assets load only on the three edit screens.
function lunara_entity_admin_enqueued( $hook, $post_type ) {
	$GLOBALS['lunara_box_test']['enqueued'] = array();
	$GLOBALS['lunara_box_test']['screen']   = (object) array( 'post_type' => $post_type, 'base' => 'post' );
	Lunara_Entity_Admin::enqueue_assets( $hook );
	return array_column( $GLOBALS['lunara_box_test']['enqueued'], 0 );
}
lunara_box_same( array( 'media', 'style', 'script', 'data' ), lunara_entity_admin_enqueued( 'post.php', 'movie' ), 'The Film Dossier screen loads the Media Library, the stylesheet and the script.' );
lunara_box_same( array( 'style', 'script', 'data' ), lunara_entity_admin_enqueued( 'post-new.php', 'person' ), 'The Talent Profile screen loads the stylesheet and the script.' );
lunara_box_same( array( 'style', 'script', 'data' ), lunara_entity_admin_enqueued( 'post.php', 'ledger_entry' ), 'The Ledger Entry screen loads the stylesheet and the script.' );
lunara_box_same( array(), lunara_entity_admin_enqueued( 'post.php', 'page' ), 'Another edit screen loads nothing.' );
lunara_box_same( array(), lunara_entity_admin_enqueued( 'edit.php', 'movie' ), 'The Film Dossier list loads nothing.' );
lunara_box_same( array(), lunara_entity_admin_enqueued( 'index.php', '' ), 'The dashboard loads nothing.' );
foreach ( array( 'assets/js/lunara-meta-fields.js', 'assets/css/lunara-meta-fields.css' ) as $asset ) {
	lunara_box_true( is_file( LUNARA_CORE_DIR . $asset ), 'The enqueued file must ship: ' . $asset );
}

// 13. The picker search needs its nonce and the right to edit the post. It only reads.
function lunara_entity_admin_search( $post ) {
	$GLOBALS['lunara_box_test']['json']    = array();
	$GLOBALS['lunara_box_test']['queries'] = array();
	lunara_box_reset_writes();
	$_POST = $post;
	Lunara_Entity_Admin::ajax_post_search();
	$_POST = array();
	return $GLOBALS['lunara_box_test']['json'][0] ?? array();
}
$GLOBALS['lunara_box_test']['found'] = array( 31, 20, 33 );
$request                             = array( 'nonce' => 'valid:lunara_entity_post_search', 'post_id' => '20', 'post_type' => 'person', 'term' => 'gre' );
$answer                              = lunara_entity_admin_search( $request );
lunara_box_same( 'success', $answer[0], 'A valid search succeeds.' );
lunara_box_same( array( 31, 33 ), array_column( $answer[1]['posts'], 'id' ), 'Only posts of the asked type are offered.' );
lunara_box_same( 'Greta Gerwig', $answer[1]['posts'][0]['label'], 'A result carries a readable label.' );
lunara_box_same( 'person', $GLOBALS['lunara_box_test']['queries'][0]['post_type'], 'The search is limited to the asked post type.' );
lunara_box_same( 'gre', $GLOBALS['lunara_box_test']['queries'][0]['s'], 'A name is a title search.' );
lunara_box_same( array(), lunara_box_writes(), 'A search writes nothing.' );

$GLOBALS['lunara_box_test']['found'] = array( 25 );
$answer                              = lunara_entity_admin_search( array( 'nonce' => 'valid:lunara_entity_post_search', 'post_id' => '40', 'post_type' => 'movie', 'term' => 'TT3281548' ) );
lunara_box_same( 'Little Women - Draft', $answer[1]['posts'][0]['label'], 'A draft Film Dossier is offered and marked as a draft.' );
lunara_box_true( ! isset( $GLOBALS['lunara_box_test']['queries'][0]['s'] ), 'An IMDb ID is an identity lookup, not a title search.' );
lunara_box_same( array( 'tt3281548', 'tt3281548' ), array_column( array_filter( $GLOBALS['lunara_box_test']['queries'][0]['meta_query'], 'is_array' ), 'value' ), 'The identity lookup uses the lower-case IMDb ID on both identity keys.' );

lunara_box_same( array(), lunara_entity_admin_search( array( 'nonce' => 'valid:lunara_entity_post_search', 'post_id' => '20', 'post_type' => 'person', 'term' => 'g' ) )[1]['posts'], 'A one-letter search returns nothing.' );
lunara_box_same( array(), $GLOBALS['lunara_box_test']['queries'], 'A one-letter search runs no query.' );

$GLOBALS['lunara_box_test']['caps']['edit_post'] = false;
$answer                                          = lunara_entity_admin_search( $request );
lunara_box_same( array( 'error', 403 ), array( $answer[0], $answer[2] ), 'A user who cannot edit the post gets no results.' );
$GLOBALS['lunara_box_test']['caps'] = array();
$answer                             = lunara_entity_admin_search( array_merge( $request, array( 'post_type' => 'page' ) ) );
lunara_box_same( array( 'error', 403 ), array( $answer[0], $answer[2] ), 'Only Film Dossiers and Talent Profiles can be searched.' );
$answer = lunara_entity_admin_search( array_merge( $request, array( 'post_id' => '99' ) ) );
lunara_box_same( array( 'error', 403 ), array( $answer[0], $answer[2] ), 'The search only answers from an entity edit screen.' );
$refused = false;
try {
	lunara_entity_admin_search( array_merge( $request, array( 'nonce' => 'stale' ) ) );
} catch ( RuntimeException $error ) {
	$refused = true;
}
$_POST = array();
lunara_box_true( $refused, 'A search with a bad nonce is refused before anything runs.' );

// A legacy table above the form limit stays readable and cannot be truncated.
$large_movie = 119;
$legacy_count = Lunara_Entity_Meta::MAX_ROWS + 2;
$GLOBALS['lunara_box_test']['post_types'][ $large_movie ] = 'movie';
$legacy = array( 'where_to_watch' => (string) $legacy_count );
for ( $index = $legacy_count - 1; $index >= 0; $index-- ) {
	$legacy[ 'where_to_watch_' . $index . '_provider_name' ] = 'Provider ' . $index;
	$legacy[ '_where_to_watch_' . $index . '_provider_name' ] = 'field_lunara_movie_wtw_provider';
}
$GLOBALS['lunara_box_test']['meta'][ $large_movie ] = $legacy;
$legacy_rows = Lunara_Entity_Meta::get_rows( $large_movie, 'where_to_watch' );
lunara_box_same( $legacy_count, count( $legacy_rows ), 'The historical table is readable beyond the editor row limit.' );
lunara_box_same( 'Provider ' . ( $legacy_count - 1 ), $legacy_rows[ $legacy_count - 1 ]['provider_name'], 'The last legacy row is preserved in order.' );
$large_form = lunara_entity_admin_form( $large_movie );
lunara_box_true( ! isset( $large_form['lunara_entity']['where_to_watch'] ), 'The form may not submit an incomplete legacy table.' );
$large_form['lunara_entity']['where_to_watch'] = array( array( 'provider_name' => 'A truncated form' ) );
lunara_entity_admin_save( $large_movie, $large_form );
lunara_box_same( $legacy, lunara_entity_admin_meta( $large_movie ), 'A stale form cannot replace the historical table or delete field references.' );
lunara_box_true( ! Lunara_Entity_Meta::set_rows( $large_movie, 'where_to_watch', array() ), 'An explicit row writer also refuses to drop a legacy tail.' );
lunara_box_same( $legacy, lunara_entity_admin_meta( $large_movie ), 'The rejected writer left the original count, values and references intact.' );

// 14. An autosave changes nothing. Checked last: the constant cannot be removed.
define( 'DOING_AUTOSAVE', true );
$before = lunara_entity_admin_meta( 20 );
lunara_entity_admin_save( 20, $changed );
lunara_box_same( array(), lunara_box_writes(), 'An autosave writes nothing.' );
lunara_box_same( $before, lunara_entity_admin_meta( 20 ), 'An autosave leaves the data intact.' );

echo 'Entity admin regression checks passed (' . $GLOBALS['lunara_box_test']['checks'] . " assertions).\n";
