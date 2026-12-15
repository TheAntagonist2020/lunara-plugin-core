<?php
/**
 * Behavior checks for the fifteen Review scalar keys (Lunara_Review_Metadata).
 *
 * Some Reviews still hold an old reference string ("field_lunara_year") in
 * the value row. Nothing is repaired in bulk: read() resolves such a row when
 * it is read. These checks use the real reader, the real writer and the real
 * native save methods, across the WordPress slashing boundary.
 *
 * No field plugin is loaded. The tripwire functions throw if runtime code
 * calls one.
 *
 * Run with: php tests/review-metadata-regression.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$storage = array(); $storage_hooks = array(); $storage_writes = array(); $storage_can_edit = true; $storage_checks = 0;
require __DIR__ . '/field-plugin-tripwire-fixture.php';
function __( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['storage_hooks'][] = $hook; }
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['storage_hooks'][] = $hook; }
function get_post_type( $post_id ) { return 20 === (int) $post_id ? 'movie' : 'review'; }
function get_post_meta( $post_id, $key, $single = true ) { return $GLOBALS['storage'][ $post_id ][ $key ] ?? ''; }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
function update_post_meta( $post_id, $key, $value ) { $value = wp_unslash( $value ); $GLOBALS['storage_writes'][] = array( $post_id, $key, $value ); if ( ( $GLOBALS['storage_fail_key'] ?? '' ) === $key ) { return false; } $GLOBALS['storage'][ $post_id ][ $key ] = $value; return true; }
function delete_post_meta( $post_id, $key ) { $exists = array_key_exists( $key, $GLOBALS['storage'][ $post_id ] ?? array() ); $GLOBALS['storage_writes'][] = array( $post_id, $key, null ); unset( $GLOBALS['storage'][ $post_id ][ $key ] ); return $exists; }
function sanitize_text_field( $value ) { return is_scalar( $value ) ? trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ) : ''; }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function esc_url_raw( $value ) { return is_string( $value ) && preg_match( '#^https?://#', $value ) ? $value : ''; }
function wp_get_attachment_image_url( $id, $size ) { return 101 === (int) $id ? 'https://example.test/selected-art.jpg' : false; }
function wp_attachment_is_image( $id ) { return 101 === (int) $id; }
function current_user_can( $cap, $post_id ) { return $GLOBALS['storage_can_edit']; }
function wp_verify_nonce( $nonce, $action ) { return 'valid:' . $action === $nonce; }
function storage_assert( $ok, $message ) { ++$GLOBALS['storage_checks']; if ( ! $ok ) { throw new RuntimeException( $message ); } }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
require dirname( __DIR__ ) . '/includes/class-lunara-review-metadata.php';
require dirname( __DIR__ ) . '/includes/class-lunara-form-copy.php';

/**
 * The Review Controls form with its hidden copies, as the editor posts it.
 *
 * @param array<string,string> $shown  What the four inputs showed when the page loaded.
 * @param array<string,string> $edited Inputs the editor changed.
 */
function storage_review_form( $shown, $edited = array() ) {
    $shown = array_merge( array( 'lunara_score' => '', 'lunara_year' => '', 'lunara_imdb_title_id' => '', 'lunara_where' => '' ), $shown );
    return wp_slash( array_merge( array( 'post_ID' => 7, 'lunara_debrief_nonce' => 'valid:lunara_debrief_nonce', Lunara_Form_Copy::REVIEW_CONTROLS => $shown, Lunara_Form_Copy::REVIEW_CONTROLS . '_end' => '1' ), $shown, $edited ) );
}

$fields = Lunara_Review_Metadata::fields();
storage_assert( 15 === count( $fields ), 'Exactly the fifteen confirmed scalar keys are mapped.' );
storage_assert( array() === $storage_hooks, 'Loading the storage class registers no hook at all.' );
storage_assert( ! method_exists( 'Lunara_Review_Metadata', 'init' ), 'The storage class has nothing to boot.' );

// 1. Read-time repair, for every one of the fifteen keys. A Review whose value
// row still holds the old reference string reads its real value from the
// unprefixed row. Nothing is written.
$samples = array( 'number' => '2026', 'text' => 'Saved text', 'textarea' => 'Theatrical', 'url' => 'https://example.test/still.jpg' );
foreach ( $fields as $field_key => $definition ) {
    $sample = $samples[ $definition['type'] ];
    $storage[9] = array( $definition['meta'] => $field_key, $definition['name'] => $sample );
    $before = $storage; $before_writes = $storage_writes;
    storage_assert( $sample === Lunara_Review_Metadata::read( 9, $definition['meta'] ), 'An old reference string reads the real saved value: ' . $definition['meta'] );
    storage_assert( ! Lunara_Review_Metadata::is_empty( 9, $definition['meta'] ), 'A value behind an old reference is not an import vacancy: ' . $definition['meta'] );
    $storage[9] = array( $definition['meta'] => $field_key );
    storage_assert( '' === Lunara_Review_Metadata::read( 9, $definition['meta'] ), 'An old reference with no saved value reads as empty, never as the reference: ' . $definition['meta'] );
    $storage[9] = array( $definition['meta'] => $field_key, $definition['name'] => $field_key );
    storage_assert( '' === Lunara_Review_Metadata::read( 9, $definition['meta'] ), 'A reference in both rows reads as empty: ' . $definition['meta'] );
    if ( 'url' === $definition['type'] ) {
        $storage[9] = array( $definition['meta'] => 'http://' . $field_key, $definition['name'] => '101' );
        storage_assert( 'https://example.test/selected-art.jpg' === Lunara_Review_Metadata::read( 9, $definition['meta'] ), 'The URL-wrapped reference reads the old image attachment as its URL: ' . $definition['meta'] );
    }
    $storage[9] = array( $definition['meta'] => $sample );
    storage_assert( $sample === Lunara_Review_Metadata::read( 9, $definition['meta'] ), 'A healthy row reads as stored: ' . $definition['meta'] );
    storage_assert( $before_writes === $storage_writes, 'Reading never writes: ' . $definition['meta'] );
}
unset( $storage[9] );

$storage[7] = array( '_lunara_year' => 'field_lunara_year', 'lunara_year' => '2026', '_lunara_where' => 'field_lunara_where', 'lunara_where' => array( 'title' => 'Theatrical', 'url' => 'https://example.test/showtimes', 'target' => '_blank' ), '_lunara_review_hero_banner' => 'http://field_lunara_review_hero_banner', 'lunara_review_hero_banner' => '101' );
$before = $storage; $before_writes = $storage_writes;
storage_assert( '2026' === Lunara_Review_Metadata::read( 7, '_lunara_year' ), 'An exact old reference reads its actual saved scalar.' );
storage_assert( 'Theatrical | https://example.test/showtimes' === Lunara_Review_Metadata::read( 7, '_lunara_where' ), 'An old link array preserves its label and URL as native viewing text.' );
storage_assert( 'https://example.test/selected-art.jpg' === Lunara_Review_Metadata::read( 7, '_lunara_review_hero_banner' ), 'The known sanitized image-reference wrapper reads the old image attachment as a URL.' );
storage_assert( '' === Lunara_Review_Metadata::read( 7, '_lunara_score' ), 'A key that was never saved reads as empty.' );
storage_assert( 'plain' === ( ( $storage[7]['_other'] = 'plain' ) ? Lunara_Review_Metadata::read( 7, '_other' ) : '' ), 'A key outside the fifteen reads as a plain string.' );
unset( $storage[7]['_other'] );
storage_assert( $before === $storage && $before_writes === $storage_writes, 'Metadata reads and conversions never write.' );

// 2. The writer stores the value and a separate marker row, and reads both back.
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_year', '2027' ), 'A write over an old reference succeeds.' );
storage_assert( '2027' === $storage[7]['_lunara_year'] && 'field_lunara_year' === $storage[7]['__lunara_year'] && '2026' === $storage[7]['lunara_year'], 'The value and its marker occupy separate rows; the old unprefixed value is untouched.' );
storage_assert( '2027' === Lunara_Review_Metadata::read( 7, '_lunara_year' ), 'A read after the write returns the new value, not the old unprefixed one.' );
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_score', '0' ) && '0' === $storage[7]['_lunara_score'], 'Numeric zero remains a real saved value.' );
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_where', array( 'title' => 'Rent', 'url' => 'https://example.test/rent' ) ), 'The writer accepts the old link shape.' );
storage_assert( 'Rent | https://example.test/rent' === $storage[7]['_lunara_where'], 'The old link shape is converted before it is stored.' );
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_review_hero_banner', 101 ), 'The writer accepts a verified image attachment.' );
storage_assert( 'https://example.test/selected-art.jpg' === $storage[7]['_lunara_review_hero_banner'], 'An image attachment is stored as its URL.' );
// A web address with a non-ASCII character, such as an accented file name.
$accented = 'https://example.test/uploads/2026/11/amélie-still.jpg';
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_review_context_shot', $accented ) && $accented === $storage[7]['_lunara_review_context_shot'], 'An image URL with an accented file name is stored with its own bytes.' );
storage_assert( $accented === Lunara_Review_Metadata::read( 7, '_lunara_review_context_shot' ), 'A stored image URL with an accented file name reads back, not as empty.' );
storage_assert( ! Lunara_Review_Metadata::is_empty( 7, '_lunara_review_context_shot' ), 'Such a URL is a real value, not an import vacancy.' );
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_where', array( 'title' => 'Cinéma', 'url' => 'https://example.test/séances' ) ) && 'Cinéma | https://example.test/séances' === $storage[7]['_lunara_where'], 'The old link shape accepts an accented address too.' );
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_review_context_shot', 'https://exa mple.test/a b.jpg' ), 'An address that is still not valid is refused.' );
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_where', array( 'title' => 'Rent', 'url' => 'https://example.test/rent' ) ), 'The link field is set back for the checks below.' );
unset( $storage[7]['_lunara_review_context_shot'], $storage[7]['__lunara_review_context_shot'] );
$before = $storage;
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_where', array( 'nested' => array( 'bad' ) ) ) && $before === $storage, 'A malformed link value is rejected without replacing a valid saved value.' );
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_review_hero_banner', 999 ) && $before === $storage, 'A missing or non-image attachment does not erase selected artwork.' );
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_year', 'field_lunara_year' ) && $before === $storage, 'A reference string cannot be stored as its own value.' );
storage_assert( false === Lunara_Review_Metadata::write( 20, '_lunara_year', '2028' ) && ! isset( $storage[20] ), 'A post that is not a Review is refused.' );
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_unknown', 'value' ) && $before === $storage, 'A key outside the fifteen is refused.' );
$storage_fail_key = '_lunara_year';
storage_assert( false === Lunara_Review_Metadata::write( 7, '_lunara_year', '2040' ), 'A write that does not read back reports failure.' );
$storage_fail_key = '';

// Execute the real native save method, not a rewritten save loop.
$tokens = token_get_all( file_get_contents( dirname( __DIR__ ) . '/lunara-core.php' ) );
foreach ( $tokens as $i => $token ) {
    if ( ! is_array( $token ) || T_FUNCTION !== $token[0] ) { continue; }
    $j = $i + 1; while ( isset( $tokens[$j] ) && ( ! is_array( $tokens[$j] ) || T_STRING !== $tokens[$j][0] ) ) { ++$j; }
    if ( 'save_debrief_meta' !== ( $tokens[$j][1] ?? '' ) ) { continue; }
    $code = ''; $depth = 0; $opened = false;
    for ( $k = $i; $k < count( $tokens ); ++$k ) {
        $part = is_array( $tokens[$k] ) ? $tokens[$k][1] : $tokens[$k];
        $code .= $k === $j ? 'storage_native_save' : $part;
        if ( ! is_array( $tokens[$k] ) && '{' === $part ) { ++$depth; $opened = true; }
        elseif ( ! is_array( $tokens[$k] ) && '}' === $part && 0 === --$depth && $opened ) { eval( $code ); break 2; }
    }
}
// The box showed the stored year and the editor emptied it.
$_POST = storage_review_form( array( 'lunara_year' => Lunara_Review_Metadata::read( 7, '_lunara_year' ) ), array( 'lunara_year' => '' ) );
storage_assert( '' !== $_POST[ Lunara_Form_Copy::REVIEW_CONTROLS ]['lunara_year'], 'The box showed a year before the editor emptied it.' );
$before_clear = $storage;
storage_native_save( 7 );
$_POST = array();
storage_assert( '' === $storage[7]['_lunara_year'] && 'field_lunara_year' === $storage[7]['__lunara_year'], 'The real native clear records a separate marker row.' );
unset( $before_clear[7]['_lunara_year'], $before_clear[7]['__lunara_year'] );
$after_clear = $storage;
unset( $after_clear[7]['_lunara_year'], $after_clear[7]['__lunara_year'] );
storage_assert( $before_clear === $after_clear, 'Clearing the year writes the year and nothing else: the untouched inputs are not written.' );

// An input that comes back as its hidden copy did was not edited. Nothing is
// written and no clear is recorded, also when the form is older than the
// stored value: Review Intake filled the fields after the page was loaded.
$storage[11] = array();
$_POST = storage_review_form( array() );
$_POST['post_ID'] = 11;
storage_native_save( 11 );
storage_assert( array() === $storage[11], 'Empty inputs over empty fields write nothing, so no field is recorded as cleared on purpose.' );
foreach ( array( '_lunara_score' => '4.5', '_lunara_year' => '2014', '_lunara_imdb_title_id' => 'tt2582802', '_lunara_where' => 'Rent/buy (Apple TV)' ) as $filled_key => $filled_value ) {
    storage_assert( Lunara_Review_Metadata::is_empty( 11, $filled_key ) && Lunara_Review_Metadata::write( 11, $filled_key, $filled_value ), 'An importer may still fill the field: ' . $filled_key );
}
$filled = $storage[11];
storage_native_save( 11 );
storage_assert( $filled === $storage[11], 'The same older form posted again does not clear what an importer filled after the page was loaded.' );
$_POST['lunara_where'] = 'Typed in the older form';
storage_native_save( 11 );
$filled['_lunara_where'] = 'Typed in the older form';
storage_assert( $filled === $storage[11], 'An input the editor did change in the older form is saved, and only that one.' );
// A form without the copies is not complete. Its four fields are left alone.
unset( $_POST[ Lunara_Form_Copy::REVIEW_CONTROLS . '_end' ] );
$_POST['lunara_score'] = '1';
storage_native_save( 11 );
storage_assert( $filled === $storage[11], 'A form that arrives without the hidden copies changes none of the four fields.' );
// Another Review saved by code during the request does not take the form.
$_POST = storage_review_form( array(), array( 'lunara_score' => '3', 'lunara_year' => '2001' ) );
storage_native_save( 11 );
$_POST = array();
storage_assert( $filled === $storage[11], 'A Review that is not the one in the form takes nothing from it.' );
unset( $storage[11] );
storage_assert( '' === Lunara_Review_Metadata::read( 7, '_lunara_year' ), 'An explicit clear is not refilled from the old unprefixed value.' );
storage_assert( ! Lunara_Review_Metadata::is_empty( 7, '_lunara_year' ), 'A later unrelated importer sees the native clear as intentional rather than a vacancy.' );
$storage[8] = array( '_lunara_year' => 'field_lunara_year', 'lunara_year' => '' );
storage_assert( Lunara_Review_Metadata::is_empty( 8, '_lunara_year' ), 'An old reference with an empty value remains a genuine import vacancy.' );
$storage[8]['lunara_year'] = array( 'malformed' );
storage_assert( ! Lunara_Review_Metadata::is_empty( 8, '_lunara_year' ), 'Malformed existing values are preserved for inspection instead of silently overwritten.' );
$storage[7]['_lunara_review_hero_banner_caption'] = 'A field_lunara_year label in the scene.';
storage_assert( 'A field_lunara_year label in the scene.' === Lunara_Review_Metadata::read( 7, '_lunara_review_hero_banner_caption' ), 'Ordinary field-like caption prose is unchanged.' );
$caption_text = "Jessie's café — C:\\films\\stills";
storage_assert( true === Lunara_Review_Metadata::write( 7, '_lunara_review_hero_banner_caption', $caption_text ) && $caption_text === $storage[7]['_lunara_review_hero_banner_caption'], 'Unicode, quotes and literal backslashes cross the WordPress slashing boundary once.' );
$_POST = storage_review_form( array( 'lunara_where' => Lunara_Review_Metadata::read( 7, '_lunara_where' ) ), array( 'lunara_where' => "Jessie's cinema \\ late show" ) );
storage_native_save( 7 );
$_POST = array();
storage_assert( "Jessie's cinema \\ late show" === $storage[7]['_lunara_where'], 'A submitted form value is unslashed once by the real native save.' );
$before = $storage;
$_POST = storage_review_form( array(), array( 'lunara_year' => '1999', 'lunara_where' => 'No nonce' ) );
unset( $_POST['lunara_debrief_nonce'] );
storage_native_save( 7 );
$_POST = array();
storage_assert( $before === $storage, 'The real native save changes nothing when its nonce is absent.' );

require dirname( __DIR__ ) . '/includes/class-lunara-review-image-studio.php';
$storage[7]['_lunara_review_image_hero_banner_id'] = 101;
$_POST = array( 'post_ID' => 7, 'lunara_review_image_studio_nonce' => 'valid:lunara_review_image_studio_save', 'lunara_review_image_mode' => array( 'hero_banner' => 'custom' ), 'lunara_review_image_caption' => array( 'hero_banner' => '' ) );
Lunara_Review_Image_Studio::save( 7, (object) array( 'post_type' => 'review' ), true );
$_POST = array();
storage_assert( '' === $storage[7]['_lunara_review_hero_banner_caption'] && 'field_lunara_review_hero_banner_caption' === $storage[7]['__lunara_review_hero_banner_caption'], 'The actual Image Studio save records an explicit caption clear separately from its reference.' );
storage_assert( 101 === $storage[7]['_lunara_review_image_hero_banner_id'] && 'custom' === $storage[7]['_lunara_review_image_mode_hero_banner'], 'Clearing a caption preserves the selected custom hero attachment and mode.' );

// F2: Optional _lunara_screening_note stays outside the 15 historical ACF keys,
// respects Lunara_Form_Copy untouched/incomplete/foreign-post guards, crosses the
// WordPress slashing boundary cleanly, and deletes meta when deliberately cleared.
storage_assert( ! isset( $fields['field_lunara_screening_note'] ), '_lunara_screening_note must stay outside Lunara_Review_Metadata::fields().' );
$screening_text = "Screened at Critic's Guild \\ press preview.";
$_POST = storage_review_form(
    array( 'lunara_screening_note' => '' ),
    array( 'lunara_screening_note' => $screening_text )
);
storage_native_save( 7 );
$_POST = array();
storage_assert( $screening_text === ( $storage[7]['_lunara_screening_note'] ?? '' ), 'An edited screening disclosure saves across the WordPress slashing boundary.' );

// An untouched older form never overwrites a newer screening note.
$storage[7]['_lunara_screening_note'] = 'Updated elsewhere before save.';
$_POST = storage_review_form( array( 'lunara_screening_note' => '' ) );
storage_native_save( 7 );
$_POST = array();
storage_assert( 'Updated elsewhere before save.' === $storage[7]['_lunara_screening_note'], 'An untouched screening note copy leaves stored disclosure untouched.' );

// An incomplete form (no _end marker) or a foreign post_ID leaves _lunara_screening_note untouched.
$_POST = storage_review_form( array( 'lunara_screening_note' => 'Updated elsewhere before save.' ), array( 'lunara_screening_note' => 'Should be ignored' ) );
unset( $_POST[ Lunara_Form_Copy::REVIEW_CONTROLS . '_end' ] );
storage_native_save( 7 );
$_POST = storage_review_form( array( 'lunara_screening_note' => 'Updated elsewhere before save.' ), array( 'lunara_screening_note' => 'Wrong post' ) );
$_POST['post_ID'] = 88;
storage_native_save( 7 );
$_POST = array();
storage_assert( 'Updated elsewhere before save.' === $storage[7]['_lunara_screening_note'], 'Incomplete or foreign-post forms never alter _lunara_screening_note.' );

// Deliberately clearing the textarea removes the meta row.
$_POST = storage_review_form(
    array( 'lunara_screening_note' => 'Updated elsewhere before save.' ),
    array( 'lunara_screening_note' => '   ' )
);
storage_native_save( 7 );
$_POST = array();
storage_assert( ! array_key_exists( '_lunara_screening_note', $storage[7] ), 'Deliberately clearing _lunara_screening_note deletes the post meta row.' );

echo "Review metadata storage: {$storage_checks} checks passed.\n";
