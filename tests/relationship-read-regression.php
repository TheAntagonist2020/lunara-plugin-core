<?php
/**
 * Behavior checks for the read-time repair of relationship rows.
 *
 * A relationship (directors, principal_cast) is one serialized array of post
 * IDs. Most rows hold string IDs. A raw writer left some rows with integer
 * IDs. Nothing is rewritten in bulk. These checks prove that both shapes
 * read the same, and that a query on the quoted ID finds both.
 *
 * Run with: php tests/relationship-read-regression.php
 */

require __DIR__ . '/meta-box-fixture.php';

$GLOBALS['lunara_box_test']['post_types'] = array(
	20 => 'movie',
	21 => 'movie',
	22 => 'movie',
	23 => 'movie',
	24 => 'movie',
	25 => 'movie',
	1  => 'person',
	3  => 'person',
	31 => 'person',
	32 => 'person',
	33 => 'person',
);
$GLOBALS['lunara_box_test']['meta']       = array(
	20 => array( 'directors' => array( '31', '32' ), 'principal_cast' => array( '33' ) ), // String IDs.
	21 => array( 'directors' => array( 31, 32 ) ),                                        // Integer IDs.
	22 => array( 'directors' => array( '32', 33 ), 'principal_cast' => array( 31 ) ),     // Mixed.
	23 => array( 'directors' => '31' ),                                                   // One bare ID.
	24 => array( 'directors' => array( 7, 8, 9 ) ),                                       // Indexes 0, 1, 2.
	25 => array( 'directors' => array( 131, 311 ) ),                                      // Near misses.
);

require dirname( __DIR__ ) . '/includes/class-lunara-entity-meta.php';

/** A query object with the two methods the repair uses. */
final class Lunara_Relationship_Test_Query {
	public $vars;
	public $sets = 0;
	public function __construct( $vars ) { $this->vars = $vars; }
	public function get( $key ) { return $this->vars[ $key ] ?? ''; }
	public function set( $key, $value ) { $this->vars[ $key ] = $value; ++$this->sets; }
}

/**
 * Evaluate a meta query against one post's meta, the way the database does:
 * the value is the serialized row, LIKE is a substring test, REGEXP is a
 * pattern match. A key that is not an array is dropped, as WP_Meta_Query does.
 */
function lunara_relationship_matches( $meta_query, $meta ) {
	$relation = isset( $meta_query['relation'] ) && 'OR' === strtoupper( $meta_query['relation'] ) ? 'OR' : 'AND';
	$results  = array();
	foreach ( $meta_query as $clause ) {
		if ( ! is_array( $clause ) ) {
			continue;
		}
		if ( ! isset( $clause['key'] ) ) {
			$results[] = lunara_relationship_matches( $clause, $meta );
			continue;
		}
		if ( ! array_key_exists( $clause['key'], $meta ) ) {
			$results[] = false;
			continue;
		}
		$stored  = is_array( $meta[ $clause['key'] ] ) ? serialize( $meta[ $clause['key'] ] ) : (string) $meta[ $clause['key'] ];
		$compare = strtoupper( $clause['compare'] ?? '=' );
		if ( 'LIKE' === $compare ) {
			$results[] = false !== strpos( $stored, $clause['value'] );
		} elseif ( 'REGEXP' === $compare ) {
			$results[] = 1 === preg_match( '~' . $clause['value'] . '~', $stored );
		} else {
			$results[] = $stored === (string) $clause['value'];
		}
	}
	return 'OR' === $relation ? in_array( true, $results, true ) : ! in_array( false, $results, true );
}

/** Movie IDs a query finds after the repair has run on it. */
function lunara_relationship_found( $meta_query ) {
	$query = new Lunara_Relationship_Test_Query( array( 'post_type' => 'movie', 'meta_query' => $meta_query ) );
	Lunara_Entity_Meta::normalize_relationship_query( $query );
	$found = array();
	foreach ( $GLOBALS['lunara_box_test']['meta'] as $post_id => $meta ) {
		if ( lunara_relationship_matches( $query->vars['meta_query'], $meta ) ) {
			$found[] = $post_id;
		}
	}
	return $found;
}

/** The clause the theme and the Debrief suggestions use to find a person's films. */
function lunara_relationship_quoted( $key, $person_id ) {
	return array( 'key' => $key, 'value' => '"' . $person_id . '"', 'compare' => 'LIKE' );
}

// 1. Both stored shapes read as the same integer IDs. Reading never writes.
$before = serialize( $GLOBALS['lunara_box_test']['meta'] );
lunara_box_same( array( 31, 32 ), Lunara_Entity_Meta::get_ids( 20, 'directors' ), 'String IDs read as integers.' );
lunara_box_same( array( 31, 32 ), Lunara_Entity_Meta::get_ids( 21, 'directors' ), 'Integer IDs read as the same integers.' );
lunara_box_same( array( 32, 33 ), Lunara_Entity_Meta::get_ids( 22, 'directors' ), 'A mixed row reads as integers, in stored order.' );
lunara_box_same( array( 31 ), Lunara_Entity_Meta::get_ids( 23, 'directors' ), 'One bare ID reads as a one-item list.' );
lunara_box_same( Lunara_Entity_Meta::get_ids( 21, 'directors' ), Lunara_Entity_Meta::get( 21, 'directors' ), 'get() returns the same list.' );
lunara_box_same( $before, serialize( $GLOBALS['lunara_box_test']['meta'] ), 'Reading rewrites nothing.' );
lunara_box_same( array(), lunara_box_writes(), 'Reading logs no write.' );

// 2. The problem the repair exists for: the quoted-ID clause alone misses integer rows.
$alone = array();
foreach ( $GLOBALS['lunara_box_test']['meta'] as $post_id => $meta ) {
	if ( lunara_relationship_matches( array( lunara_relationship_quoted( 'directors', 31 ) ), $meta ) ) {
		$alone[] = $post_id;
	}
}
lunara_box_same( array( 20 ), $alone, 'Without the repair, a quoted-ID query finds only the string-shaped row.' );

// 3. With the repair, the same query finds the person in every stored shape.
lunara_box_same( array( 20, 21 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 31 ) ) ), 'A director is found in string-shaped and integer-shaped rows.' );
lunara_box_same( array( 20, 21, 22 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 32 ) ) ), 'A director is found in a mixed row as well.' );
lunara_box_same( array( 22 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 33 ) ) ), 'An integer ID after a string ID in the same row is found.' );
lunara_box_same( array( 22 ), lunara_relationship_found( array( lunara_relationship_quoted( 'principal_cast', 31 ) ) ), 'The cast field is repaired the same way.' );
lunara_box_same( array( 20 ), lunara_relationship_found( array( lunara_relationship_quoted( 'principal_cast', 33 ) ) ), 'A string-shaped cast row is still found.' );

// A key and a value look the same in a serialized array (i:1;). Only a value may match.
lunara_box_same( array(), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 1 ) ) ), 'A person whose ID equals an array position is not matched by that position.' );
lunara_box_same( array(), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 3 ) ) ), 'An ID is not matched inside a longer ID.' );
lunara_box_same( array( 24 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 8 ) ) ), 'A value in the middle of an integer row is found.' );
lunara_box_same( array( 24 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 9 ) ) ), 'The last value of an integer row is found.' );
lunara_box_same( array( 25 ), lunara_relationship_found( array( lunara_relationship_quoted( 'directors', 311 ) ) ), 'A longer ID that contains a shorter one is found on its own.' );

// 4. The Debrief suggestions shape: several quoted-ID clauses under one OR.
$suggestions = array(
	'relation' => 'OR',
	lunara_relationship_quoted( 'directors', 33 ),
	lunara_relationship_quoted( 'principal_cast', 31 ),
	lunara_relationship_quoted( 'principal_cast', 33 ),
);
lunara_box_same( array( 20, 22 ), lunara_relationship_found( $suggestions ), 'Each clause under an OR is repaired and the OR is kept.' );

// A nested group is repaired too, and an AND around it is kept.
$nested = array(
	'relation' => 'AND',
	array( 'key' => 'directors', 'value' => 'a:2:{i:0;i:31;i:1;i:32;}', 'compare' => '=' ),
	array( 'relation' => 'OR', lunara_relationship_quoted( 'directors', 32 ) ),
);
lunara_box_same( array( 21 ), lunara_relationship_found( $nested ), 'A nested quoted-ID clause is repaired; the outer AND still applies.' );

// 5. The repair touches only quoted-ID LIKE clauses on relationship fields.
$untouched = array(
	array( array( 'key' => 'release_year', 'value' => '"31"', 'compare' => 'LIKE' ) ),
	array( array( 'key' => 'directors', 'value' => '"31"', 'compare' => '=' ) ),
	array( array( 'key' => 'directors', 'value' => 'Greta', 'compare' => 'LIKE' ) ),
	array( array( 'key' => 'directors', 'value' => '"31', 'compare' => 'LIKE' ) ),
	array( array( 'key' => 'directors', 'value' => array( '"31"' ), 'compare' => 'IN' ) ),
	array( array( 'key' => 'directors', 'compare' => 'EXISTS' ) ),
);
foreach ( $untouched as $index => $meta_query ) {
	$query = new Lunara_Relationship_Test_Query( array( 'meta_query' => $meta_query ) );
	Lunara_Entity_Meta::normalize_relationship_query( $query );
	lunara_box_same( array( 0, $meta_query ), array( $query->sets, $query->vars['meta_query'] ), 'Another kind of clause is left exactly as written: case ' . $index );
}
$query = new Lunara_Relationship_Test_Query( array( 'post_type' => 'movie', 'meta_key' => 'release_year' ) );
Lunara_Entity_Meta::normalize_relationship_query( $query );
lunara_box_same( 0, $query->sets, 'A query with no meta query is not touched.' );
Lunara_Entity_Meta::normalize_relationship_query( null );
Lunara_Entity_Meta::normalize_relationship_query( (object) array( 'meta_query' => array() ) );
lunara_box_true( true, 'Something that is not a query is ignored.' );

// Running the repair twice changes nothing more.
$query = new Lunara_Relationship_Test_Query( array( 'meta_query' => array( lunara_relationship_quoted( 'directors', 31 ) ) ) );
Lunara_Entity_Meta::normalize_relationship_query( $query );
$once = $query->vars['meta_query'];
Lunara_Entity_Meta::normalize_relationship_query( $query );
lunara_box_same( array( 1, $once ), array( $query->sets, $query->vars['meta_query'] ), 'A repaired query is not repaired again.' );
lunara_box_same( $once[0], Lunara_Entity_Meta::relationship_clause( 'directors', 31 ), 'The repaired clause is the public helper\'s clause.' );
lunara_box_same( array(), Lunara_Entity_Meta::relationship_clause( 'directors', 0 ), 'No ID means no clause.' );
$from_schema = array();
foreach ( Lunara_Entity_Meta::schema() as $schema_fields ) {
	foreach ( $schema_fields as $schema_name => $schema_definition ) {
		if ( 'ids' === $schema_definition['type'] ) {
			$from_schema[] = $schema_name;
		}
	}
}
lunara_box_same( $from_schema, Lunara_Entity_Meta::relationship_names(), 'Every relationship field in the schema is repaired, and nothing else.' );

// A query can run before "init". The repair must not translate anything then.
$GLOBALS['lunara_box_test']['translations'] = 0;
Lunara_Entity_Meta::normalize_relationship_query( new Lunara_Relationship_Test_Query( array( 'meta_query' => array( lunara_relationship_quoted( 'directors', 31 ) ) ) ) );
lunara_box_same( 0, $GLOBALS['lunara_box_test']['translations'], 'Repairing a query translates nothing.' );
lunara_box_true( false === strpos( Lunara_Entity_Meta::integer_id_pattern( 31 ), '\\' ), 'The pattern carries no backslash, so database quoting cannot change it.' );

// The repair runs before every query, and it writes nothing.
$GLOBALS['lunara_box_test']['translations'] = 0;
Lunara_Entity_Meta::init();
lunara_box_same( 0, $GLOBALS['lunara_box_test']['translations'], 'Hooking the storage layer while plugins load translates nothing.' );
lunara_box_same( array( array( 'Lunara_Entity_Meta', 'normalize_relationship_query' ) ), $GLOBALS['lunara_box_test']['actions']['pre_get_posts'] ?? array(), 'The repair is hooked before each query runs.' );
lunara_box_same( $before, serialize( $GLOBALS['lunara_box_test']['meta'] ), 'No query repair rewrote a row.' );
lunara_box_same( array(), lunara_box_writes(), 'No query repair logged a write.' );

// 6. From now on a raw writer cannot store integers: the registered sanitizer runs for every writer.
Lunara_Entity_Meta::register();
update_post_meta( 21, 'directors', array( 31, 32, 31 ) );
lunara_box_same( array( '31', '32' ), get_post_meta( 21, 'directors' ), 'A raw update_post_meta() with integer IDs is stored as string IDs.' );
lunara_box_true( lunara_relationship_matches( array( lunara_relationship_quoted( 'directors', 31 ) ), $GLOBALS['lunara_box_test']['meta'][21] ), 'That row now matches the plain quoted-ID clause on its own.' );

echo 'Relationship read regression checks passed (' . $GLOBALS['lunara_box_test']['checks'] . " assertions).\n";
