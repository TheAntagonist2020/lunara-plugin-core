<?php
/**
 * Visual Image Framing & Resize Studio PHP regression checks.
 *
 * Run: php tests/image-framing-regression.php
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_VERSION', 'test' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://example.test/core/' );

$GLOBALS['if_meta']    = array();
$GLOBALS['if_actions'] = array();
$GLOBALS['if_can']     = true;

function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['if_actions'][ $h ][] = $cb; }
function is_admin() { return true; }
function __( $t, $d = '' ) { return (string) $t; }
function esc_html_e( $t, $d = '' ) { echo htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $t, $d = '' ) { echo htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( $v ) { return $v; }
function wp_verify_nonce( $n, $a ) { return 'valid-nonce' === $n && 'lunara_image_framing_save' === $a; }
function wp_nonce_field( $a, $n ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="valid-nonce">'; }
function current_user_can( $cap, ...$args ) { return (bool) $GLOBALS['if_can']; }
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['if_meta'][ (int) $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $val ) { $GLOBALS['if_meta'][ (int) $id ][ $key ] = $val; return true; }
function get_the_post_thumbnail_url( $id, $size = 'large' ) { return 55 === (int) $id ? 'https://example.test/still.jpg' : ''; }

require dirname( __DIR__ ) . '/includes/class-lunara-image-framing.php';

$checks = 0;
$assert = static function ( $cond, string $msg ) use ( &$checks ) {
	++$checks;
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// Defaults when no meta saved.
$def = Lunara_Image_Framing::get_framing( 10 );
$assert( 50 === $def['focal_x'] && 30 === $def['focal_y'] && 100 === $def['zoom'] && 'cover' === $def['fit'] && false === $def['has_custom'], 'Default framing must be 50/30/100/cover with has_custom=false.' );
$assert( '' === Lunara_Image_Framing::img_style_attr( 10 ), 'Unset post must emit empty inline style.' );

// Sanitization clamping.
$assert( 0 === Lunara_Image_Framing::sanitize_focal_x( -25 ) && 100 === Lunara_Image_Framing::sanitize_focal_x( 140 ), 'Focal X clamps to 0..100.' );
$assert( 50 === Lunara_Image_Framing::sanitize_focal_x( array( 'bad' ) ), 'Non-scalar Focal X falls back to default 50.' );
$assert( 100 === Lunara_Image_Framing::sanitize_zoom( 80 ) && 160 === Lunara_Image_Framing::sanitize_zoom( 240 ), 'Zoom clamps to 100..160.' );
$assert( 'contain' === Lunara_Image_Framing::sanitize_fit( 'full' ) && 'cover' === Lunara_Image_Framing::sanitize_fit( 'weird' ), 'Fit allowlists cover vs contain.' );

// Save with valid nonce + capability.
$_POST = array(
	Lunara_Image_Framing::NONCE_NAME => 'valid-nonce',
	'lunara_focal_x'                 => '64',
	'lunara_focal_y'                 => '22',
	'lunara_image_zoom'              => '118',
	'lunara_image_fit'               => 'cover',
);
Lunara_Image_Framing::save( 55 );
$saved = Lunara_Image_Framing::get_framing( 55 );
$assert( 64 === $saved['focal_x'] && 22 === $saved['focal_y'] && 118 === $saved['zoom'] && 'cover' === $saved['fit'] && true === $saved['has_custom'], 'Valid save persists clamped framing metadata.' );
$style = Lunara_Image_Framing::img_style_attr( 55 );
$assert( false !== strpos( $style, 'object-position:64% 22%' ) && false !== strpos( $style, 'transform:scale(1.18)' ), 'img_style_attr outputs exact object-position and zoom transform.' );

// Contain mode suppresses zoom transform so full frame stays uncropped.
$_POST['lunara_image_fit'] = 'contain';
Lunara_Image_Framing::save( 55 );
$contain_style = Lunara_Image_Framing::img_style_attr( 55 );
$assert( false !== strpos( $contain_style, 'object-fit:contain' ) && false === strpos( $contain_style, 'transform:scale' ), 'Full Frame (contain) omits zoom scaling.' );

// Unauthorized or bad-nonce save is ignored.
$_POST['lunara_focal_x'] = '12';
$GLOBALS['if_can'] = false;
Lunara_Image_Framing::save( 55 );
$assert( 64 === Lunara_Image_Framing::get_framing( 55 )['focal_x'], 'Unauthorized save must not overwrite framing.' );
$GLOBALS['if_can'] = true;

// Render meta box HTML includes all 4 preview frames and inputs.
ob_start();
Lunara_Image_Framing::render_meta_box( (object) array( 'ID' => 55 ) );
$html = (string) ob_get_clean();
$assert( false !== strpos( $html, 'data-lunara-framing-studio' ) && 4 === substr_count( $html, 'data-framing-preview-img' ), 'Meta box renders studio root and 4 live preview images.' );

echo "Image Framing Studio regression checks passed ({$checks} checks).\n";
