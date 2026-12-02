<?php
/**
 * Test helper: the field-plugin tripwire. Not a test.
 *
 * Core must not depend on a field plugin. A test that includes this file is
 * run twice in CI:
 *
 * - Default: the field-plugin functions exist and throw when called. This is
 *   a site where such a plugin is active. Runtime code must never call one.
 * - LUNARA_FIELD_PLUGIN=absent: none of the functions exist. This is the live
 *   site. Runtime code must not hide a feature behind function_exists().
 */

// The functions are declared inside the condition. PHP declares a top-level
// function when it compiles the file, before any return could run.
if ( 'absent' !== getenv( 'LUNARA_FIELD_PLUGIN' ) ) {
	function get_field() { throw new LogicException( 'get_field() was called.' ); }
	function update_field() { throw new LogicException( 'update_field() was called.' ); }
	function delete_field() { throw new LogicException( 'delete_field() was called.' ); }
	function the_field() { throw new LogicException( 'the_field() was called.' ); }
	function have_rows() { throw new LogicException( 'have_rows() was called.' ); }
	function the_row() { throw new LogicException( 'the_row() was called.' ); }
	function get_sub_field() { throw new LogicException( 'get_sub_field() was called.' ); }
	function acf_add_local_field_group() { throw new LogicException( 'acf_add_local_field_group() was called.' ); }
	function acf_add_validation_error() { throw new LogicException( 'acf_add_validation_error() was called.' ); }
	function acf_get_field() { throw new LogicException( 'acf_get_field() was called.' ); }
	function acf_get_data() { throw new LogicException( 'acf_get_data() was called.' ); }
	function acf_flush_value_cache() { throw new LogicException( 'acf_flush_value_cache() was called.' ); }
}
