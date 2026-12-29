<?php
/**
 * Review Image Studio contract regression.
 */

define( 'ABSPATH', __DIR__ . '/fixtures/' );

$GLOBALS['lunara_image_studio_test'] = array(
	'meta' => array(
		10 => array(
			'_lunara_imdb_title_id' => 'tt1234567',
		),
		11 => array(
			'_lunara_review_hero_banner' => 'https://example.test/legacy-hero.jpg',
		),
		20 => array(
			'imdb_title_id' => 'tt1234567',
			'backdrop_image' => 202,
		),
	),
	'post_types' => array( 10 => 'review', 11 => 'review', 20 => 'movie' ),
	'thumbnails' => array( 10 => 203, 20 => 201 ),
	'urls' => array(
		201 => 'https://lunarafilm.test/uploads/poster.jpg',
		202 => 'https://lunarafilm.test/uploads/backdrop.jpg',
		203 => 'https://lunarafilm.test/uploads/review-featured.jpg',
		204 => 'https://lunarafilm.test/uploads/custom-card.jpg',
	),
	'registered_meta' => array(),
);

function __( $text ) {
	return $text;
}

function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) );
}

function absint( $value ) {
	return abs( (int) $value );
}

function esc_url_raw( $url ) {
	return (string) $url;
}

function get_post_meta( $post_id, $key ) {
	return $GLOBALS['lunara_image_studio_test']['meta'][ $post_id ][ $key ] ?? '';
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function get_post_field( $field, $post_id ) {
	return 'post_author' === $field ? (string) ( $GLOBALS['lunara_image_studio_test']['authors'][ $post_id ] ?? 0 ) : '';
}

function get_post_type( $post_id ) {
	return $GLOBALS['lunara_image_studio_test']['post_types'][ $post_id ] ?? '';
}

// Movies whose identity matches the query, like a meta query on the two
// identity keys.
function get_posts( $args ) {
	$ids = array();
	foreach ( $GLOBALS['lunara_image_studio_test']['post_types'] as $post_id => $post_type ) {
		if ( 'movie' !== $post_type ) {
			continue;
		}
		foreach ( $args['meta_query'] ?? array() as $condition ) {
			if ( is_array( $condition ) && (string) get_post_meta( $post_id, $condition['key'] ) === (string) $condition['value'] ) {
				$ids[] = $post_id;
				break;
			}
		}
	}
	return $ids;
}

// Field-plugin tripwire. CI runs this test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';

// Match WordPress's slashing boundary instead of hiding it.
function wp_unslash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_unslash', $value ); }
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_slash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_slash', $value ); }
	return is_string( $value ) ? addslashes( $value ) : $value;
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_verify_nonce( $nonce, $action ) { return 'nonce:' . $action === $nonce; }
function wp_attachment_is_image( $attachment_id ) { return isset( $GLOBALS['lunara_image_studio_test']['urls'][ $attachment_id ] ); }
function set_post_thumbnail( $post_id, $attachment_id ) { $GLOBALS['lunara_image_studio_test']['thumbnails'][ $post_id ] = $attachment_id; return true; }
function update_post_meta( $post_id, $key, $value ) {
	if ( $key === ( $GLOBALS['lunara_image_studio_test']['fail_meta_key'] ?? '' ) ) {
		return false;
	}
	$GLOBALS['lunara_image_studio_test']['meta'][ $post_id ][ $key ] = wp_unslash( $value );
	return true;
}
function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['lunara_image_studio_test']['meta'][ $post_id ][ $key ] );
	return true;
}

/**
 * Submit the Image Studio box of one Review through its save handler.
 *
 * The form carries the ID of the Review it belongs to, as the editor form does.
 */
function lunara_image_studio_submit( $review_id, $fields, $with_nonce = true ) {
	$_POST = array_merge( array( 'post_ID' => (string) $review_id ), $fields );
	if ( $with_nonce ) {
		$_POST['lunara_review_image_studio_nonce'] = 'nonce:lunara_review_image_studio_save';
	}
	Lunara_Review_Image_Studio::save( $review_id, (object) array( 'ID' => $review_id, 'post_type' => get_post_type( $review_id ) ), true );
	$_POST = array();
}

function get_post_thumbnail_id( $post_id ) {
	return $GLOBALS['lunara_image_studio_test']['thumbnails'][ $post_id ] ?? 0;
}

function wp_get_attachment_image_url( $attachment_id ) {
	return $GLOBALS['lunara_image_studio_test']['urls'][ $attachment_id ] ?? false;
}

function register_post_meta( $post_type, $key, $args ) {
	$GLOBALS['lunara_image_studio_test']['registered_meta'][ $post_type ][ $key ] = $args;
}

function current_user_can() {
	return empty( $GLOBALS['lunara_image_studio_test']['denied'] );
}

function lunara_image_studio_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function lunara_image_studio_assert_true( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, $message . "\n" );
		exit( 1 );
	}
}

require dirname( __DIR__ ) . '/includes/class-lunara-review-image-studio.php';

$card = Lunara_Review_Image_Studio::resolve_slot( 10, 'card' );
lunara_image_studio_assert_same( 'auto', $card['mode'], 'A new Review card must default to automatic artwork.' );
lunara_image_studio_assert_same( 201, $card['attachment_id'], 'Automatic card artwork must inherit the Film Dossier poster.' );
lunara_image_studio_assert_same( 'dossier_poster', $card['source'], 'The source must identify the Film Dossier poster.' );

$hero = Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' );
lunara_image_studio_assert_same( 202, $hero['attachment_id'], 'Automatic hero artwork must inherit the Film Dossier backdrop.' );
lunara_image_studio_assert_same( 'dossier_backdrop', $hero['source'], 'The source must identify the Film Dossier backdrop.' );

// 0.13.0: a scene that somebody chose by eye for the film (Oscars Ledger 2.21.0).
final class AAT_Film_Stills {
	public static $chosen = array();
	public static function chosen( $film ) { return self::$chosen[ $film ] ?? array(); }
}
AAT_Film_Stills::$chosen['tt1234567'] = array( 'film' => 'tt1234567', 'attachment' => 0, 'url' => 'https://image.tmdb.org/t/p/original/scene.jpg', 'width' => 3840, 'height' => 2160 );
$scene = Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' );
lunara_image_studio_assert_same( array( 'auto', 0, 'https://image.tmdb.org/t/p/original/scene.jpg', 'chosen_scene', 3840, 2160 ), array( $scene['mode'], $scene['attachment_id'], $scene['url'], $scene['source'], $scene['width'], $scene['height'] ), 'The chosen scene must come before a backdrop that an import brought.' );
lunara_image_studio_assert_same( 201, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'A scene is no poster.' );
$GLOBALS['lunara_image_studio_test']['authors'][202] = 7;
lunara_image_studio_assert_same( 202, Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' )['attachment_id'], 'A backdrop that a person uploaded for the film must stay.' );
$GLOBALS['lunara_image_studio_test']['meta'][202]['_lunara_original_source_url'] = 'https://image.tmdb.org/t/p/original/poster-art.jpg';
lunara_image_studio_assert_same( 'chosen_scene', Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' )['source'], 'An import that a person started is no choice of a person.' );
unset( $GLOBALS['lunara_image_studio_test']['meta'][202]['_lunara_original_source_url'] );
unset( $GLOBALS['lunara_image_studio_test']['authors'] );
$GLOBALS['lunara_image_studio_test']['meta'][11]['_lunara_imdb_title_id'] = 'tt1234567';
lunara_image_studio_assert_same( 'https://example.test/legacy-hero.jpg', Lunara_Review_Image_Studio::resolve_slot( 11, 'hero_banner' )['url'], 'A picture that somebody chose for this Review must stay.' );
unset( $GLOBALS['lunara_image_studio_test']['meta'][11]['_lunara_imdb_title_id'] );
AAT_Film_Stills::$chosen = array();
lunara_image_studio_assert_same( 202, Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' )['attachment_id'], 'Without a chosen scene the backdrop of the Film Dossier must return.' );

$context = Lunara_Review_Image_Studio::resolve_slot( 10, 'context_shot' );
lunara_image_studio_assert_same( 'off', $context['mode'], 'Body stills must default off so Reviews never duplicate the same automatic backdrop.' );
lunara_image_studio_assert_same( '', $context['url'], 'An off slot must render no image.' );

$legacy = Lunara_Review_Image_Studio::resolve_slot( 11, 'hero_banner' );
lunara_image_studio_assert_same( 'custom', $legacy['mode'], 'Existing URL-based Review artwork must migrate behaviorally as a custom choice.' );
lunara_image_studio_assert_same( 'https://example.test/legacy-hero.jpg', $legacy['url'], 'Legacy Review artwork must remain visible.' );

$GLOBALS['lunara_image_studio_test']['meta'][11]['_lunara_review_context_shot'] = 'http://field_lunara_review_context_shot';
$GLOBALS['lunara_image_studio_test']['meta'][11]['lunara_review_context_shot'] = '';
lunara_image_studio_assert_same( 'off', Lunara_Review_Image_Studio::get_mode( 11, 'context_shot' ), 'An old ACF reference URL must not manufacture a custom body-image selection.' );
lunara_image_studio_assert_same( '', Lunara_Review_Image_Studio::resolve_slot( 11, 'context_shot' )['url'], 'An empty actual ACF image must not request the reference string as a URL.' );
$GLOBALS['lunara_image_studio_test']['meta'][11]['_lunara_review_hero_banner'] = 'field_lunara_review_hero_banner';
$GLOBALS['lunara_image_studio_test']['meta'][11]['lunara_review_hero_banner'] = 202;
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/backdrop.jpg', Lunara_Review_Image_Studio::resolve_slot( 11, 'hero_banner' )['url'], 'A real old ACF image attachment remains readable as the native hero URL.' );

$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_card'] = 'custom';
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_card_id']   = 204;
$custom = Lunara_Review_Image_Studio::resolve_slot( 10, 'card' );
lunara_image_studio_assert_same( 204, $custom['attachment_id'], 'A custom Review card must override Film Dossier artwork.' );

$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_hero_banner'] = 'off';
$off = Lunara_Review_Image_Studio::resolve_slot( 10, 'hero_banner' );
lunara_image_studio_assert_same( '', $off['url'], 'Off must suppress the hero even when the Film Dossier has a backdrop.' );

$poster_url = 'https://image.tmdb.org/t/p/original/current-poster.jpg';
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_tmdb_poster_url'] = $poster_url;
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_card'] = 'auto';
$provider = Lunara_Review_Image_Studio::resolve_slot( 10, 'card' );
lunara_image_studio_assert_same( $poster_url, $provider['url'], 'Automatic cards must prefer the canonical TMDB poster over old local, dossier, and featured artwork.' );
lunara_image_studio_assert_same( 'review_provider', $provider['source'], 'The editor must identify the canonical provider source.' );
lunara_image_studio_assert_same( 0, $provider['attachment_id'], 'A canonical poster with no local copy is a URL source.' );

// 0.8.18: when hydration sideloaded that same poster (its attachment carries the
// source URL), the resolver hands over the attachment, so the theme can cap its
// CDN candidates by the measured file instead of guessing a 2,000px source.
$GLOBALS['lunara_image_studio_test']['meta'][201]['_lunara_original_source_url'] = $poster_url;
$localized = Lunara_Review_Image_Studio::resolve_slot( 10, 'card' );
lunara_image_studio_assert_same( 201, $localized['attachment_id'], 'The Film Dossier thumbnail that was sideloaded from the canonical poster is handed over as the attachment.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/poster.jpg', $localized['url'], 'The attachment\'s own URL replaces the provider URL.' );
lunara_image_studio_assert_same( 'review_provider', $localized['source'], 'The source still names the canonical provider choice.' );
lunara_image_studio_assert_same( 'auto', $localized['mode'], 'The mode is still automatic.' );
$GLOBALS['lunara_image_studio_test']['meta'][201]['_lunara_original_source_url'] = 'https://image.tmdb.org/t/p/original/another-poster.jpg';
$GLOBALS['lunara_image_studio_test']['meta'][203]['_lunara_original_source_url'] = $poster_url;
lunara_image_studio_assert_same( 203, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'A dossier thumbnail sideloaded from another picture is skipped; the review featured image sideloaded from the poster is used.' );
unset( $GLOBALS['lunara_image_studio_test']['meta'][201]['_lunara_original_source_url'], $GLOBALS['lunara_image_studio_test']['meta'][203]['_lunara_original_source_url'] );
lunara_image_studio_assert_same( $poster_url, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['url'], 'With no sideloaded copy the canonical poster URL is the answer again.' );
$GLOBALS['lunara_image_studio_test']['meta'][204]['_lunara_original_source_url'] = $poster_url;
lunara_image_studio_assert_same( $poster_url, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['url'], 'Only the dossier thumbnail and the review featured image count as local copies (a custom-slot attachment does not).' );
unset( $GLOBALS['lunara_image_studio_test']['meta'][204]['_lunara_original_source_url'] );
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_card'] = 'custom';
lunara_image_studio_assert_same( 204, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'A canonical poster must never replace explicit custom art.' );
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_card'] = 'off';
lunara_image_studio_assert_same( '', Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['url'], 'A canonical poster must never override Off.' );
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_mode_card'] = 'auto';
foreach ( array( '', array( 'malformed' ), 'javascript:alert(1)', 'https://' ) as $invalid_url ) {
	$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_tmdb_poster_url'] = $invalid_url;
	lunara_image_studio_assert_same( 204, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'Missing or malformed provider metadata must fall back to usable artwork.' );
}
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_tmdb_poster_url'] = '';
$GLOBALS['lunara_image_studio_test']['meta'][10]['_lunara_review_image_card_id'] = 999;
lunara_image_studio_assert_same( 201, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'A deleted automatic attachment must not block the next usable source.' );
$GLOBALS['lunara_image_studio_test']['thumbnails'][20] = 999;
lunara_image_studio_assert_same( 203, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['attachment_id'], 'A deleted dossier poster must fall through to the review featured image.' );
$GLOBALS['lunara_image_studio_test']['thumbnails'][10] = 999;
$GLOBALS['lunara_image_studio_test']['meta'][20]['tmdb_poster_url'] = $poster_url;
lunara_image_studio_assert_same( $poster_url, Lunara_Review_Image_Studio::resolve_slot( 10, 'card' )['url'], 'Deleted attachments must not hide the dossier provider URL.' );

// 0.9.0: every reader of the Review identity goes through the Review metadata
// layer. Review 12 still holds an old reference string in the value row; the
// real IMDb ID sits in the unprefixed row.
$GLOBALS['lunara_image_studio_test']['post_types'][12] = 'review';
$GLOBALS['lunara_image_studio_test']['meta'][12] = array(
	'_lunara_imdb_title_id' => 'field_lunara_imdb_title_id',
	'lunara_imdb_title_id'  => 'tt1234567',
);
lunara_image_studio_assert_same( 20, Lunara_Review_Image_Studio::resolve_movie_id( 12 ), 'A Review whose identity row holds an old reference string must still find its Film Dossier.' );
lunara_image_studio_assert_same( 202, Lunara_Review_Image_Studio::resolve_slot( 12, 'hero_banner' )['attachment_id'], 'That Review must inherit the Film Dossier backdrop.' );
$GLOBALS['lunara_image_studio_test']['post_types'][13] = 'review';
$GLOBALS['lunara_image_studio_test']['meta'][13] = array( '_lunara_imdb_title_id' => 'field_lunara_imdb_title_id' );
lunara_image_studio_assert_same( 0, Lunara_Review_Image_Studio::resolve_movie_id( 13 ), 'A reference string alone is never an identity.' );

// 0.9.0: Image Studio writes with no field plugin. A custom image stores its
// mirror URL through the Review metadata writer: the value in "_key", the
// reference marker apart in "__key".
$GLOBALS['lunara_image_studio_test']['post_types'][14] = 'review';
$GLOBALS['lunara_image_studio_test']['meta'][14] = array(
	'_lunara_imdb_title_id'       => 'tt1234567',
	'_lunara_review_context_shot' => 'http://field_lunara_review_context_shot',
);
$before_unsigned = serialize( $GLOBALS['lunara_image_studio_test']['meta'] );
lunara_image_studio_submit( 14, array( 'lunara_review_image_mode' => array( 'hero_banner' => 'custom' ), 'lunara_review_image_id' => array( 'hero_banner' => '204' ) ), false );
lunara_image_studio_assert_same( $before_unsigned, serialize( $GLOBALS['lunara_image_studio_test']['meta'] ), 'A save with no Image Studio nonce must change nothing.' );

lunara_image_studio_submit(
	14,
	array(
		'lunara_review_image_mode'    => array( 'card' => 'custom', 'hero_banner' => 'custom', 'context_shot' => 'custom' ),
		'lunara_review_image_id'      => array( 'card' => '204', 'hero_banner' => '204', 'context_shot' => '202' ),
		'lunara_review_image_caption' => array( 'hero_banner' => 'A <b>caption</b>.' ),
	)
);
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/custom-card.jpg', get_post_meta( 14, '_lunara_review_hero_banner' ), 'A custom hero stores its mirror URL in the value row.' );
lunara_image_studio_assert_same( 'field_lunara_review_hero_banner', get_post_meta( 14, '__lunara_review_hero_banner' ), 'The reference marker is stored apart from the value.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/backdrop.jpg', get_post_meta( 14, '_lunara_review_context_shot' ), 'A new image replaces an old reference string in the value row.' );
lunara_image_studio_assert_same( 'A caption.', get_post_meta( 14, '_lunara_review_hero_banner_caption' ), 'The caption is stored as text.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/custom-card.jpg', get_post_meta( 14, '_lunara_review_card_image' ), 'The Card mirror is not one of the fifteen keys and keeps its plain row.' );
lunara_image_studio_assert_same( '', get_post_meta( 14, '__lunara_review_card_image' ), 'The Card mirror gets no reference marker.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/custom-card.jpg', Lunara_Review_Image_Studio::resolve_slot( 14, 'hero_banner' )['url'], 'The saved custom hero resolves.' );

// An upload can have an accented file name. Its address is stored as it is,
// and it is read back, so the mirror never goes empty behind a real picture.
$GLOBALS['lunara_image_studio_test']['urls'][205] = 'https://lunarafilm.test/uploads/2026/11/amélie-still.jpg';
lunara_image_studio_submit(
	14,
	array(
		'lunara_review_image_mode' => array( 'hero_banner' => 'custom' ),
		'lunara_review_image_id'   => array( 'hero_banner' => '205' ),
	)
);
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/2026/11/amélie-still.jpg', get_post_meta( 14, '_lunara_review_hero_banner' ), 'A custom hero with an accented file name stores its mirror URL.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/2026/11/amélie-still.jpg', Lunara_Review_Metadata::read( 14, '_lunara_review_hero_banner' ), 'A stored mirror URL with an accented file name reads back.' );
lunara_image_studio_assert_same( 205, Lunara_Review_Image_Studio::resolve_slot( 14, 'hero_banner' )['attachment_id'], 'That custom hero resolves to its attachment.' );
lunara_image_studio_submit(
	14,
	array(
		'lunara_review_image_mode' => array( 'hero_banner' => 'custom' ),
		'lunara_review_image_id'   => array( 'hero_banner' => '204' ),
	)
);

// A clear is recorded as a clear: an empty value with its marker, so an
// importer does not refill the slot.
lunara_image_studio_submit(
	14,
	array(
		'lunara_review_image_mode'  => array( 'card' => 'auto', 'hero_banner' => 'auto' ),
		'lunara_review_image_clear' => array( 'card' => '1', 'hero_banner' => '1' ),
	)
);
lunara_image_studio_assert_true( array_key_exists( '_lunara_review_hero_banner', $GLOBALS['lunara_image_studio_test']['meta'][14] ), 'A cleared hero keeps its value row.' );
lunara_image_studio_assert_same( '', get_post_meta( 14, '_lunara_review_hero_banner' ), 'A cleared hero stores an empty mirror URL.' );
lunara_image_studio_assert_same( 'field_lunara_review_hero_banner', get_post_meta( 14, '__lunara_review_hero_banner' ), 'A cleared hero keeps the marker that makes the clear explicit.' );
lunara_image_studio_assert_true( ! Lunara_Review_Metadata::is_empty( 14, '_lunara_review_hero_banner' ), 'An explicit clear is not a vacancy an importer may refill.' );
lunara_image_studio_assert_true( ! array_key_exists( '_lunara_review_image_hero_banner_id', $GLOBALS['lunara_image_studio_test']['meta'][14] ), 'A cleared hero drops its attachment.' );
lunara_image_studio_assert_true( ! array_key_exists( '_lunara_review_card_image', $GLOBALS['lunara_image_studio_test']['meta'][14] ), 'A cleared Card deletes its plain mirror row.' );
lunara_image_studio_assert_same( 'https://lunarafilm.test/uploads/backdrop.jpg', get_post_meta( 14, '_lunara_review_context_shot' ), 'A slot that was not cleared keeps its image.' );
lunara_image_studio_assert_same( 202, Lunara_Review_Image_Studio::resolve_slot( 14, 'hero_banner' )['attachment_id'], 'After a clear, Auto falls back to the Film Dossier backdrop.' );

// If the mirror URL cannot be stored, it is cleared. It never keeps pointing
// at the previous picture.
lunara_image_studio_submit( 14, array( 'lunara_review_image_mode' => array( 'visual_evidence' => 'custom' ), 'lunara_review_image_id' => array( 'visual_evidence' => '202' ) ) );
$GLOBALS['lunara_image_studio_test']['urls'][205] = 'not a web address';
lunara_image_studio_submit( 14, array( 'lunara_review_image_mode' => array( 'visual_evidence' => 'custom' ), 'lunara_review_image_id' => array( 'visual_evidence' => '205' ) ) );
lunara_image_studio_assert_same( '', get_post_meta( 14, '_lunara_review_visual_evidence' ), 'A mirror URL that fails its check must not leave the previous picture behind.' );
unset( $GLOBALS['lunara_image_studio_test']['urls'][205] );

// The Film Dossier backdrop is plain post meta, written and read back.
$GLOBALS['lunara_image_studio_test']['meta'][14]['_lunara_review_image_mode_hero_banner'] = 'custom';
$GLOBALS['lunara_image_studio_test']['meta'][14]['_lunara_review_image_hero_banner_id']   = 204;
lunara_image_studio_submit( 14, array( 'lunara_review_image_sync_dossier_backdrop' => '1' ) );
lunara_image_studio_assert_same( '204', get_post_meta( 20, 'backdrop_image' ), 'Sending the hero to the Film Dossier stores the attachment in the existing backdrop key.' );
lunara_image_studio_assert_same( 'field_lunara_movie_backdrop_image', get_post_meta( 20, '_backdrop_image' ), 'The backdrop write keeps the reference row the other writers store.' );
lunara_image_studio_assert_same( 204, Lunara_Entity_Meta::get( 20, 'backdrop_image' ), 'The native reader sees the new backdrop.' );
lunara_image_studio_assert_same( 204, Lunara_Review_Image_Studio::resolve_slot( 12, 'hero_banner' )['attachment_id'], 'Another Review of the same film now inherits that backdrop.' );
$GLOBALS['lunara_image_studio_test']['denied'] = true;
lunara_image_studio_submit( 14, array( 'lunara_review_image_mode' => array( 'hero_banner' => 'off' ) ) );
lunara_image_studio_assert_same( 'custom', get_post_meta( 14, '_lunara_review_image_mode_hero_banner' ), 'A user who cannot edit the Review must change nothing.' );
$GLOBALS['lunara_image_studio_test']['denied'] = false;

// The form belongs to one Review. When code saves another Review in the
// same request, that Review must not take the form's modes and captions.
$other_before = serialize( $GLOBALS['lunara_image_studio_test']['meta'][12] ?? array() );
$_POST        = array(
	'post_ID'                          => '14',
	'lunara_review_image_studio_nonce' => 'nonce:lunara_review_image_studio_save',
	'lunara_review_image_mode'         => array( 'hero_banner' => 'off' ),
	'lunara_review_image_caption'      => array( 'hero_banner' => 'Caption of Review 14' ),
);
Lunara_Review_Image_Studio::save( 12, (object) array( 'ID' => 12, 'post_type' => 'review' ), true );
$_POST = array();
lunara_image_studio_assert_same( $other_before, serialize( $GLOBALS['lunara_image_studio_test']['meta'][12] ?? array() ), 'A save of another Review in the same request must not take this Image Studio form.' );

Lunara_Review_Image_Studio::register_meta();
lunara_image_studio_assert_same( 10, count( $GLOBALS['lunara_image_studio_test']['registered_meta']['review'] ), 'Five slots must expose both mode and attachment ID through registered Review meta.' );

$bootstrap = file_get_contents( dirname( __DIR__ ) . '/lunara-core.php' );
$studio    = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-review-image-studio.php' );
$script    = file_get_contents( dirname( __DIR__ ) . '/assets/js/lunara-review-image-studio.js' );
$importer  = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-review-draft-import-admin.php' );
lunara_image_studio_assert_true( false !== strpos( $bootstrap, 'Lunara_Review_Image_Studio::init()' ), 'Core must initialize the Review Image Studio.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'media_sideload_image' ), 'Remote provider artwork must be localizable into the Media Library.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'set_post_thumbnail' ), 'Review and Film Dossier poster synchronization must remain explicit and supported.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'wp_schedule_single_event' ), 'Saved IMDb identities must hydrate outside the editor request.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'get_candidate_by_imdb' ), 'Identity hydration must call the provider gateway by canonical IMDb ID.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'import_draft' ), 'Identity hydration must reuse or create a draft Film Dossier.' );
lunara_image_studio_assert_true( false !== strpos( $studio, 'https://image.tmdb.org/t/p/original' ), 'Provider paths must resolve to original-size artwork before Media Library localization.' );
lunara_image_studio_assert_true( false !== strpos( $importer, 'Lunara_Review_Image_Studio::queue_review( $review_id )' ), 'Both document import and Classic parsing must explicitly queue artwork after metadata is saved.' );
lunara_image_studio_assert_true( false !== strpos( $script, 'wp.media' ), 'The Classic Editor must use the native Media Library picker.' );

echo "Review Image Studio regression checks passed.\n";
