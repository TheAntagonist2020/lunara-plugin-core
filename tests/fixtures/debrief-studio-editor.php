<?php
/**
 * Browser fixture: the real Debrief Studio editor markup.
 *
 * Prints the Review Studio workspace shell and the native Debrief Studio box,
 * with the Movie importer launchers its hook adds. The markup comes from the
 * shipped PHP, rendered with the stubs of the Studio behavior test.
 *
 * Used by tests/debrief-studio-browser.js: php tests/fixtures/debrief-studio-editor.php
 */

define( 'LUNARA_DEBRIEF_STUDIO_RENDER_ONLY', true );
require dirname( __DIR__ ) . '/debrief-studio-regression.php';
