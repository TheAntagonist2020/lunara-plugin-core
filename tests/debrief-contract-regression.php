<?php
/**
 * Dependency-free regression checks for the Debrief contract.
 *
 * Run with: php tests/debrief-contract-regression.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['lunara_debrief_test'] = array(
    'posts' => array(
        10 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Source Film' ),
        11 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Theme Film' ),
        12 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Counter Film' ),
        13 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Career Film' ),
        14 => array( 'post_type' => 'movie', 'post_status' => 'draft', 'title' => 'Draft Source Film' ),
        15 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => '' ),
        16 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Missing IMDb Film' ),
        17 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Missing Permalink Film', 'permalink' => '' ),
        18 => array( 'post_type' => 'movie', 'post_status' => 'publish', 'title' => 'Fallback IMDb Film' ),
        50 => array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Poster Attachment' ),
        99 => array( 'post_type' => 'review', 'post_status' => 'publish', 'title' => 'Source Film Review' ),
    ),
    'meta' => array(
        10 => array( 'imdb_title_id' => 'tt0000010', 'release_year' => '2024' ),
        11 => array( 'imdb_title_id' => 'tt0000011', 'release_year' => '2020' ),
        12 => array( 'imdb_title_id' => 'tt0000012', 'release_year' => '2015' ),
        13 => array( 'imdb_title_id' => 'tt0000013', 'release_year' => '2010' ),
        14 => array( 'imdb_title_id' => 'tt0000014', 'release_year' => '2025' ),
        15 => array( 'imdb_title_id' => 'tt0000015', 'release_year' => '2023' ),
        16 => array( 'release_year' => '2022' ),
        17 => array( 'imdb_title_id' => 'tt0000017', 'release_year' => '2021' ),
        18 => array( '_lunara_entity_id' => 'tt0000018', 'release_year' => '2019' ),
        99 => array(
            '_lunara_imdb_title_id'  => 'tt0000010',
            '_lunara_year'           => '2024',
            'debrief_status'         => 'ready',
            'theme_echo_movie'       => 11,
            'theme_echo_note'        => 'It carries the same moral question forward.',
            'counter_program_movie'  => 12,
            'counter_program_note'   => 'It turns the same pressure into comedy.',
            'career_context_movie'   => 13,
            'career_context_note'    => 'It reveals the director refining this visual idea.',
            '_lunara_career_context' => 'Current career value | tt0000013',
            '_lunara_craft_mirror'   => 'Legacy craft value | tt9999999',
        ),
    ),
);

function __( $text ) {
    return $text;
}

function absint( $value ) {
    return abs( (int) $value );
}

function get_post_meta( $post_id, $key ) {
    return $GLOBALS['lunara_debrief_test']['meta'][ $post_id ][ $key ] ?? '';
}

function get_the_title( $post_id ) {
    return $GLOBALS['lunara_debrief_test']['posts'][ $post_id ]['title'] ?? '';
}

function get_post_type( $post_id ) {
    return $GLOBALS['lunara_debrief_test']['posts'][ $post_id ]['post_type'] ?? '';
}

function get_post_status( $post_id ) {
    return $GLOBALS['lunara_debrief_test']['posts'][ $post_id ]['post_status'] ?? '';
}

function get_permalink( $post_id ) {
    if ( array_key_exists( 'permalink', $GLOBALS['lunara_debrief_test']['posts'][ $post_id ] ?? array() ) ) {
        return $GLOBALS['lunara_debrief_test']['posts'][ $post_id ]['permalink'];
    }

    return isset( $GLOBALS['lunara_debrief_test']['posts'][ $post_id ] )
        ? 'https://example.test/movies/' . absint( $post_id ) . '/'
        : '';
}

function get_posts( $args ) {
    $ids = array();

    foreach ( $GLOBALS['lunara_debrief_test']['posts'] as $post_id => $post ) {
        if ( isset( $args['post_type'] ) && $post['post_type'] !== $args['post_type'] ) {
            continue;
        }

        $statuses = (array) ( $args['post_status'] ?? 'publish' );
        if ( ! in_array( $post['post_status'], $statuses, true ) ) {
            continue;
        }

        $meta_matches = true;
        if ( isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
            $meta_matches = false;
            foreach ( $args['meta_query'] as $condition ) {
                if ( ! is_array( $condition ) || empty( $condition['key'] ) ) {
                    continue;
                }

                $actual = $GLOBALS['lunara_debrief_test']['meta'][ $post_id ][ $condition['key'] ] ?? '';
                if ( (string) $actual === (string) ( $condition['value'] ?? '' ) ) {
                    $meta_matches = true;
                    break;
                }
            }
        }

        if ( $meta_matches ) {
            $ids[] = $post_id;
        }
    }

    return array_slice( $ids, 0, (int) ( $args['posts_per_page'] ?? count( $ids ) ) );
}

function lunara_debrief_test_assert_same( $expected, $actual, $message ) {
    if ( $expected !== $actual ) {
        throw new RuntimeException(
            $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true )
        );
    }
}

function lunara_debrief_test_assert_true( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

function lunara_debrief_test_issue_codes( $issues ) {
    return array_values( array_map( static function( $issue ) {
        return $issue['code'];
    }, $issues ) );
}

require dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php';

$roles = Lunara_Debrief_Contract::roles();
lunara_debrief_test_assert_same(
    array( 'theme_echo', 'counter_program', 'career_context' ),
    array_keys( $roles ),
    'The contract must expose exactly three roles in editorial order.'
);
lunara_debrief_test_assert_same(
    array( '_lunara_career_context', '_lunara_craft_mirror' ),
    $roles['career_context']['legacy_meta_keys'],
    'Career Context must prefer the current key and preserve the Craft Mirror alias.'
);
lunara_debrief_test_assert_same(
    'career_context',
    Lunara_Debrief_Contract::normalize_role( 'Craft Mirror' ),
    'Craft Mirror must normalize to Career Context.'
);
lunara_debrief_test_assert_same(
    'tt1234567',
    Lunara_Debrief_Contract::normalize_imdb_title_id( 'https://www.imdb.com/title/TT1234567/' ),
    'IMDb URLs must normalize to a lower-case title ID.'
);

$complete_record = array(
    'status'        => 'ready',
    'review_id'     => 99,
    'reviewed_film' => array(
        'movie_id'      => 10,
        'review_id'     => 99,
        'imdb_title_id' => 'tt0000010',
        'title'         => 'Source Film',
        'year'          => '2024',
    ),
    'pairings' => array(
        array(
            'role'             => 'theme_echo',
            'film'             => array( 'movie_id' => 11, 'imdb_title_id' => 'tt0000011' ),
            'editorial_reason' => 'It carries the same moral question forward.',
        ),
        array(
            'role'             => 'counter_program',
            'film'             => array( 'movie_id' => 12, 'imdb_title_id' => 'tt0000012' ),
            'editorial_reason' => 'It turns the same pressure into comedy.',
        ),
        array(
            'role'             => 'career_context',
            'film'             => array( 'movie_id' => 13, 'imdb_title_id' => 'tt0000013' ),
            'editorial_reason' => 'It reveals the director refining this visual idea.',
        ),
    ),
);

$validation = Lunara_Debrief_Contract::validate( $complete_record );
lunara_debrief_test_assert_true( $validation['valid'], 'A complete ready Debrief must be valid.' );
lunara_debrief_test_assert_true( $validation['complete'], 'A complete ready Debrief must report complete.' );
lunara_debrief_test_assert_same( 3, count( $validation['record']['pairings'] ), 'The normalized record must contain exactly three pairings.' );

$public_source = Lunara_Debrief_Contract::public_movie_reference( 10, 99 );
lunara_debrief_test_assert_true(
    Lunara_Debrief_Contract::is_public_film_reference( $public_source ),
    'A published canonical Movie with title, IMDb ID, and permalink must be publicly renderable.'
);
lunara_debrief_test_assert_same( 'https://example.test/movies/10/', $public_source['permalink'], 'Public references must carry their local permalink.' );

$fallback_imdb = Lunara_Debrief_Contract::public_movie_reference_by_imdb( 'tt0000018' );
lunara_debrief_test_assert_same( 18, $fallback_imdb['movie_id'], 'Published IMDb lookup must honor the _lunara_entity_id fallback.' );
lunara_debrief_test_assert_same( 'tt0000018', $fallback_imdb['imdb_title_id'], 'Fallback entity IDs must normalize into the public reference.' );

$draft_lookup = Lunara_Debrief_Contract::public_movie_reference_by_imdb( 'tt0000014' );
lunara_debrief_test_assert_same( 0, $draft_lookup['movie_id'], 'Published IMDb lookup must never return a draft Movie.' );

// An IMDb title ID names a film. Without a published Film Dossier the film is
// an advisory in the editor, never a missing film.
$draft_source_record = $complete_record;
$draft_source_record['reviewed_film'] = Lunara_Debrief_Contract::movie_reference( 14, 99 );
$draft_source_result = Lunara_Debrief_Contract::validate( $draft_source_record );
lunara_debrief_test_assert_true( $draft_source_result['valid'] && $draft_source_result['complete'], 'A reviewed film that its IMDb ID names is not missing because its Dossier is a draft.' );
lunara_debrief_test_assert_same(
    array( 'reviewed_film_without_dossier' ),
    lunara_debrief_test_issue_codes( $draft_source_result['advisories'] ),
    'A reviewed film without a published Dossier must be an advisory.'
);
lunara_debrief_test_assert_same( array(), $validation['advisories'], 'A Debrief with four published Dossiers needs no advisory.' );
$draft_source_record['reviewed_film'] = array( 'imdb_title_id' => 'tt0000099' );
lunara_debrief_test_assert_same( array( 'the reviewed film' ), array_column( Lunara_Debrief_Contract::validate( $draft_source_record )['advisories'], 'film' ), 'The advisory says which film it means, not only a number.' );

foreach ( array( 15, 17 ) as $named_movie_id ) {
    $named_record = $complete_record;
    $named_record['pairings'][0]['film'] = Lunara_Debrief_Contract::movie_reference( $named_movie_id );
    $named_result = Lunara_Debrief_Contract::validate( $named_record );
    lunara_debrief_test_assert_true( $named_result['valid'] && $named_result['complete'], 'A companion that has an IMDb ID is not a missing film.' );
    lunara_debrief_test_assert_same( array( 'companion_film_without_dossier' ), lunara_debrief_test_issue_codes( $named_result['advisories'] ), 'A companion without a public Dossier must be an advisory.' );

    // A caller that renders the Movie records forces strict validation.
    $rendered_result = Lunara_Debrief_Contract::validate( $named_record, true );
    lunara_debrief_test_assert_true( ! $rendered_result['valid'], 'Forced strict validation still needs a public Movie record.' );
    lunara_debrief_test_assert_true(
        in_array( 'unrenderable_companion_film', lunara_debrief_test_issue_codes( $rendered_result['errors'] ), true ),
        'Forced strict validation must use the shared companion-renderability issue.'
    );
}
$rendered_source_result = Lunara_Debrief_Contract::validate( $draft_source_record, true );
lunara_debrief_test_assert_true(
    in_array( 'unrenderable_reviewed_film', lunara_debrief_test_issue_codes( $rendered_source_result['errors'] ), true ),
    'Forced strict validation must refuse a draft source Movie.'
);

// A Dossier without an IMDb ID does not say which film it is.
$unnamed_record = $complete_record;
$unnamed_record['pairings'][0]['film'] = Lunara_Debrief_Contract::movie_reference( 16 );
$unnamed_result = Lunara_Debrief_Contract::validate( $unnamed_record );
lunara_debrief_test_assert_true( ! $unnamed_result['valid'], 'A companion without an IMDb ID cannot make a Debrief ready.' );
lunara_debrief_test_assert_true(
    in_array( 'unrenderable_companion_film', lunara_debrief_test_issue_codes( $unnamed_result['errors'] ), true ),
    'A companion without an IMDb ID must use the shared companion-renderability issue.'
);
$unnamed_record['status'] = 'incomplete';
$incomplete_unnamed_result = Lunara_Debrief_Contract::validate( $unnamed_record );
lunara_debrief_test_assert_true( $incomplete_unnamed_result['valid'], 'Incomplete Debriefs must remain saveable with a film that has no identity.' );
lunara_debrief_test_assert_true(
    in_array( 'unrenderable_companion_film', lunara_debrief_test_issue_codes( $incomplete_unnamed_result['warnings'] ), true ),
    'Incomplete Debriefs must report the shared renderability warning.'
);

// The stored word "complete" means Ready.
foreach ( array( 'complete' => 'ready', 'Complete' => 'ready', 'ready' => 'ready', 'published' => 'published', 'incomplete' => 'incomplete', 'archived' => '', '' => '' ) as $raw_status => $known_status ) {
    lunara_debrief_test_assert_same( $known_status, Lunara_Debrief_Contract::normalize_status( $raw_status ), "Status '{$raw_status}' must normalize to '{$known_status}'." );
}
$stored_complete = Lunara_Debrief_Contract::validate( array_merge( $complete_record, array( 'status' => 'complete' ) ) );
lunara_debrief_test_assert_true( $stored_complete['valid'] && $stored_complete['complete'], 'The stored status "complete" must be recognized.' );
lunara_debrief_test_assert_same( 'ready', $stored_complete['record']['status'], 'The stored status "complete" must read as Ready.' );
lunara_debrief_test_assert_true(
    in_array( 'invalid_status', lunara_debrief_test_issue_codes( Lunara_Debrief_Contract::validate( array_merge( $complete_record, array( 'status' => 'archived' ) ) )['errors'] ), true ),
    'A status that nobody knows must still be reported.'
);

// A note names its film by IMDb ID, in every form that the stored notes use.
foreach (
    array(
        'Source Echo (1998) tt0000021. It asks the same question.'               => array( 'tt0000021', 'Source Echo (1998)' ),
        'Source Echo (1998) tt0000021 It asks the same question.'                => array( 'tt0000021', 'Source Echo (1998)' ),
        'E.T. the Extra-Terrestrial (Spielberg, 1982) tt0083866. A child waits.' => array( 'tt0083866', 'E.T. the Extra-Terrestrial (Spielberg, 1982)' ),
        'The Backrooms(2022) tt20863294. The same rooms.'                        => array( 'tt20863294', 'The Backrooms (2022)' ),
        'Sunset Blvd. (1950) | It knows the cost. | IMDB: tt0043014'             => array( 'tt0043014', '' ),
        'Source Echo (1998) [tt0000021] It asks the same question.'              => array( 'tt0000021', 'Source Echo (1998)' ),
    ) as $note => $expected
) {
    $note_film = Lunara_Debrief_Contract::film_from_note( $note );
    lunara_debrief_test_assert_same( $expected[0], $note_film['imdb_title_id'], "The note must name its film by ID: {$note}" );
    if ( '' !== $expected[1] ) {
        lunara_debrief_test_assert_same( $expected[1], Lunara_Debrief_Contract::film_label( $note_film ), "The note must give the title of its film: {$note}" );
    }
}
lunara_debrief_test_assert_same( 11, Lunara_Debrief_Contract::film_from_note( 'Theme Film (2020) tt0000011 The same film.' )['movie_id'], 'A note must use the published Dossier of its film.' );
lunara_debrief_test_assert_true( ! Lunara_Debrief_Contract::is_named_film( Lunara_Debrief_Contract::film_from_note( 'A note without a film number.' ) ), 'A note without an IMDb ID names no film.' );

// A Review whose three films stand only in its notes is complete. Take one
// film away, and the warning comes back.
$GLOBALS['lunara_debrief_test']['posts'][98] = array( 'post_type' => 'review', 'post_status' => 'publish', 'title' => 'Notes Only Review' );
$GLOBALS['lunara_debrief_test']['meta'][98]  = array(
    '_lunara_imdb_title_id' => 'tt0000030',
    '_lunara_year'          => '2024',
    'debrief_status'        => 'complete',
    'theme_echo_note'       => 'Echo Film (1998) tt0000021 It asks the same question.',
    '_lunara_counter_program' => 'Counter Film (2015) tt0000012. It turns the pressure into comedy.',
    'career_context_note'   => 'Career Note Film (2001) tt0000023 It refines the idea.',
    '_lunara_craft_mirror'  => 'Older Film (1990) tt0000024. An older note.',
);
$notes_only = Lunara_Debrief_Contract::validate( Lunara_Debrief_Contract::record_from_review( 98 ) );
lunara_debrief_test_assert_true( $notes_only['valid'] && $notes_only['complete'], 'Three notes that name three films make a complete Debrief.' );
lunara_debrief_test_assert_same(
    array( 'tt0000021', 'tt0000012', 'tt0000023' ),
    array_map( static function ( $pairing ) { return $pairing['film']['imdb_title_id']; }, $notes_only['record']['pairings'] ),
    'Each role must use the film of its own newest note.'
);
unset( $GLOBALS['lunara_debrief_test']['meta'][98]['_lunara_counter_program'] );
$one_missing = Lunara_Debrief_Contract::validate( Lunara_Debrief_Contract::record_from_review( 98 ) );
lunara_debrief_test_assert_true( ! $one_missing['valid'] && ! $one_missing['complete'], 'A Debrief with one film missing must still need attention.' );
lunara_debrief_test_assert_same( array( 'missing_companion_film', 'missing_editorial_reason' ), lunara_debrief_test_issue_codes( $one_missing['errors'] ), 'Only the missing film and its missing reason must be reported.' );
unset( $GLOBALS['lunara_debrief_test']['posts'][98], $GLOBALS['lunara_debrief_test']['meta'][98] );

// The chosen Dossier and the note must name the same film.
$mismatch_record = $complete_record;
$mismatch_record['pairings'][0]['editorial_reason'] = 'Theme Film (1925) tt0000099 The older film of the same title.';
$mismatch_result = Lunara_Debrief_Contract::validate( $mismatch_record );
lunara_debrief_test_assert_true( ! $mismatch_result['valid'], 'A chosen film that is not the film of the note must be reported.' );
lunara_debrief_test_assert_same( array( 'companion_film_mismatch' ), lunara_debrief_test_issue_codes( $mismatch_result['errors'] ), 'The wrong film must have its own issue code.' );
$mismatch_record['pairings'][0]['editorial_reason'] = 'Theme Film (2020) tt0000011 The same film.';
lunara_debrief_test_assert_true( Lunara_Debrief_Contract::validate( $mismatch_record )['valid'], 'A note that names the chosen film must agree with it.' );

$same_title_record = $complete_record;
$same_title_record['reviewed_film']['title'] = 'Shared Title';
$same_title_record['reviewed_film']['year']  = '2024';
$same_title_record['pairings'][0]['film']['title'] = 'Shared Title';
$same_title_record['pairings'][0]['film']['year']  = '2024';
$same_title_record['pairings'][1]['film']['title'] = 'Shared Title';
$same_title_record['pairings'][1]['film']['year']  = '2024';
$same_title_result = Lunara_Debrief_Contract::validate( $same_title_record );
$same_title_codes  = lunara_debrief_test_issue_codes( $same_title_result['errors'] );
lunara_debrief_test_assert_true( $same_title_result['valid'], 'Distinct canonical IDs must remain valid when title and year match.' );
lunara_debrief_test_assert_true(
    ! in_array( 'duplicate_companion_film', $same_title_codes, true ),
    'Title/year must not override distinct canonical companion identities.'
);
lunara_debrief_test_assert_true(
    ! in_array( 'reviewed_film_reused', $same_title_codes, true ),
    'Title/year must not create a false self-pair when canonical identities differ.'
);
lunara_debrief_test_assert_same(
    array( 'movie:11', 'imdb:tt0000011' ),
    Lunara_Debrief_Contract::film_identity_keys(
        array(
            'movie_id'      => 11,
            'imdb_title_id' => 'tt0000011',
            'title'         => 'Shared Title',
            'year'          => '2024',
        )
    ),
    'Title/year identity must be omitted when canonical IDs are available.'
);

$duplicate_record = $complete_record;
$duplicate_record['pairings'][2]['film'] = $duplicate_record['pairings'][1]['film'];
$duplicate_result = Lunara_Debrief_Contract::validate( $duplicate_record );
lunara_debrief_test_assert_true( ! $duplicate_result['valid'], 'A ready Debrief cannot repeat a companion film.' );
lunara_debrief_test_assert_true(
    in_array( 'duplicate_companion_film', lunara_debrief_test_issue_codes( $duplicate_result['errors'] ), true ),
    'Duplicate companion validation must expose a stable issue code.'
);

$self_pair_record = $complete_record;
$self_pair_record['pairings'][0]['film'] = $complete_record['reviewed_film'];
$self_pair_result = Lunara_Debrief_Contract::validate( $self_pair_record );
lunara_debrief_test_assert_true( ! $self_pair_result['valid'], 'The reviewed film cannot pair with itself.' );
lunara_debrief_test_assert_true(
    in_array( 'reviewed_film_reused', lunara_debrief_test_issue_codes( $self_pair_result['errors'] ), true ),
    'Self-pairing validation must expose a stable issue code.'
);

$incomplete_result = Lunara_Debrief_Contract::validate( array( 'status' => 'incomplete' ) );
lunara_debrief_test_assert_true( $incomplete_result['valid'], 'An incomplete draft must remain editable.' );
lunara_debrief_test_assert_true( ! $incomplete_result['complete'], 'An empty draft must not report complete.' );
lunara_debrief_test_assert_true( count( $incomplete_result['warnings'] ) >= 7, 'Missing draft requirements must be reported as warnings.' );

$fixed_fields = Lunara_Debrief_Contract::normalize_record(
    array(
        'theme_echo_movie'      => 11,
        'theme_echo_note'       => 'Theme reason.',
        'counter_program_movie' => 12,
        'counter_program_note'  => 'Counter reason.',
        'career_context_movie'  => 13,
        'career_context_note'   => 'Career reason.',
        '_lunara_craft_mirror'  => 'Legacy Craft Mirror value.',
    )
);
lunara_debrief_test_assert_same( 11, $fixed_fields['pairings'][0]['film']['movie_id'], 'Fixed ACF fields must normalize without a repeater.' );
lunara_debrief_test_assert_same( 'Legacy Craft Mirror value.', $fixed_fields['pairings'][2]['legacy_value'], 'Legacy Craft Mirror data must map to Career Context.' );

$stored_record = Lunara_Debrief_Contract::record_from_review( 99 );
$stored_result = Lunara_Debrief_Contract::validate( $stored_record );
lunara_debrief_test_assert_same( 10, $stored_record['reviewed_film']['movie_id'], 'The Review IMDb bridge must resolve its local movie entity.' );
lunara_debrief_test_assert_same( 11, $stored_record['pairings'][0]['film']['movie_id'], 'Theme Echo must read the existing relational movie field.' );
lunara_debrief_test_assert_same( 'Current career value | tt0000013', $stored_record['pairings'][2]['legacy_value'], 'Current Career Context legacy text must win over Craft Mirror.' );
lunara_debrief_test_assert_true( $stored_result['valid'], 'A complete stored Review record must validate.' );

$attachment_reference = Lunara_Debrief_Contract::movie_reference( 50 );
lunara_debrief_test_assert_same( 0, $attachment_reference['movie_id'], 'Non-movie post IDs must not become canonical film references.' );

$contract_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-lunara-debrief-contract.php' );
lunara_debrief_test_assert_true( false === strpos( $contract_source, 'wp_remote_get' ), 'The Core Debrief contract must never perform remote HTTP.' );
lunara_debrief_test_assert_true( false === strpos( $contract_source, 'lunara_get_title_poster_html' ), 'The Core contract must not depend on theme poster rendering.' );

// F1: Canonical unabbreviated Debrief role labels and shorthand role aliases.
lunara_debrief_test_assert_same(
    array(
        'theme_echo'      => 'Theme Echo',
        'counter_program' => 'Counter Program',
        'career_context'  => 'Career Context',
    ),
    array_map( static function ( $definition ) { return $definition['label']; }, $roles ),
    'Debrief roles must expose full unabbreviated canonical labels.'
);
foreach (
    array(
        'echo'            => 'theme_echo',
        'Theme Echo'      => 'theme_echo',
        'counter'         => 'counter_program',
        'Counter Program' => 'counter_program',
        'Counter-Program' => 'counter_program',
        'context'         => 'career_context',
        'Career Context'  => 'career_context',
        'Craft Mirror'    => 'career_context',
    ) as $raw_role => $expected_role
) {
    lunara_debrief_test_assert_same(
        $expected_role,
        Lunara_Debrief_Contract::normalize_role( $raw_role ),
        "Role alias '{$raw_role}' must normalize to '{$expected_role}'."
    );
}

// F4: 6-to-10 digit IMDb title ID support and offline/layered Oscars summary contract.
lunara_debrief_test_assert_same(
    'tt1234567890',
    Lunara_Debrief_Contract::normalize_imdb_title_id( 'https://www.imdb.com/title/TT1234567890/' ),
    '10-digit IMDb title IDs must normalize cleanly.'
);
lunara_debrief_test_assert_same( '', Lunara_Debrief_Contract::normalize_imdb_title_id( 'tt12345' ), '5-digit IMDb IDs must be rejected.' );
lunara_debrief_test_assert_same( '', Lunara_Debrief_Contract::normalize_imdb_title_id( 'tt12345678901' ), '11-digit IMDb IDs must be rejected.' );
$ten_digit_parsed = Lunara_Debrief_Contract::parse_pairing_text( 'Recent Film (2025) [tt1234567890] — Extends the argument.' );
lunara_debrief_test_assert_true( $ten_digit_parsed['valid'] && 'tt1234567890' === $ten_digit_parsed['imdb_id'], 'Pairing text parser must accept 10-digit IMDb IDs.' );

// Offline fallback when no filter, AAT_Read_API, or legacy helper exists.
lunara_debrief_test_assert_true(
    ! function_exists( 'apply_filters' ) && ! class_exists( 'AAT_Read_API', false ) && ! function_exists( 'lunara_get_oscar_ledger_counts' ),
    'Offline check must run before any Oscars resolver exists.'
);
lunara_debrief_test_assert_same(
    array( 'available' => false, 'nominations' => 0, 'wins' => 0, 'ceremonies' => 0, 'url' => '' ),
    Lunara_Debrief_Contract::oscars_summary( 'tt0000012' ),
    'Oscars summary must return a safe empty shape when Oscars Ledger is absent.'
);
lunara_debrief_test_assert_same(
    Lunara_Debrief_Contract::empty_oscars_summary(),
    $stored_result['record']['pairings'][1]['oscars'],
    'Resolved pairings must carry the canonical oscars key through record_from_review() and validate().'
);

// Layer 3: Legacy lunara_get_oscar_ledger_counts() adapter (runtime declaration).
if ( ! function_exists( 'lunara_get_oscar_ledger_counts' ) ) {
    function lunara_get_oscar_ledger_counts( $tt ) {
        if ( 'tt0000012' === $tt ) {
            return array( 'noms' => 5, 'wins' => 2 );
        }
        return array( 'noms' => 0, 'wins' => 0 );
    }
}
lunara_debrief_test_assert_same(
    array( 'available' => true, 'nominations' => 5, 'wins' => 2, 'ceremonies' => 0, 'url' => '/oscars/title/tt0000012/' ),
    Lunara_Debrief_Contract::oscars_summary( 'tt0000012' ),
    'Legacy lunara_get_oscar_ledger_counts() counts must adapt to the canonical summary shape.'
);
lunara_debrief_test_assert_same(
    Lunara_Debrief_Contract::empty_oscars_summary(),
    Lunara_Debrief_Contract::oscars_summary( 'tt0000011' ),
    'Zero nominations and zero wins from the legacy helper must report available=false and empty URL.'
);
$record_with_legacy_oscars    = Lunara_Debrief_Contract::record_from_review( 99 );
$validated_with_legacy_oscars = Lunara_Debrief_Contract::validate( $record_with_legacy_oscars );
lunara_debrief_test_assert_same(
    5,
    $validated_with_legacy_oscars['record']['pairings'][1]['oscars']['nominations'],
    'validate() must preserve resolved Oscars nominations on pairings.'
);
lunara_debrief_test_assert_same(
    2,
    $validated_with_legacy_oscars['record']['pairings'][1]['oscars']['wins'],
    'validate() must preserve resolved Oscars wins on pairings.'
);

// Layer 2: AAT_Read_API::entity_summary() takes precedence over legacy helper.
if ( ! class_exists( 'AAT_Read_API', false ) ) {
    class AAT_Read_API {
        public static function entity_summary( $tt ) {
            if ( 'tt0000012' === $tt ) {
                return array(
                    'available'   => true,
                    'nominations' => 8,
                    'wins'        => 3,
                    'ceremonies'  => 1,
                    'url'         => 'https://example.test/oscars/title/tt0000012/',
                );
            }
            return array(
                'available'   => false,
                'nominations' => 0,
                'wins'        => 0,
                'ceremonies'  => 0,
                'url'         => '',
            );
        }
    }
}
lunara_debrief_test_assert_same(
    array(
        'available'   => true,
        'nominations' => 8,
        'wins'        => 3,
        'ceremonies'  => 1,
        'url'         => 'https://example.test/oscars/title/tt0000012/',
    ),
    Lunara_Debrief_Contract::oscars_summary( 'tt0000012' ),
    'AAT_Read_API::entity_summary() must take precedence over the legacy counts helper.'
);

// Layer 1: lunara_debrief_oscars_summary filter takes precedence over AAT_Read_API, and null falls through.
$GLOBALS['lunara_debrief_oscars_filter'] = null;
if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( $tag, $value, $tt = '' ) {
        if ( 'lunara_debrief_oscars_summary' === $tag && is_callable( $GLOBALS['lunara_debrief_oscars_filter'] ?? null ) ) {
            return call_user_func( $GLOBALS['lunara_debrief_oscars_filter'], $value, $tt );
        }
        return $value;
    }
}
lunara_debrief_test_assert_same(
    8,
    lunara_debrief_get_oscars_summary( 'tt0000012' )['nominations'],
    'When the filter returns null, oscars_summary() must fall through to AAT_Read_API.'
);
$GLOBALS['lunara_debrief_oscars_filter'] = static function ( $value, $tt ) {
    unset( $value );
    if ( 'tt0000011' === $tt ) {
        return array( 'available' => true, 'nominations' => 11, 'wins' => 4, 'ceremonies' => 2 );
    }
    return null;
};
lunara_debrief_test_assert_same(
    array(
        'available'   => true,
        'nominations' => 11,
        'wins'        => 4,
        'ceremonies'  => 2,
        'url'         => '/oscars/title/tt0000011/',
    ),
    lunara_debrief_get_oscars_summary( 'tt0000011' ),
    'lunara_debrief_oscars_summary filter must override downstream resolvers and normalize its URL fallback.'
);

// Non-scalar and boolean safety on normalize_role(), normalize_imdb_title_id(), and oscars_summary().
foreach ( array( array(), array( 'tt0000011' ), new stdClass(), true, false, null ) as $non_scalar_input ) {
    lunara_debrief_test_assert_same( '', Lunara_Debrief_Contract::normalize_role( $non_scalar_input ), 'normalize_role() must return empty string on non-scalar or boolean input.' );
    lunara_debrief_test_assert_same( '', Lunara_Debrief_Contract::normalize_imdb_title_id( $non_scalar_input ), 'normalize_imdb_title_id() must return empty string on non-scalar or boolean input.' );
    lunara_debrief_test_assert_same( Lunara_Debrief_Contract::empty_oscars_summary(), Lunara_Debrief_Contract::oscars_summary( $non_scalar_input ), 'oscars_summary() must return safe empty summary on non-scalar or boolean input.' );
}

// Negative, non-scalar, boolean, and non-finite counts must clamp to 0 instead of fabricating Oscar records.
lunara_debrief_test_assert_same(
    Lunara_Debrief_Contract::empty_oscars_summary(),
    Lunara_Debrief_Contract::normalize_oscars_summary( array( 'nominations' => -5, 'wins' => -2, 'ceremonies' => -1 ), 'tt0000011' ),
    'Negative Oscar counts must clamp to 0 and never fabricate positive records.'
);
lunara_debrief_test_assert_same(
    Lunara_Debrief_Contract::empty_oscars_summary(),
    Lunara_Debrief_Contract::normalize_oscars_summary( array( 'nominations' => array( 'bad' ), 'wins' => true, 'ceremonies' => 'invalid' ), 'tt0000011' ),
    'Non-scalar, boolean, and non-numeric Oscar counts must clamp to 0.'
);
lunara_debrief_test_assert_same(
    Lunara_Debrief_Contract::empty_oscars_summary(),
    Lunara_Debrief_Contract::normalize_oscars_summary( array( 'nominations' => INF, 'wins' => NAN ), 'tt0000011' ),
    'Non-finite floats in Oscar counts must clamp to 0.'
);
lunara_debrief_test_assert_same(
    array(
        'available'   => true,
        'nominations' => 0,
        'wins'        => 1,
        'ceremonies'  => 1,
        'url'         => '/oscars/title/tt0000011/',
    ),
    Lunara_Debrief_Contract::normalize_oscars_summary( array( 'available' => true, 'nominations' => 0, 'wins' => 1, 'ceremonies' => 1 ), 'tt0000011' ),
    'Honorary/special Oscars with 0 nominations and 1 win must normalize cleanly.'
);

echo "Debrief contract regression checks passed.\n";
