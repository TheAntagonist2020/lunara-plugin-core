<?php
/**
 * Visual Image Framing, Per-Slot Studio & Non-Destructive Crop Engine PHP regression checks.
 *
 * Run: php tests/image-framing-regression.php
 * Also run: LUNARA_FIELD_PLUGIN=absent php tests/image-framing-regression.php
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_VERSION', 'test' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://example.test/core/' );

require __DIR__ . '/field-plugin-tripwire-fixture.php';

$temp_root = sys_get_temp_dir() . '/lunara_framing_test_' . getmypid() . '_' . uniqid();
$uploads_dir = $temp_root . '/uploads';
@mkdir( $uploads_dir, 0777, true );

register_shutdown_function(
	static function () use ( $temp_root ) {
		if ( ! is_dir( $temp_root ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $temp_root, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $file ) {
			if ( $file->isDir() ) {
				@rmdir( $file->getPathname() );
			} else {
				@unlink( $file->getPathname() );
			}
		}
		@rmdir( $temp_root );
	}
);

$GLOBALS['if_state'] = array(
	'meta'               => array(),
	'actions'            => array(),
	'filters'            => array(),
	'fired_actions'      => array(),
	'post_types'         => array(
		10  => 'post',
		55  => 'review',
		56  => 'review',
		60  => 'movie',
		70  => 'person',
		80  => 'journal',
		200 => 'attachment',
		201 => 'attachment',
		202 => 'attachment',
		203 => 'attachment',
		204 => 'attachment',
		999 => 'review',
	),
	'registered_pts'     => array( 'review', 'journal', 'post', 'movie', 'person', 'attachment' ),
	'pt_supports'        => array(),
	'registered_meta'    => array(),
	'meta_boxes'         => array(),
	'rest_routes'        => array(),
	'thumbnails'         => array( 55 => 200, 60 => 201, 70 => 202, 80 => 203 ),
	'attached_files'     => array(),
	'attachment_meta'    => array(),
	'attachment_mimes'   => array(),
	'urls'               => array(
		200 => 'https://example.test/uploads/200-still.jpg',
		201 => 'https://example.test/uploads/201-poster.jpg',
		202 => 'https://example.test/uploads/202-portrait.jpg',
		203 => 'https://example.test/uploads/203-journal.jpg',
		204 => 'https://example.test/uploads/204-backdrop.jpg',
	),
	'logged_in'          => true,
	'can'                => true,
	'caps'               => array(),
	'user_caps'          => array(),
	'harvesting'         => false,
	'uploads_dir'        => $uploads_dir,
	'uploads_url'        => 'https://example.test/uploads',
	'json_response'      => null,
	'review_studio_slots' => array(),
	'localized_calls'    => array(),
);

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

class WP_REST_Response {
	public $data;
	public $status;

	public function __construct( $data, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}

class Lunara_Test_REST_Request {
	private $params;

	public function __construct( $params ) {
		$this->params = $params;
	}

	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}
}

/**
 * Real GD-backed WP_Image_Editor stub exercising real non-destructive disk crops & resizes.
 */
class Lunara_Test_GD_Image_Editor {
	private $file;
	private $image = null;
	private $mime  = '';
	private $size  = array( 'width' => 0, 'height' => 0 );

	public function __construct( $file ) {
		$this->file = $file;
		$info       = @getimagesize( $file );
		if ( is_array( $info ) ) {
			$this->size = array( 'width' => (int) $info[0], 'height' => (int) $info[1] );
			$this->mime = (string) ( $info['mime'] ?? '' );
			if ( 'image/png' === $this->mime ) {
				$this->image = @imagecreatefrompng( $file );
			} elseif ( 'image/jpeg' === $this->mime ) {
				$this->image = @imagecreatefromjpeg( $file );
			}
		}
	}

	public function is_valid() {
		return (bool) $this->image;
	}

	public function get_size() {
		return $this->size;
	}

	public function crop( $src_x, $src_y, $src_w, $src_h, $dst_w = null, $dst_h = null, $src_abs = false ) {
		unset( $src_abs );
		if ( ! $this->image ) {
			return new WP_Error( 'invalid_image', 'Invalid GD image.' );
		}
		$dst_w = $dst_w ? (int) $dst_w : (int) $src_w;
		$dst_h = $dst_h ? (int) $dst_h : (int) $src_h;
		$canvas = imagecreatetruecolor( max( 1, $dst_w ), max( 1, $dst_h ) );
		if ( 'image/png' === $this->mime ) {
			imagealphablending( $canvas, false );
			imagesavealpha( $canvas, true );
		}
		$ok = imagecopyresampled( $canvas, $this->image, 0, 0, (int) $src_x, (int) $src_y, $dst_w, $dst_h, (int) $src_w, (int) $src_h );
		if ( ! $ok ) {
			imagedestroy( $canvas );
			return new WP_Error( 'crop_failed', 'GD crop failed.' );
		}
		imagedestroy( $this->image );
		$this->image = $canvas;
		$this->size  = array( 'width' => $dst_w, 'height' => $dst_h );
		return true;
	}

	public function save( $destfilename = null, $mime_type = null ) {
		unset( $mime_type );
		$dest = $destfilename ?: $this->file;
		$ext  = strtolower( pathinfo( $dest, PATHINFO_EXTENSION ) );
		$ok   = 'png' === $ext ? imagepng( $this->image, $dest ) : imagejpeg( $this->image, $dest, 90 );
		if ( ! $ok ) {
			return new WP_Error( 'save_failed', 'GD save failed.' );
		}
		return array(
			'path'      => $dest,
			'file'      => basename( $dest ),
			'width'     => $this->size['width'],
			'height'    => $this->size['height'],
			'mime-type' => 'png' === $ext ? 'image/png' : 'image/jpeg',
		);
	}
}

final class Lunara_Review_Draft_Import_Admin {
	public static function is_harvesting() {
		return (bool) $GLOBALS['if_state']['harvesting'];
	}
}

final class Lunara_Entity_Meta {
	public static function get( $post_id, $field ) {
		return $GLOBALS['if_state']['meta'][ (int) $post_id ][ $field ] ?? '';
	}
}

final class Lunara_Review_Image_Studio {
	public static function resolve_slot( $review_id, $slot ) {
		return $GLOBALS['if_state']['review_studio_slots'][ (int) $review_id ][ $slot ] ?? array(
			'mode'          => 'auto',
			'attachment_id' => 0,
			'url'           => '',
			'source'        => 'none',
			'movie_id'      => 0,
		);
	}

	public static function localize_slot( $review_id, $slot ) {
		$GLOBALS['if_state']['localized_calls'][] = array( (int) $review_id, $slot );
		$slot_data = self::resolve_slot( $review_id, $slot );
		if ( 'off' === ( $slot_data['mode'] ?? '' ) || empty( $slot_data['url'] ) ) {
			return new WP_Error( 'lunara_missing_slot_source', 'No slot artwork.' );
		}
		return (int) ( $GLOBALS['if_state']['localize_target_id'] ?? 0 );
	}
}

function is_wp_error( $v ) { return $v instanceof WP_Error; }
function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['if_state']['actions'][ $h ][] = array( $cb, $p, $a ); }
function add_filter( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['if_state']['filters'][ $h ][] = array( $cb, $p, $a ); }
function do_action( $h, ...$args ) { $GLOBALS['if_state']['fired_actions'][] = array( $h, $args ); }
function is_admin() { return true; }
function __( $t, $d = '' ) { return (string) $t; }
function esc_html_e( $t, $d = '' ) { echo htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $t, $d = '' ) { echo htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $t ) {
	$t = trim( (string) $t );
	return preg_match( '#^(javascript|data|vbscript):#i', $t ) ? '' : $t;
}
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_file_name( $v ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $v ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_unslash( $v ) { return $v; }
function wp_verify_nonce( $n, $a ) {
	return ( 'valid-nonce' === $n && 'lunara_image_framing_save' === $a )
		|| ( 'valid-crop-nonce' === $n && 'lunara_image_framing_crop' === $a );
}
function wp_create_nonce( $a ) { return 'lunara_image_framing_crop' === $a ? 'valid-crop-nonce' : 'valid-nonce'; }
function wp_nonce_field( $a, $n ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="valid-nonce">'; }
function is_user_logged_in() { return (bool) $GLOBALS['if_state']['logged_in']; }
function current_user_can( $cap, ...$args ) {
	unset( $args );
	return $GLOBALS['if_state']['caps'][ $cap ] ?? (bool) $GLOBALS['if_state']['can'];
}
function user_can( $user_id, $cap, ...$args ) {
	unset( $args );
	return $GLOBALS['if_state']['user_caps'][ (int) $user_id ][ $cap ] ?? false;
}
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function post_type_exists( $pt ) { return in_array( $pt, $GLOBALS['if_state']['registered_pts'], true ); }
function add_post_type_support( $pt, $feature ) { $GLOBALS['if_state']['pt_supports'][ $pt ][] = $feature; }
function register_post_meta( $pt, $key, $args ) { $GLOBALS['if_state']['registered_meta'][ $pt ][ $key ] = $args; return true; }
function metadata_exists( $type, $id, $key ) {
	unset( $type );
	return array_key_exists( $key, $GLOBALS['if_state']['meta'][ (int) $id ] ?? array() );
}
function get_post_meta( $id, $key = '', $single = false ) {
	unset( $single );
	$id = (int) $id;
	if ( array_key_exists( $key, $GLOBALS['if_state']['meta'][ $id ] ?? array() ) ) {
		return $GLOBALS['if_state']['meta'][ $id ][ $key ];
	}
	// Simulate WordPress returning registered default even when row does not exist!
	$pt = get_post_type( $id );
	if ( $pt && isset( $GLOBALS['if_state']['registered_meta'][ $pt ][ $key ]['default'] ) ) {
		return $GLOBALS['if_state']['registered_meta'][ $pt ][ $key ]['default'];
	}
	return '';
}
function update_post_meta( $id, $key, $val ) {
	$pt   = get_post_type( $id );
	$args = $pt ? ( $GLOBALS['if_state']['registered_meta'][ $pt ][ $key ] ?? array() ) : array();
	if ( isset( $args['sanitize_callback'] ) && is_callable( $args['sanitize_callback'] ) ) {
		$val = call_user_func( $args['sanitize_callback'], $val );
	}
	$GLOBALS['if_state']['meta'][ (int) $id ][ $key ] = $val;
	return true;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['if_state']['meta'][ (int) $id ][ $key ] ); return true; }
function get_post_type( $id ) { return $GLOBALS['if_state']['post_types'][ (int) $id ] ?? ''; }
function get_post_thumbnail_id( $id ) { return $GLOBALS['if_state']['thumbnails'][ (int) $id ] ?? 0; }
function get_the_post_thumbnail_url( $id, $size = 'large' ) {
	unset( $size );
	$tid = get_post_thumbnail_id( $id );
	return $tid ? ( $GLOBALS['if_state']['urls'][ $tid ] ?? '' ) : '';
}
function wp_get_attachment_image_url( $id, $size = 'full' ) { unset( $size ); return $GLOBALS['if_state']['urls'][ (int) $id ] ?? ''; }
function wp_attachment_is_image( $id ) { return 'attachment' === get_post_type( $id ) && ( ! isset( $GLOBALS['if_state']['attachment_mimes'][ (int) $id ] ) || 0 === strpos( $GLOBALS['if_state']['attachment_mimes'][ (int) $id ], 'image/' ) ); }
function get_attached_file( $id ) { return $GLOBALS['if_state']['attached_files'][ (int) $id ] ?? ''; }
function get_post_mime_type( $id ) { return $GLOBALS['if_state']['attachment_mimes'][ (int) $id ] ?? ''; }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['if_state']['attachment_meta'][ (int) $id ] ?? array(); }
function wp_upload_dir() {
	return array(
		'basedir' => $GLOBALS['if_state']['uploads_dir'],
		'baseurl' => $GLOBALS['if_state']['uploads_url'],
		'error'   => false,
	);
}
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || @mkdir( $dir, 0777, true ); }
function wp_delete_file( $file ) { return @unlink( $file ); }
function wp_get_image_editor( $file ) {
	$ed = new Lunara_Test_GD_Image_Editor( $file );
	return $ed->is_valid() ? $ed : new WP_Error( 'image_no_editor', 'Could not open image.' );
}
function add_meta_box( $id, $title, $cb, $pt, $ctx = 'normal', $pri = 'default' ) { $GLOBALS['if_state']['meta_boxes'][ $pt ][ $id ] = compact( 'title', 'cb', 'ctx', 'pri' ); }
function remove_meta_box( $id, $pt, $ctx ) { unset( $ctx, $GLOBALS['if_state']['meta_boxes'][ $pt ][ $id ] ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function rest_url( $p = '' ) { return 'https://example.test/wp-json/' . ltrim( $p, '/' ); }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['if_state']['rest_routes'][ $ns . $route ] = $args; }
function rest_ensure_response( $data ) { return new WP_REST_Response( $data, 200 ); }
function wp_send_json_success( $data ) { $GLOBALS['if_state']['json_response'] = array( true, $data, 200 ); }
function wp_send_json_error( $data, $status = 400 ) { $GLOBALS['if_state']['json_response'] = array( false, $data, $status ); }

require dirname( __DIR__ ) . '/includes/class-lunara-image-framing.php';

$checks = 0;
$assert = static function ( $cond, string $msg ) use ( &$checks ) {
	++$checks;
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// 1. Supported post types, init hooks, REST custom-fields, and meta registration.
$assert(
	array( 'review', 'journal', 'post', 'movie', 'person', 'attachment' ) === Lunara_Image_Framing::supported_post_types(),
	'supported_post_types() includes all 6 target types.'
);

Lunara_Image_Framing::init();
$assert( isset( $GLOBALS['if_state']['actions']['edit_attachment'] ), 'init() hooks edit_attachment for attachments.' );
$assert( isset( $GLOBALS['if_state']['actions']['delete_attachment'] ), 'init() hooks delete_attachment cleanup.' );
$assert( isset( $GLOBALS['if_state']['actions']['rest_api_init'] ), 'init() hooks rest_api_init unconditionally.' );
$assert( isset( $GLOBALS['if_state']['actions']['wp_ajax_lunara_crop_image'] ), 'init() hooks wp_ajax_lunara_crop_image.' );
$assert( isset( $GLOBALS['if_state']['filters']['attachment_fields_to_edit'], $GLOBALS['if_state']['filters']['attachment_fields_to_save'] ), 'init() hooks attachment_fields_to_edit/save.' );

Lunara_Image_Framing::register_post_type_support();
foreach ( Lunara_Image_Framing::supported_post_types() as $pt ) {
	$assert( in_array( 'custom-fields', $GLOBALS['if_state']['pt_supports'][ $pt ] ?? array(), true ), "{$pt} receives custom-fields REST support." );
}

Lunara_Image_Framing::register_meta();
foreach ( Lunara_Image_Framing::supported_post_types() as $pt ) {
	foreach ( array( '_lunara_focal_x', '_lunara_focal_y', '_lunara_image_zoom', '_lunara_image_fit', '_lunara_image_framing_slots' ) as $k ) {
		$assert( ! empty( $GLOBALS['if_state']['registered_meta'][ $pt ][ $k ]['show_in_rest'] ), "{$pt} registers REST meta {$k}." );
	}
}
$assert( ! empty( $GLOBALS['if_state']['registered_meta']['attachment']['_lunara_image_crops']['show_in_rest'] ), 'attachment registers REST meta _lunara_image_crops.' );

// user_id capability check.
$GLOBALS['if_state']['user_caps'][77]['edit_post'] = true;
$assert( true === Lunara_Image_Framing::can_edit_meta( false, '_lunara_focal_x', 55, 77 ), 'can_edit_meta grants access when explicit user_id can edit_post.' );
$assert( false === Lunara_Image_Framing::can_edit_meta( false, '_lunara_focal_x', 55, 88 ), 'can_edit_meta denies access when explicit user_id lacks edit_post.' );

// add_meta_boxes preserves postcustom on 'post' and removes it on non-post types.
foreach ( Lunara_Image_Framing::supported_post_types() as $pt ) {
	add_meta_box( 'postcustom', 'Custom Fields', 'post_custom_meta_box', $pt, 'normal', 'core' );
}
Lunara_Image_Framing::add_meta_boxes();
$assert( isset( $GLOBALS['if_state']['meta_boxes']['post']['postcustom'] ), 'post keeps postcustom meta box.' );
$assert( ! isset( $GLOBALS['if_state']['meta_boxes']['review']['postcustom'] ), 'review removes postcustom meta box.' );
$assert( isset( $GLOBALS['if_state']['meta_boxes']['movie']['lunara-image-framing-studio'] ), 'movie receives Framing Studio meta box.' );

// 2. Trap avoidance: unset post with register_post_meta() default value still yields has_custom=false.
$def = Lunara_Image_Framing::get_framing( 999 );
$assert( 50 === $def['focal_x'] && 30 === $def['focal_y'] && 100 === $def['zoom'] && 'cover' === $def['fit'] && false === $def['has_custom'] && 'default' === $def['source'], 'Unset post must be default/has_custom=false even when register_post_meta default is active.' );
$assert( '' === Lunara_Image_Framing::img_style_attr( 999 ), 'Unset post emits empty inline style.' );
$assert( '' === Lunara_Image_Framing::css_vars( 999 ), 'Unset post emits empty css_vars.' );

// 3. Sanitization & slot alias normalization.
$assert( 0 === Lunara_Image_Framing::sanitize_focal_x( -25 ) && 100 === Lunara_Image_Framing::sanitize_focal_x( 140 ), 'Focal X clamps to 0..100.' );
$assert( 50 === Lunara_Image_Framing::sanitize_focal_x( array( 'bad' ) ), 'Non-scalar Focal X falls back to 50.' );
$assert( 100 === Lunara_Image_Framing::sanitize_zoom( 80 ) && 160 === Lunara_Image_Framing::sanitize_zoom( 240 ), 'Zoom clamps to 100..160.' );
$assert( 'contain' === Lunara_Image_Framing::sanitize_fit( 'full' ) && 'cover' === Lunara_Image_Framing::sanitize_fit( 'weird' ), 'Fit normalizes full -> contain.' );
$assert( 'featured' === Lunara_Image_Framing::sanitize_slot( 'mobile' ) && 'card' === Lunara_Image_Framing::sanitize_slot( 'poster' ) && 'hero_banner' === Lunara_Image_Framing::sanitize_slot( 'backdrop' ), 'Slot aliases normalize cleanly.' );

// 4. Save guards (post_ID required & matched, harvesting guard, nonce & cap).
$_POST = array(
	Lunara_Image_Framing::NONCE_NAME => 'valid-nonce',
	'post_ID'                        => '55',
	'lunara_focal_x'                 => '64',
	'lunara_focal_y'                 => '22',
	'lunara_image_zoom'              => '118',
	'lunara_image_fit'               => 'cover',
	'lunara_image_framing_slots'     => wp_json_encode( array( 'card' => array( 'focal_x' => 72, 'aspect' => '2:3' ) ) ),
);
$GLOBALS['if_state']['fired_actions'] = array();
Lunara_Image_Framing::save( 55 );
$saved = Lunara_Image_Framing::get_framing( 55 );
$assert( 64 === $saved['focal_x'] && 22 === $saved['focal_y'] && 118 === $saved['zoom'] && 'cover' === $saved['fit'] && true === $saved['has_custom'] && 'post' === $saved['source'], 'Valid save persists clamped framing metadata.' );
$assert( 'lunara_image_framing_updated' === ( $GLOBALS['if_state']['fired_actions'][0][0] ?? '' ), 'save() fires lunara_image_framing_updated.' );

$style = Lunara_Image_Framing::img_style_attr( 55 );
$vars  = Lunara_Image_Framing::css_vars( 55 );
$assert( false !== strpos( $vars, '--lunara-focal-x:64%' ) && false !== strpos( $vars, '--lunara-image-zoom:1.18' ), 'css_vars outputs custom properties.' );
$assert( false !== strpos( $style, 'object-position:64% 22%' ) && false !== strpos( $style, 'transform:scale(1.18)' ) && false !== strpos( $style, '--lunara-focal-x:64%' ), 'img_style_attr outputs vars, position, and zoom transform.' );

// Mismatched post_ID refuses save!
$_POST['post_ID'] = '55';
$_POST['lunara_focal_x'] = '15';
Lunara_Image_Framing::save( 56 );
$assert( 'default' === Lunara_Image_Framing::get_framing( 56 )['source'], 'Mismatched post_ID must refuse save onto post 56.' );

// Harvesting guard refuses save!
$GLOBALS['if_state']['harvesting'] = true;
$_POST['post_ID'] = '55';
Lunara_Image_Framing::save( 55 );
$assert( 64 === Lunara_Image_Framing::get_framing( 55 )['focal_x'], 'Harvesting pass must not overwrite framing.' );
$GLOBALS['if_state']['harvesting'] = false;

// Contain mode suppresses zoom transform.
$_POST['lunara_focal_x']   = '64';
$_POST['lunara_image_fit'] = 'contain';
Lunara_Image_Framing::save( 55 );
$contain_style = Lunara_Image_Framing::img_style_attr( 55 );
$assert( false !== strpos( $contain_style, 'object-fit:contain' ) && false === strpos( $contain_style, 'transform:scale' ), 'Contain mode omits zoom transform.' );

// Unauthorized save ignored.
$_POST['lunara_focal_x'] = '12';
$GLOBALS['if_state']['can'] = false;
Lunara_Image_Framing::save( 55 );
$assert( 64 === Lunara_Image_Framing::get_framing( 55 )['focal_x'], 'Unauthorized save must not overwrite framing.' );
$GLOBALS['if_state']['can'] = true;

// 5. 4-tier fallback precedence (slot -> attachment -> post -> default) & partial slot inheritance.
$GLOBALS['if_state']['meta'][200] = array(
	'_lunara_focal_x'    => 40,
	'_lunara_focal_y'    => 45,
	'_lunara_image_zoom' => 130,
);
// Partial slot on 55 ('card') only set focal_x=72 -> focal_y(45) & zoom(130) inherit from attachment 200!
$GLOBALS['if_state']['review_studio_slots'][55]['card'] = array(
	'mode'          => 'custom',
	'attachment_id' => 200,
	'url'           => 'https://example.test/uploads/200-still.jpg',
	'source'        => 'review_custom',
	'movie_id'      => 60,
);
$slot_f = Lunara_Image_Framing::get_framing( 55, 'card' );
$assert( 'slot' === $slot_f['source'] && 72 === $slot_f['focal_x'] && 45 === $slot_f['focal_y'] && 130 === $slot_f['zoom'], 'Partial slot override inherits missing axes from attachment -> post -> default.' );

$att_f = Lunara_Image_Framing::get_framing( 55, 'hero_banner', 200 );
$assert( 'attachment' === $att_f['source'] && 40 === $att_f['focal_x'] && 130 === $att_f['zoom'], 'Unoverridden slot inherits attachment framing over post global.' );

// 6. Distinct per-slot photography & resolve_slot_image_data() across post types & off mode.
$GLOBALS['if_state']['review_studio_slots'][55]['hero_banner'] = array(
	'mode'          => 'auto',
	'attachment_id' => 204,
	'url'           => 'https://example.test/uploads/204-backdrop.jpg',
	'source'        => 'dossier_backdrop',
	'movie_id'      => 60,
);
$GLOBALS['if_state']['review_studio_slots'][55]['context_shot'] = array(
	'mode'          => 'off',
	'attachment_id' => 0,
	'url'           => '',
	'source'        => 'none',
	'movie_id'      => 60,
);
$assert( 'https://example.test/uploads/204-backdrop.jpg' === Lunara_Image_Framing::resolve_preview_url( 55, 'hero_banner' ), 'Review hero_banner resolves backdrop.' );
$assert( 'https://example.test/uploads/200-still.jpg' === Lunara_Image_Framing::resolve_preview_url( 55, 'card' ), 'Review card resolves distinct poster.' );
$off_data = Lunara_Image_Framing::resolve_slot_image_data( 55, 'context_shot' );
$assert( 'off' === $off_data['mode'] && '' === $off_data['url'] && 0 === $off_data['width'], 'Off slot returns empty data.' );

$GLOBALS['if_state']['meta'][60]['backdrop_image'] = 204;
$movie_hero = Lunara_Image_Framing::resolve_slot_image_data( 60, 'hero_banner' );
$movie_card = Lunara_Image_Framing::resolve_slot_image_data( 60, 'card' );
$assert( 204 === $movie_hero['attachment_id'] && 201 === $movie_card['attachment_id'], 'Movie resolves backdrop_image for hero_banner and thumbnail poster for card.' );

$GLOBALS['if_state']['meta'][80]['_lunara_post_hero_image_url'] = 'https://cdn.example.test/remote-still.jpg';
$journal_remote = Lunara_Image_Framing::resolve_slot_image_data( 80, 'journal_hero' );
$assert( 0 === $journal_remote['width'] && 0 === $journal_remote['height'] && 'https://cdn.example.test/remote-still.jpg' === $journal_remote['url'], 'Remote URL without attachment reports 0/0 dimensions (Unison #1).' );

// 7. Pure crop math helper.
$rect_16_9 = Lunara_Image_Framing::compute_crop_rect( 1600, 1200, '16:9', 50, 25, 100, 'cover' );
$assert( 1600 === $rect_16_9['w'] && 900 === $rect_16_9['h'] && 0 === $rect_16_9['x'] && 75 === $rect_16_9['y'], 'compute_crop_rect computes exact 16:9 centered at 25% Y on 4:3 source.' );
$rect_clamped = Lunara_Image_Framing::compute_crop_rect( 600, 400, 'custom', 50, 50, 100, 'cover', array( 'x' => 500, 'y' => 300, 'w' => 900, 'h' => 900 ) );
$assert( 600 === $rect_clamped['w'] && 400 === $rect_clamped['h'] && 0 === $rect_clamped['x'] && 0 === $rect_clamped['y'], 'compute_crop_rect clamps oversized explicit rect to source bounds.' );

// 8. Real PHP GD crop_attachment() tests (non-destructive, zero upscaling, getimagesize verification, cleanup).
$large_src = $uploads_dir . '/source-large.jpg';
$im_large  = imagecreatetruecolor( 1600, 900 );
imagefilledrectangle( $im_large, 0, 0, 1599, 899, imagecolorallocate( $im_large, 20, 40, 70 ) );
imagejpeg( $im_large, $large_src, 92 );
imagedestroy( $im_large );
$large_hash_before = sha1_file( $large_src );

$small_src = $uploads_dir . '/source-small.png';
$im_small  = imagecreatetruecolor( 600, 400 );
imagefilledrectangle( $im_small, 0, 0, 599, 399, imagecolorallocate( $im_small, 200, 170, 90 ) );
imagepng( $im_small, $small_src );
imagedestroy( $im_small );

$GLOBALS['if_state']['attached_files'][204]   = $large_src;
$GLOBALS['if_state']['attachment_mimes'][204] = 'image/jpeg';
$GLOBALS['if_state']['attachment_meta'][204]  = array( 'width' => 1600, 'height' => 900 );

$GLOBALS['if_state']['attached_files'][203]   = $small_src;
$GLOBALS['if_state']['attachment_mimes'][203] = 'image/png';
$GLOBALS['if_state']['attachment_meta'][203]  = array( 'width' => 600, 'height' => 400 );

// Downscale + crop 16:9 to 800x450.
$crop1 = Lunara_Image_Framing::crop_attachment( 204, array( 'post_id' => 55, 'slot' => 'hero_banner', 'aspect' => '16:9', 'focal_x' => 60, 'focal_y' => 30, 'target_width' => 800, 'target_height' => 450 ) );
$assert( ! is_wp_error( $crop1 ), 'GD 16:9 crop succeeds.' );
$assert( 800 === $crop1['width'] && 450 === $crop1['height'] && false === $crop1['upscale_prevented'], '16:9 resize produces exact 800x450.' );
$crop1_disk = $uploads_dir . '/' . $crop1['file'];
$assert( file_exists( $crop1_disk ), 'Cropped derivative written inside lunara-crops/.' );
$sz1 = getimagesize( $crop1_disk );
$assert( 800 === $sz1[0] && 450 === $sz1[1], 'Actual disk file matches 800x450 via getimagesize().' );
$assert( $large_hash_before === sha1_file( $large_src ), 'Original attachment source file is untouched.' );

// Verify 2:3 crop from 1600x900 prevents height upscaling when target_height=1200 requested.
$crop_2_3 = Lunara_Image_Framing::crop_attachment( 204, array( 'post_id' => 55, 'slot' => 'card', 'aspect' => '2:3', 'focal_x' => 35, 'focal_y' => 50, 'target_width' => 800, 'target_height' => 1200 ) );
$assert( ! is_wp_error( $crop_2_3 ) && 600 === $crop_2_3['width'] && 900 === $crop_2_3['height'] && true === $crop_2_3['upscale_prevented'], '2:3 crop on 1600x900 clamps at 600x900 with upscale_prevented=true.' );

// Verify 4:3, 3:4, and custom crop_rect on small 600x400 PNG with zero upscaling.
$crop_small = Lunara_Image_Framing::crop_attachment( 203, array( 'post_id' => 80, 'slot' => 'journal_hero', 'aspect' => '16:9', 'target_width' => 2400, 'target_height' => 1350 ) );
$assert( ! is_wp_error( $crop_small ) && 600 === $crop_small['width'] && 338 === $crop_small['height'] && true === $crop_small['upscale_prevented'], 'Small 600x400 image asked for 2400x1350 clamps cleanly at 600x338 (zero upscaling).' );
$sz_small = getimagesize( $uploads_dir . '/' . $crop_small['file'] );
$assert( 600 === $sz_small[0] && 338 === $sz_small[1], 'Small clamped PNG matches 600x338 on disk.' );

// Verify resolve_slot_image_data returns baked crop & suppresses transform:scale().
$hero_after_crop = Lunara_Image_Framing::resolve_slot_image_data( 55, 'hero_banner', 0, '16:9' );
$assert( true === $hero_after_crop['is_cropped'] && 800 === $hero_after_crop['width'] && 450 === $hero_after_crop['height'], 'resolve_slot_image_data returns baked 800x450 crop derivative.' );
$assert( false === strpos( $hero_after_crop['style'], 'transform:scale' ), 'Baked crop suppresses CSS scale transform.' );

// Replacing same crop key deletes obsolete derivative safely without touching source.
$crop1_replace = Lunara_Image_Framing::crop_attachment( 204, array( 'post_id' => 55, 'slot' => 'hero_banner', 'aspect' => '16:9', 'target_width' => 640, 'target_height' => 360 ) );
$assert( ! is_wp_error( $crop1_replace ) && 640 === $crop1_replace['width'] && 360 === $crop1_replace['height'], 'Replacement crop succeeds at 640x360.' );
$assert( ! file_exists( $crop1_disk ) && file_exists( $uploads_dir . '/' . $crop1_replace['file'] ) && file_exists( $large_src ), 'Obsolete derivative cleaned up while source file stays intact.' );

// Path traversal & invalid MIME rejection.
$GLOBALS['if_state']['attached_files'][299]   = $uploads_dir . '/../../etc/passwd';
$GLOBALS['if_state']['attachment_mimes'][299] = 'image/jpeg';
$bad_path = Lunara_Image_Framing::crop_attachment( 299 );
$assert( is_wp_error( $bad_path ) && 'lunara_crop_invalid_path' === $bad_path->get_error_code(), 'Path traversal rejected cleanly.' );

// Remote localization bridge via Lunara_Review_Image_Studio::localize_slot().
$GLOBALS['if_state']['review_studio_slots'][55]['visual_evidence'] = array(
	'mode'          => 'auto',
	'attachment_id' => 0,
	'url'           => 'https://image.tmdb.org/t/p/original/still.jpg',
	'source'        => 'dossier_provider',
	'movie_id'      => 60,
);
$GLOBALS['if_state']['localize_target_id'] = 204;
$crop_loc = Lunara_Image_Framing::crop_attachment( 0, array( 'post_id' => 55, 'slot' => 'visual_evidence', 'aspect' => '16:9', 'target_width' => 400, 'target_height' => 225 ) );
$assert( ! is_wp_error( $crop_loc ) && 204 === $crop_loc['attachment_id'] && 400 === $crop_loc['width'] && ! empty( $GLOBALS['if_state']['localized_calls'] ), 'crop_attachment(0) localizes Review slot before cropping.' );

// 9. REST & AJAX security & success contracts + Attachment Edit / Modal hooks.
Lunara_Image_Framing::register_rest_routes();
$route_key = 'lunara/v1/image-framing/crop';
$assert( isset( $GLOBALS['if_state']['rest_routes'][ $route_key ] ), 'REST crop route registered.' );

$GLOBALS['if_state']['logged_in'] = false;
$perm_anon = Lunara_Image_Framing::rest_crop_permissions( new Lunara_Test_REST_Request( array( 'attachment_id' => 204 ) ) );
$assert( is_wp_error( $perm_anon ) && 403 === $perm_anon->get_error_data()['status'], 'Anonymous REST crop request denied with 403.' );

$GLOBALS['if_state']['logged_in'] = true;
$GLOBALS['if_state']['can']       = false;
$perm_denied = Lunara_Image_Framing::rest_crop_permissions( new Lunara_Test_REST_Request( array( 'attachment_id' => 204 ) ) );
$assert( is_wp_error( $perm_denied ) && 403 === $perm_denied->get_error_data()['status'], 'Unauthorized REST crop request denied with 403.' );

$GLOBALS['if_state']['can'] = true;
$rest_ok = Lunara_Image_Framing::rest_crop_image( new Lunara_Test_REST_Request( array( 'attachment_id' => 203, 'aspect' => '4:3', 'target_width' => 400, 'target_height' => 300 ) ) );
$assert( $rest_ok instanceof WP_REST_Response && 400 === $rest_ok->data['width'] && 300 === $rest_ok->data['height'], 'Authorized REST crop executes and returns derivative payload.' );

// AJAX bad nonce rejection & valid AJAX crop.
$_POST = array( 'nonce' => 'bad-nonce', 'attachment_id' => '203' );
Lunara_Image_Framing::ajax_crop_image();
$assert( false === $GLOBALS['if_state']['json_response'][0] && 403 === $GLOBALS['if_state']['json_response'][2], 'AJAX crop rejects invalid nonce with 403.' );

$_POST = array(
	'nonce'         => 'valid-crop-nonce',
	'attachment_id' => '203',
	'aspect'        => '3:4',
	'target_width'  => '300',
	'target_height' => '400',
);
Lunara_Image_Framing::ajax_crop_image();
$assert( true === $GLOBALS['if_state']['json_response'][0] && 300 === $GLOBALS['if_state']['json_response'][1]['width'] && 400 === $GLOBALS['if_state']['json_response'][1]['height'], 'Valid AJAX crop returns cropped 300x400 derivative.' );

// Attachment fields_to_edit & fields_to_save + edit_attachment + delete_attachment cleanup.
$fields = Lunara_Image_Framing::attachment_fields_to_edit( array(), (object) array( 'ID' => 203 ) );
$assert( isset( $fields['lunara_attachment_framing']['html'] ) && false !== strpos( $fields['lunara_attachment_framing']['html'], 'data-lunara-attachment-framing' ), 'attachment_fields_to_edit renders attachment framing UI.' );
Lunara_Image_Framing::attachment_fields_to_save( array( 'ID' => 203 ), array( 'lunara_focal_x' => 77, 'lunara_focal_y' => 19, 'lunara_image_zoom' => 115, 'lunara_image_fit' => 'contain' ) );
$att203 = Lunara_Image_Framing::get_framing( 203 );
$assert( 77 === $att203['focal_x'] && 19 === $att203['focal_y'] && 'contain' === $att203['fit'] && 'attachment' === $att203['source'], 'attachment_fields_to_save persists attachment framing.' );

$_POST = array(
	Lunara_Image_Framing::NONCE_NAME => 'valid-nonce',
	'post_ID'                        => '204',
	'lunara_focal_x'                 => '33',
	'lunara_focal_y'                 => '66',
	'lunara_image_zoom'              => '112',
	'lunara_image_fit'               => 'cover',
);
Lunara_Image_Framing::save_attachment( 204 );
$assert( 33 === Lunara_Image_Framing::get_framing( 204 )['focal_x'], 'edit_attachment / save_attachment persists framing.' );

Lunara_Image_Framing::cleanup_attachment_crops( 203 );
$assert( ! file_exists( $uploads_dir . '/' . $crop_small['file'] ) && file_exists( $small_src ), 'delete_attachment cleanup removes derivatives while preserving original source.' );

// 10. Render meta box HTML includes all 4 preview frames, slot tabs, crop box, and resize bar.
$_POST = array();
ob_start();
Lunara_Image_Framing::render_meta_box( (object) array( 'ID' => 55, 'post_type' => 'review' ) );
$html = (string) ob_get_clean();
$assert(
	false !== strpos( $html, 'data-lunara-framing-studio' )
	&& 4 === substr_count( $html, 'data-framing-preview-img' )
	&& false !== strpos( $html, 'data-framing-crop-box' )
	&& false !== strpos( $html, 'data-framing-slot-tab="card"' )
	&& false !== strpos( $html, 'data-framing-apply-crop' )
	&& false !== strpos( $html, 'Lunara Film' ),
	'Meta box renders complete studio root, slot tabs, crop box, apply button, and 4 live preview images.'
);

echo "Image Framing Studio regression checks passed ({$checks} checks).\n";
