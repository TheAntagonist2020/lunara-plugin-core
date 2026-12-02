<?php
/**
 * Behavioral regression checks for the private Review draft importer.
 *
 * No field plugin is loaded. Every Debrief value is asserted in post meta,
 * and the tripwire functions below throw if runtime code calls one.
 *
 * Run with: php tests/review-draft-import-admin-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://example.test/wp-content/plugins/lunara-core/' );
define( 'LUNARA_CORE_VERSION', 'test-core-version' );

$GLOBALS['lunara_review_import_test'] = array(
    'posts' => array(
        10 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        101 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'The Fog of War', 'post_content' => '', 'post_excerpt' => '' ),
        103 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Dunkirk', 'post_content' => '', 'post_excerpt' => '' ),
        20 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => 'Worked Draft', 'post_content' => '<!-- wp:paragraph --><p>Existing work.</p><!-- /wp:paragraph -->', 'post_excerpt' => '' ),
        30 => array( 'post_type' => 'review', 'post_status' => 'publish', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        31 => array( 'post_type' => 'review', 'post_status' => 'future', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        32 => array( 'post_type' => 'review', 'post_status' => 'private', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        33 => array( 'post_type' => 'review', 'post_status' => 'auto-draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        40 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        50 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        60 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        70 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' ),
        80 => array(
            'post_type'    => 'review',
            'post_status'  => 'draft',
            'post_title'   => 'Classic Paste',
            'post_content' => '<p>Classic editor prose.</p><hr><p><strong>LUNARA DEBRIEF</strong></p><ul><li><strong>Score:</strong> 4.5/5</li><li><strong>Where to Watch:</strong> Theatrical | Streaming</li><li><strong>Theme Echo:</strong> <em>The Fog of War</em> (2003) [tt0317910] -- It carries the moral question forward.</li><li><strong>Counter-Program:</strong> <em>Godzilla</em> (1954) [tt0047034] -- It tells the story from beneath the bomb.</li><li><strong>Career Context:</strong> <em>Dunkirk</em> (2017) [tt5013056] -- It reveals Nolan\'s earlier experiment with war as sensation.</li></ul>',
            'post_excerpt' => '',
        ),
        81 => array(
            'post_type'    => 'review',
            'post_status'  => 'draft',
            'post_title'   => 'Whiplash Review',
            'post_content' => "<!-- LUNARA FINAL: Whiplash (Chazelle, 2014) -->\n<!-- Post-date: 2014-10-10 -->\n<!-- Score: 4.0/5 -->\n<!-- IMDb: tt2582802 -->\n<!-- Director: Damien Chazelle -->\n<em>A Whiplash standfirst.</em><p>Whiplash review prose.</p><hr><strong>LUNARA DEBRIEF</strong><ul><li><strong>Score:</strong> 4.0/5</li><li><strong>Year:</strong> 2014</li><li><strong>Where to Watch:</strong> Rent/buy (Apple TV, Prime Video, Vudu)</li><li><strong>Theme Echo:</strong> <em>The Fog of War</em> (2003) [tt0317910] -- It carries the central question forward.</li><li><strong>Counter-Program:</strong> <em>Godzilla</em> (1954) [tt0047034] -- It changes the temperature.</li><li><strong>Career Context:</strong> <em>Dunkirk</em> (2017) [tt5013056] -- It reveals the artist's prior experiment.</li></ul>\n<!-- LUNARA METADATA\nFilm: Whiplash\nDirector: Damien Chazelle\nYear: 2014\nPost-date: 2014-10-10\nScore: 4.0/5\nIMDb: tt2582802\nStudio / Distributor: Sony Pictures Classics / Bold Films / Blumhouse Productions\nRuntime: 106 min\nBuild: private editorial note\n-->",
            'post_excerpt' => '',
        ),
    ),
    'meta'                 => array(),
    'sync_calls'           => array(),
    'fail_meta_key'        => '',
    // Meta key => callable, as register_post_meta() would hold it.
    'sanitizers'           => array(),
    'fail_complete_record' => false,
    'enqueued_scripts'     => array(),
    'enqueued_styles'      => array(),
    'localized_scripts'    => array(),
);

class WP_Post {
    public $ID;
    public $post_type;
    public $post_status;
    public $post_title;
    public $post_content;
    public $post_excerpt;

    public function __construct( $id, $data ) {
        $this->ID           = $id;
        $this->post_type    = $data['post_type'];
        $this->post_status  = $data['post_status'];
        $this->post_title   = $data['post_title'];
        $this->post_content = $data['post_content'];
        $this->post_excerpt = $data['post_excerpt'];
    }
}

class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message, $data = array() ) {
        $this->code    = $code;
        $this->message = $message;
        $this->data    = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

class Lunara_Review_Import_Test_Request {
    private $params;
    public function __construct( $params ) { $this->params = $params; }
    public function get_param( $key ) { return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null; }
}

class Lunara_Core {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }
    public function sync_review_archive_terms( $review_id ) {
        $GLOBALS['lunara_review_import_test']['sync_calls'][] = (int) $review_id;
    }
}

final class Lunara_Debrief_Studio {
    public static function pairing_preview_html( $review_id, $pairings ) {
        $titles = array();
        foreach ( $pairings as $pairing ) {
            $titles[] = isset( $pairing['title'] ) ? $pairing['title'] : '';
        }
        return '<div class="lunara-pair-preview">' . esc_html( implode( '|', $titles ) ) . '</div>';
    }
}

function __( $text ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
// Match WordPress's string/array slashing boundary instead of hiding it.
function wp_unslash( $value ) {
    if ( is_array( $value ) ) { return array_map( 'wp_unslash', $value ); }
    return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_slash( $value ) {
    if ( is_array( $value ) ) { return array_map( 'wp_slash', $value ); }
    return is_string( $value ) ? addslashes( $value ) : $value;
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function current_user_can() { return true; }
function get_current_user_id() { return 7; }
function current_time() { return '2026-07-13 01:02:03'; }
function get_edit_post_link( $post_id ) { return 'https://example.test/wp-admin/post.php?post=' . (int) $post_id; }
function rest_ensure_response( $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_is_post_autosave() { return false; }
function wp_is_post_revision() { return false; }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $value ) { echo esc_html( $value ); }
function esc_attr_e( $value ) { echo esc_attr( $value ); }
function esc_url_raw( $value ) { return (string) $value; }
function rest_url( $path ) { return 'https://example.test/wp-json/' . ltrim( $path, '/' ); }
function wp_create_nonce() { return 'nonce'; }
function wp_verify_nonce( $nonce, $action ) { return 'nonce:' . $action === $nonce; }

/** Save a Review from its Classic Editor form: the request the harvest acts on. */
function lunara_review_import_editor_save( $review_id ) {
    $_POST = array( 'post_ID' => (string) $review_id, 'lunara_debrief_nonce' => 'nonce:lunara_debrief_nonce' );
    Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save( $review_id, get_post( $review_id ), true );
    $_POST = array();
}

function get_current_screen() {
    return (object) array( 'post_type' => 'review' );
}

function wp_enqueue_style( $handle, $src, $dependencies, $version ) {
    $GLOBALS['lunara_review_import_test']['enqueued_styles'][ $handle ] = compact( 'src', 'dependencies', 'version' );
}

function wp_enqueue_script( $handle, $src, $dependencies, $version, $footer ) {
    $GLOBALS['lunara_review_import_test']['enqueued_scripts'][ $handle ] = compact( 'src', 'dependencies', 'version', 'footer' );
}

function wp_localize_script( $handle, $name, $value ) {
    $GLOBALS['lunara_review_import_test']['localized_scripts'][ $handle ] = compact( 'name', 'value' );
}

function get_post( $post_id ) {
    $data = isset( $GLOBALS['lunara_review_import_test']['posts'][ $post_id ] ) ? $GLOBALS['lunara_review_import_test']['posts'][ $post_id ] : null;
    return $data ? new WP_Post( $post_id, $data ) : null;
}

function wp_update_post( $data ) {
    $data = wp_unslash( $data );
    $post_id = (int) $data['ID'];
    if ( ! isset( $GLOBALS['lunara_review_import_test']['posts'][ $post_id ] ) ) { return new WP_Error( 'missing', 'Missing post.' ); }
    foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $key ) {
        if ( array_key_exists( $key, $data ) ) {
            $GLOBALS['lunara_review_import_test']['posts'][ $post_id ][ $key ] = $data[ $key ];
        }
    }
    return $post_id;
}

function get_post_type( $post_id ) {
    $post = get_post( $post_id );
    return $post ? $post->post_type : '';
}

function get_post_meta( $post_id, $key, $single = true ) {
    return isset( $GLOBALS['lunara_review_import_test']['meta'][ $post_id ][ $key ] )
        ? $GLOBALS['lunara_review_import_test']['meta'][ $post_id ][ $key ]
        : '';
}

// Like WordPress: a sanitizer registered for the key runs first, a number is
// stored as text, and writing the value that is already stored returns false.
function update_post_meta( $post_id, $key, $value ) {
    $value = wp_unslash( $value );
    if ( isset( $GLOBALS['lunara_review_import_test']['sanitizers'][ $key ] ) ) {
        $value = call_user_func( $GLOBALS['lunara_review_import_test']['sanitizers'][ $key ], $value );
    }
    if ( is_int( $value ) || is_float( $value ) ) {
        $value = (string) $value;
    }
    if ( $key === $GLOBALS['lunara_review_import_test']['fail_meta_key'] ) {
        return false;
    }
    if ( isset( $GLOBALS['lunara_review_import_test']['meta'][ $post_id ][ $key ] ) && $GLOBALS['lunara_review_import_test']['meta'][ $post_id ][ $key ] === $value ) {
        return false;
    }
    if (
        Lunara_Review_Draft_Import_Admin::SOURCE_META === $key
        && $GLOBALS['lunara_review_import_test']['fail_complete_record']
        && is_array( $value )
        && isset( $value['status'] )
        && 'complete' === $value['status']
    ) {
        return false;
    }
    $GLOBALS['lunara_review_import_test']['meta'][ $post_id ][ $key ] = $value;
    return true;
}

// Field-plugin tripwire. CI runs this test twice: with the functions defined
// to throw, and with LUNARA_FIELD_PLUGIN=absent, where none of them exists.
require __DIR__ . '/field-plugin-tripwire-fixture.php';

function get_posts( $args ) {
    $value = isset( $args['meta_query'][1]['value'] ) ? $args['meta_query'][1]['value'] : '';
    if ( 'tt0317910' === $value ) { return array( 101 ); }
    if ( 'tt5013056' === $value ) { return array( 103 ); }
    return array();
}

function lunara_review_import_assert_same( $expected, $actual, $message ) {
    if ( $expected !== $actual ) {
        fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
        exit( 1 );
    }
}

function lunara_review_import_assert_true( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-draft-parser.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-draft-document.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-draft-import-admin.php';

$specimen_path = getenv( 'LUNARA_REVIEW_DRAFT_SPECIMEN' );
if ( $specimen_path && is_file( $specimen_path ) ) {
    $html = file_get_contents( $specimen_path );
} else {
    $html = <<<'HTML'
<!-- Oppenheimer (2023) -- tt15398776 -->
<em>A portable standfirst for the Review importer integration test.</em>
<p>Paragraph one.</p>
<p>Paragraph two.</p>
<p>Paragraph three.</p>
<p>Paragraph four.</p>
<p>Paragraph five.</p>
<p>Paragraph six.</p>
<p>Paragraph seven.</p>
<hr>
<strong>LUNARA DEBRIEF</strong>
<ul>
<li><strong>Score:</strong> 5/5</li>
<li><strong>Year:</strong> 2023</li>
<li><strong>Where to Watch:</strong> Theatrical and 70mm IMAX (Universal) | Streaming and VOD</li>
<li><strong>Theme Echo:</strong> <em>The Fog of War</em> (2003) [tt0317910] -- It carries the moral question forward.</li>
<li><strong>Counter-Program:</strong> <em>Godzilla</em> (1954) [tt0047034] -- It tells the story from beneath the bomb.</li>
<li><strong>Career Context:</strong> <em>Dunkirk</em> (2017) [tt5013056] -- It reveals Nolan's earlier experiment with war as sensation.</li>
</ul>
<!-- LUNARA EXCERPT: A portable excerpt for the integration test. -->
<!-- LUNARA METADATA
Director / Writer: Christopher Nolan (adapted from American Prometheus)
Runtime: 180 min
Studio / Distributor: Universal Pictures
Composer: Ludwig Goransson
HTML;
}

$preview = Lunara_Review_Draft_Import_Admin::rest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 10, 'html' => $html ) ) );

lunara_review_import_assert_true( ! is_wp_error( $preview ) && $preview['valid'], 'A valid specimen must produce an import preview.' );
lunara_review_import_assert_same( 7, $preview['summary']['paragraphCount'], 'The preview must report seven native body paragraphs.' );
lunara_review_import_assert_same( 'missing', $preview['resolutions']['counter_program']['status'], 'Missing local companion Movies must remain visible.' );
lunara_review_import_assert_same( 'published', $preview['resolutions']['theme_echo']['status'], 'Published local companion Movies must resolve without HTTP.' );
lunara_review_import_assert_true( ! $preview['existing']['content'], 'A fresh Review draft must be eligible for apply.' );
lunara_review_import_assert_true( ! $preview['existing']['recoverable'] && ! $preview['existing']['alreadyImported'], 'A fresh Review must not report recovery or completion state.' );
lunara_review_import_assert_true( ! array_filter( $preview['existing']['debrief']['theme_echo'] ), 'A fresh Review must report empty Debrief role fields.' );
lunara_review_import_assert_same(
    array( 'score', 'year', 'imdbId', 'whereToWatch', 'standfirst', 'director', 'runtime', 'studio' ),
    array_keys( $preview['existing']['fields'] ),
    'Preview state must expose every canonical field-occupancy flag used by the editor.'
);
lunara_review_import_assert_true( ! array_filter( $preview['existing']['fields'] ), 'A fresh Review draft must report all canonical fields as empty.' );
lunara_review_import_assert_true( isset( $preview['summary']['metadata']['composer'] ), 'Preview summaries must preserve unsupported source metadata.' );
lunara_review_import_assert_true( false !== strpos( $preview['debriefPreviewHtml'], 'lunara-pair-preview' ), 'The REST preview must include the shared rich Debrief preview HTML.' );
lunara_review_import_assert_true( false !== strpos( $preview['debriefPreviewHtml'], 'The Fog of War' ), 'The rich preview must receive the parsed companion films before apply.' );

$unsupported_format = Lunara_Review_Draft_Import_Admin::rest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 10, 'source_format' => 'doc', 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $unsupported_format ) && 'unsupported_source_format' === $unsupported_format->get_error_code(), 'Legacy binary DOC and unknown source formats must be rejected explicitly.' );

$live_before = serialize( $GLOBALS['lunara_review_import_test'] );
$live_preview = Lunara_Review_Draft_Import_Admin::rest_harvest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 30, 'html' => $html ) ) );
lunara_review_import_assert_true( $live_preview['valid'] && $live_preview['found'], 'Live harvesting must parse the Debrief already inside current editor text.' );
lunara_review_import_assert_true( Lunara_Review_Draft_Import_Admin::rest_harvest_preview_permission( new Lunara_Review_Import_Test_Request( array( 'review_id' => 30 ) ) ), 'Read-only live harvesting must remain available while editing a published Review.' );
lunara_review_import_assert_true( Lunara_Review_Draft_Import_Admin::rest_harvest_preview_permission( new Lunara_Review_Import_Test_Request( array( 'review_id' => 33 ) ) ), 'Read-only live harvesting must work on a new Review auto-draft before its first save.' );
lunara_review_import_assert_true( false !== strpos( $live_preview['legacyFields']['theme_echo'], 'tt0317910' ), 'Live harvesting must return the complete editable Theme Echo value.' );
lunara_review_import_assert_same( "It carries the moral question forward.", $live_preview['reasonFields']['theme_echo'], 'Live harvesting must return the exact editorial reason.' );
lunara_review_import_assert_true( false !== strpos( $live_preview['debriefPreviewHtml'], 'lunara-pair-preview' ), 'Live harvesting must return the rich Studio preview without saving.' );
lunara_review_import_assert_same( $live_before, serialize( $GLOBALS['lunara_review_import_test'] ), 'Read-only live harvesting must perform zero content or metadata writes.' );

$live_missing = Lunara_Review_Draft_Import_Admin::rest_harvest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 30, 'html' => '<p>No embedded module.</p>' ) ) );
lunara_review_import_assert_true( ! $live_missing['valid'] && ! $live_missing['found'], 'Editor text without a Debrief marker must remain a quiet no-op.' );

$GLOBALS['lunara_review_import_test']['meta'][70] = array(
    'theme_echo_movie' => '777',
    'theme_echo_note'  => 'Existing curated reason.',
);
$preserved_preview = Lunara_Review_Draft_Import_Admin::rest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 70, 'html' => $html ) ) );
lunara_review_import_assert_true( $preserved_preview['existing']['debrief']['theme_echo']['movie'], 'Preview must disclose an existing Debrief Movie that apply will preserve.' );
lunara_review_import_assert_true( $preserved_preview['existing']['debrief']['theme_echo']['reason'], 'Preview must disclose an existing Debrief reason that apply will preserve.' );

$apply = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 10, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $apply ) && $apply['valid'] && ! $apply['alreadyImported'], 'The first apply must succeed.' );

$saved = $GLOBALS['lunara_review_import_test']['posts'][10];
lunara_review_import_assert_same( 'Oppenheimer', $saved['post_title'], 'An empty Review title must be filled.' );
lunara_review_import_assert_same( 7, substr_count( $saved['post_content'], '<!-- wp:paragraph -->' ), 'The saved body must contain seven native paragraph blocks.' );
lunara_review_import_assert_true( false === strpos( $saved['post_content'], 'LUNARA DEBRIEF' ), 'The inline Debrief must never enter post_content.' );
lunara_review_import_assert_true( false === strpos( $saved['post_content'], 'The Fog of War' ), 'Companion films must remain outside article prose.' );
lunara_review_import_assert_same( '5', get_post_meta( 10, '_lunara_score', true ), 'Score fractions must normalize for the Review field.' );
lunara_review_import_assert_same( 'tt15398776', get_post_meta( 10, '_lunara_imdb_title_id', true ), 'The reviewed-film IMDb identity must be editable metadata.' );
lunara_review_import_assert_same( 'Christopher Nolan', get_post_meta( 10, '_lunara_director', true ), 'Director / Writer metadata must map to the existing Director field.' );
lunara_review_import_assert_same( '101', get_post_meta( 10, 'theme_echo_movie', true ), 'Published Theme Echo Movie must populate the canonical relation in post meta.' );
lunara_review_import_assert_same( '103', get_post_meta( 10, 'career_context_movie', true ), 'Published Career Context Movie must populate the canonical relation in post meta.' );
lunara_review_import_assert_true( ! isset( $GLOBALS['lunara_review_import_test']['meta'][10]['counter_program_movie'] ), 'A missing Movie must not create a false canonical relation.' );
lunara_review_import_assert_same( 'It carries the moral question forward.', get_post_meta( 10, 'theme_echo_note', true ), 'The parsed editorial reason must be stored under the Studio key.' );
lunara_review_import_assert_same( Lunara_Debrief_Contract::STATUS_INCOMPLETE, get_post_meta( 10, 'debrief_status', true ), 'Imported Debriefs must remain incomplete until local Movies are valid.' );
lunara_review_import_assert_same( 'field_lunara_review_theme_echo_movie', get_post_meta( 10, '_theme_echo_movie', true ), 'A relation write keeps its reference row beside the value.' );
lunara_review_import_assert_same( 'field_lunara_review_debrief_status', get_post_meta( 10, '_debrief_status', true ), 'A status write keeps its reference row beside the value.' );
$imported_record = Lunara_Debrief_Contract::record_from_review( 10 );
lunara_review_import_assert_same( 101, $imported_record['pairings'][0]['film']['movie_id'], 'The public Debrief reader must see the imported relation.' );
lunara_review_import_assert_same( 'It carries the moral question forward.', $imported_record['pairings'][0]['editorial_reason'], 'The public Debrief reader must see the imported reason.' );
lunara_review_import_assert_true( isset( $GLOBALS['lunara_review_import_test']['meta'][10][ Lunara_Review_Draft_Import_Admin::SOURCE_META ]['metadata']['composer'] ), 'Unsupported credits must remain in the protected source record.' );
lunara_review_import_assert_same( 'complete', $GLOBALS['lunara_review_import_test']['meta'][10][ Lunara_Review_Draft_Import_Admin::SOURCE_META ]['status'], 'A successful import must finish with a verified complete source record.' );
lunara_review_import_assert_same( array( 10 ), $GLOBALS['lunara_review_import_test']['sync_calls'], 'Archive terms must sync after structured fields are filled.' );

$second = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 10, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $second ) && $second['alreadyImported'], 'Re-importing the same source must be an idempotent no-op.' );
lunara_review_import_assert_same( 7, substr_count( $GLOBALS['lunara_review_import_test']['posts'][10]['post_content'], '<!-- wp:paragraph -->' ), 'Idempotent re-import must not duplicate blocks.' );

$blocked = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 20, 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $blocked ) && 'review_not_empty' === $blocked->get_error_code(), 'A worked-on Review must reject destructive import.' );
lunara_review_import_assert_true( ! Lunara_Review_Draft_Import_Admin::rest_permission( new Lunara_Review_Import_Test_Request( array( 'review_id' => 30 ) ) ), 'Published Reviews must never permit draft import.' );

foreach ( array( 30, 31, 32, 33 ) as $blocked_review_id ) {
    lunara_review_import_assert_true(
        ! Lunara_Review_Draft_Import_Admin::rest_permission( new Lunara_Review_Import_Test_Request( array( 'review_id' => $blocked_review_id ) ) ),
        'Only saved Review drafts may pass the shared REST permission gate.'
    );
}

$published_preview = Lunara_Review_Draft_Import_Admin::rest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 30, 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $published_preview ) && 'review_not_draft' === $published_preview->get_error_code(), 'Published Review callbacks must retain the draft-only boundary even when called directly.' );

ob_start();
Lunara_Review_Draft_Import_Admin::render_meta_box( get_post( 30 ) );
$published_box = ob_get_clean();
lunara_review_import_assert_true( false !== strpos( $published_box, 'only while this Review is saved with Draft status' ), 'Published editors must receive a clear drafts-only notice.' );
lunara_review_import_assert_true( false === strpos( $published_box, 'data-lunara-review-import-preview' ), 'Published editors must not receive active importer controls.' );
lunara_review_import_assert_true( false !== strpos( $published_box, 'data-lunara-review-live-harvest' ), 'Published editors must retain read-only live Debrief detection.' );

$_GET['post'] = 30;
Lunara_Review_Draft_Import_Admin::enqueue_assets( 'post.php' );
lunara_review_import_assert_true( isset( $GLOBALS['lunara_review_import_test']['enqueued_scripts']['lunara-core-review-draft-import'] ), 'Published Review editors must load the read-only live Debrief detector.' );

unset( $_GET['post'] );
$GLOBALS['post'] = get_post( 33 );
$GLOBALS['lunara_review_import_test']['enqueued_scripts'] = array();
$GLOBALS['lunara_review_import_test']['localized_scripts'] = array();
Lunara_Review_Draft_Import_Admin::enqueue_assets( 'post-new.php' );
lunara_review_import_assert_true( isset( $GLOBALS['lunara_review_import_test']['enqueued_scripts']['lunara-core-review-draft-import'] ), 'A new Review auto-draft must load live Debrief detection before its first save.' );

$_GET['post'] = 10;
$GLOBALS['post'] = null;
Lunara_Review_Draft_Import_Admin::enqueue_assets( 'post.php' );
lunara_review_import_assert_same(
    array( 'wp-data' ),
    $GLOBALS['lunara_review_import_test']['enqueued_scripts']['lunara-core-review-draft-import']['dependencies'],
    'The importer script must declare wp-data before using the block-editor store.'
);
lunara_review_import_assert_true(
    isset( $GLOBALS['lunara_review_import_test']['localized_scripts']['lunara-core-review-draft-import']['value']['strings']['saveFirst'] ),
    'The localized save-first warning must remain available to JavaScript.'
);

$GLOBALS['lunara_review_import_test']['fail_meta_key'] = 'theme_echo_note';
$studio_failed = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 40, 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $studio_failed ) && 'review_import_write_failed' === $studio_failed->get_error_code(), 'A failed Debrief Studio write must stop the import with a verified error.' );
lunara_review_import_assert_same( 'debrief:theme_echo_note', $studio_failed->get_error_data()['target'], 'The write error must name the Debrief field that did not read back.' );
lunara_review_import_assert_same( '', $GLOBALS['lunara_review_import_test']['posts'][40]['post_content'], 'The body must remain untouched when a Debrief Studio write fails.' );
lunara_review_import_assert_same( 'pending', get_post_meta( 40, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'A Debrief Studio failure must retain a repairable pending source record.' );
lunara_review_import_assert_same( '', get_post_meta( 40, Lunara_Review_Draft_Import_Admin::HASH_META, true ), 'A failed Debrief Studio transaction must not mark the source hash complete.' );
$html_b = str_replace( '<!-- Oppenheimer (2023) -- tt15398776 -->', '<!-- Alternate Film (2024) -- tt12345678 -->', $html );
$partial_before_mismatch = serialize( array(
    $GLOBALS['lunara_review_import_test']['posts'][40],
    $GLOBALS['lunara_review_import_test']['meta'][40],
) );
$GLOBALS['lunara_review_import_test']['fail_meta_key'] = '';
$mismatch = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 40, 'html' => $html_b ) ) );
lunara_review_import_assert_true( is_wp_error( $mismatch ) && 'review_import_pending_source_mismatch' === $mismatch->get_error_code(), 'A pending partial import must reject every different source hash.' );
lunara_review_import_assert_same(
    $partial_before_mismatch,
    serialize( array(
        $GLOBALS['lunara_review_import_test']['posts'][40],
        $GLOBALS['lunara_review_import_test']['meta'][40],
    ) ),
    'A different source must not mutate any pending Review state.'
);
$studio_repaired = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 40, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $studio_repaired ) && $studio_repaired['valid'], 'Retrying the same source must repair a partial Debrief Studio run.' );
lunara_review_import_assert_same( 'It carries the moral question forward.', get_post_meta( 40, 'theme_echo_note', true ), 'The repaired run must store the reason that failed before.' );

// A Review that already holds curated Studio choices keeps them on apply.
$curated_apply = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 70, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $curated_apply ) && $curated_apply['valid'], 'Apply must succeed on a draft with curated Studio fields.' );
lunara_review_import_assert_same( '777', get_post_meta( 70, 'theme_echo_movie', true ), 'Apply must not replace a curated Debrief Movie.' );
lunara_review_import_assert_same( 'Existing curated reason.', get_post_meta( 70, 'theme_echo_note', true ), 'Apply must not replace a curated Debrief reason.' );
lunara_review_import_assert_same( '103', get_post_meta( 70, 'career_context_movie', true ), 'Apply must still fill the Studio relations that were empty.' );

$GLOBALS['lunara_review_import_test']['fail_meta_key'] = '_lunara_year';
$meta_failed = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 50, 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $meta_failed ) && 'review_import_write_failed' === $meta_failed->get_error_code(), 'A failed canonical meta write must stop the import.' );
lunara_review_import_assert_same( '', $GLOBALS['lunara_review_import_test']['posts'][50]['post_content'], 'The body must remain untouched when canonical metadata fails.' );
lunara_review_import_assert_same( 'pending', get_post_meta( 50, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'A metadata failure must retain a repairable pending source record.' );
lunara_review_import_assert_same( '', get_post_meta( 50, Lunara_Review_Draft_Import_Admin::HASH_META, true ), 'A failed metadata transaction must not mark the source hash complete.' );
$GLOBALS['lunara_review_import_test']['fail_meta_key'] = '';
$meta_repaired = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 50, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $meta_repaired ) && $meta_repaired['valid'], 'Retrying the same source must repair a partial metadata run.' );

$GLOBALS['lunara_review_import_test']['fail_complete_record'] = true;
$complete_failed = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 60, 'html' => $html ) ) );
lunara_review_import_assert_true( is_wp_error( $complete_failed ) && 'review_import_write_failed' === $complete_failed->get_error_code(), 'A failed complete-record promotion must be reported.' );
lunara_review_import_assert_same( 7, substr_count( $GLOBALS['lunara_review_import_test']['posts'][60]['post_content'], '<!-- wp:paragraph -->' ), 'The body may exist only after every structured write has succeeded.' );
lunara_review_import_assert_same( 'pending', get_post_meta( 60, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'A failed promotion must leave the same source pending.' );
lunara_review_import_assert_same( '', get_post_meta( 60, Lunara_Review_Draft_Import_Admin::HASH_META, true ), 'The source hash must remain unset until a complete record is verified.' );
$recovery_preview = Lunara_Review_Draft_Import_Admin::rest_preview( new Lunara_Review_Import_Test_Request( array( 'review_id' => 60, 'html' => $html ) ) );
lunara_review_import_assert_true( $recovery_preview['existing']['recoverable'], 'Preview must expose same-source recovery after the body was safely persisted.' );
$GLOBALS['lunara_review_import_test']['fail_complete_record'] = false;
$complete_repaired = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => 60, 'html' => $html ) ) );
lunara_review_import_assert_true( ! is_wp_error( $complete_repaired ) && $complete_repaired['valid'], 'An exact persisted body from the same source must be recoverable.' );
lunara_review_import_assert_same( 7, substr_count( $GLOBALS['lunara_review_import_test']['posts'][60]['post_content'], '<!-- wp:paragraph -->' ), 'Recovery must not duplicate the persisted body.' );
lunara_review_import_assert_same( 'complete', get_post_meta( 60, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'Recovery must promote the source record to complete.' );
lunara_review_import_assert_same( hash( 'sha256', $html ), get_post_meta( 60, Lunara_Review_Draft_Import_Admin::HASH_META, true ), 'Only a verified complete recovery may mark the source hash.' );

// Quick Edit, Bulk Edit and a save made by code carry no editor form. The
// body of the Review and its fields are left alone.
$before_harvest = serialize( array( $GLOBALS['lunara_review_import_test']['posts'][80], $GLOBALS['lunara_review_import_test']['meta'][80] ?? array() ) );
Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save( 80, get_post( 80 ), true );
$_POST = array( 'post_ID' => '80', '_inline_edit' => 'nonce' );
Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save( 80, get_post( 80 ), true );
$_POST = array( 'post_ID' => '81', 'lunara_debrief_nonce' => 'nonce:lunara_debrief_nonce' );
Lunara_Review_Draft_Import_Admin::harvest_embedded_debrief_on_save( 80, get_post( 80 ), true );
$_POST = array();
lunara_review_import_assert_same( $before_harvest, serialize( array( $GLOBALS['lunara_review_import_test']['posts'][80], $GLOBALS['lunara_review_import_test']['meta'][80] ?? array() ) ), 'A save with no editor form of that Review must not change its body or its fields.' );
lunara_review_import_editor_save( 80 );
lunara_review_import_assert_true( false === strpos( $GLOBALS['lunara_review_import_test']['posts'][80]['post_content'], 'LUNARA DEBRIEF' ), 'Classic Editor save harvesting must remove the inline Debrief duplicate from article content.' );
lunara_review_import_assert_true( false === strpos( $GLOBALS['lunara_review_import_test']['posts'][80]['post_content'], 'The Fog of War' ), 'Classic Editor save harvesting must keep companion films outside article prose.' );
lunara_review_import_assert_same( '4.5', get_post_meta( 80, '_lunara_score', true ), 'Classic Editor embedded Debrief score must fill an empty Review score.' );
lunara_review_import_assert_same( 'Theatrical | Streaming', get_post_meta( 80, '_lunara_where', true ), 'Classic Editor embedded Debrief Where to Watch must fill an empty Review field.' );
lunara_review_import_assert_same( '101', get_post_meta( 80, 'theme_echo_movie', true ), 'Classic Editor embedded Debrief must populate a published Theme Echo relation.' );
lunara_review_import_assert_same( '103', get_post_meta( 80, 'career_context_movie', true ), 'Classic Editor embedded Debrief must populate a published Career Context relation.' );
lunara_review_import_assert_true( ! isset( $GLOBALS['lunara_review_import_test']['meta'][80]['counter_program_movie'] ), 'Classic Editor embedded Debrief must not invent a relation for a missing Movie.' );
lunara_review_import_assert_same( 'It tells the story from beneath the bomb.', get_post_meta( 80, 'counter_program_note', true ), 'Classic Editor embedded Debrief must store each editorial reason under its Studio key.' );
lunara_review_import_assert_same( 'Godzilla (1954) — It tells the story from beneath the bomb. | IMDb: tt0047034', get_post_meta( 80, '_lunara_counter_program', true ), 'The legacy pairing text for a film with no local Movie is title, year, reason, then the IMDb ID last, the order the public fallback reads.' );
lunara_review_import_assert_same( 'complete', get_post_meta( 80, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'Classic Editor embedded Debrief harvest must leave an audit record.' );
lunara_review_import_assert_true( in_array( 80, $GLOBALS['lunara_review_import_test']['sync_calls'], true ), 'Classic Editor embedded Debrief harvest must sync archive terms after filling fields.' );

$whiplash_source   = get_post( 81 )->post_content;
$whiplash_document = Lunara_Review_Draft_Parser::parse( $whiplash_source );
lunara_review_import_assert_true( $whiplash_document['valid'], 'The Whiplash-format source must satisfy the full metadata parser before Classic Editor harvesting: ' . implode( ', ', $whiplash_document['errors'] ) );
lunara_review_import_editor_save( 81 );
lunara_review_import_assert_true( false === strpos( $GLOBALS['lunara_review_import_test']['posts'][81]['post_content'], 'LUNARA DEBRIEF' ), 'Whiplash-format harvesting must remove the inline Debrief duplicate.' );
lunara_review_import_assert_true( false === strpos( $GLOBALS['lunara_review_import_test']['posts'][81]['post_content'], 'private editorial note' ), 'Whiplash-format harvesting must keep the trailing private Build note out of public content.' );
lunara_review_import_assert_same( '4.0', get_post_meta( 81, '_lunara_score', true ), 'Whiplash-format decimal scores must fill the canonical Review score.' );
lunara_review_import_assert_same( '2014', get_post_meta( 81, '_lunara_year', true ), 'Whiplash-format metadata must fill the canonical Review year.' );
lunara_review_import_assert_same( 'tt2582802', get_post_meta( 81, '_lunara_imdb_title_id', true ), 'Whiplash-format metadata must fill the reviewed-film IMDb identity.' );
lunara_review_import_assert_same( 'Damien Chazelle', get_post_meta( 81, '_lunara_director', true ), 'Whiplash-format metadata must fill the Review director.' );
lunara_review_import_assert_same( '106 min', get_post_meta( 81, '_lunara_runtime', true ), 'Whiplash-format metadata must fill the Review runtime.' );
lunara_review_import_assert_same( 'Sony Pictures Classics / Bold Films / Blumhouse Productions', get_post_meta( 81, '_lunara_studio', true ), 'Whiplash-format metadata must fill the Review studio and distributor.' );

// Synthetic Unicode coverage complements the private, real-review corpus run.
// Exercise the REST JSON boundary, field writes, readback and same-source retry.
$unicode_text = 'It’s “Amélie” — café, naïve… 🎬 🧑🏽‍🎨 é. C:\Reviews\film; "straight" quotes.';
$unicode_html = '<!-- Amélie (2001) -- tt0211915 -->'
    . '<em>' . $unicode_text . '</em><p>' . $unicode_text . '</p><hr><strong>LUNARA DEBRIEF</strong><ul>'
    . '<li><strong>Score:</strong> 4.5/5</li><li><strong>Where to Watch:</strong> ' . $unicode_text . '</li>'
    . '<li><strong>Theme Echo:</strong> The Fog of War (2003) [tt0317910] -- ' . $unicode_text . '</li>'
    . '<li><strong>Counter Program:</strong> Godzilla (1954) [tt0047034] -- ' . $unicode_text . '</li>'
    . '<li><strong>Career Context:</strong> Dunkirk (2017) [tt5013056] -- ' . $unicode_text . '</li></ul>'
    . '<!-- LUNARA EXCERPT: ' . $unicode_text . ' -->'
    . "<!-- LUNARA METADATA\nDirector: René\n-->";
$GLOBALS['lunara_review_import_test']['posts'][99] = array(
    'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '',
);
$unicode_request = new Lunara_Review_Import_Test_Request( json_decode( json_encode( array( 'review_id' => 99, 'html' => $unicode_html ) ), true ) );
$unicode_preview = Lunara_Review_Draft_Import_Admin::rest_preview( $unicode_request );
lunara_review_import_assert_true( ! is_wp_error( $unicode_preview ) && $unicode_preview['valid'], 'Unicode HTML must preview through the REST JSON boundary.' );
lunara_review_import_assert_same( $unicode_text, $unicode_preview['summary']['standfirst'], 'Preview must preserve quotes, accents, emoji, combining characters and backslashes.' );
$unicode_apply = Lunara_Review_Draft_Import_Admin::rest_apply( $unicode_request );
lunara_review_import_assert_true( ! is_wp_error( $unicode_apply ) && $unicode_apply['valid'], 'Unicode HTML must apply and pass readback verification.' );
$unicode_saved = get_post( 99 );
lunara_review_import_assert_same( 'Amélie', $unicode_saved->post_title, 'Saved titles must retain accents.' );
lunara_review_import_assert_same( $unicode_text, html_entity_decode( trim( strip_tags( $unicode_saved->post_content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'Saved article prose must retain every Unicode code point and literal slash.' );
lunara_review_import_assert_same( $unicode_text, $unicode_saved->post_excerpt, 'Saved excerpts must retain the source characters.' );
lunara_review_import_assert_same( $unicode_text, get_post_meta( 99, '_lunara_review_standfirst', true ), 'Saved standfirst metadata must survive WordPress slashing.' );
lunara_review_import_assert_same( $unicode_text, get_post_meta( 99, '_lunara_where', true ), 'Saved viewing metadata must survive WordPress slashing.' );
lunara_review_import_assert_same( 'René', get_post_meta( 99, '_lunara_director', true ), 'Saved credits must retain accented names.' );
lunara_review_import_assert_same( $unicode_text, Lunara_Debrief_Contract::read_field( 99, 'theme_echo_note' ), 'Canonical pairing arguments must retain the source characters.' );
$unicode_before_retry = serialize( $GLOBALS['lunara_review_import_test'] );
$unicode_retry = Lunara_Review_Draft_Import_Admin::rest_apply( $unicode_request );
lunara_review_import_assert_true( ! is_wp_error( $unicode_retry ) && $unicode_retry['alreadyImported'], 'Unicode retries must remain idempotent.' );
lunara_review_import_assert_same( $unicode_before_retry, serialize( $GLOBALS['lunara_review_import_test'] ), 'Unicode retries must not duplicate or rewrite saved work.' );

// Old field-plugin reference strings are settings, not editorial occupancy; explicit clears remain occupied.
$GLOBALS['lunara_review_import_test']['posts'][105] = array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
$GLOBALS['lunara_review_import_test']['meta'][105] = array(
    '_lunara_year' => 'field_lunara_year', 'lunara_year' => '',
    '_lunara_score' => 'field_lunara_score', 'lunara_score' => '4.5',
    '_lunara_where' => '', '__lunara_where' => 'field_lunara_where',
    '_lunara_theme_echo' => 'field_lunara_theme_echo', 'lunara_theme_echo' => '',
);
$reference_request = new Lunara_Review_Import_Test_Request( array( 'review_id' => 105, 'html' => $html ) );
$reference_preview = Lunara_Review_Draft_Import_Admin::rest_preview( $reference_request );
lunara_review_import_assert_true( ! $reference_preview['existing']['fields']['year'], 'An empty actual ACF year must be available for import despite its stored reference.' );
lunara_review_import_assert_true( $reference_preview['existing']['fields']['score'], 'A real actual ACF score must be preserved as occupied.' );
lunara_review_import_assert_true( $reference_preview['existing']['fields']['whereToWatch'], 'An intentional native viewing-field clear must remain protected from import.' );
$reference_apply = Lunara_Review_Draft_Import_Admin::rest_apply( $reference_request );
lunara_review_import_assert_true( ! is_wp_error( $reference_apply ) && $reference_apply['valid'], 'Importing through the storage compatibility boundary must succeed.' );
lunara_review_import_assert_same( '2023', get_post_meta( 105, '_lunara_year', true ), 'The importer fills the genuine empty referenced year.' );
lunara_review_import_assert_same( 'field_lunara_year', get_post_meta( 105, '__lunara_year', true ), 'The importer stores the field reference separately from its year.' );
lunara_review_import_assert_same( '4.5', Lunara_Review_Metadata::read( 105, '_lunara_score' ), 'The importer preserves a real ACF score instead of replacing it with the source score.' );
lunara_review_import_assert_same( '', get_post_meta( 105, '_lunara_where', true ), 'The importer preserves an explicit native viewing clear.' );
lunara_review_import_assert_true( false !== strpos( get_post_meta( 105, '_lunara_theme_echo', true ), 'The Fog of War' ), 'An empty ACF pairing reference no longer prevents preserving the imported editorial pairing text.' );

// The theme registers its own sanitizer for the score and stores it as a
// number, so "4.0" reads back as "4". The import must not take that for a
// failed write.
$GLOBALS['lunara_review_import_test']['sanitizers']['_lunara_score'] = static function ( $value ) {
    $value = is_string( $value ) ? trim( $value ) : $value;
    return '' === $value || null === $value ? '' : max( 0.0, min( 5.0, (float) $value ) );
};
foreach ( array( 110 => '4.0', 111 => '5.0', 112 => '3.5' ) as $scored_id => $scored ) {
    $GLOBALS['lunara_review_import_test']['posts'][ $scored_id ] = array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
    $scored_html  = str_replace( '<li><strong>Score:</strong> 5/5</li>', '<li><strong>Score:</strong> ' . $scored . '/5</li>', $html );
    $scored_apply = Lunara_Review_Draft_Import_Admin::rest_apply( new Lunara_Review_Import_Test_Request( array( 'review_id' => $scored_id, 'html' => $scored_html ) ) );
    lunara_review_import_assert_true( ! is_wp_error( $scored_apply ) && $scored_apply['valid'], 'A draft scored ' . $scored . '/5 applies when the score is stored as a number.' );
    lunara_review_import_assert_same( (float) $scored, (float) Lunara_Review_Metadata::read( $scored_id, '_lunara_score' ), 'The stored score is the score of the draft: ' . $scored );
    lunara_review_import_assert_true( ! Lunara_Review_Metadata::is_empty( $scored_id, '_lunara_score' ), 'The stored score is not an import vacancy: ' . $scored );
    lunara_review_import_assert_same( 'complete', get_post_meta( $scored_id, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'The import record is complete for a draft scored ' . $scored . '/5.' );
    lunara_review_import_assert_same( 7, substr_count( $GLOBALS['lunara_review_import_test']['posts'][ $scored_id ]['post_content'], '<!-- wp:paragraph -->' ), 'The body is imported for a draft scored ' . $scored . '/5.' );
}
// The same on an editor save with a pasted inline Debrief scored 4.0/5.
$GLOBALS['lunara_review_import_test']['posts'][113] = array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => 'Whiplash Review', 'post_content' => $whiplash_source, 'post_excerpt' => '' );
lunara_review_import_assert_true( false !== strpos( get_post( 113 )->post_content, '<li><strong>Score:</strong> 4.0/5</li>' ), 'The pasted Debrief is scored 4.0/5.' );
lunara_review_import_editor_save( 113 );
lunara_review_import_assert_true( false === strpos( get_post( 113 )->post_content, 'LUNARA DEBRIEF' ), 'A pasted Debrief scored 4.0/5 leaves the body on the first save.' );
lunara_review_import_assert_same( 4.0, (float) Lunara_Review_Metadata::read( 113, '_lunara_score' ), 'The pasted 4.0/5 score is stored.' );
lunara_review_import_assert_same( 'Rent/buy (Apple TV, Prime Video, Vudu)', get_post_meta( 113, '_lunara_where', true ), 'Where to Watch is filled on the same save as a 4.0/5 score.' );
lunara_review_import_assert_same( 'complete', get_post_meta( 113, Lunara_Review_Draft_Import_Admin::SOURCE_META, true )['status'], 'The harvest leaves its record on the same save as a 4.0/5 score.' );
// A score the sanitizer changed to another number is still a failed write.
$GLOBALS['lunara_review_import_test']['posts'][114] = array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
lunara_review_import_assert_true( false === Lunara_Review_Metadata::write( 114, '_lunara_score', '9' ), 'A score that was stored as a different number is not reported as written.' );
$GLOBALS['lunara_review_import_test']['sanitizers'] = array();

$bootstrap = file_get_contents( dirname( __DIR__ ) . '/lunara-core.php' );
$admin     = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-review-draft-import-admin.php' );
$script    = file_get_contents( dirname( __DIR__ ) . '/assets/js/lunara-review-draft-import-admin.js' );
lunara_review_import_assert_true( false !== strpos( $bootstrap, "'revisions'" ), 'Review CPT must retain native WordPress revisions.' );
lunara_review_import_assert_true( false !== strpos( $bootstrap, '/lunara/v1/review-draft-import/' ), 'Importer REST loading must remain exact-prefix private.' );
lunara_review_import_assert_true( false === strpos( $admin, 'add_shortcode' ), 'The importer must not create a shortcode dependency.' );
lunara_review_import_assert_true( false === strpos( $admin, 'wp_remote_' ), 'Applying a Review draft must not call remote providers.' );
// Dirty-state, editor startup, save and reload protection run through actual
// browser click handlers in review-draft-editor-browser.js.
lunara_review_import_assert_true( false !== strpos( $script, 'preview.existing.recoverable' ), 'The editor must expose the server-supported same-source recovery path.' );
lunara_review_import_assert_true( false !== strpos( $script, 'source_format' ), 'The editor must identify HTML, DOCX, and Google export sources for the REST contract.' );
lunara_review_import_assert_true( false !== strpos( $script, 'readAsArrayBuffer' ), 'The editor must read Word and Google export packages as bounded binary input.' );
lunara_review_import_assert_true( false !== strpos( $script, "getData('text/html')" ), 'Rich clipboard HTML from Word and Google Docs must be captured before plain-text fallback.' );
lunara_review_import_assert_true( false !== strpos( $script, 'normalizeClipboardHtml' ), 'Rich clipboard wrappers must be normalized before the strict HTML parser runs.' );
lunara_review_import_assert_true( false !== strpos( $script, 'debriefPreviewHtml' ), 'The editor must render the server-generated rich Debrief preview before apply.' );
lunara_review_import_assert_true( false !== strpos( $script, "post('harvest-preview'" ), 'The editor must use the private read-only live-harvest endpoint.' );
lunara_review_import_assert_true( false !== strpos( $script, 'currentEditorHtml' ), 'Live harvesting must read the active Classic Editor surface directly.' );
lunara_review_import_assert_true( false !== strpos( $script, 'fillHarvestedField' ), 'Live harvesting must fill safe editor controls without an intermediate import form.' );
lunara_review_import_assert_true( false !== strpos( $script, 'data-lunara-live-harvest-value' ), 'Live harvesting must distinguish its own values from hand-edited Studio choices.' );
lunara_review_import_assert_true( false !== strpos( $admin, 'lunara-review-import-advanced' ), 'The complete file importer must remain available without dominating the normal paste-once workflow.' );
lunara_review_import_assert_true( false !== strpos( $admin, 'harvest_embedded_debrief_on_save' ), 'Classic Editor saves must auto-harvest embedded Debrief modules.' );
lunara_review_import_assert_true( false !== strpos( $admin, 'parse_embedded_debrief' ), 'Classic Editor auto-harvest must use the Debrief-only parser.' );

echo "Review draft import admin regression checks passed.\n";
