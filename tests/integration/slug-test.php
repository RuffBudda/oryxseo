<?php
/**
 * Integration test: automatic 301 when the slug of a published item changes, 410 suggestion on trash.
 * Uses a temporary post and removes it, its redirects and suggestions at the end. Permalinks: /%postname%/.
 * Run: tests/integration/run.sh (or: wp eval-file tests/integration/slug-test.php).
 *
 * @package OryxSEO
 */

wp_set_current_user( 1 );
$fail  = 0;
$pass  = 0;
$check = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
	$ok ? ++$pass : ++$fail;
};
$suggested  = static function ( $id ) {
	return array_filter(
		oryxseo_redirects(),
		static function ( $r ) use ( $id ) {
			return 'suggested' === $r['status'] && (int) $r['post'] === $id;
		}
	);
};
$before_ids = array_keys( oryxseo_redirects() );
$id         = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Slug test',
		'post_name'    => 'slug-test-a',
		'post_content' => '<!-- wp:paragraph --><p>Test.</p><!-- /wp:paragraph -->',
	)
);
wp_update_post(
	array(
		'ID'        => $id,
		'post_name' => 'slug-test-b',
	)
);
$m = oryxseo_redirect_match( '/slug-test-a/', '', false );
$check( $m && '/slug-test-b/' === $m[0] && 301 === $m[1], 'slug change creates 301 old → new' );
wp_update_post(
	array(
		'ID'        => $id,
		'post_name' => 'slug-test-a',
	)
);
$check( null === oryxseo_redirect_match( '/slug-test-a/', '', false ), 'renaming back removes the redirect away from the live URL (no loop)' );
$m = oryxseo_redirect_match( '/slug-test-b/', '', false );
$check( $m && '/slug-test-a/' === $m[0], 'and adds b → a' );
wp_trash_post( $id );
$s = $suggested( $id );
$check( 1 === count( $s ) && 410 === (int) reset( $s )['code'], 'trash creates a 410 suggestion' );
$check( null === oryxseo_redirect_match( '/slug-test-a/', '', false ), 'a suggestion is not active' );
wp_untrash_post( $id );
$check( 0 === count( $suggested( $id ) ), 'untrash removes the suggestion' );
wp_delete_post( $id, true );
$new = array_diff( array_keys( oryxseo_redirects() ), $before_ids );
oryxseo_redirect_delete( $new );
$check( array_keys( oryxseo_redirects() ) === $before_ids, 'test redirects removed' );
WP_CLI::log( "slug-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
