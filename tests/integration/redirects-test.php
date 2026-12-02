<?php
/**
 * Integration test for the redirect manager. Saves and restores the redirect options.
 * Run: tests/integration/run.sh (or: wp eval-file tests/integration/redirects-test.php).
 * The HTTP part: tests/integration/run.sh (it calls this file with the argument "http-setup" / "http-teardown").
 */

$mode    = $args[0] ?? 'unit';
$options = array( 'oryxseo_redirects', 'oryxseo_redirects_map', 'oryxseo_redirects_regex', 'oryxseo_redirect_hits', 'oryxseo_404_log' );
$fail    = 0;
$pass    = 0;
$check   = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	if ( $ok ) {
		++$pass;
	} else {
		++$fail;
		WP_CLI::warning( 'FAIL: ' . $name );
	}
};
$save_options = static function () use ( $options ) {
	$data = array();
	foreach ( $options as $o ) {
		$data[ $o ] = get_option( $o, null );
	}
	return $data;
};
$restore_options = static function ( $data ) {
	foreach ( $data as $o => $v ) {
		if ( null === $v ) {
			delete_option( $o );
		} else {
			update_option( $o, $v, in_array( $o, array( 'oryxseo_redirects_map', 'oryxseo_redirects_regex' ), true ) );
		}
	}
};

if ( 'http-teardown' === $mode ) {
	$restore_options( (array) get_option( 'oryxseo_test_backup', array() ) );
	delete_option( 'oryxseo_test_backup' );
	WP_CLI::success( 'Redirect options restored.' );
	return;
}

$original = $save_options();
if ( 'http-setup' === $mode ) {
	update_option( 'oryxseo_test_backup', $original, false ); // Each `wp` run is a new container: keep the backup in the database.
}
foreach ( $options as $o ) {
	delete_option( $o );
}
wp_set_current_user( 1 );

// Plain redirects and validation.
$r = oryxseo_redirect_save( array( 'source' => '/old-gates/', 'dest' => '/shop/garden-gates/', 'code' => 301 ) );
$check( ! is_wp_error( $r ), 'plain redirect saves' );
$check( isset( get_option( 'oryxseo_redirects_map' )['/old-gates'] ), 'map key is normalised (no trailing slash)' );
$check( is_array( oryxseo_redirect_match( '/OLD-GATES', '', false ) ), 'match is case-insensitive and ignores the trailing slash' );
$check( null === oryxseo_redirect_match( '/old-gates-x/', '', false ), 'no match for another path' );
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/old-gates', 'dest' => '/x/' ) ) ), 'duplicate source rejected' );
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/', 'dest' => '/x/' ) ) ), 'home page cannot be a source' );
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/a b', 'dest' => '/x/' ) ) ), 'space in source rejected' );

// Open-redirect attempts.
foreach ( array( '//evil.com', '//evil.com/x', 'https:evil.com', 'https://evil.com/', 'http://evil.com', '/\\evil.com', '\\\\evil.com', 'javascript:alert(1)', "/x\r\nLocation: http://evil.com", 'evil.com', '  //evil.com', "/\t/evil.com" ) as $bad ) {
	$res = oryxseo_redirect_save( array( 'source' => '/attempt-' . md5( $bad ), 'dest' => $bad, 'code' => 301 ) );
	$check( is_wp_error( $res ), 'destination rejected: ' . addcslashes( $bad, "\r\n\t" ) );
}
$check( '/x/' === oryxseo_redirect_clean_dest( home_url( '/x/' ) ), 'own absolute URL becomes a path' );
$s = oryxseo_settings();
oryxseo_save_settings( array_merge( $s, array( 'redirects' => array_merge( $s['redirects'], array( 'hosts' => array( 'partner.example.com' ) ) ) ) ) );
$check( 'https://partner.example.com/page/' === oryxseo_redirect_clean_dest( 'https://partner.example.com/page/' ), 'allowlisted host accepted' );
$check( is_wp_error( oryxseo_redirect_clean_dest( 'https://partner.example.com.evil.com/' ) ), 'look-alike host rejected' );
$check( is_wp_error( oryxseo_redirect_clean_dest( 'https://user@partner.example.com/' ) ), 'URL with user info rejected' );
oryxseo_save_settings( $s );
$check( is_wp_error( oryxseo_redirect_clean_dest( 'https://partner.example.com/page/' ) ), 'host rejected after removal from the allowlist' );

// 410 and query handling.
$check( ! is_wp_error( oryxseo_redirect_save( array( 'source' => '/gone-page/', 'code' => 410 ) ) ), '410 saves without a destination' );
$m = oryxseo_redirect_match( '/gone-page', '', false );
$check( $m && 410 === $m[1] && '' === $m[0], '410 matches' );
$check( ! is_wp_error( oryxseo_redirect_save( array( 'source' => '/pass-q/', 'dest' => '/contact/', 'query' => 'pass' ) ) ), 'pass redirect saves' );
$m = oryxseo_redirect_match( '/pass-q/', 'utm_source=x', false );
$check( $m && '/contact/?utm_source=x' === $m[0], 'query string passed on' );
$check( ! is_wp_error( oryxseo_redirect_save( array( 'source' => '/page/?id=4&b=2', 'dest' => '/faqs/' ) ) ), 'exact query redirect saves' );
$m = oryxseo_redirect_match( '/page/', 'b=2&id=4', false );
$check( $m && '/faqs/' === $m[0], 'exact query matches in any order' );
$check( null === oryxseo_redirect_match( '/page/', 'id=5', false ), 'other query does not match' );

// Loops and chains.
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/loop-a/', 'dest' => '/loop-a' ) ) ), 'self loop rejected' );
oryxseo_redirect_save( array( 'source' => '/chain-1/', 'dest' => '/chain-2/' ) );
$res = oryxseo_redirect_save( array( 'source' => '/chain-2/', 'dest' => '/chain-3/' ) );
$check( ! is_wp_error( $res ) && $res[1], 'chain saves with a warning' );
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/chain-3/', 'dest' => '/chain-1/' ) ) ), 'loop over three redirects rejected' );

// Regex.
$res = oryxseo_redirect_save( array( 'source' => '/old-blog/(\d+)/(.*)', 'dest' => '/blogs/$2', 'regex' => true ) );
$check( ! is_wp_error( $res ), 'regex saves' );
$m = oryxseo_redirect_match( '/old-blog/12/termites/', '', true );
$check( $m && '/blogs/termites/' === $m[0], 'regex substitution: ' . wp_json_encode( $m ) );
$check( null === oryxseo_redirect_match( '/old-blog/12/termites/', '', false ), 'regex only on 404' );
$check( null === oryxseo_redirect_match( '/x/old-blog/12/a', '', true ), 'regex is anchored' );
foreach ( array( '(a+)+$', '(.*)*', '(\w+)*x', '([a-z]+)+/', '(?R)', '/a~b', '/a(', str_repeat( 'a', 201 ), '(x|x?)+y', '(.*a){20}' ) as $bad ) {
	$check( is_wp_error( oryxseo_regex_compile( $bad ) ), 'bad regex rejected: ' . substr( $bad, 0, 30 ) );
}
oryxseo_redirect_save( array( 'source' => '/r/(.*)', 'dest' => '/$1', 'regex' => true ) );
$check( null === oryxseo_redirect_match( '//evil.com', '', true ) || '/' === oryxseo_redirect_match( '/r//evil.com', '', true )[0][0], 'substitution cannot make //host' );
$m = oryxseo_redirect_match( '/r//evil.com', '', true );
$check( null === $m, 'regex result //evil.com is dropped: ' . wp_json_encode( $m ) );
$check( str_starts_with( oryxseo_redirect_target( '/x' ), home_url() ), 'target uses the home URL' );

// Regex loop.
$check( is_wp_error( oryxseo_redirect_save( array( 'source' => '/self/.*', 'dest' => '/self/x', 'regex' => true ) ) ), 'regex that matches its own destination rejected' );

// CSV round trip.
$before = oryxseo_redirects();
$csv    = oryxseo_redirects_csv();
foreach ( $options as $o ) {
	delete_option( $o );
}
list( $added, $updated, $errors ) = oryxseo_redirects_import_csv( $csv );
$after = oryxseo_redirects();
$strip = static fn( $list ) => array_values( array_map( static fn( $r ) => array( $r['source'], $r['dest'], $r['code'], $r['regex'], $r['query'], $r['note'], $r['status'] ), $list ) );
$check( count( $before ) === $added && ! $errors && $strip( $before ) == $strip( $after ), "CSV round trip ({$added} rows, " . count( $errors ) . ' errors)' ); // phpcs:ignore Universal.Operators.StrictComparisons
list( $added2, $updated2 ) = oryxseo_redirects_import_csv( $csv );
$check( 0 === $added2 && count( $before ) === $updated2, 'second import updates, does not duplicate' );
list( , , $errors3 ) = oryxseo_redirects_import_csv( "source,destination\n/csv-evil/,//evil.com\n/csv-ok/,/contact/\n=cmd,/x/\n" );
$check( 1 === count( array_filter( $errors3, static fn( $e ) => str_contains( $e, 'Line 2' ) ) ), 'CSV import rejects an unsafe destination' );
oryxseo_redirect_save( array( 'source' => '/formula/', 'dest' => '/x/', 'note' => '=HYPERLINK("http://evil.com")' ) );
$check( str_contains( oryxseo_redirects_csv(), "'=HYPERLINK" ), 'CSV export protects formula cells' );

// 404 log cap and rate limit.
delete_option( 'oryxseo_404_log' );
for ( $i = 0; $i < 5; $i++ ) {
	delete_transient( 'oryxseo_404_rate_' . gmdate( 'YmdHi' ) );
}
$logged = 0;
for ( $i = 0; $i < 250; $i++ ) {
	if ( 0 === $i % 25 ) {
		delete_transient( 'oryxseo_404_rate_' . gmdate( 'YmdHi' ) ); // Simulate the next minute.
	}
	$logged += oryxseo_log_404( '/missing-' . $i . '/' ) ? 1 : 0;
}
$check( count( get_option( 'oryxseo_404_log' ) ) <= ORYXSEO_404_MAX, '404 log capped at ' . ORYXSEO_404_MAX . ' (has ' . count( get_option( 'oryxseo_404_log' ) ) . ')' );
delete_transient( 'oryxseo_404_rate_' . gmdate( 'YmdHi' ) );
$n = 0;
for ( $i = 0; $i < 50; $i++ ) {
	$n += oryxseo_log_404( '/burst-' . $i ) ? 1 : 0;
}
$check( ORYXSEO_404_PER_MINUTE === $n, '404 log rate limit (' . $n . ' of 50 logged in one minute)' );
delete_transient( 'oryxseo_404_rate_' . gmdate( 'YmdHi' ) );

if ( 'http-setup' === $mode ) {
	// Leave fixtures for integration.sh: plain, 410, regex, pass; and empty 404 log.
	foreach ( $options as $o ) {
		delete_option( $o );
	}
	oryxseo_redirect_save( array( 'source' => '/old-gates/', 'dest' => '/shop/garden-gates/', 'code' => 301 ) );
	oryxseo_redirect_save( array( 'source' => '/gone-page/', 'code' => 410 ) );
	oryxseo_redirect_save( array( 'source' => '/old-blog/(\d+)/(.*)', 'dest' => '/blogs/$2', 'regex' => true ) );
	oryxseo_redirect_save( array( 'source' => '/r/(.*)', 'dest' => '/$1', 'regex' => true ) );
	oryxseo_redirect_save( array( 'source' => '/pass-q/', 'dest' => '/contact/', 'query' => 'pass', 'code' => 302 ) );
} else {
	$restore_options( $original );
}
WP_CLI::log( "redirects-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
