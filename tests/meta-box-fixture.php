<?php
/**
 * Test helper: a small WordPress stand-in for the native editor boxes. Not a test.
 *
 * It keeps post meta in memory and logs every write and delete. It applies a
 * registered sanitizer the way WordPress does. It strips slashes on a meta
 * write and expects a slashed $_POST, the way WordPress does.
 *
 * lunara_box_form() reads rendered box markup the way a browser submits it:
 * it skips <template> content and unticked boxes, it drops the first line
 * break of a textarea and sends the others as CRLF, it drops line breaks
 * from a one-line input, and a stored entity comes back decoded.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://lunarafilm.test/wp-content/plugins/lunara-core/' );
define( 'LUNARA_CORE_VERSION', 'fixture' );

$GLOBALS['lunara_box_test'] = array(
	'checks'     => 0,
	'post_types' => array(),
	'titles'     => array(),
	'statuses'   => array(),
	'meta'       => array(),
	'registered' => array(),
	'actions'    => array(),
	'meta_boxes' => array(),
	'caps'       => array(),
	'writes'     => array(),
	'transients' => array(),
	'enqueued'   => array(),
	'json'       => array(),
	'images'     => array(),
	'revisions'  => array(),
	'screen'     => null,
	'is_admin'   => true,
	'found'      => array(),
	'queries'    => array(),
	'translations' => 0,
	// A meta key whose next writes are lost, to test a failed write.
	'fail_key'   => '',
);

// Field-plugin tripwire. CI runs each test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';

// Each translation call is counted. Code that runs while plugins load must
// not translate: WordPress reports a text domain loaded before "init".
function __( $text ) { ++$GLOBALS['lunara_box_test']['translations']; return $text; }
function esc_html__( $text ) { ++$GLOBALS['lunara_box_test']['translations']; return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text ) { ++$GLOBALS['lunara_box_test']['translations']; return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
// Like WordPress: esc_html() and esc_attr() leave an entity that is already
// in the text as it is. esc_textarea() encodes it again.
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
// Like WordPress: a bad scheme is refused, and text with no scheme gets
// "http://" in front. Code must not lean on this function to reject words.
function esc_url_raw( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || preg_match( '#^(javascript|data|vbscript):#i', $value ) ) { return ''; }
	if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $value ) && ! in_array( $value[0], array( '/', '#', '?' ), true ) ) { $value = 'http://' . $value; }
	return str_replace( ' ', '%20', $value );
}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
// Enough of the post content filter to tell filtered from unfiltered.
function wp_kses_post( $value ) { return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $value ); }
function wp_unslash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_unslash', $value ); }
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_slash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_slash', $value ); }
	return is_string( $value ) ? addslashes( $value ) : $value;
}
function is_admin() { return $GLOBALS['lunara_box_test']['is_admin']; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['lunara_box_test']['actions'][ $hook ][] = $callback; }
function add_filter() {}
function add_meta_box( $id, $title, $callback, $screen, $context = 'advanced', $priority = 'default' ) {
	$GLOBALS['lunara_box_test']['meta_boxes'][ $screen ][ $id ] = compact( 'title', 'callback', 'context', 'priority' );
}
function remove_meta_box( $id, $screen, $context ) {
	unset( $context, $GLOBALS['lunara_box_test']['meta_boxes'][ $screen ][ $id ] );
}
function current_user_can( $capability, $post_id = 0 ) {
	unset( $post_id );
	return $GLOBALS['lunara_box_test']['caps'][ $capability ] ?? true;
}
function get_current_user_id() { return 7; }
function get_post_type( $post_id ) { return $GLOBALS['lunara_box_test']['post_types'][ $post_id ] ?? false; }
function get_the_title( $post_id ) { return $GLOBALS['lunara_box_test']['titles'][ $post_id ] ?? ''; }
function get_post_status( $post_id ) { return $GLOBALS['lunara_box_test']['statuses'][ $post_id ] ?? 'publish'; }
function wp_is_post_revision( $post_id ) { return in_array( $post_id, $GLOBALS['lunara_box_test']['revisions'], true ); }
function wp_is_post_autosave( $post_id ) { unset( $post_id ); return false; }
function register_post_meta( $post_type, $key, $args ) { $GLOBALS['lunara_box_test']['registered'][ $post_type ][ $key ] = $args; return true; }

function get_post_meta( $post_id, $key = '', $single = true ) {
	unset( $single );
	$meta = $GLOBALS['lunara_box_test']['meta'][ $post_id ] ?? array();
	return '' === $key ? $meta : ( $meta[ $key ] ?? '' );
}

function update_post_meta( $post_id, $key, $value ) {
	$value     = wp_unslash( $value );
	$post_type = get_post_type( $post_id );
	$args      = $GLOBALS['lunara_box_test']['registered'][ $post_type ][ $key ] ?? array();
	if ( isset( $args['sanitize_callback'] ) ) {
		$value = call_user_func( $args['sanitize_callback'], $value, $key, 'post', $post_type );
	}
	if ( '' !== $GLOBALS['lunara_box_test']['fail_key'] && $key === $GLOBALS['lunara_box_test']['fail_key'] ) {
		return false;
	}
	$GLOBALS['lunara_box_test']['writes'][]                 = array( 'update', $post_id, $key );
	$GLOBALS['lunara_box_test']['meta'][ $post_id ][ $key ] = $value;
	return true;
}

function delete_post_meta( $post_id, $key ) {
	$GLOBALS['lunara_box_test']['writes'][] = array( 'delete', $post_id, $key );
	unset( $GLOBALS['lunara_box_test']['meta'][ $post_id ][ $key ] );
	return true;
}

function wp_nonce_field( $action, $name ) {
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( 'valid:' . $action ) . '">';
}
function wp_verify_nonce( $nonce, $action ) { return 'valid:' . $action === $nonce; }
function wp_create_nonce( $action ) { return 'valid:' . $action; }
function check_ajax_referer( $action, $query_arg ) {
	if ( ! isset( $_POST[ $query_arg ] ) || 'valid:' . $action !== $_POST[ $query_arg ] ) {
		throw new RuntimeException( 'bad ajax nonce' );
	}
	return true;
}
function wp_send_json_success( $data ) { $GLOBALS['lunara_box_test']['json'][] = array( 'success', $data, 200 ); }
function wp_send_json_error( $data, $status = 400 ) { $GLOBALS['lunara_box_test']['json'][] = array( 'error', $data, $status ); }
function set_transient( $key, $value ) { $GLOBALS['lunara_box_test']['transients'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['lunara_box_test']['transients'][ $key ] ?? false; }
function delete_transient( $key ) { unset( $GLOBALS['lunara_box_test']['transients'][ $key ] ); return true; }
function get_current_screen() { return $GLOBALS['lunara_box_test']['screen']; }
function admin_url( $path = '' ) { return 'https://lunarafilm.test/wp-admin/' . $path; }
function wp_enqueue_style( $handle, $src = '' ) { $GLOBALS['lunara_box_test']['enqueued'][] = array( 'style', $handle, $src ); }
function wp_enqueue_script( $handle, $src = '' ) { $GLOBALS['lunara_box_test']['enqueued'][] = array( 'script', $handle, $src ); }
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['lunara_box_test']['enqueued'][] = array( 'data', $handle, $name, $data ); }
function wp_enqueue_media() { $GLOBALS['lunara_box_test']['enqueued'][] = array( 'media' ); }
function wp_attachment_is_image( $id ) { return in_array( (int) $id, $GLOBALS['lunara_box_test']['images'], true ); }
function wp_get_attachment_image( $id ) {
	return wp_attachment_is_image( $id ) ? '<img src="https://lunarafilm.test/uploads/' . (int) $id . '.jpg" alt="">' : '';
}
function get_posts( $args ) {
	$GLOBALS['lunara_box_test']['queries'][] = $args;
	return $GLOBALS['lunara_box_test']['found'];
}

function lunara_box_same( $expected, $actual, $message ) {
	++$GLOBALS['lunara_box_test']['checks'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function lunara_box_true( $condition, $message ) {
	lunara_box_same( true, (bool) $condition, $message );
}

/** Capture what a callback prints. */
function lunara_box_render( $callback, $argument ) {
	ob_start();
	call_user_func( $callback, $argument );
	return (string) ob_get_clean();
}

/** Parse rendered markup. */
function lunara_box_dom( $html ) {
	$document = new DOMDocument();
	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();
	return $document;
}

/**
 * The fields a browser would submit for this markup, as an unslashed array.
 *
 * @param string $html Rendered box markup.
 * @return array<string,mixed>
 */
function lunara_box_form( $html ) {
	$xpath = new DOMXPath( lunara_box_dom( $html ) );
	$pairs = array();

	foreach ( $xpath->query( '//input[@name] | //select[@name] | //textarea[@name]' ) as $node ) {
		// A browser never submits template content.
		if ( $xpath->query( 'ancestor::template', $node )->length || $node->hasAttribute( 'disabled' ) ) {
			continue;
		}

		$name = $node->getAttribute( 'name' );
		if ( false !== strpos( $name, '__INDEX__' ) ) {
			throw new RuntimeException( 'Template markup leaked into the form: ' . $name );
		}

		if ( 'select' === $node->nodeName ) {
			$options = $xpath->query( './/option', $node );
			$picked  = $xpath->query( './/option[@selected]', $node );
			$option  = $picked->length ? $picked->item( 0 ) : ( $options->length ? $options->item( 0 ) : null );
			$value   = $option ? $option->getAttribute( 'value' ) : '';
		} elseif ( 'textarea' === $node->nodeName ) {
			// A browser drops one line break right after the opening tag
			// and sends every other line break as CRLF.
			$value = str_replace( array( "\r\n", "\r" ), "\n", $node->textContent );
			$value = str_replace( "\n", "\r\n", 0 === strpos( $value, "\n" ) ? substr( $value, 1 ) : $value );
		} else {
			$type = strtolower( $node->getAttribute( 'type' ) );
			if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $node->hasAttribute( 'checked' ) ) {
				continue;
			}
			$value = $node->getAttribute( 'value' );
			// A browser drops every line break from a one-line input, and
			// a date input that does not hold a date posts nothing.
			if ( in_array( $type, array( 'text', 'date', '' ), true ) ) {
				$value = str_replace( array( "\r", "\n" ), '', $value );
			}
			if ( 'date' === $type && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
				$value = '';
			}
		}

		$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
	}

	parse_str( implode( '&', $pairs ), $form );
	return $form;
}

/** Submit a form the way WordPress hands it to a save handler: slashed. */
function lunara_box_submit( $form ) {
	$_POST = wp_slash( $form );
}

/** Forget the write log. */
function lunara_box_reset_writes() {
	$GLOBALS['lunara_box_test']['writes'] = array();
}

/** The write log. */
function lunara_box_writes() {
	return $GLOBALS['lunara_box_test']['writes'];
}

/** A stand-in post object. */
function lunara_box_post( $post_id ) {
	return (object) array(
		'ID'        => $post_id,
		'post_type' => get_post_type( $post_id ),
	);
}
