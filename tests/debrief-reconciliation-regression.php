<?php
/**
 * Dependency-free regression checks for Debrief reconciliation packs.
 *
 * Run with: php tests/debrief-reconciliation-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );

function __( $text ) {
    return $text;
}

function absint( $value ) {
    return abs( (int) $value );
}

function lunara_reconciliation_assert_same( $expected, $actual, $message ) {
    if ( $expected !== $actual ) {
        throw new RuntimeException(
            $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true )
        );
    }
}

function lunara_reconciliation_assert_true( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

function lunara_reconciliation_markers( $overrides = array() ) {
    return array_merge(
        array(
            'shortcodes'      => array(),
            'blocks'          => array(),
            'structured_meta' => false,
            'pairing_labels'  => array(),
            'has_any'         => false,
        ),
        $overrides
    );
}

function lunara_reconciliation_role( $role, $issues = array(), $legacy_sources = array() ) {
    return array(
        'role'                     => $role,
        'current'                  => array(
            'movie_id' => 0,
            'reason'   => '',
        ),
        'legacy_sources'           => $legacy_sources,
        'authoritative_legacy_key' => isset( $legacy_sources[0]['meta_key'] ) ? $legacy_sources[0]['meta_key'] : '',
        'legacy_resolution'        => array(
            'resolution'    => in_array( 'movie_not_found', $issues, true ) ? 'movie-not-found' : 'empty',
            'candidate_ids' => array(),
            'issue_codes'   => $issues,
        ),
        'issue_codes'              => $issues,
    );
}

function lunara_reconciliation_missing_source( $meta_key, $value, $imdb_id, $title, $year, $reason = '' ) {
    return array(
        'meta_key' => $meta_key,
        'value'    => $value,
        'parsed'   => array(
            'imdb_title_id'    => $imdb_id,
            'title'            => $title,
            'year'             => $year,
            'editorial_reason' => $reason,
        ),
    );
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';
require dirname( __DIR__ ) . '/includes/class-lunara-debrief-migration.php';
require dirname( __DIR__ ) . '/includes/class-lunara-debrief-reconciliation.php';

$roles = array_keys( Lunara_Debrief_Contract::roles() );
$empty_roles = array();
foreach ( $roles as $role ) {
    $empty_roles[ $role ] = lunara_reconciliation_role( $role );
}

$auto_write = array(
    'operation'  => 'write_field',
    'field_name' => 'theme_echo_movie',
    'field_key'  => 'field_lunara_review_theme_echo_movie',
    'before'     => 0,
    'after'      => 500,
    'source'     => '_lunara_theme_echo',
);

$missing_roles = $empty_roles;
$missing_roles['theme_echo'] = lunara_reconciliation_role(
    'theme_echo',
    array( 'movie_not_found' ),
    array(
        lunara_reconciliation_missing_source(
            '_lunara_theme_echo',
            'Companion Alpha (2001) | tt0000201 - Theme reason.',
            'tt0000201',
            'Companion Alpha',
            '2001',
            'Theme reason.'
        ),
    )
);
$missing_roles['counter_program'] = lunara_reconciliation_role(
    'counter_program',
    array( 'movie_not_found' ),
    array(
        lunara_reconciliation_missing_source(
            '_lunara_counter_program',
            'Companion Alpha (2001) | tt0000201 - Counter reason.',
            'tt0000201',
            'Companion Alpha',
            '2001',
            'Counter reason.'
        ),
    )
);

$conflict_roles = $empty_roles;
$conflict_roles['career_context'] = lunara_reconciliation_role(
    'career_context',
    array( 'career_legacy_conflict' ),
    array(
        lunara_reconciliation_missing_source(
            '_lunara_career_context',
            'Current Career | tt0000301 - Current reason.',
            'tt0000301',
            'Current Career',
            '',
            'Current reason.'
        ),
        lunara_reconciliation_missing_source(
            '_lunara_craft_mirror',
            'Old Craft | tt0000302 - Old reason.',
            'tt0000302',
            'Old Craft',
            '',
            'Old reason.'
        ),
    )
);

$census = array(
    'schema' => Lunara_Debrief_Migration::SCHEMA_VERSION,
    'mode'   => 'census',
    'run'    => array(
        'run_id'           => 'debrief-fixture',
        'generated_at_utc' => '2026-07-12T00:00:00Z',
        'arguments'        => array( 'post_status' => 'any' ),
    ),
    'summary' => array(
        'reviews_scanned'      => 5,
        'buckets'              => array(),
        'issue_buckets'        => array(),
        'planned_field_writes' => 1,
        'writes_performed'     => 0,
    ),
    'reviews' => array(
        array(
            'review_id'       => 104,
            'post_status'     => 'draft',
            'post_title'      => 'No Debrief',
            'source_hash'     => hash( 'sha256', '104' ),
            'classification'  => 'no_debrief_data',
            'content_markers' => lunara_reconciliation_markers(),
            'roles'           => $empty_roles,
            'issue_codes'     => array(),
            'planned_writes'  => array(),
        ),
        array(
            'review_id'       => 101,
            'post_status'     => 'publish',
            'post_title'      => 'Missing Movies',
            'source_hash'     => hash( 'sha256', '101' ),
            'classification'  => 'movie_not_found',
            'reviewed_film'   => array(
                'raw_imdb'        => 'tt0000101',
                'normalized_imdb' => 'tt0000101',
                'resolution'      => 'movie-not-found',
                'candidate_ids'   => array(),
                'issue_codes'     => array( 'movie_not_found' ),
            ),
            'content_markers' => lunara_reconciliation_markers(),
            'roles'           => $missing_roles,
            'issue_codes'     => array( 'movie_not_found' ),
            'planned_writes'  => array(),
        ),
        array(
            'review_id'       => 100,
            'post_status'     => 'publish',
            'post_title'      => 'Automatic',
            'source_hash'     => hash( 'sha256', '100' ),
            'classification'  => 'auto_migratable',
            'content_markers' => lunara_reconciliation_markers(),
            'roles'           => $empty_roles,
            'issue_codes'     => array(),
            'planned_writes'  => array( $auto_write ),
        ),
        array(
            'review_id'       => 103,
            'post_status'     => 'publish',
            'post_title'      => 'Content Only',
            'source_hash'     => hash( 'sha256', '103' ),
            'classification'  => 'content_only_candidate',
            'content_markers' => lunara_reconciliation_markers(
                array(
                    'blocks'  => array( 'lunara/debrief' ),
                    'has_any' => true,
                )
            ),
            'roles'           => $empty_roles,
            'issue_codes'     => array(),
            'planned_writes'  => array(),
        ),
        array(
            'review_id'       => 102,
            'post_status'     => 'publish',
            'post_title'      => 'Career Conflict',
            'source_hash'     => hash( 'sha256', '102' ),
            'classification'  => 'career_legacy_conflict',
            'reviewed_film'   => array(
                'normalized_imdb' => 'tt0000102',
                'resolution'      => 'resolved',
                'candidate_ids'   => array( 12 ),
                'issue_codes'     => array(),
            ),
            'content_markers' => lunara_reconciliation_markers(
                array(
                    'shortcodes' => array( 'lunara_debrief' ),
                    'has_any'    => true,
                )
            ),
            'roles'           => $conflict_roles,
            'issue_codes'     => array( 'career_legacy_conflict' ),
            'planned_writes'  => array(),
        ),
    ),
    'plan_hash' => hash( 'sha256', 'fixture-plan' ),
);

$pack = Lunara_Debrief_Reconciliation::from_census( $census );

lunara_reconciliation_assert_same( Lunara_Debrief_Reconciliation::SCHEMA_VERSION, $pack['schema'], 'Pack schema must be explicit.' );
lunara_reconciliation_assert_same( 'reconciliation-pack', $pack['mode'], 'Pack mode must be explicit.' );
lunara_reconciliation_assert_same( 5, $pack['summary']['reviews_scanned'], 'All census Reviews must remain represented.' );
lunara_reconciliation_assert_same( 2, $pack['summary']['unique_missing_movies'], 'Repeated missing references must group by IMDb identity.' );
lunara_reconciliation_assert_same( 3, $pack['summary']['missing_reference_occurrences'], 'One Review may contribute multiple missing references.' );
lunara_reconciliation_assert_same( 1, $pack['summary']['missing_source_occurrences'], 'Source gaps need their own count.' );
lunara_reconciliation_assert_same( 2, $pack['summary']['missing_companion_occurrences'], 'Companion gaps need their own count.' );
lunara_reconciliation_assert_same( 1, $pack['summary']['auto_migratable_reviews'], 'The automatic queue must remain separate.' );
lunara_reconciliation_assert_same( 1, $pack['summary']['conflict_reviews'], 'The manual conflict queue must remain separate.' );
lunara_reconciliation_assert_same( 2, $pack['summary']['content_retirement_reviews'], 'Shortcode and block markers must both enter retirement review.' );
lunara_reconciliation_assert_same( 2, $pack['summary']['no_data_reviews'], 'Content-only and truly empty Reviews must remain visible.' );
lunara_reconciliation_assert_same( 0, $pack['summary']['writes_performed'], 'Reconciliation must report zero writes.' );

lunara_reconciliation_assert_same(
    array( 'tt0000101', 'tt0000201' ),
    array_column( $pack['queues']['missing_movies'], 'imdb_title_id' ),
    'Missing Movie rows must sort by normalized IMDb ID.'
);
lunara_reconciliation_assert_same( 2, $pack['queues']['missing_movies'][1]['occurrence_count'], 'Repeated companion identity must stay grouped.' );
lunara_reconciliation_assert_same(
    array( 'theme_echo', 'counter_program' ),
    array_column( $pack['queues']['missing_movies'][1]['contexts'], 'role' ),
    'Contexts must preserve fixed editorial role order.'
);
lunara_reconciliation_assert_same( $auto_write, $pack['queues']['auto_migratable'][0]['planned_writes'][0], 'Planned writes must remain exact descriptors.' );
lunara_reconciliation_assert_same( 2, count( $pack['queues']['conflicts'][0]['roles'][0]['legacy_sources'] ), 'Both conflicting Career legacy values must remain visible.' );

$timestamp_changed = $census;
$timestamp_changed['run']['generated_at_utc'] = '2026-07-13T00:00:00Z';
$second_pack = Lunara_Debrief_Reconciliation::from_census( $timestamp_changed );
lunara_reconciliation_assert_same( $pack['pack_hash'], $second_pack['pack_hash'], 'Generation time must not alter the reconciliation hash.' );
lunara_reconciliation_assert_same( $census['plan_hash'], $pack['source_plan_hash'], 'The verified census plan hash must remain attached.' );

$queue_changed = $census;
$queue_changed['reviews'][0]['post_title'] = 'Changed queue title';
$changed_pack = Lunara_Debrief_Reconciliation::from_census( $queue_changed );
lunara_reconciliation_assert_true( $pack['pack_hash'] !== $changed_pack['pack_hash'], 'Any queue payload change must alter the reconciliation hash.' );

$invalid_rejected = false;
try {
    Lunara_Debrief_Reconciliation::from_census( array( 'reviews' => array() ) );
} catch ( InvalidArgumentException $error ) {
    $invalid_rejected = true;
}
lunara_reconciliation_assert_true( $invalid_rejected, 'Incomplete census input must fail closed.' );

$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-debrief-reconciliation.php' );
lunara_reconciliation_assert_true(
    0 === preg_match( '/\b(?:update_post_meta|add_post_meta|delete_post_meta|update_field|delete_field|wp_insert_post|wp_update_post|wp_set_object_terms|update_option|delete_option|set_transient|wp_remote_[a-z_]+)\s*\(/', $source ),
    'Reconciliation service must contain no application-data write or remote call.'
);
lunara_reconciliation_assert_true( false === strpos( $source, 'file_put_contents' ), 'Reconciliation output must stay on stdout through the CLI adapter.' );

$bootstrap = file_get_contents( dirname( __DIR__ ) . '/lunara-core.php' );
lunara_reconciliation_assert_true(
    1 === preg_match(
        "/if\s*\(\s*defined\(\s*'WP_CLI'\s*\)\s*&&\s*WP_CLI\s*\)\s*\{[^}]*class-lunara-debrief-reconciliation\.php[^}]*class-lunara-debrief-suggestions\.php[^}]*class-lunara-debrief-cli\.php/s",
        $bootstrap
    ),
    'Reconciliation and suggestion services must remain inside the WP-CLI-only bootstrap gate.'
);
$cli_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-debrief-cli.php' );
lunara_reconciliation_assert_true( false !== strpos( $cli_source, 'public function reconcile' ), 'WP-CLI adapter must expose the reconcile command.' );
lunara_reconciliation_assert_true( false !== strpos( $cli_source, 'Lunara_Debrief_Reconciliation::build_pack' ), 'The reconcile command must use the canonical pack service.' );

// F5: Reconciliation pack isolates published Reviews with <3 pairings (excluding drafts like 104).
lunara_reconciliation_assert_same( 4, $pack['summary']['incomplete_published_reviews'], 'Published under-paired Reviews must be counted separately from drafts.' );
lunara_reconciliation_assert_same(
    array( 100, 101, 102, 103 ),
    array_column( $pack['queues']['incomplete_published'], 'review_id' ),
    'Draft Review 104 must be excluded from incomplete_published while published under-paired Reviews are sorted by ID.'
);
lunara_reconciliation_assert_same(
    array( 'theme_echo', 'counter_program', 'career_context' ),
    $pack['queues']['incomplete_published'][1]['missing_roles'],
    'Missing roles must preserve fixed canonical editorial order.'
);

// F5: Dedicated backfill audit across 0/1/2/3 pairings, duplicate companion, self-pairing, and draft exclusion.
$projected_role = static function ( $role, $movie_id, $imdb_id, $reason ) {
    return array(
        'role'             => $role,
        'projected_film'   => array( 'movie_id' => $movie_id, 'imdb_title_id' => $imdb_id ),
        'projected_reason' => $reason,
        'issue_codes'      => array(),
    );
};
$audit_census = array(
    'schema' => Lunara_Debrief_Migration::SCHEMA_VERSION,
    'mode'   => 'census',
    'run'    => array(
        'run_id'           => 'debrief-audit-fixture',
        'generated_at_utc' => '2026-12-15T00:00:00Z',
        'arguments'        => array( 'post_status' => 'any' ),
    ),
    'summary' => array(
        'reviews_scanned'      => 7,
        'planned_field_writes' => 0,
        'writes_performed'     => 0,
    ),
    'reviews' => array(
        // 3/3 complete published Review (excluded from backfill_queue).
        array(
            'review_id'      => 200,
            'post_status'    => 'publish',
            'post_title'     => 'Complete Published Review',
            'source_hash'    => hash( 'sha256', '200' ),
            'classification' => 'already_migrated',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000200', 'resolved_film' => array( 'movie_id' => 20, 'imdb_title_id' => 'tt0000200' ) ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', 'Theme reason.' ),
                'counter_program' => $projected_role( 'counter_program', 22, 'tt0000022', 'Counter reason.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', 'Career reason.' ),
            ),
        ),
        // 0/3 published Review.
        array(
            'review_id'      => 201,
            'post_status'    => 'publish',
            'post_title'     => 'Zero Pairings Review',
            'source_hash'    => hash( 'sha256', '201' ),
            'classification' => 'no_debrief_data',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000201' ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 0, '', '' ),
                'counter_program' => $projected_role( 'counter_program', 0, '', '' ),
                'career_context'  => $projected_role( 'career_context', 0, '', '' ),
            ),
        ),
        // 1/3 published Review.
        array(
            'review_id'      => 202,
            'post_status'    => 'publish',
            'post_title'     => 'One Pairing Review',
            'source_hash'    => hash( 'sha256', '202' ),
            'classification' => 'missing_imdb',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000202' ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', 'Theme reason.' ),
                'counter_program' => $projected_role( 'counter_program', 0, '', '' ),
                'career_context'  => $projected_role( 'career_context', 0, '', '' ),
            ),
        ),
        // 2/3 published Review (missing Career Context reason).
        array(
            'review_id'      => 203,
            'post_status'    => 'publish',
            'post_title'     => 'Two Pairings Review',
            'source_hash'    => hash( 'sha256', '203' ),
            'classification' => 'missing_reason',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000203' ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', 'Theme reason.' ),
                'counter_program' => $projected_role( 'counter_program', 22, 'tt0000022', 'Counter reason.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', '' ),
            ),
        ),
        // Duplicate companion movie (3 slots filled, only 2 unique -> must enter backfill queue).
        array(
            'review_id'      => 204,
            'post_status'    => 'publish',
            'post_title'     => 'Duplicate Companion Review',
            'source_hash'    => hash( 'sha256', '204' ),
            'classification' => 'duplicate_companion',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000204' ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', 'Theme reason.' ),
                'counter_program' => $projected_role( 'counter_program', 21, 'tt0000021', 'Duplicate film.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', 'Career reason.' ),
            ),
        ),
        // Self-pairing (Theme Echo matches reviewed film -> only 2 valid pairings).
        array(
            'review_id'      => 205,
            'post_status'    => 'publish',
            'post_title'     => 'Self Pairing Review',
            'source_hash'    => hash( 'sha256', '205' ),
            'classification' => 'self_pairing',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000021', 'resolved_film' => array( 'movie_id' => 21, 'imdb_title_id' => 'tt0000021' ) ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', 'Self.' ),
                'counter_program' => $projected_role( 'counter_program', 22, 'tt0000022', 'Counter reason.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', 'Career reason.' ),
            ),
        ),
        // Draft 0/3 Review (excluded from published backfill audit).
        array(
            'review_id'      => 206,
            'post_status'    => 'draft',
            'post_title'     => 'Draft Unpaired Review',
            'source_hash'    => hash( 'sha256', '206' ),
            'classification' => 'no_debrief_data',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000206' ),
            'roles'          => $empty_roles,
        ),
    ),
    'plan_hash' => hash( 'sha256', 'audit-plan' ),
);

$audit = Lunara_Debrief_Reconciliation::audit_from_census( $audit_census );
lunara_reconciliation_assert_same( 'backfill-audit', $audit['mode'], 'Audit mode must be explicit.' );
lunara_reconciliation_assert_same( 7, $audit['summary']['reviews_scanned'], 'All scanned Reviews must be counted.' );
lunara_reconciliation_assert_same( 6, $audit['summary']['published_reviews_scanned'], 'Published Reviews scanned must exclude drafts.' );
lunara_reconciliation_assert_same( 1, $audit['summary']['complete_published_reviews'], 'Exactly one published Review has 3 valid distinct pairings.' );
lunara_reconciliation_assert_same( 5, $audit['summary']['incomplete_published_reviews'], 'Published Reviews with 0, 1, 2, duplicate, or self pairings must enter backfill.' );
lunara_reconciliation_assert_same( array( '0' => 1, '1' => 1, '2' => 3 ), $audit['summary']['underpaired_by_count'], 'Under-paired breakdown by pairing count must be exact.' );
lunara_reconciliation_assert_same( 0, $audit['summary']['writes_performed'], 'Backfill audit must perform zero writes.' );
lunara_reconciliation_assert_same( array( 201, 202, 203, 204, 205 ), array_column( $audit['backfill_queue'], 'review_id' ), 'Backfill queue must sort by review_id ASC and exclude complete & draft Reviews.' );
lunara_reconciliation_assert_same( 0, $audit['backfill_queue'][0]['paired_count'], 'Review 201 has 0 pairings.' );
lunara_reconciliation_assert_same( 1, $audit['backfill_queue'][1]['paired_count'], 'Review 202 has 1 pairing.' );
lunara_reconciliation_assert_same( array( 'counter_program', 'career_context' ), $audit['backfill_queue'][1]['missing_roles'], 'Review 202 is missing Counter Program and Career Context.' );
lunara_reconciliation_assert_same( array( 'career_context' ), $audit['backfill_queue'][2]['missing_roles'], 'Review 203 is missing Career Context.' );
lunara_reconciliation_assert_same( array( 'counter_program' ), $audit['backfill_queue'][3]['missing_roles'], 'Duplicate companion Review 204 flags Counter Program.' );
lunara_reconciliation_assert_same( array( 'theme_echo' ), $audit['backfill_queue'][4]['missing_roles'], 'Self-pairing Review 205 flags Theme Echo.' );

$audit_time_changed = $audit_census;
$audit_time_changed['run']['generated_at_utc'] = '2026-12-16T00:00:00Z';
$audit_second = Lunara_Debrief_Reconciliation::audit_from_census( $audit_time_changed );
lunara_reconciliation_assert_same( $audit['audit_hash'], $audit_second['audit_hash'], 'Audit hash must be invariant to generated_at_utc.' );
$audit_title_changed = $audit_census;
$audit_title_changed['reviews'][1]['post_title'] = 'Edited Zero Pairings Title';
lunara_reconciliation_assert_true( $audit['audit_hash'] !== Lunara_Debrief_Reconciliation::audit_from_census( $audit_title_changed )['audit_hash'], 'Audit hash must change when backfill queue changes.' );

// F4/F5: 10-digit IMDb parsing in Debrief Migration.
$ten_digit_legacy = Lunara_Debrief_Migration::parse_legacy_value( 'Modern Film (2025) [tt1234567890] - Strong thematic echo.' );
lunara_reconciliation_assert_same( 'tt1234567890', $ten_digit_legacy['imdb_title_id'], 'Migration legacy parser must normalize 10-digit IMDb IDs.' );

// F5: WP-CLI audit & reconcile rendering behavior (summary, json, and --apply rejection).
class WP_CLI {
    public static $lines  = array();
    public static $errors = array();
    public static function add_command() {}
    public static function line( $msg ) { self::$lines[] = (string) $msg; }
    public static function error( $msg ) { self::$errors[] = (string) $msg; throw new RuntimeException( (string) $msg ); }
}
require dirname( __DIR__ ) . '/includes/class-lunara-debrief-cli.php';

$cli = new Lunara_Debrief_CLI();
$apply_rejected = false;
try {
    $cli->audit( array(), array( 'apply' => true ) );
} catch ( RuntimeException $error ) {
    $apply_rejected = false !== strpos( $error->getMessage(), 'read-only' );
}
lunara_reconciliation_assert_true( $apply_rejected, 'wp lunara debrief audit must reject --apply.' );

// Exercise render_audit() and render_reconciliation() directly via Reflection to verify formatted CLI output.
$render_audit = new ReflectionMethod( 'Lunara_Debrief_CLI', 'render_audit' );
$render_audit->setAccessible( true );
WP_CLI::$lines = array();
$render_audit->invoke( null, $audit, 'summary' );
$audit_output = implode( "\n", WP_CLI::$lines );
lunara_reconciliation_assert_true( false !== strpos( $audit_output, 'Lunara Film Debrief backfill audit' ), 'CLI audit summary must use the Lunara Film brand name.' );
lunara_reconciliation_assert_true( false !== strpos( $audit_output, '#202 | publish | 1/3 pairings | missing: Counter Program, Career Context | One Pairing Review' ), 'CLI audit summary must format per-review backfill rows with full canonical role labels.' );
lunara_reconciliation_assert_true( false !== strpos( $audit_output, 'No data changed.' ), 'CLI audit summary must affirm read-only execution.' );

WP_CLI::$lines = array();
$render_audit->invoke( null, $audit, 'json' );
$decoded_audit = json_decode( implode( "\n", WP_CLI::$lines ), true );
lunara_reconciliation_assert_same( $audit['audit_hash'], $decoded_audit['audit_hash'] ?? '', 'CLI audit --format=json must emit canonical JSON.' );

$render_reconcile = new ReflectionMethod( 'Lunara_Debrief_CLI', 'render_reconciliation' );
$render_reconcile->setAccessible( true );
WP_CLI::$lines = array();
$render_reconcile->invoke( null, $pack, 'summary' );
$reconcile_output = implode( "\n", WP_CLI::$lines );
lunara_reconciliation_assert_true( false !== strpos( $reconcile_output, 'Published Reviews needing backfill (<3 pairings): 4' ), 'CLI reconcile summary must surface published Reviews needing backfill.' );

// F5 Parity: stale legacy draft meta alongside 3 valid published relational pairings must evaluate 3/3 complete,
// synthetic current.film.public_renderable=false must fail even when issue_codes is omitted,
// double-fault duplicate identity after an empty reason matches Lunara_Review_Readiness::evaluate(),
// and NBSP-only editorial reasons fail.
$parity_census = array(
    'run'       => array( 'generated_at_utc' => '2026-12-15T21:00:00Z' ),
    'reviews'   => array(
        // Valid published relational movie 21 + stale legacy draft issue_codes=['relation_legacy_conflict', 'unrenderable_movie'] -> 3/3 complete.
        array(
            'review_id'      => 301,
            'post_status'    => 'publish',
            'post_title'     => 'Published Relational With Stale Legacy Draft',
            'source_hash'    => hash( 'sha256', '301' ),
            'classification' => 'manual_review_conflict',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000301' ),
            'roles'          => array(
                'theme_echo'      => array(
                    'role'             => 'theme_echo',
                    'current'          => array(
                        'movie_id' => 21,
                        'film'     => array( 'movie_id' => 21, 'imdb_title_id' => 'tt0000021', 'public_renderable' => true ),
                        'reason'   => 'Theme reason.',
                    ),
                    'projected_film'   => array( 'movie_id' => 21, 'imdb_title_id' => 'tt0000021' ),
                    'projected_reason' => 'Theme reason.',
                    'issue_codes'      => array( 'relation_legacy_conflict', 'unrenderable_movie' ),
                ),
                'counter_program' => $projected_role( 'counter_program', 22, 'tt0000022', 'Counter reason.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', 'Career reason.' ),
            ),
        ),
        // Synthetic census omitting projected_film & issue_codes with current.film.public_renderable=false -> 2/3 incomplete.
        array(
            'review_id'      => 302,
            'post_status'    => 'publish',
            'post_title'     => 'Synthetic Unrenderable Current Film',
            'source_hash'    => hash( 'sha256', '302' ),
            'classification' => 'incomplete_debrief',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000302' ),
            'roles'          => array(
                'theme_echo'      => array( 'current' => array( 'movie_id' => 21, 'reason' => 'R1', 'film' => array( 'imdb_title_id' => 'tt0000021', 'public_renderable' => true ) ) ),
                'counter_program' => array( 'current' => array( 'movie_id' => 22, 'reason' => 'R2', 'film' => array( 'imdb_title_id' => 'tt0000022', 'public_renderable' => true ) ) ),
                'career_context'  => array( 'current' => array( 'movie_id' => 24, 'reason' => 'R3', 'film' => array( 'imdb_title_id' => 'tt0000024', 'public_renderable' => false ) ) ),
            ),
        ),
        // Double-fault: Role 1 has movie 21 with NBSP-only reason, Role 2 duplicates movie 21 with valid reason, Role 3 valid -> 1/3 (matches Readiness).
        array(
            'review_id'      => 303,
            'post_status'    => 'publish',
            'post_title'     => 'NBSP Reason And Duplicate Identity',
            'source_hash'    => hash( 'sha256', '303' ),
            'classification' => 'duplicate_companion',
            'reviewed_film'  => array( 'normalized_imdb' => 'tt0000303' ),
            'roles'          => array(
                'theme_echo'      => $projected_role( 'theme_echo', 21, 'tt0000021', "\u{00A0}\u{00A0}\u{200B}" ),
                'counter_program' => $projected_role( 'counter_program', 21, 'tt0000021', 'Duplicate film with reason.' ),
                'career_context'  => $projected_role( 'career_context', 23, 'tt0000023', 'Valid career reason.' ),
            ),
        ),
    ),
    'plan_hash' => hash( 'sha256', 'parity-plan' ),
);
$parity_audit = Lunara_Debrief_Reconciliation::audit_from_census( $parity_census );
lunara_reconciliation_assert_same( 1, $parity_audit['summary']['complete_published_reviews'], 'Published Review 301 with 3 valid published relational pairings and stale legacy draft meta must count as complete.' );
lunara_reconciliation_assert_same( array( 302, 303 ), array_column( $parity_audit['backfill_queue'], 'review_id' ), 'Only Reviews 302 and 303 belong in the backfill queue.' );
lunara_reconciliation_assert_same( array( 'career_context' ), $parity_audit['backfill_queue'][0]['missing_roles'], 'Synthetic current.film.public_renderable=false must flag Career Context even without issue_codes.' );
lunara_reconciliation_assert_same( 1, $parity_audit['backfill_queue'][1]['paired_count'], 'Double-fault NBSP reason + duplicate film must count strictly 1 valid pairing (matching Readiness).' );
lunara_reconciliation_assert_same( array( 'theme_echo', 'counter_program' ), $parity_audit['backfill_queue'][1]['missing_roles'], 'Both Theme Echo (NBSP reason) and Counter Program (duplicate movie 21) must be flagged.' );

echo "Debrief reconciliation regression checks passed.\n";
