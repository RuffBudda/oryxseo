<?php
/**
 * Multisite test of the data API: each site has its own switch, keys, site key and events. A key of one site does
 * not work on another site. Makes a temporary site and deletes it at the end.
 * Run: tests/integration/multisite.sh (it makes the test site a network first).
 *
 * @package OryxSEO
 */

$fail  = 0;
$pass  = 0;
$check = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
	$ok ? ++$pass : ++$fail;
};
if ( ! is_multisite() ) {
	WP_CLI::error( 'This test needs a multisite network.' );
}
wp_set_current_user( 1 );
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
$_SERVER['HTTPS']       = 'on';
$main = get_current_blog_id();
$site = wpmu_create_blog( (string) get_network()->domain, get_network()->path . 'api-ms-test/', 'API multisite test', 1 );
$check( is_int( $site ), 'second site made' );

$call = static function ( $blog, $key ) {
	switch_to_blog( $blog );
	$GLOBALS['wp_rest_server'] = null;
	$r = new WP_REST_Request( 'GET', '/' . ORYXSEO_API_NS . '/seo/summary' );
	$r->set_header( 'X-Api-Key', $key );
	$status = rest_do_request( $r )->get_status();
	restore_current_blog();
	$GLOBALS['wp_rest_server'] = null;
	wp_set_current_user( 1 );
	return $status;
};
$keys = array();
foreach ( array( $main, $site ) as $blog ) {
	switch_to_blog( $blog );
	if ( ! function_exists( 'oryxseo_api_enabled' ) ) {
		restore_current_blog();
		$check( false, "OryxSEO is loaded on site {$blog}" );
		continue;
	}
	oryxseo_api_set_enabled( true );
	$keys[ $blog ] = oryxseo_api_key_create(
		array(
			'name'   => 'Multisite ' . $blog,
			'scopes' => array( 'seo:read' ),
		),
		1
	)[1];
	restore_current_blog();
}
$check( 200 === $call( $main, $keys[ $main ] ), 'the key of the main site works on the main site' );
$check( 200 === $call( $site, $keys[ $site ] ), 'the key of the second site works on the second site' );
$check( 401 === $call( $site, $keys[ $main ] ), 'the key of the main site does not work on the second site' );
$check( 401 === $call( $main, $keys[ $site ] ), 'the key of the second site does not work on the main site' );
switch_to_blog( $site );
$secret_site = get_option( 'oryxseo_api_secret' );
$count_site  = count( oryxseo_api_keys() );
restore_current_blog();
$check( $secret_site && get_option( 'oryxseo_api_secret' ) !== $secret_site, 'each site has its own site key' );
$check( 1 === $count_site, 'each site has its own key list' );
switch_to_blog( $site );
oryxseo_api_set_enabled( false );
restore_current_blog();
$check( 404 === $call( $site, $keys[ $site ] ) && 200 === $call( $main, $keys[ $main ] ), 'the switch is per site: off on the second site, on on the main site' );

// Clean up the main site; the second site goes away.
foreach ( array_keys( oryxseo_api_keys() ) as $id ) {
	oryxseo_api_key_delete( $id, 1 );
}
oryxseo_api_set_enabled( false );
if ( is_int( $site ) ) {
	require_once ABSPATH . 'wp-admin/includes/ms.php';
	wpmu_delete_blog( $site, true );
}
WP_CLI::log( "multisite-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
