<?php
/**
 * Behavior checks for the native, Review-owned Debrief Studio.
 *
 * No field plugin is loaded. The tripwire functions below throw if any
 * runtime code calls one. The Studio is rendered, saved and searched through
 * the hooks it registers, with post meta as the only store.
 *
 * tests/fixtures/debrief-studio-editor.php includes this file in render-only
 * mode to give the browser test the real editor markup.
 *
 * Run with: php tests/debrief-studio-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://example.test/wp-content/plugins/lunara-core/' );
define( 'LUNARA_CORE_VERSION', 'test-core-version' );

$GLOBALS['lunara_studio_test'] = array(
    'checks'        => 0,
    'posts'         => array(
        10 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Source Film' ),
        11 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Theme Film' ),
        12 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Counter Film' ),
        13 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Career Film' ),
        14 => array( 'post_type' => 'movie', 'post_status' => 'draft', 'title' => 'Draft Film' ),
        15 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => '' ),
        16 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Missing IMDb Film' ),
        17 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Missing Permalink Film', 'permalink' => '' ),
        18 => array( 'post_type' => 'movie', 'post_status' => 'private', 'title' => 'Private Film' ),
        19 => array( 'post_type' => 'movie', 'post_status' => 'trash', 'title' => 'Trashed Film' ),
        50 => array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Film Poster Attachment' ),
        60 => array( 'post_type' => 'post', 'post_status' => 'publish', 'title' => 'A Film Essay' ),
        98 => array( 'post_type' => 'review', 'post_status' => 'auto-draft', 'title' => '' ),
        99 => array( 'post_type' => 'review', 'post_status' => 'publish', 'title' => 'Source Review' ),
    ),
    'meta'          => array(
        10 => array( 'imdb_title_id' => 'tt0000010', 'release_year' => '2024' ),
        11 => array( 'imdb_title_id' => 'tt0000011', 'release_year' => '2020' ),
        12 => array( 'imdb_title_id' => 'tt0000012', 'release_year' => '2015' ),
        13 => array( 'imdb_title_id' => 'tt0000013', 'release_year' => '2010' ),
        14 => array( 'imdb_title_id' => 'tt0000014', 'release_year' => '2025' ),
        15 => array( 'imdb_title_id' => 'tt0000015', 'release_year' => '2023' ),
        16 => array( 'release_year' => '2022' ),
        17 => array( 'imdb_title_id' => 'tt0000017', 'release_year' => '2021' ),
        18 => array( 'imdb_title_id' => 'tt0000018', 'release_year' => '2019' ),
        19 => array( 'imdb_title_id' => 'tt0000019', 'release_year' => '2018' ),
        99 => array( '_lunara_imdb_title_id' => 'tt0000010', '_lunara_year' => '2024' ),
    ),
    'entity_graph_enabled' => true,
    'movie_type'    => true,
    'hooks'         => array(),
    'meta_boxes'    => array(),
    'transients'    => array(),
    'denied_caps'   => array(),
    'denied_posts'  => array(),
    'revisions'     => array(),
    'user_id'       => 7,
    'screen'        => null,
    'styles'        => array(),
    'scripts'       => array(),
    'localized'     => array(),
    'fail_meta_key' => '',
);

/** One JSON answer of an admin-ajax handler. WordPress ends the request there. */
class Lunara_Studio_Test_Json extends Exception {
    public $success;
    public $data;
    public $status;

    public function __construct( $success, $data, $status ) {
        parent::__construct( 'json' );
        $this->success = $success;
        $this->data    = $data;
        $this->status  = $status;
    }
}

class WP_Post {
    public $ID = 0;
    public $post_type = '';
}

// Field-plugin tripwire. CI runs this test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';
// The Studio never performs remote HTTP.
function wp_remote_get() { throw new LogicException( 'wp_remote_get() was called.' ); }
function wp_remote_post() { throw new LogicException( 'wp_remote_post() was called.' ); }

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
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_html_class( $value ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value ); }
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

function apply_filters( $hook, $value ) {
    return 'lunara_enable_entity_graph' === $hook ? $GLOBALS['lunara_studio_test']['entity_graph_enabled'] : $value;
}
function add_filter() {}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['lunara_studio_test']['hooks'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
// Call every callback registered for a hook, in priority order, as WordPress does.
function do_action( $hook, ...$args ) {
    $callbacks = $GLOBALS['lunara_studio_test']['hooks'][ $hook ] ?? array();
    usort( $callbacks, static function ( $a, $b ) { return $a[1] <=> $b[1]; } );
    foreach ( $callbacks as $entry ) {
        call_user_func_array( $entry[0], array_slice( $args, 0, $entry[2] ) );
    }
}
function post_type_exists( $post_type ) { return 'movie' === $post_type && $GLOBALS['lunara_studio_test']['movie_type']; }
function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default' ) {
    $GLOBALS['lunara_studio_test']['meta_boxes'][ $id ] = compact( 'title', 'callback', 'screen', 'context', 'priority' );
}
function remove_meta_box( $id, $screen, $context ) {
    unset( $screen, $context, $GLOBALS['lunara_studio_test']['meta_boxes'][ $id ] );
}
function register_post_meta() { return true; }

function wp_create_nonce( $action ) { return 'nonce:' . $action; }
function wp_verify_nonce( $nonce, $action ) { return 'nonce:' . $action === $nonce; }
function wp_nonce_field( $action, $name ) {
    echo '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
}
// Like WordPress: a bad nonce ends the request with 403.
function check_ajax_referer( $action, $query_arg ) {
    $nonce = isset( $_REQUEST[ $query_arg ] ) ? (string) $_REQUEST[ $query_arg ] : '';
    if ( ! wp_verify_nonce( $nonce, $action ) ) {
        throw new Lunara_Studio_Test_Json( false, '-1', 403 );
    }
    return 1;
}
function wp_send_json_success( $data = null, $status = 200 ) { throw new Lunara_Studio_Test_Json( true, $data, $status ); }
function wp_send_json_error( $data = null, $status = 200 ) { throw new Lunara_Studio_Test_Json( false, $data, $status ); }

function get_current_user_id() { return $GLOBALS['lunara_studio_test']['user_id']; }
function current_user_can( $capability, $post_id = 0 ) {
    if ( in_array( $capability, $GLOBALS['lunara_studio_test']['denied_caps'], true ) ) {
        return false;
    }
    return ! in_array( (int) $post_id, $GLOBALS['lunara_studio_test']['denied_posts'], true );
}
function wp_is_post_revision( $post_id ) { return in_array( (int) $post_id, $GLOBALS['lunara_studio_test']['revisions'], true ); }
function wp_is_post_autosave() { return false; }
function get_current_screen() { return $GLOBALS['lunara_studio_test']['screen']; }
function wp_enqueue_style( $handle, $src ) { $GLOBALS['lunara_studio_test']['styles'][ $handle ] = $src; }
function wp_enqueue_script( $handle, $src ) { $GLOBALS['lunara_studio_test']['scripts'][ $handle ] = $src; }
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['lunara_studio_test']['localized'][ $name ] = $data; }

function set_transient( $key, $value ) { $GLOBALS['lunara_studio_test']['transients'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['lunara_studio_test']['transients'][ $key ] ?? false; }
function delete_transient( $key ) { unset( $GLOBALS['lunara_studio_test']['transients'][ $key ] ); return true; }

function get_post_type( $post_id ) { return $GLOBALS['lunara_studio_test']['posts'][ $post_id ]['post_type'] ?? ''; }
function get_post_status( $post_id ) { return $GLOBALS['lunara_studio_test']['posts'][ $post_id ]['post_status'] ?? ''; }
function get_the_title( $post_id ) { return $GLOBALS['lunara_studio_test']['posts'][ $post_id ]['title'] ?? ''; }
function get_post_meta( $post_id, $key ) { return $GLOBALS['lunara_studio_test']['meta'][ $post_id ][ $key ] ?? ''; }
function update_post_meta( $post_id, $key, $value ) {
    if ( $key === $GLOBALS['lunara_studio_test']['fail_meta_key'] ) {
        return false;
    }
    $GLOBALS['lunara_studio_test']['meta'][ $post_id ][ $key ] = wp_unslash( $value );
    return true;
}
function delete_post_meta( $post_id, $key ) {
    unset( $GLOBALS['lunara_studio_test']['meta'][ $post_id ][ $key ] );
    return true;
}

function get_permalink( $post_id ) {
    if ( array_key_exists( 'permalink', $GLOBALS['lunara_studio_test']['posts'][ $post_id ] ?? array() ) ) {
        return $GLOBALS['lunara_studio_test']['posts'][ $post_id ]['permalink'];
    }
    return isset( $GLOBALS['lunara_studio_test']['posts'][ $post_id ] ) ? 'https://example.test/movies/' . absint( $post_id ) . '/' : '';
}
function get_post_thumbnail_id( $post_id ) { return in_array( $post_id, array( 10, 11, 12, 13 ), true ) ? 500 + $post_id : 0; }
function wp_get_attachment_image( $attachment_id, $size, $icon, $attrs ) {
    return '<img src="https://example.test/media/' . absint( $attachment_id ) . '.jpg" alt="' . esc_attr( $attrs['alt'] ?? '' ) . '">';
}
function lunara_get_oscar_ledger_counts( $imdb_id ) {
    return 'tt0000012' === $imdb_id ? array( 'noms' => 5, 'wins' => 2 ) : array( 'noms' => 0, 'wins' => 0 );
}
function lunara_get_internal_title_reference_url( $imdb_id ) { return home_url( '/oscars/title/' . strtolower( (string) $imdb_id ) . '/' ); }
function get_edit_post_link( $post_id ) { return 'https://example.test/wp-admin/post.php?post=' . absint( $post_id ) . '&action=edit'; }

// A small WP_Query: post type, statuses, an OR meta query, a title search
// and the page size.
function get_posts( $args ) {
    $ids      = array();
    $statuses = (array) ( $args['post_status'] ?? 'publish' );
    $search   = isset( $args['s'] ) ? strtolower( (string) $args['s'] ) : '';
    foreach ( $GLOBALS['lunara_studio_test']['posts'] as $post_id => $post ) {
        if ( $post['post_type'] !== ( $args['post_type'] ?? '' ) || ! in_array( $post['post_status'], $statuses, true ) ) {
            continue;
        }
        if ( '' !== $search && false === strpos( strtolower( $post['title'] ), $search ) ) {
            continue;
        }
        if ( isset( $args['meta_query'] ) ) {
            $matched = false;
            foreach ( $args['meta_query'] as $condition ) {
                if ( is_array( $condition ) && ! empty( $condition['key'] )
                    && (string) ( $GLOBALS['lunara_studio_test']['meta'][ $post_id ][ $condition['key'] ] ?? '' ) === (string) ( $condition['value'] ?? '' ) ) {
                    $matched = true;
                }
            }
            if ( ! $matched ) {
                continue;
            }
        }
        $ids[] = $post_id;
    }
    $limit = (int) ( $args['posts_per_page'] ?? 5 );
    return $limit > 0 ? array_slice( $ids, 0, $limit ) : $ids;
}

function lunara_studio_assert_same( $expected, $actual, $message ) {
    ++$GLOBALS['lunara_studio_test']['checks'];
    if ( $expected !== $actual ) {
        throw new RuntimeException( $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) );
    }
}

function lunara_studio_assert_true( $condition, $message ) {
    ++$GLOBALS['lunara_studio_test']['checks'];
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

/**
 * Fire the Review editor's meta box hook and return the Studio box, if any.
 *
 * WordPress adds its own Custom Fields box before that hook.
 */
function lunara_studio_meta_box() {
    $GLOBALS['lunara_studio_test']['meta_boxes'] = array();
    add_meta_box( 'postcustom', 'Custom Fields', 'post_custom_meta_box', 'review', 'normal', 'core' );
    do_action( 'add_meta_boxes_review', (object) array( 'ID' => 99 ) );
    return $GLOBALS['lunara_studio_test']['meta_boxes'][ Lunara_Debrief_Studio::META_BOX_ID ] ?? null;
}

/** Render the Studio box for one Review, the way the editor screen does. */
function lunara_studio_render( $review_id ) {
    $box  = lunara_studio_meta_box();
    $post = new WP_Post();
    $post->ID        = $review_id;
    $post->post_type = 'review';
    $_GET = array( 'post' => $review_id );
    ob_start();
    call_user_func( $box['callback'], $post );
    return (string) ob_get_clean();
}

function lunara_studio_xpath( $html ) {
    $document = new DOMDocument();
    libxml_use_internal_errors( true );
    $document->loadHTML( '<?xml encoding="utf-8"?><div id="lunara-test-root">' . $html . '</div>' );
    libxml_clear_errors();
    return new DOMXPath( $document );
}

/**
 * The Studio form of one Review, read the way a browser posts it.
 *
 * A select posts its selected option, or its first option. A text area
 * loses one line break right after its opening tag and posts every other
 * line break as CRLF. The hidden copies are read the same way.
 *
 * @param int $review_id Review ID.
 * @return array<string,mixed> Unslashed request fields. Empty when the Studio is not on the screen.
 */
function lunara_studio_browser_form( $review_id ) {
    if ( null === lunara_studio_meta_box() ) {
        return array();
    }

    $query = $_GET;
    $xpath = lunara_studio_xpath( lunara_studio_render( $review_id ) );
    $_GET  = $query;
    $pairs = array();
    foreach ( $xpath->query( '//input[@name] | //select[@name] | //textarea[@name]' ) as $node ) {
        $name = $node->getAttribute( 'name' );
        if ( $node->hasAttribute( 'form' ) || $node->hasAttribute( 'disabled' )
            || ( 0 !== strpos( $name, Lunara_Debrief_Studio::FIELD_NAME . '[' ) && 0 !== strpos( $name, Lunara_Debrief_Studio::COPY_NAME ) )
        ) {
            continue;
        }
        if ( 'select' === $node->nodeName ) {
            $picked = $xpath->query( './/option[@selected]', $node );
            $first  = $xpath->query( './/option', $node );
            $value  = $picked->length ? $picked->item( 0 )->getAttribute( 'value' ) : $first->item( 0 )->getAttribute( 'value' );
        } elseif ( 'textarea' === $node->nodeName ) {
            $value = str_replace( array( "\r\n", "\r" ), "\n", $node->textContent );
            $value = str_replace( "\n", "\r\n", 0 === strpos( $value, "\n" ) ? substr( $value, 1 ) : $value );
        } else {
            $value = $node->getAttribute( 'value' );
        }
        $pairs[] = rawurlencode( $node->getAttribute( 'name' ) ) . '=' . rawurlencode( $value );
    }
    parse_str( implode( '&', $pairs ), $form );
    return $form;
}

/**
 * Submit the Review form: fire save_post_review with a slashed $_POST.
 *
 * The form is the one the editor screen shows now, with the Studio fields
 * changed to $fields. To post an older form, pass its hidden copies and
 * their end marker in $extra.
 *
 * @param array<string,mixed> $fields Studio fields, unslashed, by name.
 * @param array<string,mixed> $extra  Other request fields. "nonce" => false omits the nonce.
 */
function lunara_studio_submit( $fields, $extra = array(), $post_id = 99 ) {
    $shown = lunara_studio_browser_form( $post_id );
    unset( $shown[ Lunara_Debrief_Studio::FIELD_NAME ] );
    $extra = array_merge( $shown, $extra );
    $_POST = array( 'post_ID' => (string) $post_id );
    if ( ! array_key_exists( 'nonce', $extra ) ) {
        $_POST[ Lunara_Debrief_Studio::NONCE_NAME ] = wp_create_nonce( Lunara_Debrief_Studio::NONCE_ACTION );
    } elseif ( false !== $extra['nonce'] ) {
        $_POST[ Lunara_Debrief_Studio::NONCE_NAME ] = $extra['nonce'];
    }
    unset( $extra['nonce'] );
    if ( null !== $fields ) {
        $_POST[ Lunara_Debrief_Studio::FIELD_NAME ] = wp_slash( $fields );
    }
    $_POST = array_merge( $_POST, wp_slash( $extra ) );

    $post = new WP_Post();
    $post->ID        = $post_id;
    $post->post_type = get_post_type( $post_id );
    do_action( 'save_post_review', $post_id, $post, true );
    $_POST = array();
}

function lunara_studio_fields( $status, $movie_ids = array(), $reasons = array(), $editor_note = '' ) {
    $fields = array( 'debrief_status' => $status, 'debrief_editor_note' => $editor_note );
    $index  = 0;
    foreach ( Lunara_Debrief_Contract::roles() as $definition ) {
        $fields[ $definition['movie_field'] ]  = (string) ( $movie_ids[ $index ] ?? '' );
        $fields[ $definition['reason_field'] ] = $reasons[ $index ] ?? '';
        ++$index;
    }
    return $fields;
}

function lunara_studio_validate( $status, $movie_ids, $reasons, $source_imdb = 'tt0000010' ) {
    $values = lunara_studio_fields( $status, $movie_ids, $reasons );
    foreach ( Lunara_Debrief_Contract::roles() as $definition ) {
        $values[ $definition['movie_field'] ] = (int) $values[ $definition['movie_field'] ];
    }
    return Lunara_Debrief_Studio::validate_values( 99, $values, $source_imdb )['errors'];
}

/** Call the picker's admin-ajax handler and return its JSON answer. */
function lunara_studio_search( $request ) {
    $_POST    = $request;
    $_REQUEST = $request;
    try {
        do_action( 'wp_ajax_' . Lunara_Debrief_Studio::SEARCH_ACTION );
    } catch ( Lunara_Studio_Test_Json $json ) {
        $_POST    = array();
        $_REQUEST = array();
        return $json;
    }
    throw new RuntimeException( 'The search handler must always answer with JSON.' );
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
require dirname( __DIR__ ) . '/includes/class-lunara-debrief-studio.php';
require dirname( __DIR__ ) . '/includes/class-lunara-movie-import-admin.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-workspace.php';

Lunara_Debrief_Studio::init();
Lunara_Movie_Import_Admin::init();

if ( defined( 'LUNARA_DEBRIEF_STUDIO_RENDER_ONLY' ) ) {
    // The browser fixture: the workspace shell, then the Studio inside the
    // postbox WordPress builds from the registered meta box ID.
    $GLOBALS['lunara_studio_test']['meta'][99] = array_merge(
        $GLOBALS['lunara_studio_test']['meta'][99],
        array( 'theme_echo_movie' => '11', 'theme_echo_note' => 'Saved theme reason.' )
    );
    $post = new WP_Post();
    $post->ID        = 99;
    $post->post_type = 'review';
    Lunara_Review_Workspace::render_workspace( $post );
    echo '<div id="' . esc_attr( Lunara_Debrief_Studio::META_BOX_ID ) . '" class="postbox closed"><div class="postbox-header"><h2>' . esc_html( lunara_studio_meta_box()['title'] ) . '</h2></div><div class="inside">';
    echo lunara_studio_render( 99 );
    echo '</div></div>';
    return;
}

// 1. Availability needs Film Dossiers and nothing else.
$GLOBALS['lunara_studio_test']['entity_graph_enabled'] = false;
lunara_studio_assert_true( Lunara_Debrief_Studio::is_available(), 'The Studio must be available with no field plugin, even when the entity-graph filter is off.' );
$GLOBALS['lunara_studio_test']['entity_graph_enabled'] = true;
$GLOBALS['lunara_studio_test']['movie_type'] = false;
lunara_studio_assert_true( ! Lunara_Debrief_Studio::is_available(), 'Without the Film Dossier post type there is nothing to pick, so the Studio is unavailable.' );
lunara_studio_assert_same( null, lunara_studio_meta_box(), 'An unavailable Studio must not add its box.' );
$GLOBALS['lunara_studio_test']['meta'][99]['theme_echo_note'] = 'Kept.';
lunara_studio_submit( lunara_studio_fields( 'incomplete', array(), array( 'Replaced.' ) ) );
lunara_studio_assert_same( 'Kept.', get_post_meta( 99, 'theme_echo_note' ), 'An unavailable Studio must not save.' );
unset( $GLOBALS['lunara_studio_test']['meta'][99]['theme_echo_note'] );
$GLOBALS['lunara_studio_test']['movie_type'] = true;

foreach ( array_keys( $GLOBALS['lunara_studio_test']['hooks'] ) as $hook ) {
    lunara_studio_assert_true( 0 !== strpos( $hook, 'acf/' ), "No field-plugin hook may be registered: {$hook}" );
}

// 2. The box is a native meta box on the Review editor.
$box = lunara_studio_meta_box();
lunara_studio_assert_true( is_array( $box ) && is_callable( $box['callback'] ), 'The Studio must add a native meta box on the Review editor.' );
lunara_studio_assert_same( 'review', $box['screen'], 'The Studio box must stay scoped to the Review post type.' );
lunara_studio_assert_same( 'Debrief Studio', $box['title'], 'The box must keep its name.' );

$fields = Lunara_Debrief_Contract::studio_fields();
lunara_studio_assert_same( 10, count( $fields ), 'The Studio has a source summary, a status, a note, three film and reason pairs, and a preview.' );
lunara_studio_assert_same(
    array( 'debrief_status', 'debrief_editor_note', 'theme_echo_movie', 'theme_echo_note', 'counter_program_movie', 'counter_program_note', 'career_context_movie', 'career_context_note' ),
    array_keys( Lunara_Debrief_Contract::storage_fields() ),
    'The Studio must store the same eight meta keys it always used.'
);

// 3. Rendering: plain inputs that carry the saved values, escaped.
$GLOBALS['lunara_studio_test']['meta'][99] = array_merge(
    $GLOBALS['lunara_studio_test']['meta'][99],
    array(
        'debrief_status'        => 'ready',
        'debrief_editor_note'   => 'Check the </textarea><script>alert(1)</script> note.',
        'theme_echo_movie'      => '11',
        'theme_echo_note'       => 'Theme "reason" & more.',
        'counter_program_movie' => '14',
        'counter_program_note'  => '',
    )
);
$launchers = array();
add_action( Lunara_Debrief_Studio::MOVIE_HOOK, static function ( $field ) use ( &$launchers ) { $launchers[] = $field; } );
$meta_before_render = serialize( $GLOBALS['lunara_studio_test']['meta'] );
$html  = lunara_studio_render( 99 );
$xpath = lunara_studio_xpath( $html );
lunara_studio_assert_same( $meta_before_render, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'Rendering the Studio must not write or migrate anything.' );
lunara_studio_assert_same( 0, $xpath->query( '//script' )->length, 'A stored note must never become markup.' );
lunara_studio_assert_same( 0, $xpath->query( '//form' )->length, 'The Studio must not nest a form inside the Review form.' );
lunara_studio_assert_same(
    wp_create_nonce( Lunara_Debrief_Studio::NONCE_ACTION ),
    $xpath->evaluate( 'string(//input[@name="' . Lunara_Debrief_Studio::NONCE_NAME . '"]/@value)' ),
    'The box must carry its own nonce.'
);
lunara_studio_assert_same( 'ready', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[debrief_status]"]/option[@selected]/@value)' ), 'The saved status must be selected.' );
lunara_studio_assert_same( 3, $xpath->query( '//select[@name="lunara_debrief_studio[debrief_status]"]/option' )->length, 'The status offers Incomplete, Ready and Published.' );
lunara_studio_assert_same(
    'Check the </textarea><script>alert(1)</script> note.',
    $xpath->evaluate( 'string(//textarea[@name="lunara_debrief_studio[debrief_editor_note]"])' ),
    'The private note must round-trip as text.'
);
lunara_studio_assert_same( 'Theme "reason" & more.', $xpath->evaluate( 'string(//textarea[@name="lunara_debrief_studio[theme_echo_note]"])' ), 'A saved reason must be shown in its textarea.' );
lunara_studio_assert_same( '11', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[theme_echo_movie]"]/option[@selected]/@value)' ), 'The saved Film Dossier must be the selected option.' );
lunara_studio_assert_same( 'Theme Film (2020)', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[theme_echo_movie]"]/option[@selected])' ), 'The saved Film Dossier is named by title and year.' );
lunara_studio_assert_same( 'publish', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[theme_echo_movie]"]/option[@selected]/@data-status)' ), 'Published companion option carries data-status="publish".' );
lunara_studio_assert_same( 'tt0000011', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[theme_echo_movie]"]/option[@selected]/@data-imdb-id)' ), 'Published companion option carries its normalized IMDb ID.' );
lunara_studio_assert_same( '1', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[theme_echo_movie]"]/option[@selected]/@data-public)' ), 'Published complete companion option carries data-public="1".' );
lunara_studio_assert_same( 'Draft Film (2025) - Draft', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[counter_program_movie]"]/option[@selected])' ), 'A saved draft Film Dossier must say that it is a draft.' );
lunara_studio_assert_same( 'draft', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[counter_program_movie]"]/option[@selected]/@data-status)' ), 'Draft companion option carries data-status="draft".' );
lunara_studio_assert_same( '0', $xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[counter_program_movie]"]/option[@selected]/@data-public)' ), 'Draft companion option carries data-public="0".' );
lunara_studio_assert_same( 0, $xpath->query( '//select[@name="lunara_debrief_studio[career_context_movie]"]/option[@selected]' )->length, 'An empty pairing has no selected film.' );
lunara_studio_assert_same( 3, $xpath->query( '//select[@data-lunara-debrief-movie]/option[@value=""]' )->length, 'Every picker must offer "no film", so a pairing can be cleared.' );
lunara_studio_assert_same( 3, $xpath->query( '//input[@type="search"][@data-lunara-debrief-movie-search]' )->length, 'Every film field has a search box.' );
lunara_studio_assert_same( 0, $xpath->query( '//input[@type="search"][@name]' )->length, 'A search box has no name, so it is never submitted.' );
foreach ( $xpath->query( '//input[@type="search"]' ) as $search_input ) {
    $owner = $search_input->getAttribute( 'form' );
    lunara_studio_assert_true( '' !== $owner && 0 === $xpath->query( '//*[@id="' . $owner . '"]' )->length, 'A search box must be owned by no form, so Enter cannot save the Review.' );
}
foreach ( Lunara_Debrief_Contract::studio_fields() as $field ) {
    lunara_studio_assert_same( 1, $xpath->query( '//*[@data-key="' . $field['key'] . '"]' )->length, "The field wrapper for {$field['name']} must carry its key for the Review Intake script." );
}
foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
    lunara_studio_assert_same( 1, $xpath->query( '//*[@data-key="' . $definition['reason_field_key'] . '"]//textarea' )->length, "The {$role} reason must be a textarea inside its keyed wrapper." );
    lunara_studio_assert_same(
        1,
        $xpath->query( '//*[@data-lunara-debrief-film-field][@data-role="' . $role . '"]//*[@data-lunara-movie-import-launcher][@data-role="' . $role . '"]' )->length,
        "The Movie importer must print its {$role} launcher inside that film field."
    );
}
lunara_studio_assert_same(
    array( 'field_lunara_review_theme_echo_movie', 'field_lunara_review_counter_program_movie', 'field_lunara_review_career_context_movie' ),
    array_column( $launchers, 'key' ),
    'The launcher hook must fire once under each film picker, with that field key.'
);
lunara_studio_assert_same( 3, $xpath->query( '//dialog[@data-lunara-movie-import-dialog]' )->length, 'A saved Review gets the three importer dialogs through the native hook.' );
lunara_studio_assert_same( 3, $xpath->query( '//*[@data-key="' . Lunara_Debrief_Contract::FIELD_PREVIEW_KEY . '"]//*[@data-lunara-debrief-preview]//article' )->length, 'The saved preview must render its three cards inside the preview slot.' );
lunara_studio_assert_true( false !== strpos( $html, 'Source Film' ), 'The overview must name the reviewed film.' );

// A new Review renders an empty Studio with the default status.
$new_xpath = lunara_studio_xpath( lunara_studio_render( 98 ) );
lunara_studio_assert_same( 'incomplete', $new_xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[debrief_status]"]/option[@selected]/@value)' ), 'A Review with no saved status starts as Incomplete.' );
lunara_studio_assert_same( 0, $new_xpath->query( '//dialog' )->length, 'An unsaved Review must not expose the remote importer dialog.' );

// 4. Saving. A programmatic save has no nonce and must change nothing.
$GLOBALS['lunara_studio_test']['meta'][99] = array( '_lunara_imdb_title_id' => 'tt0000010', '_lunara_year' => '2024' );
$clean  = serialize( $GLOBALS['lunara_studio_test']['meta'] );
$filled = lunara_studio_fields( 'incomplete', array( 11, 12, 13 ), array( 'Theme reason.', 'Counter reason.', 'Career reason.' ), 'Note.' );

lunara_studio_submit( $filled, array( 'nonce' => false ) );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A save with no Studio nonce (wp_update_post) must change nothing.' );
lunara_studio_submit( $filled, array( 'nonce' => 'nonce:another_action' ) );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A save with a wrong nonce must change nothing.' );
lunara_studio_submit( $filled, array( 'nonce' => array( 'nonce:' . Lunara_Debrief_Studio::NONCE_ACTION ) ) );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A malformed nonce must change nothing.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array( 99 );
lunara_studio_submit( $filled );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A user who cannot edit the Review must change nothing.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array();
$GLOBALS['lunara_studio_test']['revisions'] = array( 99 );
lunara_studio_submit( $filled );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A revision save must change nothing.' );
$GLOBALS['lunara_studio_test']['revisions'] = array();
lunara_studio_submit( $filled, array(), 10 );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A post that is not a Review must change nothing.' );
lunara_studio_submit( null );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A save without Studio fields must change nothing.' );
lunara_studio_submit( 'not-an-array' );
lunara_studio_assert_same( $clean, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A malformed Studio submission must change nothing.' );

// An authorized save writes the fields the editor changed, sanitized, with reference rows.
lunara_studio_submit(
    lunara_studio_fields(
        'incomplete',
        array( 11, 50, '13abc' ),
        array( "It's a <b>theme</b> \\ reason.\nSecond line.", 'Counter reason.', '' ),
        'Private <i>note</i>.'
    )
);
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'The status must be stored.' );
lunara_studio_assert_same( 'Private note.', get_post_meta( 99, 'debrief_editor_note' ), 'The private note is stored as text.' );
lunara_studio_assert_same( '11', get_post_meta( 99, 'theme_echo_movie' ), 'A chosen Film Dossier is stored as its ID, the shape already in the database.' );
lunara_studio_assert_same( "It's a theme \\ reason.\nSecond line.", get_post_meta( 99, 'theme_echo_note' ), 'A reason keeps quotes, backslashes and line breaks, and loses markup.' );
lunara_studio_assert_same( '', get_post_meta( 99, 'counter_program_movie' ), 'A post that is not a Film Dossier must never be stored as a pairing.' );
lunara_studio_assert_same( '13', get_post_meta( 99, 'career_context_movie' ), 'A film value is reduced to its numeric ID.' );
$written_fields = array( 'debrief_status', 'debrief_editor_note', 'theme_echo_movie', 'theme_echo_note', 'counter_program_note', 'career_context_movie' );
foreach ( Lunara_Debrief_Contract::storage_fields() as $name => $definition ) {
    if ( in_array( $name, $written_fields, true ) ) {
        lunara_studio_assert_same( $definition['key'], get_post_meta( 99, '_' . $name ), "The reference row of {$name} keeps its historical value." );
    } else {
        lunara_studio_assert_true(
            ! array_key_exists( $name, $GLOBALS['lunara_studio_test']['meta'][99] ) && ! array_key_exists( '_' . $name, $GLOBALS['lunara_studio_test']['meta'][99] ),
            "A field that still holds what the box showed gets no row: {$name}."
        );
    }
}
$record = Lunara_Debrief_Contract::record_from_review( 99 );
lunara_studio_assert_same( 11, $record['pairings'][0]['film']['movie_id'], 'The public Debrief reader must see the saved film.' );
lunara_studio_assert_same( "It's a theme \\ reason.\nSecond line.", $record['pairings'][0]['editorial_reason'], 'The public Debrief reader must see the saved reason.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'An Incomplete save needs no notice.' );

// Only submitted fields are written.
lunara_studio_submit( array( 'theme_echo_note' => 'Only this changed.' ) );
lunara_studio_assert_same( 'Only this changed.', get_post_meta( 99, 'theme_echo_note' ), 'A submitted field must be saved.' );
lunara_studio_assert_same( '11', get_post_meta( 99, 'theme_echo_movie' ), 'A field that was not submitted must keep its value.' );
lunara_studio_assert_same( 'Private note.', get_post_meta( 99, 'debrief_editor_note' ), 'A note that was not submitted must keep its value.' );

// A complete Ready save is stored as Ready.
$complete = lunara_studio_fields( 'ready', array( 11, 12, 13 ), array( 'Theme reason.', 'Counter reason.', 'Career reason.' ) );
lunara_studio_submit( $complete, array( 'lunara_imdb_title_id' => 'tt0000010' ) );
lunara_studio_assert_same( 'ready', get_post_meta( 99, 'debrief_status' ), 'A complete Debrief may be saved as Ready.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'A complete Ready save needs no notice.' );
lunara_studio_assert_true( Lunara_Debrief_Contract::validate( Lunara_Debrief_Contract::record_from_review( 99 ) )['complete'], 'The saved Ready Debrief must pass the public contract.' );
lunara_studio_submit( array_merge( $complete, array( 'debrief_status' => 'published' ) ) );
lunara_studio_assert_same( 'published', get_post_meta( 99, 'debrief_status' ), 'A complete Debrief may be saved as Published. The reviewed film is read from the saved Review when it is not posted.' );

// Ready that fails validation is stored as Incomplete, and the editor is told why.
$_GET = array( 'post' => 99 );
$GLOBALS['lunara_studio_test']['screen'] = (object) array( 'post_type' => 'review', 'base' => 'post' );
lunara_studio_submit( lunara_studio_fields( 'ready', array( 11, 16, 0 ), array( 'Theme reason.', 'Counter <em>reason</em>.', '' ) ) );
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'A Ready Debrief that fails validation must be stored as Incomplete.' );
lunara_studio_assert_same( '16', get_post_meta( 99, 'counter_program_movie' ), 'The other fields of a held save are still stored, so no work is lost.' );
lunara_studio_assert_same( '', get_post_meta( 99, 'career_context_movie' ), 'Choosing "no film" must clear a saved pairing.' );
lunara_studio_assert_same( 0, Lunara_Debrief_Contract::read_field( 99, 'career_context_movie' ), 'A cleared pairing reads as no film.' );
$notice = get_transient( 'lunara_debrief_held_99_7' );
lunara_studio_assert_same( 'ready', $notice['requested'] ?? '', 'The notice must remember the status the editor asked for.' );
lunara_studio_assert_same( 3, count( $notice['messages'] ?? array() ), 'The notice must list each distinct problem once: the film without an IMDb ID, the missing film and the missing reason.' );

$GLOBALS['lunara_studio_test']['user_id'] = 8;
ob_start();
do_action( 'admin_notices' );
lunara_studio_assert_same( '', ob_get_clean(), 'Another user must not see or consume this editor\'s notice.' );
$GLOBALS['lunara_studio_test']['user_id'] = 7;
$GLOBALS['lunara_studio_test']['screen'] = (object) array( 'post_type' => 'post', 'base' => 'post' );
ob_start();
do_action( 'admin_notices' );
lunara_studio_assert_same( '', ob_get_clean(), 'The notice belongs to the Review editor only.' );
$GLOBALS['lunara_studio_test']['screen'] = (object) array( 'post_type' => 'review', 'base' => 'post' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array( 99 );
ob_start();
do_action( 'admin_notices' );
lunara_studio_assert_same( '', ob_get_clean(), 'A user who cannot edit the Review must not see its notice.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array();
ob_start();
do_action( 'admin_notices' );
$notice_html  = ob_get_clean();
$notice_xpath = lunara_studio_xpath( $notice_html );
lunara_studio_assert_same( 1, $notice_xpath->query( '//div[contains(@class,"notice-warning")]' )->length, 'The held save must show one warning notice.' );
lunara_studio_assert_same( 3, $notice_xpath->query( '//li' )->length, 'The notice must list what is missing.' );
lunara_studio_assert_true( false !== strpos( $notice_html, 'saved as Incomplete' ), 'The notice must say what happened to the status.' );
ob_start();
do_action( 'admin_notices' );
lunara_studio_assert_same( '', ob_get_clean(), 'The notice must show once.' );

// The reviewed film is checked against the IMDb ID submitted in the same save.
lunara_studio_submit( $complete, array( 'lunara_imdb_title_id' => 'tt0000014' ) );
lunara_studio_assert_same( 'ready', get_post_meta( 99, 'debrief_status' ), 'A reviewed film without a published Dossier must not hold Ready. Its IMDb ID names it.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'A reviewed film without a published Dossier needs no notice.' );
lunara_studio_submit( array_merge( $complete, array( 'theme_echo_note' => 'A new theme reason.' ) ), array( 'lunara_imdb_title_id' => 'tt0000011' ) );
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'Ready must be held when the submitted reviewed film is also a companion film.' );
lunara_studio_assert_true( false !== strpos( implode( ' ', get_transient( 'lunara_debrief_held_99_7' )['messages'] ), 'cannot pair with itself' ), 'The notice must explain the reviewed-film rule.' );
lunara_studio_submit( array_merge( $complete, array( 'debrief_status' => 'archived' ) ) );
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'An unknown status must be stored as Incomplete.' );

// The real case of this site: the status is the older word "complete", no
// Film Dossier is chosen, and each note names its film by IMDb ID. The box
// shows Ready and the three films, and an untouched save changes nothing and
// shows no warning. When one film is really missing, the warning comes back.
delete_transient( 'lunara_debrief_held_99_7' );
$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id'   => 'tt0000030',
    '_lunara_year'            => '1973',
    'debrief_status'          => 'complete',
    'theme_echo_note'         => 'Echo Film (1998) tt0000021 It asks the same question.',
    'counter_program_note'    => 'Counter Film (2015) tt0000022. It turns the pressure into comedy.',
    '_lunara_counter_program' => 'Counter Film (2015) tt0000022. It turns the pressure into comedy.',
    'career_context_note'     => 'Career Note Film (2001) tt0000023 It refines the idea.',
);
ob_start();
Lunara_Debrief_Studio::render_meta_box( (object) array( 'ID' => 99, 'post_type' => 'review' ) );
$notes_html  = ob_get_clean();
$notes_xpath = lunara_studio_xpath( $notes_html );
lunara_studio_assert_same( 'ready', $notes_xpath->evaluate( 'string(//select[contains(@name,"[debrief_status]")]/option[@selected]/@value)' ), 'The stored status "complete" must show as Ready.' );
foreach ( array( 'Echo Film (1998), tt0000021', 'Counter Film (2015), tt0000022', 'Career Note Film (2001), tt0000023' ) as $named_film ) {
    lunara_studio_assert_same( 1, $notes_xpath->query( '//select[@data-lunara-debrief-movie]/option[@value="" and contains(text(),"' . $named_film . '")]' )->length, 'An empty picker must show the film that the note names: ' . $named_film );
}
lunara_studio_assert_same( 0, $notes_xpath->query( '//*[contains(@class,"lunara-debrief-readiness-note") and contains(@class,"is-incomplete")]' )->length, 'A Debrief that names its three films must not ask for attention.' );
lunara_studio_assert_same( 1, $notes_xpath->query( '//p[contains(@class,"lunara-debrief-readiness-note") and contains(@class,"is-advisory")]' )->length, 'Films without a Dossier must be named in one advisory.' );
$notes_stored = serialize( $GLOBALS['lunara_studio_test']['meta'][99] );
lunara_studio_submit(
    array(
        'debrief_status'        => 'ready',
        'debrief_editor_note'   => '',
        'theme_echo_movie'      => '',
        'theme_echo_note'       => 'Echo Film (1998) tt0000021 It asks the same question.',
        'counter_program_movie' => '',
        'counter_program_note'  => 'Counter Film (2015) tt0000022. It turns the pressure into comedy.',
        'career_context_movie'  => '',
        'career_context_note'   => 'Career Note Film (2001) tt0000023 It refines the idea.',
    )
);
lunara_studio_assert_same( $notes_stored, serialize( $GLOBALS['lunara_studio_test']['meta'][99] ), 'An untouched Studio must leave the older status word and the notes as they are stored.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'A Debrief with its three films needs no notice.' );
lunara_studio_submit( array( 'debrief_status' => 'ready', 'theme_echo_note' => 'Echo Film (1998) tt0000021 A new reason.' ) );
lunara_studio_assert_same( 'ready', Lunara_Debrief_Contract::read_field( 99, 'debrief_status' ), 'A changed note must keep the Debrief Ready.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'A changed note that names its film needs no notice.' );
lunara_studio_submit( array( 'debrief_status' => 'ready', 'career_context_note' => '' ) );
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'A Debrief that loses a film must be held as Incomplete.' );
lunara_studio_assert_same( array( 'Choose a companion film.', 'Every companion film needs an editorial reason.' ), get_transient( 'lunara_debrief_held_99_7' )['messages'] ?? array(), 'The notice must name the missing film and the missing reason.' );
$GLOBALS['lunara_studio_test']['meta'][99] = array( '_lunara_imdb_title_id' => 'tt0000010', '_lunara_year' => '2024' );

// A write that does not read back is reported, never assumed.
delete_transient( 'lunara_debrief_held_99_7' );
$GLOBALS['lunara_studio_test']['fail_meta_key'] = 'theme_echo_note';
lunara_studio_submit( array( 'theme_echo_note' => 'This write fails.' ) );
$GLOBALS['lunara_studio_test']['fail_meta_key'] = '';
lunara_studio_assert_true( false !== strpos( implode( ' ', get_transient( 'lunara_debrief_held_99_7' )['messages'] ?? array() ), 'could not be saved' ), 'A failed write must be reported to the editor.' );
delete_transient( 'lunara_debrief_held_99_7' );

// An untouched Studio is not cleaned and not rewritten. The box is rendered
// and its form is read the way a browser posts it: the selected option of a
// select, and text area line breaks as CRLF.
$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id' => 'tt0000010',
    '_lunara_year'          => '2024',
    'debrief_status'        => 'published',
    'debrief_editor_note'   => "Runs < 90 minutes, a 50%deal.\nSecond line. ",
    'theme_echo_movie'      => '11',
    'theme_echo_note'       => 'I <3 this & that',
    'counter_program_movie' => '12',
    'counter_program_note'  => 'Tom &amp; Jerry <b>stay</b> as stored.',
    'career_context_movie'  => '13',
    'career_context_note'   => 'Career reason.',
);
$browser_form = static function () {
    return lunara_studio_browser_form( 99 )[ Lunara_Debrief_Studio::FIELD_NAME ];
};
$untouched_form = $browser_form();
lunara_studio_assert_same( "Runs < 90 minutes, a 50%deal.\r\nSecond line. ", $untouched_form['debrief_editor_note'], 'The fixture reads a text area the way a browser posts it.' );
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( $untouched_form );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'An untouched Studio save must leave every stored value as it is: a lone "<", "&", an entity, a percent sign, markup and a trailing space.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'An untouched valid Studio needs no notice.' );

// Editing one field writes that field and leaves the others as stored.
$one_edit                        = $browser_form();
$one_edit['career_context_note'] = 'A new career reason.';
lunara_studio_submit( $one_edit );
lunara_studio_assert_same( 'A new career reason.', get_post_meta( 99, 'career_context_note' ), 'The edited reason is stored.' );
lunara_studio_assert_same( 'I <3 this & that', get_post_meta( 99, 'theme_echo_note' ), 'A reason beside the edited one keeps its stored text.' );
lunara_studio_assert_same( "Runs < 90 minutes, a 50%deal.\nSecond line. ", get_post_meta( 99, 'debrief_editor_note' ), 'A note beside the edited reason keeps its stored text and line breaks.' );
lunara_studio_assert_same( 'published', get_post_meta( 99, 'debrief_status' ), 'A valid Published Debrief stays Published after an edit.' );

// A Published Debrief whose companion film lost its IMDb ID: an
// untouched Studio keeps its status and the editor is warned. The theme
// checks the Debrief again when it prints, so nothing invalid goes public.
unset( $GLOBALS['lunara_studio_test']['meta'][12]['imdb_title_id'] );
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( $browser_form() );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'An untouched Studio must not be demoted or rewritten when a film loses its identity.' );
lunara_studio_assert_same( 'published', get_post_meta( 99, 'debrief_status' ), 'The stored Published status stays.' );
$warning = get_transient( 'lunara_debrief_held_99_7' );
lunara_studio_assert_same( false, $warning['held'] ?? null, 'The notice records that the status was not held.' );
lunara_studio_assert_same( 1, count( $warning['messages'] ?? array() ), 'The warning names the film that has no identity.' );
ob_start();
do_action( 'admin_notices' );
$warning_html = ob_get_clean();
lunara_studio_assert_true( false !== strpos( $warning_html, 'status was not changed' ), 'The warning must say the status was left alone.' );
lunara_studio_assert_true( false === strpos( $warning_html, 'saved as Incomplete' ), 'The warning must not claim the Debrief was saved as Incomplete.' );

// Once the editor changes the Studio in that state, the status is held.
$edit_while_invalid                    = $browser_form();
$edit_while_invalid['theme_echo_note'] = 'An edited reason.';
lunara_studio_submit( $edit_while_invalid );
lunara_studio_assert_same( 'incomplete', get_post_meta( 99, 'debrief_status' ), 'An edited Studio that fails validation is stored as Incomplete.' );
lunara_studio_assert_same( 'An edited reason.', get_post_meta( 99, 'theme_echo_note' ), 'The edit of a held save is stored.' );
lunara_studio_assert_same( true, get_transient( 'lunara_debrief_held_99_7' )['held'] ?? null, 'The notice records that the status was held.' );
delete_transient( 'lunara_debrief_held_99_7' );
$GLOBALS['lunara_studio_test']['meta'][12]['imdb_title_id'] = 'tt0000012';

// A companion Film Dossier was deleted after the Debrief was published. The
// picker still shows the stored link, so an untouched save posts it back
// and does not drop it unseen. The editor is warned.
$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id' => 'tt0000010',
    '_lunara_year'          => '2024',
    'debrief_status'        => 'published',
    'theme_echo_movie'      => '11',
    'theme_echo_note'       => 'Theme reason.',
    'counter_program_movie' => '12',
    'counter_program_note'  => 'Counter reason.',
    'career_context_movie'  => '4040',
    'career_context_note'   => 'Career reason.',
);
$gone_form = $browser_form();
lunara_studio_assert_same( '4040', $gone_form['career_context_movie'], 'A stored film link the box cannot name is still the selected option.' );
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( $gone_form );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'An untouched save must not clear a link to a deleted film or demote the Debrief.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' )['held'] ?? null, 'The editor is warned about the missing film, and the status is not held.' );
// The editor picks another film for that role. The dangling link goes.
$gone_form['career_context_movie'] = '13';
lunara_studio_submit( $gone_form );
lunara_studio_assert_same( '13', get_post_meta( 99, 'career_context_movie' ), 'Choosing another film replaces the dangling link.' );
lunara_studio_assert_same( 'published', get_post_meta( 99, 'debrief_status' ), 'The repaired Debrief stays Published.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'The repaired Debrief clears the warning.' );

// The box prints a hidden copy of every control, and the Custom Fields box
// of WordPress is taken off the Review screen.
$copy_form = lunara_studio_browser_form( 99 );
lunara_studio_assert_same( $copy_form[ Lunara_Debrief_Studio::FIELD_NAME ], $copy_form[ Lunara_Debrief_Studio::COPY_NAME ], 'Every Studio control has a hidden copy that posts the same value.' );
lunara_studio_meta_box();
lunara_studio_assert_same( array( Lunara_Debrief_Studio::META_BOX_ID ), array_keys( $GLOBALS['lunara_studio_test']['meta_boxes'] ), 'The Review screen keeps the Studio box and loses the Custom Fields box.' );

// A Published Debrief with a companion film that lost its IMDb ID, and
// notes a browser does not post back byte for byte: two leading line
// breaks, a stored entity, markup and a trailing space. An untouched save
// still writes nothing and keeps the status.
unset( $GLOBALS['lunara_studio_test']['meta'][12]['imdb_title_id'] );
$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id' => 'tt0000010',
    '_lunara_year'          => '2024',
    'debrief_status'        => 'published',
    'theme_echo_movie'      => '11',
    'theme_echo_note'       => "\n\nStarts after a blank line.",
    'counter_program_movie' => '12',
    'counter_program_note'  => "Raimi's <em>Darkman</em> is the blueprint: grief &amp; rage at 100%. ",
    'career_context_movie'  => '13',
    'career_context_note'   => "\r\n\r\nCareer reason.\n",
);
$odd_form = lunara_studio_browser_form( 99 );
lunara_studio_assert_same( "\r\nStarts after a blank line.", $odd_form[ Lunara_Debrief_Studio::FIELD_NAME ]['theme_echo_note'], 'A browser posts one leading line break fewer.' );
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( $odd_form[ Lunara_Debrief_Studio::FIELD_NAME ] );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'An untouched save keeps notes with leading line breaks, an entity and markup, and keeps Published.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' )['held'] ?? null, 'The editor is warned and the status is not held.' );

// A form that was loaded before another writer changed the Review. Review
// Intake, an agent or a second tab fills the Studio. The editor then
// updates the older form without touching the Studio. Nothing goes back,
// and the status is not held.
$GLOBALS['lunara_studio_test']['meta'][12]['imdb_title_id'] = 'tt0000012';
$GLOBALS['lunara_studio_test']['meta'][99] = array( '_lunara_imdb_title_id' => 'tt0000010', '_lunara_year' => '2024' );
$stale_form   = lunara_studio_browser_form( 99 );
$stale_copies = array(
    Lunara_Debrief_Studio::COPY_NAME          => $stale_form[ Lunara_Debrief_Studio::COPY_NAME ],
    Lunara_Debrief_Studio::COPY_NAME . '_end' => $stale_form[ Lunara_Debrief_Studio::COPY_NAME . '_end' ],
);
foreach ( array( 'debrief_status' => 'published', 'theme_echo_movie' => 11, 'theme_echo_note' => 'Filled after the form was loaded.', 'counter_program_movie' => 12, 'counter_program_note' => 'Counter.', 'career_context_movie' => 13, 'career_context_note' => 'Career.' ) as $filled_name => $filled_value ) {
    lunara_studio_assert_true( Lunara_Debrief_Contract::write_field( 99, $filled_name, $filled_value ), 'Another writer fills the Studio: ' . $filled_name );
}
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( $stale_form[ Lunara_Debrief_Studio::FIELD_NAME ], $stale_copies );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'An untouched older form must not blank the films, the notes or the status another writer stored.' );
lunara_studio_assert_same( false, get_transient( 'lunara_debrief_held_99_7' ), 'An untouched older form over a valid Debrief leaves no notice.' );

// One real edit in the older form writes that one field.
$stale_edit                         = $stale_form[ Lunara_Debrief_Studio::FIELD_NAME ];
$stale_edit['debrief_editor_note'] = 'Typed in the older form.';
lunara_studio_submit( $stale_edit, $stale_copies );
lunara_studio_assert_same( 'Typed in the older form.', get_post_meta( 99, 'debrief_editor_note' ), 'An edit made in the older form is saved.' );
lunara_studio_assert_same( 'Filled after the form was loaded.', get_post_meta( 99, 'theme_echo_note' ), 'A note the editor did not touch keeps the newer text.' );
lunara_studio_assert_same( '11', get_post_meta( 99, 'theme_echo_movie' ), 'A film the editor did not touch keeps the newer link.' );
lunara_studio_assert_same( 'published', get_post_meta( 99, 'debrief_status' ), 'The newer status stays, because the Debrief is still valid.' );

// A form that is not complete saves nothing. The copies and their end
// marker are the last thing the box prints.
$stored_before = serialize( $GLOBALS['lunara_studio_test']['meta'] );
lunara_studio_submit( lunara_studio_fields( 'incomplete' ), array( Lunara_Debrief_Studio::COPY_NAME . '_end' => '' ) );
lunara_studio_assert_same( $stored_before, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'A Studio form without its end marker must change nothing.' );

// The form belongs to one Review. When code saves another Review in the
// same request, that Review must not take the form's values.
$GLOBALS['lunara_studio_test']['meta'][98] = array( 'theme_echo_movie' => '13', 'theme_echo_note' => 'Review 98 reason.' );
$other_before = serialize( $GLOBALS['lunara_studio_test']['meta'][98] );
lunara_studio_submit( lunara_studio_fields( 'incomplete', array( 11, 12, 0 ), array( 'Review 99 reason.', 'Counter.', '' ) ), array( 'post_ID' => '99' ), 98 );
lunara_studio_assert_same( $other_before, serialize( $GLOBALS['lunara_studio_test']['meta'][98] ), 'A save of another Review in the same request must not take this form.' );
lunara_studio_submit( lunara_studio_fields( 'incomplete', array( 11, 12, 0 ), array( 'Review 99 reason.', 'Counter.', '' ) ), array( 'post_ID' => array( '98' ) ), 98 );
lunara_studio_assert_same( $other_before, serialize( $GLOBALS['lunara_studio_test']['meta'][98] ), 'A malformed post ID in the form must change nothing.' );
unset( $GLOBALS['lunara_studio_test']['meta'][98] );
$GLOBALS['lunara_studio_test']['meta'][99] = array( '_lunara_imdb_title_id' => 'tt0000010', '_lunara_year' => '2024' );

// 5. Validation rules, by field.
lunara_studio_assert_same( array(), lunara_studio_validate( 'incomplete', array(), array() ), 'Incomplete Debriefs must remain saveable.' );
$missing_errors = lunara_studio_validate( 'ready', array(), array() );
lunara_studio_assert_same( 6, count( $missing_errors ), 'Ready status must require three films and three reasons.' );
lunara_studio_assert_same(
    array( 'theme_echo_movie', 'theme_echo_note', 'counter_program_movie', 'counter_program_note', 'career_context_movie', 'career_context_note' ),
    array_column( $missing_errors, 'field' ),
    'Every missing value must name the field an editor should fix.'
);
$reasons = array( 'Theme reason.', 'Counter reason.', 'Career reason.' );
lunara_studio_assert_same( array(), lunara_studio_validate( 'ready', array( 11, 12, 13 ), $reasons ), 'A complete three-film Debrief must pass validation.' );

$missing_source_errors = lunara_studio_validate( 'ready', array( 11, 12, 13 ), $reasons, '' );
lunara_studio_assert_same( 1, count( $missing_source_errors ), 'Ready must fail when the Review has no IMDb value.' );
lunara_studio_assert_same( 'debrief_status', $missing_source_errors[0]['field'], 'A missing reviewed film belongs to Debrief readiness.' );

lunara_studio_assert_same( array(), lunara_studio_validate( 'ready', array( 11, 12, 13 ), $reasons, 'tt0000014' ), 'A draft Dossier of the reviewed film must not block Ready.' );
foreach ( array( 14, 15, 17 ) as $named_movie_id ) {
    lunara_studio_assert_same( array(), lunara_studio_validate( 'ready', array( $named_movie_id, 12, 13 ), $reasons ), 'A companion that has an IMDb ID must not block Ready when its Dossier is not public.' );
}

$unnamed_errors = lunara_studio_validate( 'ready', array( 16, 12, 13 ), $reasons );
lunara_studio_assert_same( 1, count( $unnamed_errors ), 'A companion without an IMDb ID must produce one precise error.' );
lunara_studio_assert_same( 'theme_echo_movie', $unnamed_errors[0]['field'], 'That error must name the submitted companion field.' );
lunara_studio_assert_same( 'field_lunara_review_theme_echo_movie', $unnamed_errors[0]['key'], 'That error must carry the field key the editor markup uses.' );
lunara_studio_assert_true( false !== strpos( $unnamed_errors[0]['message'], 'IMDb ID' ), 'That error must say that the film has no IMDb ID.' );
lunara_studio_assert_same( array(), lunara_studio_validate( 'incomplete', array( 16, 12, 13 ), $reasons ), 'The same companion must stay saveable while the Debrief is Incomplete.' );

$wrong_film_errors = lunara_studio_validate( 'ready', array( 11, 12, 13 ), array( 'Theme Film (1925) tt0000099 The older film of the same title.', 'Counter reason.', 'Career reason.' ) );
lunara_studio_assert_same( array( 'theme_echo_movie' ), array_column( $wrong_film_errors, 'field' ), 'A chosen film that is not the film of the note must be reported at its own field.' );

$attachment_errors = lunara_studio_validate( 'ready', array( 50, 12, 13 ), $reasons );
lunara_studio_assert_same( 1, count( $attachment_errors ), 'A non-movie post ID must be rejected once.' );
lunara_studio_assert_same( 'theme_echo_movie', $attachment_errors[0]['field'], 'Non-movie validation must name the submitted film field.' );
lunara_studio_assert_true( false !== strpos( $attachment_errors[0]['message'], 'published Movie' ), 'Non-movie validation must explain the public Movie requirement.' );

$duplicate_errors = lunara_studio_validate( 'ready', array( 11, 12, 12 ), $reasons );
lunara_studio_assert_true( count( $duplicate_errors ) >= 1, 'Duplicate companion films must be rejected.' );
lunara_studio_assert_same( 'career_context_movie', $duplicate_errors[0]['field'], 'The duplicate error must name the conflicting film field.' );

$self_pair_errors = lunara_studio_validate( 'ready', array( 10, 12, 13 ), $reasons );
lunara_studio_assert_true( count( $self_pair_errors ) >= 1, 'The reviewed film cannot be selected as its own companion.' );
lunara_studio_assert_same( 'theme_echo_movie', $self_pair_errors[0]['field'], 'The self-pairing error must name the conflicting film field.' );

// 6. The picker's search: nonce, capability, then a read-only answer.
$valid_search = array( 'nonce' => wp_create_nonce( Lunara_Debrief_Studio::SEARCH_ACTION ), 'review_id' => '99', 'term' => 'film' );
$meta_before_search = serialize( $GLOBALS['lunara_studio_test']['meta'] );

$bad_nonce = lunara_studio_search( array_merge( $valid_search, array( 'nonce' => 'nonce:other' ) ) );
lunara_studio_assert_true( ! $bad_nonce->success && 403 === $bad_nonce->status, 'A search without the Studio nonce must be refused.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array( 99 );
$forbidden = lunara_studio_search( $valid_search );
lunara_studio_assert_true( ! $forbidden->success && 403 === $forbidden->status && ! isset( $forbidden->data['movies'] ), 'A user who cannot edit the Review must get no Film Dossiers.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array();
$wrong_post = lunara_studio_search( array_merge( $valid_search, array( 'review_id' => '10' ) ) );
lunara_studio_assert_true( ! $wrong_post->success && 403 === $wrong_post->status, 'The search must be tied to a Review.' );
$no_review = lunara_studio_search( array_merge( $valid_search, array( 'review_id' => array( '99' ) ) ) );
lunara_studio_assert_true( ! $no_review->success && 403 === $no_review->status, 'A malformed Review ID must be refused.' );

$found = lunara_studio_search( $valid_search );
lunara_studio_assert_true( $found->success, 'An editor of the Review may search.' );
$found_ids = array_column( $found->data['movies'], 'id' );
lunara_studio_assert_same( array( 10, 11, 12, 13, 14, 16, 17 ), $found_ids, 'The search returns published and draft Film Dossiers only: no other post type, no private or trashed film.' );
$draft_row = $found->data['movies'][ array_search( 14, $found_ids, true ) ];
lunara_studio_assert_same(
    array( 'id' => 14, 'title' => 'Draft Film', 'year' => '2025', 'imdb_title_id' => 'tt0000014', 'status' => 'draft', 'public' => false, 'label' => 'Draft Film (2025) - Draft' ),
    $draft_row,
    'Each result carries the ID, the title, the year, the IMDb ID, the status, public renderability, and a label.'
);
lunara_studio_assert_same( true, Lunara_Debrief_Studio::movie_choice( 11 )['public'] ?? null, 'A complete published Movie reports public=true.' );
foreach ( array( 14, 15, 16, 17, 18, 19 ) as $non_public_id ) {
    lunara_studio_assert_same( false, Lunara_Debrief_Studio::movie_choice( $non_public_id )['public'] ?? null, "Unrenderable Movie #{$non_public_id} must report public=false." );
}
lunara_studio_assert_same( array( 12 ), array_column( lunara_studio_search( array_merge( $valid_search, array( 'term' => ' TT0000012 ' ) ) )->data['movies'], 'id' ), 'An IMDb title ID finds exactly that Film Dossier.' );
lunara_studio_assert_same( array( 13 ), array_column( lunara_studio_search( array_merge( $valid_search, array( 'term' => 'career <b>film</b>' ) ) )->data['movies'], 'id' ), 'The search text is sanitized before it is used.' );
lunara_studio_assert_same( array(), lunara_studio_search( array_merge( $valid_search, array( 'term' => 'f' ) ) )->data['movies'], 'One character is too short to search.' );
lunara_studio_assert_same( array(), lunara_studio_search( array_merge( $valid_search, array( 'term' => array( 'film' ) ) ) )->data['movies'], 'A malformed search term finds nothing.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array( 14 );
lunara_studio_assert_true( ! in_array( 14, array_column( lunara_studio_search( $valid_search )->data['movies'], 'id' ), true ), 'A Film Dossier the user may not read must be left out.' );
$GLOBALS['lunara_studio_test']['denied_posts'] = array();
for ( $extra_id = 200; $extra_id < 230; $extra_id++ ) {
    $GLOBALS['lunara_studio_test']['posts'][ $extra_id ] = array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Sequel Film ' . $extra_id );
}
lunara_studio_assert_same( Lunara_Debrief_Studio::SEARCH_LIMIT, count( lunara_studio_search( array_merge( $valid_search, array( 'term' => 'sequel' ) ) )->data['movies'] ), 'The search answer is capped.' );
for ( $extra_id = 200; $extra_id < 230; $extra_id++ ) {
    unset( $GLOBALS['lunara_studio_test']['posts'][ $extra_id ] );
}
lunara_studio_assert_same( $meta_before_search, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'Searching must never write.' );

// 7. Assets load on the Review editor only, with the search settings.
$GLOBALS['lunara_studio_test']['screen'] = (object) array( 'post_type' => 'post', 'base' => 'post' );
do_action( 'admin_enqueue_scripts', 'post.php' );
lunara_studio_assert_true( ! isset( $GLOBALS['lunara_studio_test']['scripts']['lunara-core-debrief-studio'] ), 'Studio assets must not load on other editors.' );
$GLOBALS['lunara_studio_test']['screen'] = (object) array( 'post_type' => 'review', 'base' => 'post' );
do_action( 'admin_enqueue_scripts', 'edit.php' );
lunara_studio_assert_true( ! isset( $GLOBALS['lunara_studio_test']['scripts']['lunara-core-debrief-studio'] ), 'Studio assets must not load on the Review list.' );
$_GET = array( 'post' => 99 );
do_action( 'admin_enqueue_scripts', 'post.php' );
lunara_studio_assert_true( isset( $GLOBALS['lunara_studio_test']['scripts']['lunara-core-debrief-studio'], $GLOBALS['lunara_studio_test']['styles']['lunara-core-debrief-studio'] ), 'The Review editor loads the Studio script and stylesheet.' );
$settings = $GLOBALS['lunara_studio_test']['localized']['LunaraDebriefStudio'] ?? array();
lunara_studio_assert_same( Lunara_Debrief_Studio::SEARCH_ACTION, $settings['action'] ?? '', 'The script is told which admin-ajax action to call.' );
lunara_studio_assert_same( wp_create_nonce( Lunara_Debrief_Studio::SEARCH_ACTION ), $settings['nonce'] ?? '', 'The script gets the search nonce.' );
lunara_studio_assert_same( 99, $settings['reviewId'] ?? 0, 'The script is told which Review is being edited.' );
lunara_studio_assert_true( lunara_studio_search( array( 'nonce' => $settings['nonce'], 'review_id' => (string) $settings['reviewId'], 'term' => 'theme' ) )->success, 'The localized settings must authorize a search.' );

// 8. Source summary and saved preview.
ob_start();
Lunara_Debrief_Studio::render_source_summary( 99 );
$source_html = ob_get_clean();
lunara_studio_assert_true( false !== strpos( $source_html, 'Source Film' ), 'Source summary must identify the Review-owned film.' );
lunara_studio_assert_true( false !== strpos( $source_html, 'Open Film Record' ), 'Linked source summary must expose the local film record.' );
lunara_studio_assert_true( false !== strpos( $source_html, 'is-linked' ), 'A public source Movie must be marked as linked.' );

$GLOBALS['lunara_studio_test']['meta'][99]['_lunara_imdb_title_id'] = 'tt0000014';
ob_start();
Lunara_Debrief_Studio::render_source_summary( 99 );
$draft_source_html = ob_get_clean();
lunara_studio_assert_true( false !== strpos( $draft_source_html, 'is-pending' ), 'A draft source Movie must be marked as pending.' );
lunara_studio_assert_true( false === strpos( $draft_source_html, 'Open Film Record' ), 'A draft source Movie must not be presented as linked.' );

// The Review identity is read through the Review metadata layer, so a row
// that still holds an old reference string resolves to the real value.
$GLOBALS['lunara_studio_test']['meta'][99]['_lunara_imdb_title_id'] = 'field_lunara_imdb_title_id';
$GLOBALS['lunara_studio_test']['meta'][99]['lunara_imdb_title_id']  = 'tt0000010';
lunara_studio_assert_same( array(), Lunara_Debrief_Studio::validate_values( 99, array_merge( $complete, array( 'theme_echo_movie' => 11, 'counter_program_movie' => 12, 'career_context_movie' => 13 ) ) )['errors'], 'Validation must read the saved reviewed film through the Review metadata layer.' );
$GLOBALS['lunara_studio_test']['meta'][99]['_lunara_imdb_title_id'] = 'tt0000010';
unset( $GLOBALS['lunara_studio_test']['meta'][99]['lunara_imdb_title_id'] );

lunara_studio_submit( $complete );
$meta_before_preview = serialize( $GLOBALS['lunara_studio_test']['meta'] );
ob_start();
Lunara_Debrief_Studio::render_preview( 99 );
$preview_html = ob_get_clean();
lunara_studio_assert_same( 3, substr_count( $preview_html, '<article class="lunara-pair-preview-card' ), 'Saved preview must render exactly three pairing cards.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'All three companion films' ), 'Complete preview must expose its readiness result.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'Pair It With Preview' ), 'Studio must retain the established rich Pair It With preview.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'https://www.imdb.com/title/tt0000011/' ), 'Every resolved pairing must expose its direct IMDb link.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'Poster ready' ), 'Resolved local posters must be visible in the Studio preview.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'Oscar Ledger: 5 noms / 2 wins' ), 'Oscar Ledger status must remain visible in the Studio preview.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'Links to Oscar page' ), 'The preview must identify its internal destination.' );

$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id'   => 'tt0000010',
    '_lunara_year'            => '2024',
    '_lunara_theme_echo'      => 'Theme Film (2020) tt0000011. Legacy theme reason.',
    '_lunara_counter_program' => 'Counter Film (2015) https://www.imdb.com/title/tt0000012/ — Legacy counter reason.',
    '_lunara_career_context'  => 'Career Film (2010) — Legacy career reason. | IMDb: tt0000013',
);
$legacy_meta = serialize( $GLOBALS['lunara_studio_test']['meta'] );
ob_start();
Lunara_Debrief_Studio::render_preview( 99 );
$legacy_preview_html = ob_get_clean();
lunara_studio_assert_same( 3, substr_count( $legacy_preview_html, '<article class="lunara-pair-preview-card' ), 'Legacy-only Reviews must still render exactly three rich preview cards.' );
lunara_studio_assert_true( false !== strpos( $legacy_preview_html, 'Legacy theme reason.' ), 'Legacy editorial reasons must be projected read-only into Studio.' );
lunara_studio_assert_true( false !== strpos( $legacy_preview_html, 'tt0000013' ), 'Legacy IMDb identities must remain available to the rich preview.' );
lunara_studio_assert_true( false !== strpos( $legacy_preview_html, 'legacy pairing fields' ), 'Studio must explain when it is previewing retained legacy pairing data.' );
lunara_studio_assert_same( $legacy_meta, serialize( $GLOBALS['lunara_studio_test']['meta'] ), 'The preview must not migrate legacy pairing text.' );

// Saving the Studio over a legacy-only Review keeps the legacy text readable.
lunara_studio_submit( lunara_studio_fields( 'incomplete' ) );
lunara_studio_assert_same( 'Theme Film (2020) tt0000011. Legacy theme reason.', get_post_meta( 99, '_lunara_theme_echo' ), 'A Studio save must not touch the legacy pairing text.' );
$legacy_record = Lunara_Debrief_Contract::record_from_review( 99 );
lunara_studio_assert_same( 11, $legacy_record['pairings'][0]['film']['movie_id'], 'With empty Studio fields the public reader still falls back to the legacy film.' );
lunara_studio_assert_same( 'Legacy theme reason.', $legacy_record['pairings'][0]['editorial_reason'], 'With empty Studio fields the public reader still falls back to the legacy reason.' );

// F1 + F3 + F4 behavior checks in Studio markup and saved preview.
lunara_studio_assert_true( false !== strpos( $html, 'Theme Echo Film' ), 'Studio must label the first pairing picker Theme Echo Film.' );
lunara_studio_assert_true( false !== strpos( $html, 'Counter Program Film' ), 'Studio must label the second pairing picker Counter Program Film.' );
lunara_studio_assert_true( false !== strpos( $html, 'Career Context Film' ), 'Studio must label the third pairing picker Career Context Film.' );
lunara_studio_assert_true( false !== strpos( $preview_html, '<p class="lunara-pair-preview-role">Theme Echo</p>' ), 'Preview cards must display the full Theme Echo label.' );
lunara_studio_assert_true( false !== strpos( $preview_html, '<p class="lunara-pair-preview-role">Counter Program</p>' ), 'Preview cards must display the full Counter Program label.' );
lunara_studio_assert_true( false !== strpos( $preview_html, '<p class="lunara-pair-preview-role">Career Context</p>' ), 'Preview cards must display the full Career Context label.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'data-lunara-debrief-press-readiness' ), 'Studio preview must render the Press & Debrief Readiness summary.' );
lunara_studio_assert_true( false !== strpos( $preview_html, 'https://example.test/oscars/title/tt0000012/' ), 'Studio preview must link resolved Oscars summaries to their Ledger URL.' );

// Honorary/Special Academy Awards (0 noms / 1 win) render their Oscar Ledger chip cleanly,
// and pairing_preview_html() does not re-query oscars_summary() when pairings already resolved it.
$honorary_preview = Lunara_Debrief_Studio::pairing_preview_html(
    99,
    array(
        array(
            'role'             => 'theme_echo',
            'film'             => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011', 'title' => 'Theme Film', 'year' => '2020' ),
            'editorial_reason' => 'Honorary winner pairing.',
            'oscars'           => array(
                'available'   => true,
                'nominations' => 0,
                'wins'        => 1,
                'ceremonies'  => 1,
                'url'         => 'https://example.test/oscars/title/tt0000011/',
            ),
        ),
    )
);
lunara_studio_assert_true( false !== strpos( $honorary_preview, 'Oscar Ledger: 0 noms / 1 wins' ), 'Honorary/Special Oscar records with 0 nominations and 1 win must render the Oscar Ledger chip.' );
lunara_studio_assert_true( false !== strpos( $honorary_preview, 'https://example.test/oscars/title/tt0000011/' ), 'Honorary/Special Oscar chip must link to the Ledger URL.' );

// Missing Film Dossier option carries data-status="missing" and data-public="0".
$GLOBALS['lunara_studio_test']['meta'][99]['career_context_movie'] = '4040';
$missing_xpath = lunara_studio_xpath( lunara_studio_render( 99 ) );
lunara_studio_assert_same( 'missing', $missing_xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[career_context_movie]"]/option[@selected]/@data-status)' ), 'Missing Film Dossier option carries data-status="missing".' );
lunara_studio_assert_same( '0', $missing_xpath->evaluate( 'string(//select[@name="lunara_debrief_studio[career_context_movie]"]/option[@selected]/@data-public)' ), 'Missing Film Dossier option carries data-public="0".' );

// Single oscars_summary() call per pairing when rendering saved preview (no redundant second call on available=false).
if ( ! class_exists( 'AAT_Read_API', false ) ) {
    class AAT_Read_API {
        public static $calls = array();
        public static function entity_summary( $tt ) {
            self::$calls[] = $tt;
            return array( 'available' => false, 'nominations' => 0, 'wins' => 0, 'ceremonies' => 0, 'url' => '' );
        }
    }
}
$GLOBALS['lunara_studio_test']['meta'][99] = array(
    '_lunara_imdb_title_id' => 'tt0000010',
    '_lunara_year'          => '2024',
    'debrief_status'        => 'ready',
    'theme_echo_movie'      => '11',
    'theme_echo_note'       => 'Theme reason.',
    'counter_program_movie' => '12',
    'counter_program_note'  => 'Counter reason.',
    'career_context_movie'  => '13',
    'career_context_note'   => 'Career reason.',
);
AAT_Read_API::$calls = array();
ob_start();
Lunara_Debrief_Studio::render_preview( 99 );
ob_end_clean();
lunara_studio_assert_same( array( 'tt0000011', 'tt0000012', 'tt0000013' ), AAT_Read_API::$calls, 'render_preview() must query oscars_summary() once per companion film without redundant re-queries.' );

echo 'Debrief Studio regression checks passed (' . $GLOBALS['lunara_studio_test']['checks'] . " checks).\n";
