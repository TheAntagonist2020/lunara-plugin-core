<?php
/**
 * Dual-mode behavioral checks for the Press & Debrief Readiness Guard (F3)
 * and legacy fallback canonical labels (F1).
 *
 * Runs both with field-plugin tripwires active (default) and with
 * LUNARA_FIELD_PLUGIN=absent. Zero writes on read, non-destructive publish
 * notice behavior, UTF-8 word counting, 0-5 half-star validation, 3-of-3
 * Debrief pairing checks, Review Workspace shell, and Review Library column.
 *
 * Run with: php tests/review-readiness-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'LUNARA_CORE_DIR', dirname( __DIR__ ) . '/' );
define( 'LUNARA_CORE_URL', 'https://example.test/wp-content/plugins/lunara-core/' );
define( 'LUNARA_CORE_VERSION', 'test-readiness' );

$GLOBALS['lunara_readiness_test'] = array(
	'checks'     => 0,
	'posts'      => array(
		10 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Reviewed Film', 'post_content' => '' ),
		11 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Theme Companion', 'post_content' => '' ),
		12 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Counter Companion', 'post_content' => '' ),
		13 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'post_title' => 'Career Companion', 'post_content' => '' ),
		14 => array( 'post_type' => 'movie', 'post_status' => 'draft', 'post_title' => 'Draft Companion', 'post_content' => '' ),
		90 => array( 'post_type' => 'review', 'post_status' => 'publish', 'post_title' => 'Ready Review', 'post_content' => '' ),
		91 => array( 'post_type' => 'review', 'post_status' => 'publish', 'post_title' => 'Incomplete Review', 'post_content' => '<p>Too short.</p>' ),
		92 => array( 'post_type' => 'review', 'post_status' => 'future', 'post_title' => 'Scheduled Review', 'post_content' => '<p>Scheduled short draft.</p>' ),
		93 => array( 'post_type' => 'review', 'post_status' => 'draft', 'post_title' => 'Draft Review', 'post_content' => '<p>Still drafting.</p>' ),
	),
	'meta'       => array(
		10 => array( 'imdb_title_id' => 'tt1234567890', 'release_year' => '2026' ),
		11 => array( 'imdb_title_id' => 'tt0000011', 'release_year' => '2020' ),
		12 => array( 'imdb_title_id' => 'tt0000012', 'release_year' => '2016' ),
		13 => array( 'imdb_title_id' => 'tt0000013', 'release_year' => '2011' ),
		14 => array( 'imdb_title_id' => 'tt0000014', 'release_year' => '2025' ),
		90 => array(
			'_lunara_score'         => '0',
			'_lunara_year'          => '2026',
			'_lunara_imdb_title_id' => 'tt1234567890',
			'debrief_status'        => 'ready',
			'theme_echo_movie'      => '11',
			'theme_echo_note'       => 'Extends the central ethical dilemma.',
			'counter_program_movie' => '12',
			'counter_program_note'  => 'Inverts the mood with brisk satire.',
			'career_context_movie'  => '13',
			'career_context_note'   => 'Shows the director testing this visual grammar earlier.',
		),
		91 => array(
			'_lunara_score'         => '3.25',
			'_lunara_imdb_title_id' => 'tt12345',
			'theme_echo_movie'      => '11',
			'theme_echo_note'       => 'Only one pairing filled.',
		),
		92 => array(
			'_lunara_score'         => '4.5',
			'_lunara_imdb_title_id' => 'tt1234567',
		),
		93 => array(
			'_lunara_score' => '2.5',
		),
	),
	'hooks'      => array(),
	'transients' => array(),
	'screen'     => (object) array( 'post_type' => 'review', 'base' => 'post', 'id' => 'review' ),
	'user_id'    => 42,
	'writes'     => 0,
	'harvesting' => false,
);

class WP_Post {
	public $ID = 0;
	public $post_type = '';
	public $post_status = '';
	public $post_title = '';
	public $post_content = '';

	public function __construct( $id = 0, $data = array() ) {
		$this->ID = (int) $id;
		foreach ( $data as $key => $value ) {
			$this->$key = $value;
		}
	}
}

require __DIR__ . '/field-plugin-tripwire-fixture.php';

function __( $text ) { return $text; }
function esc_html__( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $text ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $text ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ) { return (string) $url; }
function wp_kses_post( $html ) { return (string) $html; }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function current_user_can() { return true; }
function get_current_user_id() { return $GLOBALS['lunara_readiness_test']['user_id']; }
function get_current_screen() { return $GLOBALS['lunara_readiness_test']['screen']; }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
function get_the_post_thumbnail() { return ''; }
function get_edit_post_link( $id ) { return 'https://example.test/wp-admin/post.php?post=' . absint( $id ) . '&action=edit'; }
function get_permalink( $id ) { return isset( $GLOBALS['lunara_readiness_test']['posts'][ (int) $id ] ) ? 'https://example.test/movies/' . absint( $id ) . '/' : ''; }
function get_the_title( $id ) { return $GLOBALS['lunara_readiness_test']['posts'][ (int) $id ]['post_title'] ?? ''; }
function get_post_type( $id ) { return $GLOBALS['lunara_readiness_test']['posts'][ (int) $id ]['post_type'] ?? ''; }
function get_post_status( $id ) { return $GLOBALS['lunara_readiness_test']['posts'][ (int) $id ]['post_status'] ?? ''; }
function get_post( $id ) {
	$id = is_object( $id ) ? (int) $id->ID : (int) $id;
	return isset( $GLOBALS['lunara_readiness_test']['posts'][ $id ] )
		? new WP_Post( $id, $GLOBALS['lunara_readiness_test']['posts'][ $id ] )
		: null;
}
function get_post_meta( $id, $key, $single = true ) {
	unset( $single );
	return $GLOBALS['lunara_readiness_test']['meta'][ (int) $id ][ $key ] ?? '';
}
function update_post_meta() {
	++$GLOBALS['lunara_readiness_test']['writes'];
	throw new LogicException( 'Readiness evaluation and publish notices must never write post meta.' );
}
function delete_post_meta() {
	++$GLOBALS['lunara_readiness_test']['writes'];
	throw new LogicException( 'Readiness evaluation and publish notices must never delete post meta.' );
}
function wp_update_post() {
	throw new LogicException( 'Readiness publish notice must never downgrade or mutate post status.' );
}
function get_posts( $args ) {
	$ids      = array();
	$statuses = (array) ( $args['post_status'] ?? 'publish' );
	foreach ( $GLOBALS['lunara_readiness_test']['posts'] as $post_id => $post ) {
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
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['lunara_readiness_test']['hooks'][ $hook ][] = array( $callback, $priority, $args );
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	add_action( $hook, $callback, $priority, $args );
}
function set_transient( $key, $value, $ttl = 0 ) {
	unset( $ttl );
	$GLOBALS['lunara_readiness_test']['transients'][ $key ] = $value;
	return true;
}
function get_transient( $key ) {
	return $GLOBALS['lunara_readiness_test']['transients'][ $key ] ?? false;
}
function delete_transient( $key ) {
	unset( $GLOBALS['lunara_readiness_test']['transients'][ $key ] );
	return true;
}

function readiness_same( $expected, $actual, $message ) {
	++$GLOBALS['lunara_readiness_test']['checks'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}
function readiness_true( $condition, $message ) {
	readiness_same( true, (bool) $condition, $message );
}
function readiness_words( $count, $word = 'cinema' ) {
	return implode( ' ', array_fill( 0, $count, $word ) );
}

require dirname( __DIR__ ) . '/includes/class-lunara-review-readiness.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-workspace.php';
require dirname( __DIR__ ) . '/includes/class-lunara-review-admin.php';

// Loading readiness registers zero hooks until init() is explicitly called.
readiness_same( array(), $GLOBALS['lunara_readiness_test']['hooks'], 'Loading class-lunara-review-readiness.php must register zero hooks.' );

// 1. Complete ready Review: 300 words, 0/5 score, 10-digit IMDb ID, 3-of-3 pairings, no screening note.
$GLOBALS['lunara_readiness_test']['posts'][90]['post_content'] = '<p>' . readiness_words( 300 ) . '</p>';
$ready_report = Lunara_Review_Readiness::evaluate( 90 );
readiness_true( $ready_report['ready'], 'A Review with 3-of-3 pairings, 300 words, 0/5 score, and 10-digit IMDb ID must be Press Ready even without a screening disclosure.' );
readiness_same( 4, $ready_report['passed_required'], 'All four required checks must pass.' );
readiness_same( 3, $ready_report['paired_count'], 'Complete Debrief must count 3 pairings.' );
readiness_same( array(), $ready_report['missing_roles'], 'Complete Debrief must have no missing roles.' );
readiness_same( 300, $ready_report['word_count'], 'Exact 300 words must count as 300.' );
readiness_same( 'advisory', $ready_report['checks']['screening_note']['status'], 'Missing optional screening disclosure stays advisory.' );
readiness_same( 'Optional — none recorded', $ready_report['checks']['screening_note']['summary'], 'Advisory screening note summary is clear.' );

// Adding optional screening disclosure flips advisory to pass without altering ready state.
$with_disclosure = Lunara_Review_Readiness::evaluate( 90, array( 'screening_note' => 'Screened via studio press link.' ) );
readiness_true( $with_disclosure['ready'], 'Screening disclosure keeps Review ready.' );
readiness_same( 'pass', $with_disclosure['checks']['screening_note']['status'], 'Recorded screening disclosure reports pass.' );
readiness_same( 'Disclosure recorded', $with_disclosure['checks']['screening_note']['summary'], 'Recorded screening disclosure summary confirms disclosure.' );

// 2. Word-count boundaries: UTF-8, HTML tags, block comments, shortcodes, scripts, and inline LUNARA DEBRIEF stripping.
$prose_299 = '<p>Chloé\'s naïve counter-program résumé</p><!-- wp:paragraph --><p>' . readiness_words( 295 ) . '</p><!-- /wp:paragraph -->'
	. '[gallery ids="1,2,3"][lunara_debrief]<script>var ignored = "should not count words";</script>'
	. '<hr><p><strong>LUNARA DEBRIEF</strong></p><ul><li>Theme Echo: ' . readiness_words( 80 ) . '</li></ul>'
	. '<!-- LUNARA METADATA unclosed metadata words that should never count';
readiness_same( 299, Lunara_Review_Readiness::count_words( $prose_299 ), '299 UTF-8 words plus comments, shortcodes, scripts, inline Debrief, and unterminated metadata must count strictly 299 prose words.' );
$report_299 = Lunara_Review_Readiness::evaluate( 90, array( 'post_content' => $prose_299 ) );
readiness_true( ! $report_299['ready'], '299 prose words must fail press readiness even with 80 words inside an inline Debrief.' );
readiness_same( 'fail', $report_299['checks']['word_count']['status'], '299 words fails the word_count check.' );

$plain_debrief = readiness_words( 300 ) . "\n\nLUNARA FILM DEBRIEF\nTheme Echo: " . readiness_words( 40 );
readiness_same( 300, Lunara_Review_Readiness::count_words( $plain_debrief ), 'Plain-text LUNARA FILM DEBRIEF line must be stripped before counting words.' );

// 3. Score validation: 0.0–5.0 in 0.5 steps; '0' and '0.0' are valid.
foreach ( array( '0', '0.0', '0.5', '1', '1.5', '2.0', '3.5', '4', '4.5', '5', '5.0' ) as $valid_score ) {
	$res = Lunara_Review_Readiness::validate_score( $valid_score );
	readiness_true( $res['valid'], "Score '{$valid_score}' must be valid." );
}
foreach ( array( '', '   ', '-0.5', '-1', '5.5', '6', '3.25', '2.7', '4.5/5', 'four', 'NaN' ) as $bad_score ) {
	$res = Lunara_Review_Readiness::validate_score( $bad_score );
	readiness_true( ! $res['valid'], "Score '{$bad_score}' must be rejected." );
}

// 4. IMDb ID validation: 6-10 digits valid, 5 or 11 digits invalid.
foreach ( array( 'tt123456', 'tt1234567', 'tt1234567890', 'https://www.imdb.com/title/TT1234567890/' ) as $valid_imdb ) {
	readiness_true( Lunara_Review_Readiness::validate_imdb_id( $valid_imdb )['valid'], "IMDb '{$valid_imdb}' must be valid." );
}
foreach ( array( '', 'tt12345', 'tt12345678901', 'nm1234567', 'invalid' ) as $bad_imdb ) {
	readiness_true( ! Lunara_Review_Readiness::validate_imdb_id( $bad_imdb )['valid'], "IMDb '{$bad_imdb}' must be rejected." );
}

// 5. Debrief pairing edge cases: 0/1/2 pairings, draft movie, duplicate companion, self-pair, and reviewed film without Movie CPT yet.
$no_movie_cpt_yet = Lunara_Review_Readiness::evaluate(
	90,
	array(
		'imdb_id'        => 'tt7777777',
		'debrief_record' => array(
			'review_id'     => 90,
			'reviewed_film' => array( 'review_id' => 90, 'imdb_title_id' => 'tt7777777' ),
			'pairings'      => array(
				array( 'role' => 'theme_echo', 'film' => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ), 'editorial_reason' => 'Echo reason.' ),
				array( 'role' => 'counter_program', 'film' => array( 'movie_id' => 12, 'imdb_title_id' => 'tt0000012' ), 'editorial_reason' => 'Counter reason.' ),
				array( 'role' => 'career_context', 'film' => array( 'movie_id' => 13, 'imdb_title_id' => 'tt0000013' ), 'editorial_reason' => 'Context reason.' ),
			),
		),
	)
);
readiness_true( $no_movie_cpt_yet['ready'], 'A Review whose own Movie CPT has not been published yet still passes Debrief readiness when 3 companion films + IMDb ID are valid.' );

$self_pair_by_imdb = Lunara_Review_Readiness::evaluate(
	90,
	array(
		'imdb_id'        => 'tt0000011',
		'debrief_record' => array(
			'review_id'     => 90,
			'reviewed_film' => array( 'review_id' => 90, 'imdb_title_id' => 'tt0000011' ),
			'pairings'      => array(
				array( 'role' => 'theme_echo', 'film' => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ), 'editorial_reason' => 'Self.' ),
				array( 'role' => 'counter_program', 'film' => array( 'movie_id' => 12, 'imdb_title_id' => 'tt0000012' ), 'editorial_reason' => 'Counter.' ),
				array( 'role' => 'career_context', 'film' => array( 'movie_id' => 13, 'imdb_title_id' => 'tt0000013' ), 'editorial_reason' => 'Context.' ),
			),
		),
	)
);
readiness_true( ! $self_pair_by_imdb['checks']['debrief']['passed'], 'Self-pairing by IMDb ID must fail the Debrief check.' );
readiness_same( 2, $self_pair_by_imdb['paired_count'], 'Self-paired role must not count toward 3/3 pairings.' );
readiness_same( array( 'theme_echo' ), $self_pair_by_imdb['missing_roles'], 'Self-paired role is flagged in missing_roles.' );

$duplicate_pair = Lunara_Review_Readiness::evaluate(
	90,
	array(
		'debrief_record' => array(
			'review_id'     => 90,
			'reviewed_film' => array( 'movie_id' => 10, 'imdb_title_id' => 'tt1234567890' ),
			'pairings'      => array(
				array( 'role' => 'theme_echo', 'film' => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ), 'editorial_reason' => 'Echo.' ),
				array( 'role' => 'counter_program', 'film' => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ), 'editorial_reason' => 'Duplicate.' ),
				array( 'role' => 'career_context', 'film' => array( 'movie_id' => 13, 'imdb_title_id' => 'tt0000013' ), 'editorial_reason' => 'Context.' ),
			),
		),
	)
);
readiness_same( 2, $duplicate_pair['paired_count'], 'Duplicate companion film counts only once.' );
readiness_same( array( 'counter_program' ), $duplicate_pair['missing_roles'], 'Duplicate role is flagged in missing_roles.' );

$draft_companion = Lunara_Review_Readiness::evaluate(
	90,
	array(
		'debrief_record' => array(
			'review_id'     => 90,
			'reviewed_film' => array( 'movie_id' => 10, 'imdb_title_id' => 'tt1234567890' ),
			'pairings'      => array(
				array( 'role' => 'theme_echo', 'film' => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ), 'editorial_reason' => 'Echo.' ),
				array( 'role' => 'counter_program', 'film' => array( 'movie_id' => 14, 'imdb_title_id' => 'tt0000014' ), 'editorial_reason' => 'Draft movie.' ),
				array( 'role' => 'career_context', 'film' => array( 'movie_id' => 13, 'imdb_title_id' => 'tt0000013' ), 'editorial_reason' => 'Context.' ),
			),
		),
	)
);
readiness_true( ! $draft_companion['checks']['debrief']['passed'], 'A draft companion Movie must fail Debrief press readiness.' );
readiness_same( array( 'counter_program' ), $draft_companion['missing_roles'], 'Draft companion role must be reported missing.' );

// 6. Review Workspace shell renders readiness outside stage with zero form inputs and canonical Debrief tab copy.
ob_start();
Lunara_Review_Workspace::render_workspace( get_post( 90 ) );
$workspace_html = (string) ob_get_clean();
$doc = new DOMDocument();
libxml_use_internal_errors( true );
$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $workspace_html . '</body></html>' );
libxml_clear_errors();
$xpath = new DOMXPath( $doc );
readiness_same( 1, $xpath->query( '//*[@data-lunara-review-readiness]' )->length, 'Review Workspace renders the Press & Debrief Readiness region.' );
readiness_same( 0, $xpath->query( '//*[@data-lunara-review-stage]//*[@data-lunara-review-readiness]' )->length, 'Readiness region must stay outside [data-lunara-review-stage].' );
readiness_same( 0, $xpath->query( '//*[@data-lunara-review-readiness]//input | //*[@data-lunara-review-readiness]//select | //*[@data-lunara-review-readiness]//textarea' )->length, 'Readiness region must contain zero form inputs.' );
readiness_same( 'ready', $xpath->evaluate( 'string(//*[@data-lunara-review-readiness]/@data-state)' ), 'Ready Review renders data-state="ready".' );
readiness_true( false !== strpos( $workspace_html, 'Curate the Theme Echo, Counter Program, and Career Context.' ), 'Review Workspace Debrief tab uses full canonical role labels.' );

// 7. Review Library column renders Press Readiness cleanly without mutating meta.
$columns = Lunara_Review_Admin::columns( array( 'cb' => '<input>', 'date' => 'Date' ) );
readiness_true( isset( $columns['lunara_review_readiness'] ), 'Review Library registers the dedicated lunara_review_readiness column.' );
ob_start();
Lunara_Review_Admin::column_content( 'lunara_review_readiness', 90 );
$ready_cell = trim( strip_tags( str_replace( '<br>', ' ', (string) ob_get_clean() ) ) );
readiness_true( false !== strpos( $ready_cell, 'Press Ready' ) && false !== strpos( $ready_cell, '3/3 Debrief' ), 'Ready Review column cell reports Press Ready and 3/3 Debrief.' );
ob_start();
Lunara_Review_Admin::column_content( 'lunara_review_readiness', 91 );
$incomplete_cell = trim( strip_tags( str_replace( '<br>', ' ', (string) ob_get_clean() ) ) );
readiness_true( false !== strpos( $incomplete_cell, '0/4 Checks' ) && false !== strpos( $incomplete_cell, '1/3 Debrief' ), 'Incomplete Review column cell reports check and Debrief counts.' );
readiness_same( 0, $GLOBALS['lunara_readiness_test']['writes'], 'Rendering readiness columns must perform zero meta writes.' );

// 8. Non-destructive publish notice hooks: publish/future set notice, draft/ready clear it, never alters post_status.
Lunara_Review_Readiness::init();
$save_hooks = $GLOBALS['lunara_readiness_test']['hooks']['save_post_review'] ?? array();
readiness_same( 50, $save_hooks[0][1] ?? 0, 'Publish notice save_post_review hook must run at priority 50 (after priority-40 harvest).' );

// Publishing incomplete Review 91 sets per-user notice, keeps status 'publish', shows once, then clears.
Lunara_Review_Readiness::record_publish_notice( 91, get_post( 91 ), true );
readiness_same( 'publish', get_post_status( 91 ), 'Publish readiness guard must never downgrade a published Review.' );
$notice_91 = get_transient( Lunara_Review_Readiness::notice_key( 91 ) );
readiness_true( is_array( $notice_91 ) && ! empty( $notice_91['messages'] ), 'Publishing an incomplete Review records a per-user readiness notice.' );
$_GET = array( 'post' => '91' );
ob_start();
Lunara_Review_Readiness::render_publish_notice();
$rendered_notice = (string) ob_get_clean();
readiness_true( false !== strpos( $rendered_notice, 'lunara-review-readiness-notice' ), 'admin_notices renders the non-destructive warning banner.' );
readiness_true( false !== strpos( $rendered_notice, 'published as requested' ), 'Banner confirms the Review was published as requested.' );
readiness_same( false, get_transient( Lunara_Review_Readiness::notice_key( 91 ) ), 'Notice transient is deleted after showing once.' );

// Scheduled incomplete Review 92 records 'future' status notice.
Lunara_Review_Readiness::record_publish_notice( 92, get_post( 92 ), true );
$_GET = array( 'post' => '92' );
ob_start();
Lunara_Review_Readiness::render_publish_notice();
$scheduled_notice = (string) ob_get_clean();
readiness_true( false !== strpos( $scheduled_notice, 'scheduled as requested' ), 'Scheduled Review notice confirms the Review was scheduled as requested.' );

// Publishing ready Review 90 clears any stale transient and sets none.
set_transient( Lunara_Review_Readiness::notice_key( 90 ), array( 'messages' => array( 'Stale' ) ) );
Lunara_Review_Readiness::record_publish_notice( 90, get_post( 90 ), true );
readiness_same( false, get_transient( Lunara_Review_Readiness::notice_key( 90 ) ), 'Publishing a Press Ready Review clears any stale notice transient.' );

// Draft Review 93 sets no notice and clears any stale transient.
set_transient( Lunara_Review_Readiness::notice_key( 93 ), array( 'messages' => array( 'Stale draft' ) ) );
Lunara_Review_Readiness::record_publish_notice( 93, get_post( 93 ), true );
readiness_same( false, get_transient( Lunara_Review_Readiness::notice_key( 93 ) ), 'Saving a draft Review never sets a publish readiness notice.' );

// Foreign $_POST['post_ID'] guard ignores unrelated post saves during the request.
$_POST = array( 'post_ID' => '999' );
Lunara_Review_Readiness::record_publish_notice( 91, get_post( 91 ), true );
$_POST = array();
readiness_same( false, get_transient( Lunara_Review_Readiness::notice_key( 91 ) ), 'Foreign post_ID in $_POST prevents recording a notice for another Review.' );

echo 'Review readiness regression checks passed (' . $GLOBALS['lunara_readiness_test']['checks'] . " checks).\n";
