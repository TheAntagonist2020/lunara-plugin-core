<?php
/**
 * Behavior checks for one Review editor save, from the form to the last hook.
 *
 * The whole plugin is loaded as on an admin request. Every save_post_review
 * handler it registers runs in WordPress priority order. wp_update_post()
 * fires that hook again, as WordPress does, so the save the Review Intake
 * harvest makes to strip a pasted inline LUNARA DEBRIEF is a real nested
 * save with the editor form still in the request.
 *
 * Each case renders the real Review boxes, reads the form the way a browser
 * posts it, and saves the Review through wp_update_post().
 *
 * Run with: php tests/review-form-harvest-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['lunara_save_test'] = array(
	'checks'     => 0,
	'hooks'      => array(),
	'meta_boxes' => array(),
	'posts'      => array(
		101 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'The Fog of War', 'post_content' => '' ),
		102 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Godzilla', 'post_content' => '' ),
		103 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Dunkirk', 'post_content' => '' ),
	),
	'meta'       => array(
		101 => array( 'imdb_title_id' => 'tt0317910', 'release_year' => '2003' ),
		102 => array( 'imdb_title_id' => 'tt0047034', 'release_year' => '1954' ),
		103 => array( 'imdb_title_id' => 'tt5013056', 'release_year' => '2017' ),
	),
	'registered' => array(),
	'transients' => array(),
	'saves'      => array(),
	'scheduled'  => array(),
);

class WP_Post {
	public $ID = 0;
	public $post_type = '';
	public $post_status = '';
	public $post_title = '';
	public $post_content = '';
	public $post_excerpt = '';

	public function __construct( $post_id, $data ) {
		$this->ID = (int) $post_id;
		foreach ( $data as $key => $value ) {
			$this->$key = $value;
		}
	}
}

class WP_Error {
	private $code;

	public function __construct( $code = '', $message = '', $data = array() ) {
		unset( $message, $data );
		$this->code = $code;
	}

	public function get_error_code() {
		return $this->code;
	}
}

// Field-plugin tripwire. CI runs this test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';

function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_dir_url() { return 'https://example.test/wp-content/plugins/lunara-core/'; }
function register_activation_hook() {}
function register_deactivation_hook() {}
function is_admin() { return true; }
function register_post_type() {}
function register_taxonomy() {}
function register_meta() { return true; }
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function update_option() { return true; }
function flush_rewrite_rules() {}
function post_type_exists( $post_type ) {
	if ( 'movie' === $post_type && array_key_exists( 'movie_type', $GLOBALS['lunara_save_test'] ) ) {
		return (bool) $GLOBALS['lunara_save_test']['movie_type'];
	}
	return in_array( $post_type, array( 'movie', 'person', 'ledger_entry', 'review' ), true );
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['lunara_save_test']['hooks'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) { add_action( $hook, $callback, $priority, $accepted_args ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function has_action() { return false; }
function did_action() { return 0; }
function doing_action() { return false; }

// Call every callback registered for a hook, in priority order, as WordPress
// does. A stable sort keeps registration order inside one priority.
function do_action( $hook, ...$args ) {
	$callbacks = $GLOBALS['lunara_save_test']['hooks'][ $hook ] ?? array();
	$ordered   = array();
	foreach ( $callbacks as $index => $entry ) {
		$ordered[] = array( $entry[1], $index, $entry );
	}
	sort( $ordered );
	foreach ( $ordered as $row ) {
		call_user_func_array( $row[2][0], array_slice( $args, 0, $row[2][2] ) );
	}
}

function __( $text ) { return $text; }
function esc_html__( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $text ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $text ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
// Like WordPress: esc_html() and esc_attr() leave an entity that is already
// in the text as it is. esc_textarea() encodes it again.
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ) { return preg_match( '#^https?://#i', (string) $url ) ? (string) $url : ''; }
function wp_kses_post( $html ) { return (string) $html; }
function home_url( $path = '' ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
function absint( $value ) { return abs( (int) $value ); }
function selected( $selected, $current = true ) { if ( (string) $selected === (string) $current ) { echo ' selected="selected"'; } }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_html_class( $value ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( (string) $value ) ), '-' ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }

// Match WordPress's slashing boundary instead of hiding it.
function wp_unslash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_unslash', $value ); }
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_slash( $value ) {
	if ( is_array( $value ) ) { return array_map( 'wp_slash', $value ); }
	return is_string( $value ) ? addslashes( $value ) : $value;
}

function wp_create_nonce( $action ) { return 'nonce:' . $action; }
function wp_verify_nonce( $nonce, $action ) { return 'nonce:' . $action === $nonce; }
function wp_nonce_field( $action, $name ) {
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
}
function current_user_can() { return true; }
function get_current_user_id() { return 7; }
function current_time() { return '2026-12-02 01:02:03'; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
function get_current_screen() { return (object) array( 'post_type' => 'review', 'base' => 'post', 'id' => 'review' ); }
function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default' ) {
	$GLOBALS['lunara_save_test']['meta_boxes'][ $id ] = compact( 'title', 'callback', 'screen', 'context', 'priority' );
}
function remove_meta_box( $id, $screen, $context ) {
	unset( $screen, $context, $GLOBALS['lunara_save_test']['meta_boxes'][ $id ] );
}
function register_post_meta( $post_type, $key, $args ) { $GLOBALS['lunara_save_test']['registered'][ $post_type ][ $key ] = $args; return true; }
function set_transient( $key, $value ) { $GLOBALS['lunara_save_test']['transients'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['lunara_save_test']['transients'][ $key ] ?? false; }
function delete_transient( $key ) { unset( $GLOBALS['lunara_save_test']['transients'][ $key ] ); return true; }
function wp_set_object_terms() { return array(); }
function wp_next_scheduled() { return false; }
function wp_schedule_single_event( $time, $hook, $args = array() ) {
	unset( $time );
	$GLOBALS['lunara_save_test']['scheduled'][] = array( $hook, $args );
	return true;
}
function get_permalink( $post_id ) { return isset( $GLOBALS['lunara_save_test']['posts'][ $post_id ] ) ? 'https://example.test/?p=' . absint( $post_id ) : ''; }
function get_edit_post_link( $post_id ) { return 'https://example.test/wp-admin/post.php?post=' . absint( $post_id ) . '&action=edit'; }
function get_post_thumbnail_id() { return 0; }

function get_post( $post_id ) {
	$post_id = is_object( $post_id ) ? (int) $post_id->ID : (int) $post_id;
	return isset( $GLOBALS['lunara_save_test']['posts'][ $post_id ] )
		? new WP_Post( $post_id, $GLOBALS['lunara_save_test']['posts'][ $post_id ] )
		: null;
}
function get_post_type( $post_id ) { return $GLOBALS['lunara_save_test']['posts'][ (int) $post_id ]['post_type'] ?? false; }
function get_post_status( $post_id ) { return $GLOBALS['lunara_save_test']['posts'][ (int) $post_id ]['post_status'] ?? false; }
function get_the_title( $post_id ) { return $GLOBALS['lunara_save_test']['posts'][ (int) $post_id ]['post_title'] ?? ''; }

function get_post_meta( $post_id, $key, $single = true ) {
	unset( $single );
	return $GLOBALS['lunara_save_test']['meta'][ (int) $post_id ][ $key ] ?? '';
}
// Like WordPress: strip slashes, run the registered sanitizer, then store.
function update_post_meta( $post_id, $key, $value ) {
	$post_id   = (int) $post_id;
	$value     = wp_unslash( $value );
	$post_type = get_post_type( $post_id );
	$args      = $GLOBALS['lunara_save_test']['registered'][ $post_type ][ $key ] ?? array();
	if ( isset( $args['sanitize_callback'] ) ) {
		$value = call_user_func( $args['sanitize_callback'], $value, $key, 'post', $post_type );
	}
	// The database returns a stored number as text.
	if ( is_int( $value ) || is_float( $value ) ) {
		$value = (string) $value;
	}
	$GLOBALS['lunara_save_test']['meta'][ $post_id ][ $key ] = $value;
	return true;
}
function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['lunara_save_test']['meta'][ (int) $post_id ][ $key ] );
	return true;
}

// Find published Film Dossiers by an identity meta query, as the importer asks.
function get_posts( $args ) {
	$ids      = array();
	$statuses = (array) ( $args['post_status'] ?? 'publish' );
	foreach ( $GLOBALS['lunara_save_test']['posts'] as $post_id => $post ) {
		if ( $post['post_type'] !== ( $args['post_type'] ?? '' ) || ! in_array( $post['post_status'], $statuses, true ) ) {
			continue;
		}
		$matched = ! isset( $args['meta_query'] );
		foreach ( $args['meta_query'] ?? array() as $condition ) {
			if ( is_array( $condition ) && ! empty( $condition['key'] )
				&& (string) get_post_meta( $post_id, $condition['key'] ) === (string) ( $condition['value'] ?? '' ) ) {
				$matched = true;
			}
		}
		if ( $matched ) {
			$ids[] = $post_id;
		}
	}
	return $ids;
}

// Like WordPress: store the post, then fire save_post_{type} and save_post.
// Any handler that calls this again starts a nested save of the same request.
function wp_update_post( $data, $wp_error = false ) {
	unset( $wp_error );
	$data    = wp_unslash( $data );
	$post_id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['lunara_save_test']['posts'][ $post_id ] ) ) {
		return new WP_Error( 'missing', 'Missing post.' );
	}
	foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status' ) as $key ) {
		if ( array_key_exists( $key, $data ) ) {
			$GLOBALS['lunara_save_test']['posts'][ $post_id ][ $key ] = $data[ $key ];
		}
	}
	$post                                   = get_post( $post_id );
	$GLOBALS['lunara_save_test']['saves'][] = $post_id;
	do_action( 'save_post_' . $post->post_type, $post_id, $post, true );
	do_action( 'save_post', $post_id, $post, true );
	return $post_id;
}

function lunara_save_same( $expected, $actual, $message ) {
	++$GLOBALS['lunara_save_test']['checks'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function lunara_save_true( $condition, $message ) {
	lunara_save_same( true, (bool) $condition, $message );
}

/** Create a Review draft with no meta at all. */
function lunara_save_new_review( $post_id, $content = '<p>Draft.</p>' ) {
	$GLOBALS['lunara_save_test']['posts'][ $post_id ] = array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => 'Review ' . $post_id, 'post_content' => $content, 'post_excerpt' => '' );
	$GLOBALS['lunara_save_test']['meta'][ $post_id ]  = array();
}

/**
 * Render the real Review boxes and return the form a browser would post.
 *
 * The Review Controls box, the Review Details box and Debrief Studio are
 * rendered through the callbacks the plugin registered. Text area line
 * breaks are sent as CRLF and a select sends its selected option.
 */
function lunara_save_form( $post_id ) {
	$post                                      = get_post( $post_id );
	$GLOBALS['lunara_save_test']['meta_boxes'] = array();
	$_GET                                      = array( 'post' => (string) $post_id );
	// WordPress adds its own Custom Fields box before these hooks.
	add_meta_box( 'postcustom', 'Custom Fields', 'post_custom_meta_box', 'review', 'normal', 'core' );
	do_action( 'add_meta_boxes', 'review', $post );
	do_action( 'add_meta_boxes_review', $post );
	lunara_save_true( ! isset( $GLOBALS['lunara_save_test']['meta_boxes']['postcustom'] ), 'The Custom Fields box is taken off the Review editor.' );

	ob_start();
	foreach ( array( 'lunara_debrief_meta', 'lunara_review_details_meta', 'lunara_debrief_studio' ) as $box_id ) {
		lunara_save_true( isset( $GLOBALS['lunara_save_test']['meta_boxes'][ $box_id ] ), "The plugin must register the {$box_id} box on the Review editor." );
		call_user_func( $GLOBALS['lunara_save_test']['meta_boxes'][ $box_id ]['callback'], $post );
	}
	$html = (string) ob_get_clean();
	$_GET = array();

	$document = new DOMDocument();
	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();
	$xpath = new DOMXPath( $document );
	$pairs = array();
	foreach ( $xpath->query( '//input[@name] | //select[@name] | //textarea[@name]' ) as $node ) {
		// A browser never submits template content or a control owned by another form.
		if ( $xpath->query( 'ancestor::template | ancestor::dialog', $node )->length || $node->hasAttribute( 'form' ) || $node->hasAttribute( 'disabled' ) ) {
			continue;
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
			if ( in_array( $type, array( 'button', 'submit', 'search' ), true ) ) {
				continue;
			}
			$value = $node->getAttribute( 'value' );
		}
		$pairs[] = rawurlencode( $node->getAttribute( 'name' ) ) . '=' . rawurlencode( $value );
	}

	parse_str( implode( '&', $pairs ), $form );
	$form['post_ID']   = (string) $post_id;
	$form['post_type'] = 'review';
	return $form;
}

/** Post the editor form and save the Review, the way wp-admin/post.php does. */
function lunara_save_editor_save( $post_id, $form, $content ) {
	$GLOBALS['lunara_save_test']['saves'] = array();
	$_POST                                = wp_slash( $form );
	$_REQUEST                             = $_POST;
	wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $content ) ) );
	$_POST    = array();
	$_REQUEST = array();
}

require dirname( __DIR__ ) . '/lunara-core.php';
do_action( 'init' );

$debrief = '<p>Classic editor prose.</p><hr><p><strong>LUNARA DEBRIEF</strong></p><ul>'
	. '<li><strong>Score:</strong> 4.5/5</li><li><strong>Where to Watch:</strong> Theatrical | Streaming</li>'
	. '<li><strong>Theme Echo:</strong> <em>The Fog of War</em> (2003) [tt0317910] -- It carries the moral question forward.</li>'
	. '<li><strong>Counter-Program:</strong> <em>Godzilla</em> (1954) [tt0047034] -- It tells the story from beneath the bomb.</li>'
	. '<li><strong>Career Context:</strong> <em>Dunkirk</em> (2017) [tt5013056] -- It reveals the earlier experiment.</li></ul>';

$expected = array(
	'theme_echo_movie'      => '101',
	'theme_echo_note'       => 'It carries the moral question forward.',
	'counter_program_movie' => '102',
	'counter_program_note'  => 'It tells the story from beneath the bomb.',
	'career_context_movie'  => '103',
	'career_context_note'   => 'It reveals the earlier experiment.',
	'_lunara_score'         => '4.5',
	'_lunara_where'         => 'Theatrical | Streaming',
);

$harvested = static function ( $post_id ) use ( $expected ) {
	$stored = array();
	foreach ( array_keys( $expected ) as $key ) {
		$stored[ $key ] = (string) get_post_meta( $post_id, $key );
	}
	return $stored;
};

// The plugin hooks its form handlers and the harvest on save_post_review,
// and the harvest comes after the form handlers.
$priorities = array();
foreach ( $GLOBALS['lunara_save_test']['hooks']['save_post_review'] ?? array() as $entry ) {
	$name                = is_array( $entry[0] ) ? ( is_object( $entry[0][0] ) ? get_class( $entry[0][0] ) : $entry[0][0] ) . '::' . $entry[0][1] : 'closure';
	$priorities[ $name ] = $entry[1];
}
lunara_save_true( isset( $priorities['Lunara_Debrief_Studio::save'], $priorities['Lunara_Core::save_debrief_meta'], $priorities['Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save'] ), 'The Studio save, the Review Controls save and the harvest must be hooked on save_post_review.' );
lunara_save_true( $priorities['Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save'] > $priorities['Lunara_Debrief_Studio::save'], 'The harvest runs after the Studio form handler.' );

// 1. A save made by code, Quick Edit or Bulk Edit carries no editor form.
// The body of the Review and its fields are left alone.
lunara_save_new_review( 80 );
lunara_save_editor_save( 80, array(), $debrief );
lunara_save_editor_save( 80, array( 'post_ID' => '80', '_inline_edit' => 'nonce:inlineeditnonce' ), $debrief );
lunara_save_same( array(), $GLOBALS['lunara_save_test']['meta'][80], 'A save with no editor form fills no field from an inline Debrief.' );
lunara_save_true( false !== stripos( get_post( 80 )->post_content, 'LUNARA DEBRIEF' ), 'A save with no editor form leaves the Review body as it is.' );
lunara_save_same( array( 80 ), $GLOBALS['lunara_save_test']['saves'], 'A save with no editor form is one save.' );

// 2. The same content saved from the editor form. The form holds an empty
// score, an empty where-to-watch, no films and no reasons, because the
// editor only pasted the Review body.
lunara_save_new_review( 81 );
$form = lunara_save_form( 81 );
lunara_save_same( '', $form['lunara_score'], 'The form posts an empty score.' );
lunara_save_same( '', $form['lunara_debrief_studio']['theme_echo_movie'], 'The form posts no Theme Echo film.' );
lunara_save_same( 'nonce:' . Lunara_Debrief_Studio::NONCE_ACTION, $form[ Lunara_Debrief_Studio::NONCE_NAME ], 'The form carries the Studio nonce.' );
lunara_save_same( 'nonce:lunara_debrief_nonce', $form['lunara_debrief_nonce'], 'The form carries the Review Controls nonce.' );
lunara_save_editor_save( 81, $form, $debrief );
lunara_save_same( array( 81, 81 ), $GLOBALS['lunara_save_test']['saves'], 'The editor save also makes the nested save.' );
lunara_save_true( false === stripos( get_post( 81 )->post_content, 'LUNARA DEBRIEF' ), 'The inline Debrief is removed from the Review body on an editor save.' );
lunara_save_same( $expected, $harvested( 81 ), 'An editor save keeps everything the harvest filled: the nested save must not write the older form values back.' );
lunara_save_same( 'complete', get_post_meta( 81, Lunara_Review_Draft_Import_Admin::SOURCE_META )['status'] ?? '', 'The harvest records that it finished.' );
lunara_save_same( 'incomplete', (string) get_post_meta( 81, 'debrief_status' ), 'The harvested Debrief starts as Incomplete.' );

// The editor reloads and saves again without touching anything. Nothing moves.
$form   = lunara_save_form( 81 );
$before = serialize( $GLOBALS['lunara_save_test']['meta'][81] );
lunara_save_same( '101', $form['lunara_debrief_studio']['theme_echo_movie'], 'After the harvest the Studio shows the harvested film.' );
lunara_save_same( '4.5', $form['lunara_score'], 'After the harvest the Review Controls box shows the harvested score.' );
lunara_save_editor_save( 81, $form, get_post( 81 )->post_content );
lunara_save_same( $before, serialize( $GLOBALS['lunara_save_test']['meta'][81] ), 'A second, untouched editor save changes no meta.' );

// 3. The editor script had already copied the three reasons into the
// Studio text areas before the save. The films must still be harvested.
lunara_save_new_review( 82 );
$form                                                  = lunara_save_form( 82 );
$form['lunara_debrief_studio']['theme_echo_note']      = 'It carries the moral question forward.';
$form['lunara_debrief_studio']['counter_program_note'] = 'It tells the story from beneath the bomb.';
$form['lunara_debrief_studio']['career_context_note']  = 'It reveals the earlier experiment.';
lunara_save_editor_save( 82, $form, $debrief );
lunara_save_same( $expected, $harvested( 82 ), 'With the reasons already in the form, the harvested films, score and where to watch still survive the nested save.' );

// 4. What the editor chose in the form wins over the pasted Debrief.
lunara_save_new_review( 83 );
$form                                              = lunara_save_form( 83 );
$form['lunara_score']                              = '3';
$form['lunara_debrief_studio']['theme_echo_movie'] = '103';
$form['lunara_debrief_studio']['theme_echo_note']  = 'The editor wrote this reason.';
lunara_save_editor_save( 83, $form, $debrief );
lunara_save_same( '3', (string) get_post_meta( 83, '_lunara_score' ), 'A score typed in the form is kept. The harvest only fills an empty field.' );
lunara_save_same( '103', (string) get_post_meta( 83, 'theme_echo_movie' ), 'A film chosen in the form is kept.' );
lunara_save_same( 'The editor wrote this reason.', (string) get_post_meta( 83, 'theme_echo_note' ), 'A reason typed in the form is kept.' );
lunara_save_same( '102', (string) get_post_meta( 83, 'counter_program_movie' ), 'A pairing the form left empty is still harvested.' );

// 5. A field the editor emptied on purpose stays empty. Review 84 has a
// score. The editor clears it and pastes a Debrief in the same save.
lunara_save_new_review( 84 );
Lunara_Review_Metadata::write( 84, '_lunara_score', '2' );
$form = lunara_save_form( 84 );
lunara_save_same( '2', $form['lunara_score'], 'The stored score is shown.' );
$form['lunara_score'] = '';
lunara_save_editor_save( 84, $form, $debrief );
lunara_save_same( '', (string) get_post_meta( 84, '_lunara_score' ), 'A score the editor cleared is a deliberate clear. The harvest does not fill it.' );
lunara_save_same( 'Theatrical | Streaming', (string) get_post_meta( 84, '_lunara_where' ), 'A field that was only empty is still harvested in the same save.' );

// 6. A full pasted Review document also carries the film identity and the
// credits. The Review Controls and Review Details boxes post those fields
// empty, and the harvest fills them. The nested save must not empty them.
$document = "<!-- LUNARA FINAL: Whiplash (Chazelle, 2014) -->\n<!-- Post-date: 2014-10-10 -->\n<!-- Score: 4.0/5 -->\n<!-- IMDb: tt2582802 -->\n<!-- Director: Damien Chazelle -->\n"
	. '<em>A Whiplash standfirst.</em><p>Whiplash review prose.</p><hr><strong>LUNARA DEBRIEF</strong><ul>'
	. '<li><strong>Score:</strong> 4.0/5</li><li><strong>Year:</strong> 2014</li><li><strong>Where to Watch:</strong> Rent/buy (Apple TV, Prime Video, Vudu)</li>'
	. '<li><strong>Theme Echo:</strong> <em>The Fog of War</em> (2003) [tt0317910] -- It carries the central question forward.</li>'
	. '<li><strong>Counter-Program:</strong> <em>Godzilla</em> (1954) [tt0047034] -- It changes the temperature.</li>'
	. "<li><strong>Career Context:</strong> <em>Dunkirk</em> (2017) [tt5013056] -- It reveals the artist's prior experiment.</li></ul>\n"
	. "<!-- LUNARA METADATA\nFilm: Whiplash\nDirector: Damien Chazelle\nYear: 2014\nPost-date: 2014-10-10\nScore: 4.0/5\nIMDb: tt2582802\nStudio / Distributor: Sony Pictures Classics\nRuntime: 106 min\n-->";
lunara_save_new_review( 86 );
$form = lunara_save_form( 86 );
lunara_save_same( array( '', '', '' ), array( $form['lunara_director'], $form['lunara_runtime'], $form['lunara_studio'] ), 'The Review Details box posts its three fields empty.' );
lunara_save_same( array( '', '' ), array( $form['lunara_year'], $form['lunara_imdb_title_id'] ), 'The Review Controls box posts an empty year and IMDb ID.' );
lunara_save_editor_save( 86, $form, $document );
lunara_save_same(
	array(
		'_lunara_score'         => '4.0',
		'_lunara_year'          => '2014',
		'_lunara_imdb_title_id' => 'tt2582802',
		'_lunara_director'      => 'Damien Chazelle',
		'_lunara_runtime'       => '106 min',
		'_lunara_studio'        => 'Sony Pictures Classics',
		'theme_echo_movie'      => '101',
		'career_context_movie'  => '103',
	),
	array(
		'_lunara_score'         => (string) get_post_meta( 86, '_lunara_score' ),
		'_lunara_year'          => (string) get_post_meta( 86, '_lunara_year' ),
		'_lunara_imdb_title_id' => (string) get_post_meta( 86, '_lunara_imdb_title_id' ),
		'_lunara_director'      => (string) get_post_meta( 86, '_lunara_director' ),
		'_lunara_runtime'       => (string) get_post_meta( 86, '_lunara_runtime' ),
		'_lunara_studio'        => (string) get_post_meta( 86, '_lunara_studio' ),
		'theme_echo_movie'      => (string) get_post_meta( 86, 'theme_echo_movie' ),
		'career_context_movie'  => (string) get_post_meta( 86, 'career_context_movie' ),
	),
	'A full pasted document saved from the editor keeps the harvested identity, credits and films.'
);
lunara_save_true( false === stripos( get_post( 86 )->post_content, 'LUNARA DEBRIEF' ), 'The inline Debrief of a full document is removed from the Review body.' );

// 7. An ordinary editor save with no inline Debrief is one save.
lunara_save_new_review( 85 );
$form                    = lunara_save_form( 85 );
$form['lunara_director'] = 'Christopher Nolan';
lunara_save_editor_save( 85, $form, '<p>No module here.</p>' );
lunara_save_same( array( 85 ), $GLOBALS['lunara_save_test']['saves'], 'A Review with no inline Debrief is saved once.' );
lunara_save_same( 'Christopher Nolan', (string) get_post_meta( 85, '_lunara_director' ), 'The Review Details box still saves.' );
lunara_save_true( ! Lunara_Review_Draft_Import_Admin::is_harvesting(), 'The harvest flag is off outside the nested save.' );

// 8. Paste, Preview, Publish. For a draft, Preview saves the real post, so
// the harvest fills the fields and takes the Debrief out of the body. The
// editor tab is not reloaded: its form still holds the pasted text and the
// empty inputs it was loaded with. Publish posts that older form. Nothing
// the harvest filled may be emptied or recorded as cleared on purpose.
$filled_by_harvest = static function ( $post_id ) {
	$stored = array();
	foreach ( array( '_lunara_score', '_lunara_year', '_lunara_imdb_title_id', '_lunara_where', '_lunara_director', '_lunara_runtime', '_lunara_studio', 'theme_echo_movie', 'theme_echo_note', 'career_context_movie', 'debrief_status' ) as $key ) {
		$stored[ $key ] = (string) get_post_meta( $post_id, $key );
	}
	return $stored;
};
lunara_save_new_review( 87 );
$older_form = lunara_save_form( 87 );
lunara_save_editor_save( 87, $older_form, $document );
$after_preview = $filled_by_harvest( 87 );
lunara_save_same( array( '4.0', '2014', 'tt2582802', 'Damien Chazelle', '101' ), array( $after_preview['_lunara_score'], $after_preview['_lunara_year'], $after_preview['_lunara_imdb_title_id'], $after_preview['_lunara_director'], $after_preview['theme_echo_movie'] ), 'The Preview save harvests the pasted document.' );
lunara_save_editor_save( 87, $older_form, $document );
lunara_save_same( $after_preview, $filled_by_harvest( 87 ), 'Publishing from the form that was loaded before the Preview keeps every harvested field.' );
lunara_save_true( false === stripos( get_post( 87 )->post_content, 'LUNARA DEBRIEF' ), 'The Debrief pasted again by the older form is taken out of the body again.' );

// The same older form with one real edit saves that edit and nothing else.
$older_form['lunara_where'] = 'Typed before publishing';
lunara_save_editor_save( 87, $older_form, $document );
$after_preview['_lunara_where'] = 'Typed before publishing';
lunara_save_same( $after_preview, $filled_by_harvest( 87 ), 'An input the editor changed in the older form is saved, and only that one.' );

// 9. The theme registers its own sanitizer for the score and stores it as a
// number, so "4.0" reads back as "4". The harvest still finishes on the
// first save.
register_post_meta(
	'review',
	'_lunara_score',
	array(
		'sanitize_callback' => static function ( $value ) {
			$value = is_string( $value ) ? trim( $value ) : $value;
			return '' === $value || null === $value ? '' : max( 0.0, min( 5.0, (float) $value ) );
		},
	)
);
lunara_save_new_review( 88 );
lunara_save_editor_save( 88, lunara_save_form( 88 ), $document );
lunara_save_same( '4', (string) get_post_meta( 88, '_lunara_score' ), 'A 4.0/5 score is stored as the number the theme keeps.' );
lunara_save_true( false === stripos( get_post( 88 )->post_content, 'LUNARA DEBRIEF' ), 'With the score stored as a number, the inline Debrief still leaves the body on the first save.' );
lunara_save_same( 'Rent/buy (Apple TV, Prime Video, Vudu)', (string) get_post_meta( 88, '_lunara_where' ), 'Where to Watch is filled on that same save.' );
lunara_save_same( 'complete', get_post_meta( 88, Lunara_Review_Draft_Import_Admin::SOURCE_META )['status'] ?? '', 'The harvest records that it finished on that same save.' );
unset( $GLOBALS['lunara_save_test']['registered']['review']['_lunara_score'] );

// 10. A stored year the list does not offer. The box shows it as an extra
// option, and an untouched save keeps it and its archive value.
lunara_save_new_review( 89, '<p>An early film.</p>' );
foreach ( array( '1916', '2019 ', '02024' ) as $odd_year ) {
	$GLOBALS['lunara_save_test']['meta'][89] = array( '_lunara_year' => $odd_year );
	$form                                    = lunara_save_form( 89 );
	lunara_save_same( $odd_year, $form['lunara_year'], 'The stored year is the selected option: "' . $odd_year . '"' );
	lunara_save_editor_save( 89, $form, '<p>An early film.</p>' );
	lunara_save_same( array( '_lunara_year' => $odd_year ), $GLOBALS['lunara_save_test']['meta'][89], 'An untouched save keeps the stored year and records no clear: "' . $odd_year . '"' );
}

// 11. The form belongs to one Review. Review 91 is saved by code while the
// form of Review 90 is in the request. It takes nothing from that form.
lunara_save_new_review( 90 );
lunara_save_new_review( 91 );
$GLOBALS['lunara_save_test']['meta'][91] = array(
	'_lunara_score'                        => '5',
	'_lunara_year'                         => '2020',
	'_lunara_imdb_title_id'                => 'tt0000002',
	'_lunara_where'                        => 'B-where',
	'_lunara_director'                     => 'B director',
	'theme_echo_note'                      => 'Note of 91.',
	'_lunara_review_hero_banner_caption'   => 'Caption of 91',
	'_lunara_review_image_mode_hero_banner' => 'auto',
);
$other_before = $GLOBALS['lunara_save_test']['meta'][91];
$nested_done  = false;
add_action(
	'save_post_review',
	static function ( $post_id ) use ( &$nested_done ) {
		if ( 90 === (int) $post_id && ! $nested_done ) {
			$nested_done = true;
			wp_update_post( array( 'ID' => 91, 'post_excerpt' => 'Changed by code.' ) );
		}
	},
	5
);
$form                                              = lunara_save_form( 90 );
$form['lunara_score']                              = '3';
$form['lunara_year']                               = '2001';
$form['lunara_imdb_title_id']                      = 'tt0000001';
$form['lunara_where']                              = 'A-where';
$form['lunara_director']                           = 'A director';
$form['lunara_debrief_studio']['theme_echo_note']  = 'Note of 90.';
$form['lunara_review_image_studio_nonce']          = 'nonce:lunara_review_image_studio_save';
$form['lunara_review_image_mode']                  = array( 'hero_banner' => 'off' );
$form['lunara_review_image_caption']               = array( 'hero_banner' => 'Caption of 90' );
lunara_save_editor_save( 90, $form, '<p>Draft.</p>' );
lunara_save_true( $nested_done, 'The other Review was saved by code during the request.' );
lunara_save_same( array( '3', 'A director', 'Note of 90.', 'Caption of 90' ), array( (string) get_post_meta( 90, '_lunara_score' ), (string) get_post_meta( 90, '_lunara_director' ), (string) get_post_meta( 90, 'theme_echo_note' ), (string) get_post_meta( 90, '_lunara_review_hero_banner_caption' ) ), 'The Review the form belongs to is saved from it.' );
lunara_save_same( $other_before, array_intersect_key( $GLOBALS['lunara_save_test']['meta'][91], $other_before ), 'The other Review keeps its score, year, IMDb ID, where to watch, director, note, caption and image mode.' );

// 12. A save hook throws inside the nested save and the caller catches it,
// as a command-line loop would. The harvest flag must be off afterwards,
// or every later Review save in the process would be skipped.
lunara_save_new_review( 92 );
$throw_once = true;
add_action(
	'save_post_review',
	static function ( $post_id ) use ( &$throw_once ) {
		if ( 92 === (int) $post_id && $throw_once && Lunara_Review_Draft_Import_Admin::is_harvesting() ) {
			$throw_once = false;
			throw new RuntimeException( 'Another plugin failed inside the nested save.' );
		}
	},
	1
);
$caught = false;
try {
	lunara_save_editor_save( 92, lunara_save_form( 92 ), $debrief );
} catch ( RuntimeException $error ) {
	$caught = true;
}
$_POST    = array();
$_REQUEST = array();
lunara_save_true( $caught, 'The hook threw inside the nested save.' );
lunara_save_true( ! Lunara_Review_Draft_Import_Admin::is_harvesting(), 'The harvest flag is off after a nested save that threw.' );
lunara_save_new_review( 93 );
$form                 = lunara_save_form( 93 );
$form['lunara_score'] = '2.5';
lunara_save_editor_save( 93, $form, $debrief );
lunara_save_same( '2.5', (string) get_post_meta( 93, '_lunara_score' ), 'A later Review save in the same process is handled as usual.' );
lunara_save_same( '101', (string) get_post_meta( 93, 'theme_echo_movie' ), 'A later pasted Debrief is harvested as usual.' );

// 12b. Screening / embargo disclosure renders with a hidden Lunara_Form_Copy
// textarea, survives nested inline Debrief harvest, stays untouched on reload,
// and deletes its meta row when deliberately cleared.
lunara_save_new_review( 95 );
$form = lunara_save_form( 95 );
lunara_save_true( array_key_exists( 'lunara_screening_note', $form ), 'Review Controls renders the optional screening disclosure textarea.' );
lunara_save_true( array_key_exists( 'lunara_screening_note', $form[ Lunara_Form_Copy::REVIEW_CONTROLS ] ?? array() ), 'Review Controls emits a hidden copy for the screening disclosure.' );
$form['lunara_screening_note'] = "Screened via official press screener (Critic's Preview \\ DFW).";
lunara_save_editor_save( 95, $form, $debrief );
lunara_save_same(
	"Screened via official press screener (Critic's Preview \\ DFW).",
	(string) get_post_meta( 95, '_lunara_screening_note' ),
	'Screening disclosure survives nested inline Debrief harvest and slashing intact.'
);
lunara_save_same( '101', (string) get_post_meta( 95, 'theme_echo_movie' ), 'Inline Debrief harvest still populates Debrief pairings alongside screening disclosure.' );
$form_reload   = lunara_save_form( 95 );
$meta_reloaded = serialize( $GLOBALS['lunara_save_test']['meta'][95] );
lunara_save_editor_save( 95, $form_reload, get_post( 95 )->post_content );
lunara_save_same( $meta_reloaded, serialize( $GLOBALS['lunara_save_test']['meta'][95] ), 'An untouched reload save leaves _lunara_screening_note and all other meta unchanged.' );
$form_reload['lunara_screening_note'] = '';
lunara_save_editor_save( 95, $form_reload, get_post( 95 )->post_content );
lunara_save_true( ! array_key_exists( '_lunara_screening_note', $GLOBALS['lunara_save_test']['meta'][95] ), 'Deliberately clearing the screening disclosure deletes _lunara_screening_note.' );

// 12c. Legacy PAIR IT WITH fallback renders full canonical Debrief role labels
// (Theme Echo, Counter Program, Career Context — no Optional qualifier).
$GLOBALS['lunara_save_test']['movie_type'] = false;
ob_start();
call_user_func( $GLOBALS['lunara_save_test']['meta_boxes']['lunara_debrief_meta']['callback'], get_post( 95 ) );
$legacy_box_html = (string) ob_get_clean();
$GLOBALS['lunara_save_test']['movie_type'] = true;
lunara_save_true( false !== strpos( $legacy_box_html, '<label for="lunara_theme_echo">Theme Echo</label>' ), 'Legacy fallback labels Theme Echo in full.' );
lunara_save_true( false !== strpos( $legacy_box_html, '<label for="lunara_counter_program">Counter Program</label>' ), 'Legacy fallback labels Counter Program in full.' );
lunara_save_true( false !== strpos( $legacy_box_html, '<label for="lunara_career_context">Career Context</label>' ), 'Legacy fallback labels Career Context in full without (Optional).' );
lunara_save_true( false === strpos( $legacy_box_html, 'Context (Optional)' ), 'Legacy fallback drops the outdated Context (Optional) label.' );

// 13. A background autosave of a draft saves the real post. It harvests
// nothing and leaves the body alone. Checked last: the constant stays.
lunara_save_new_review( 94 );
$form = lunara_save_form( 94 );
define( 'DOING_AUTOSAVE', true );
lunara_save_editor_save( 94, $form, $debrief );
lunara_save_same( array(), $GLOBALS['lunara_save_test']['meta'][94], 'An autosave fills no field.' );
lunara_save_true( false !== stripos( get_post( 94 )->post_content, 'LUNARA DEBRIEF' ), 'An autosave leaves the pasted Debrief in the body.' );

echo 'Review form and harvest regression checks passed (' . $GLOBALS['lunara_save_test']['checks'] . " checks).\n";
