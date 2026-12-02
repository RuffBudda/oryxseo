<?php
/**
 * Integration test of the data API: off by default, key lifecycle, each authentication failure, the scope of each
 * route (built from the route registry), rate limits, failed-login block, HTTPS rule, key in the query, no access
 * with a logged-in user, pagination, modified_after, date ranges, the answer of each route against its OpenAPI
 * schema, headers, the REST index, no secret in the database, no content and no drafts by default.
 * Makes temporary posts, terms, redirects, 404 entries and keys, and deletes them at the end. Leaves the data API in
 * the state that it found.
 * Run: tests/integration/run.sh (or: wp eval-file tests/integration/api-test.php). The HTTPS test needs a site that
 * is not "local" or "development" (run.sh makes sure of that).
 *
 * @package OryxSEO
 */

global $wpdb;
$fail  = 0;
$pass  = 0;
$check = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
	$ok ? ++$pass : ++$fail;
};
wp_set_current_user( 1 );
$was_on      = oryxseo_api_enabled();
$keys_before = get_option( 'oryxseo_api_keys', null );
$ip          = '203.0.113.7';
$_SERVER['REMOTE_ADDR'] = $ip;
$_SERVER['HTTPS']       = 'on';

$reset_server = static function () {
	$GLOBALS['wp_rest_server'] = null;
	return rest_get_server();
};
$own_routes = static function () {
	return array_values( array_filter( array_keys( rest_get_server()->get_routes() ), 'oryxseo_api_is_own_route' ) );
};
$clear_fails = static function ( $addr ) {
	delete_transient( 'oryxseo_api_fail_' . oryxseo_api_ip_hash( $addr ) );
};
$req = static function ( $path, $key = null, array $query = array(), $header = 'bearer' ) {
	$r = new WP_REST_Request( 'GET', '/' . ORYXSEO_API_NS . ( '/' === $path ? '' : $path ) );
	if ( null !== $key ) {
		if ( 'bearer' === $header ) {
			$r->set_header( 'Authorization', 'Bearer ' . $key );
		} else {
			$r->set_header( 'X-Api-Key', $key );
		}
	}
	$r->set_query_params( $query );
	$res = rest_do_request( $r );
	wp_set_current_user( 1 ); // The API runs with no user; the test goes on as the administrator.
	return $res;
};
$body = static function ( WP_REST_Response $res ) {
	return json_decode( (string) wp_json_encode( $res->get_data() ) );
};
$err_code = static function ( WP_REST_Response $res ) {
	$d = $res->get_data();
	return is_array( $d ) && isset( $d['error']['code'] ) ? $d['error']['code'] : '';
};
$make = static function ( $scopes, array $extra = array() ) {
	$r = oryxseo_api_key_create( array( 'name' => 'API test ' . wp_generate_password( 4, false ), 'scopes' => (array) $scopes ) + $extra, 1 );
	return is_wp_error( $r ) ? $r : $r[1];
};
$all_scopes = array_keys( oryxseo_api_scopes() );

/* ---- 1. Off by default ---- */
delete_option( 'oryxseo_api_enabled' );
$reset_server();
$check( ! oryxseo_api_enabled(), 'the data API is off by default' );
$check( array() === $own_routes(), 'while off, the namespace has no routes' );
$check( 404 === rest_do_request( new WP_REST_Request( 'GET', '/' . ORYXSEO_API_NS ) )->get_status(), 'while off, the namespace answers 404' );
oryxseo_api_set_enabled( true );
$reset_server();
$routes = oryxseo_api_routes();
$check( count( $own_routes() ) === count( $routes ), 'while on, each route of the registry is registered (' . count( $own_routes() ) . ')' );

/* ---- 2. The registry: each route has a scope ---- */
$scopes_ok = true;
foreach ( $routes as $path => $def ) {
	if ( ! isset( $def['scope'] ) || ( ORYXSEO_API_ANY_KEY !== $def['scope'] && ! in_array( $def['scope'], $all_scopes, true ) ) ) {
		$scopes_ok = false;
		$check( false, "route {$path} has a known scope" );
	}
}
$check( $scopes_ok, 'each route in the registry has a known scope' );
$any = array_keys(
	array_filter(
		$routes,
		static function ( $d ) {
			return ORYXSEO_API_ANY_KEY === ( $d['scope'] ?? '' );
		}
	)
);
$check( array( '/', '/openapi.json' ) === $any, 'only / and /openapi.json accept any key' );

/* ---- 3. Key lifecycle ---- */
$events_seen = array();
foreach ( array( 'oryxseo_api_key_created', 'oryxseo_api_key_changed', 'oryxseo_api_key_revoked', 'oryxseo_api_key_deleted', 'oryxseo_api_key_new_address', 'oryxseo_api_auth_failed_burst' ) as $hook ) {
	add_action(
		$hook,
		static function () use ( $hook, &$events_seen ) {
			$events_seen[] = array( $hook, func_get_args() );
		},
		10,
		3
	);
}
$created = oryxseo_api_key_create(
	array(
		'name'   => 'Lifecycle',
		'scopes' => array( 'seo:read' ),
	),
	1
);
$check( is_array( $created ) && 1 === preg_match( '/^oryxseo_[0-9a-f]{8}_[A-Za-z0-9_-]{43}$/', $created[1] ), 'key format oryxseo_<8 hex>_<43 base64url>' );
$key    = $created[1];
$parts  = oryxseo_api_parse_key( $key );
$kid    = $parts[0];
$secret = $parts[1];
$record = oryxseo_api_keys()[ $kid ];
$check( ! in_array( $key, $record, true ) && ! in_array( $secret, $record, true ) && hash_equals( $record['hash'], hash_hmac( 'sha256', $secret, oryxseo_api_site_key() ) ), 'the record stores the HMAC, not the secret' );
$check( ! array_key_exists( 'oryxseo_api_secret', wp_load_alloptions() ), 'the site key option is not autoloaded' );
$in_db = static function ( $needle ) use ( $wpdb ) {
	$like = '%' . $wpdb->esc_like( $needle ) . '%';
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s OR option_name LIKE %s", $like, $like ) )
		+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) )
		+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_value LIKE %s", $like ) );
};
$check( 0 === $in_db( $secret ), 'no secret in the database after creation (options, post meta, user meta)' );
$check( 200 === $req( '/', $key )->get_status(), 'a new key works (Authorization: Bearer)' );
$check( 200 === $req( '/', $key, array(), 'x-api-key' )->get_status(), 'a new key works (X-Api-Key)' );
$check( 0 === $in_db( $secret ), 'no secret in the database after requests' );
$root = $body( $req( '/', $key ) );
$check( array( 'seo:read' ) === $root->scopes && $kid === $root->key_id, 'the root names the scopes of the key' );
$listed = wp_list_pluck( (array) $root->routes, 'path' );
$check( in_array( '/seo/items', $listed, true ) && ! in_array( '/redirects', $listed, true ) && ! in_array( '/settings', $listed, true ), 'the root lists only the routes that the key can use' );

$upd = oryxseo_api_key_update(
	$kid,
	array(
		'name'   => 'Lifecycle renamed',
		'scopes' => array( 'seo:read', 'redirects:read' ),
		'ips'    => "203.0.113.0/24\n2001:db8::/32",
	),
	1
);
$check( ! is_wp_error( $upd ) && 'Lifecycle renamed' === $upd['name'] && hash_equals( $record['hash'], oryxseo_api_keys()[ $kid ]['hash'] ), 'edit changes the name and scopes, not the secret' );
$check( 200 === $req( '/redirects', $key )->get_status(), 'the new scope works after the edit' );
$check( is_wp_error( oryxseo_api_key_update( $kid, array( 'name' => 'x', 'scopes' => array( 'seo:read' ), 'ips' => 'not an ip' ), 1 ) ), 'edit refuses an address that is not valid' );
$check( is_wp_error( oryxseo_api_key_update( $kid, array( 'name' => 'x', 'scopes' => array( 'seo:read' ), 'expires' => '2001-01-01' ), 1 ) ), 'edit refuses an expiry date in the past' );
$check( is_wp_error( oryxseo_api_key_update( $kid, array( 'name' => '', 'scopes' => array( 'seo:read' ) ), 1 ) ), 'edit refuses an empty name' );
$check( is_wp_error( oryxseo_api_key_update( $kid, array( 'name' => 'x', 'scopes' => array( 'admin:write' ) ), 1 ) ), 'edit refuses an unknown scope' );

$rolled = oryxseo_api_key_roll( $kid, 1 );
$check( is_array( $rolled ) && 0 === strpos( $rolled[1], 'oryxseo_' . $kid . '_' ) && $rolled[1] !== $key, 'roll makes a new secret for the same key id' );
$check( 401 === $req( '/', $key )->get_status(), 'the old secret stops after a roll' );
$check( 200 === $req( '/', $rolled[1] )->get_status(), 'the new secret works after a roll' );
$check( 0 === $in_db( oryxseo_api_parse_key( $rolled[1] )[1] ), 'no secret in the database after a roll' );
$revoked = oryxseo_api_key_revoke( $kid, 1 );
$check( $revoked['revoked'] > 0 && 'revoked' === oryxseo_api_key_status( oryxseo_api_keys()[ $kid ] ), 'revoke keeps the key in the list with the date' );
$check( 401 === $req( '/', $rolled[1] )->get_status(), 'a revoked key stops' );
$check( is_wp_error( oryxseo_api_key_update( $kid, array( 'name' => 'x', 'scopes' => array( 'seo:read' ) ), 1 ) ) && is_wp_error( oryxseo_api_key_roll( $kid, 1 ) ), 'a revoked key cannot be edited or rolled' );
$check( true === oryxseo_api_key_delete( $kid, 1 ) && ! isset( oryxseo_api_keys()[ $kid ] ), 'delete removes the key' );
$hooks = wp_list_pluck( $events_seen, 0 );
$check( array( 'oryxseo_api_key_created', 'oryxseo_api_key_changed', 'oryxseo_api_key_changed', 'oryxseo_api_key_revoked', 'oryxseo_api_key_deleted' ) === array_values( array_diff( $hooks, array( 'oryxseo_api_key_new_address' ) ) ), 'the actions fire: created, changed (edited), changed (rolled), revoked, deleted' );
$check( in_array( 'oryxseo_api_key_new_address', $hooks, true ), 'the first use from an address fires oryxseo_api_key_new_address' );
$args_json = (string) wp_json_encode( $events_seen );
$check( ! str_contains( $args_json, $secret ) && ! str_contains( $args_json, $record['hash'] ) && ! str_contains( $args_json, oryxseo_api_parse_key( $rolled[1] )[1] ) && ! str_contains( $args_json, $ip ), 'the action arguments have no secret, no hash and no full address' );
$ev_json = (string) wp_json_encode( get_option( 'oryxseo_api_events' ) );
$check( str_contains( $ev_json, '"created"' ) && ! str_contains( $ev_json, $ip ) && ! str_contains( $ev_json, $secret ), 'the event list has the events, no address and no secret' );

/* ---- 4. Each authentication failure: 401 with the same body ---- */
$clear_fails( $ip );
$good    = $make( $all_scopes );
$gparts  = oryxseo_api_parse_key( $good );
$expired = $make( $all_scopes );
$keys    = oryxseo_api_keys();
$keys[ oryxseo_api_parse_key( $expired )[0] ]['expires'] = time() - 10;
oryxseo_api_keys_save( $keys );
$revk = $make( $all_scopes );
oryxseo_api_key_revoke( oryxseo_api_parse_key( $revk )[0], 1 );
$other_ip = $make( $all_scopes, array( 'ips' => '198.51.100.0/24' ) );
$failures = array(
	'no key'                  => null,
	'malformed key'           => 'hello',
	'unknown key id'          => 'oryxseo_00000000_' . $gparts[1],
	'wrong secret'            => 'oryxseo_' . $gparts[0] . '_' . str_repeat( 'A', 43 ),
	'revoked key'             => $revk,
	'expired key'             => $expired,
	'address not on the list' => $other_ip,
	'example key of the docs' => 'oryxseo_00000000_EXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLE0',
);
$bodies   = array();
foreach ( $failures as $name => $k ) {
	$res             = $req( '/seo/items', $k );
	$bodies[ $name ] = wp_json_encode( $res->get_data() );
	$check( 401 === $res->get_status() && 'invalid_key' === $err_code( $res ), "401 invalid_key: {$name}" );
}
$check( 1 === count( array_unique( $bodies ) ), 'each authentication failure has the same body' );
$clear_fails( $ip );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20';
$check( 401 === $req( '/', $other_ip )->get_status(), 'X-Forwarded-For does not count for the allowed addresses' );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
$proxy = static function () {
	return '198.51.100.21';
};
add_filter( 'oryxseo_api_client_ip', $proxy );
$check( 200 === $req( '/', $other_ip )->get_status(), 'the filter oryxseo_api_client_ip sets the client address' );
remove_filter( 'oryxseo_api_client_ip', $proxy );
$clear_fails( $ip );
$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
$check( 200 === $req( '/', $other_ip )->get_status(), 'a key with allowed addresses works from an allowed address' );
$_SERVER['REMOTE_ADDR'] = $ip;

/* ---- 5. Logged-in administrator without a key; no user while a key is used ---- */
wp_set_current_user( 1 );
$r = new WP_REST_Request( 'GET', '/' . ORYXSEO_API_NS . '/seo/items' );
$check( 401 === rest_do_request( $r )->get_status(), 'a logged-in administrator without a key gets 401' );
$user_in_callback = -1;
$spy              = static function ( $response ) use ( &$user_in_callback ) {
	$user_in_callback = get_current_user_id();
	return $response;
};
add_filter( 'rest_request_after_callbacks', $spy, 1 );
rest_do_request( ( static function () use ( $good ) {
	$r = new WP_REST_Request( 'GET', '/' . ORYXSEO_API_NS . '/settings' );
	$r->set_header( 'Authorization', 'Bearer ' . $good );
	return $r;
} )() );
remove_filter( 'rest_request_after_callbacks', $spy, 1 );
wp_set_current_user( 1 );
$check( 0 === $user_in_callback, 'a request with a key runs with no WordPress user (user ' . $user_in_callback . ')' );

/* ---- 6. Key in the query string ---- */
$res = $req( '/seo/items', $good, array( 'api_key' => $good ) );
$check( 400 === $res->get_status() && 'key_in_query' === $err_code( $res ) && isset( $res->get_headers()['X-RateLimit-Remaining'] ), 'a key in the query string gives 400 key_in_query, with the headers' );
$res = $req( '/seo/items', null, array( 'x' => $good ) );
$check( 400 === $res->get_status() && 'key_in_query' === $err_code( $res ), 'a key as the value of any query parameter gives 400' );

/* ---- 7. HTTPS ---- */
if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	$check( false, 'HTTPS test: the site must not be local or development (run.sh sets this)' );
} else {
	unset( $_SERVER['HTTPS'] );
	$res = $req( '/', $good );
	$check( 403 === $res->get_status() && 'https_required' === $err_code( $res ) && isset( $res->get_headers()['X-RateLimit-Limit'], $res->get_headers()['Cache-Control'] ), 'plain HTTP from another address gives 403 https_required, with the headers' );
	$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
	$_SERVER['HTTP_X_FORWARDED_FOR']   = '127.0.0.1';
	$check( 403 === $req( '/', $good )->get_status(), 'X-Forwarded-Proto and X-Forwarded-For are not trusted' );
	unset( $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
	foreach ( array( '127.0.0.1', '::1' ) as $local ) {
		$_SERVER['REMOTE_ADDR'] = $local;
		$check( 200 === $req( '/', $good )->get_status(), "plain HTTP from {$local} is allowed" );
	}
	$_SERVER['REMOTE_ADDR'] = $ip;
	$_SERVER['HTTPS']       = 'on';
}

/* ---- 8. Scope of each route (from the registry) ---- */
$pid_scope = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_title'  => 'API scope item',
	)
);
foreach ( $routes as $path => $def ) {
	$url = str_replace( '{id}', (string) $pid_scope, $path );
	if ( ORYXSEO_API_ANY_KEY === $def['scope'] ) {
		foreach ( $all_scopes as $sc ) {
			$k = $make( array( $sc ) );
			$check( 200 === $req( $url, $k )->get_status(), "{$path}: a key with only {$sc} can read it" );
		}
		continue;
	}
	$without = array_values( array_diff( $all_scopes, array( $def['scope'] ) ) );
	$k_no    = $make( $without );
	$k_yes   = $make( array( $def['scope'] ) );
	$res     = $req( $url, $k_no );
	$check( 403 === $res->get_status() && 'scope_required' === $err_code( $res ) && str_contains( (string) $res->get_data()['error']['message'], $def['scope'] ), "{$path}: 403 scope_required names {$def['scope']} for a key with " . implode( '+', $without ) );
	$check( 200 === $req( $url, $k_yes )->get_status(), "{$path}: 200 for a key with only {$def['scope']}" );
}

/* ---- 9. Rate limits and headers ---- */
$rl     = $make( $all_scopes );
$limits = static function () {
	return array(
		'minute' => 3,
		'day'    => 100,
	);
};
add_filter( 'oryxseo_api_rate_limits', $limits );
$seen = array();
for ( $i = 1; $i <= 4; $i++ ) {
	$res    = $req( '/', $rl );
	$seen[] = $res->get_status() . ':' . ( $res->get_headers()['X-RateLimit-Remaining'] ?? '-' );
}
$check( array( '200:2', '200:1', '200:0', '429:0' ) === $seen, 'per-minute limit: ' . implode( ' ', $seen ) );
$res = $req( '/', $rl );
$check( 429 === $res->get_status() && 'rate_limited' === $err_code( $res ) && (int) ( $res->get_headers()['Retry-After'] ?? 0 ) >= 1 && '3' === ( $res->get_headers()['X-RateLimit-Limit'] ?? '' ), '429 rate_limited with Retry-After and X-RateLimit-Limit' );
remove_filter( 'oryxseo_api_rate_limits', $limits );
$day = static function () {
	return array(
		'minute' => 100,
		'day'    => 2,
	);
};
add_filter( 'oryxseo_api_rate_limits', $day );
$rl2  = $make( $all_scopes );
$seen = array();
for ( $i = 1; $i <= 3; $i++ ) {
	$seen[] = $req( '/', $rl2 )->get_status();
}
$check( array( 200, 200, 429 ) === $seen, 'per-day limit: ' . implode( ' ', $seen ) );
remove_filter( 'oryxseo_api_rate_limits', $day );
$check( 120 === oryxseo_api_limits( oryxseo_api_keys()[ oryxseo_api_parse_key( $rl )[0] ] )[0], 'default limit: 120 a minute' );

$header_ok = true;
add_filter( 'oryxseo_api_rate_limits', $day );
$limited = $req( '/', $rl2 );
remove_filter( 'oryxseo_api_rate_limits', $day );
foreach ( array(
	'200' => $req( '/settings', $good ),
	'401' => $req( '/settings', 'oryxseo_00000000_' . str_repeat( 'B', 43 ) ),
	'403' => $req( '/settings', $make( array( 'seo:read' ) ) ),
	'404' => $req( '/seo/items/999999999', $good ),
	'429' => $limited,
) as $status => $res ) {
	$h  = $res->get_headers();
	$ok = (string) $res->get_status() === (string) $status && 'no-store' === ( $h['Cache-Control'] ?? '' ) && 'noindex' === ( $h['X-Robots-Tag'] ?? '' ) && 'nosniff' === ( $h['X-Content-Type-Options'] ?? '' ) && isset( $h['X-RateLimit-Limit'], $h['X-RateLimit-Remaining'] );
	$check( $ok, "headers of a {$status} answer: Cache-Control, X-Robots-Tag, X-Content-Type-Options, X-RateLimit-*" );
	$header_ok = $header_ok && $ok;
	if ( $status >= 400 ) {
		$d = $res->get_data();
		$check( isset( $d['error']['code'], $d['error']['message'], $d['error']['status'] ) && (int) $status === (int) $d['error']['status'] && 1 === count( $d ), "error format of a {$status} answer" );
	}
}
$clear_fails( $ip );

/* ---- 10. Failed-login block ---- */
$burst = '192.0.2.99';
$clear_fails( $burst );
$_SERVER['REMOTE_ADDR'] = $burst;
$events_seen            = array();
for ( $i = 1; $i <= ORYXSEO_API_FAIL_LIMIT; $i++ ) {
	$req( '/', 'oryxseo_00000000_' . str_repeat( 'C', 43 ) );
}
$res = $req( '/', $good );
$check( 429 === $res->get_status() && 'too_many_failures' === $err_code( $res ) && (int) ( $res->get_headers()['Retry-After'] ?? 0 ) > 500, '20 failures in 10 minutes block the address (also for a valid key) with 429 too_many_failures' );
$bursts = array_values(
	array_filter(
		$events_seen,
		static function ( $e ) {
			return 'oryxseo_api_auth_failed_burst' === $e[0];
		}
	)
);
$check( 1 === count( $bursts ) && '192.0.2.0/24' === $bursts[0][1][0], 'oryxseo_api_auth_failed_burst fires one time, with the shortened address' );
$_SERVER['REMOTE_ADDR'] = $ip;
$check( 200 === $req( '/', $good )->get_status(), 'another address is not blocked' );
$clear_fails( $burst );

/* ---- 11. Fixtures for the data routes ---- */
$cat  = wp_insert_term( 'API test category', 'category' );
$tid  = is_wp_error( $cat ) ? 0 : (int) $cat['term_id'];
$made = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$made[] = wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => "API test item {$i}",
			'post_content'  => '<!-- wp:paragraph --><p>SECRET-CONTENT-MARKER ' . $i . '</p><!-- /wp:paragraph -->',
			'post_category' => $tid ? array( $tid ) : array(),
		)
	);
}
update_post_meta( $made[0], 'oryxseo_focuskw', 'api test' );
update_post_meta( $made[0], 'oryxseo_title', 'Own title %%sep%% %%sitename%%' );
update_post_meta( $made[0], 'oryxseo_description', 'A description for the API test.' );
update_post_meta( $made[0], 'oryxseo_related', '[{"keyphrase":"rel one","synonyms":"a, b"}]' );
update_post_meta( $made[0], 'oryxseo_synonyms', 'x, y' );
update_post_meta( $made[0], 'oryxseo_cornerstone', true );
update_post_meta( $made[0], 'oryxseo_score', 80 );
update_post_meta( $made[0], 'oryxseo_readability', 30 );
update_post_meta( $made[0], 'oryxseo_score_version', ORYXSEO_SCORE_VERSION );
update_post_meta( $made[1], 'oryxseo_noindex', 'noindex' );
update_post_meta( $made[1], 'oryxseo_robots_adv', 'noarchive,nosnippet' );
update_post_meta( $made[1], 'oryxseo_canonical', 'https://example.com/other/' );
wp_update_post(
	array(
		'ID'           => $made[2],
		'post_content' => '<p><a href="' . get_permalink( $made[0] ) . '">link</a> <a href="https://example.org/">out</a></p>',
	)
);
oryxseo_index_post( $made[2] );
oryxseo_index_post( $made[0] );
if ( $tid ) {
	update_term_meta( $tid, 'oryxseo_title', 'Category SEO title' );
	update_term_meta( $tid, 'oryxseo_noindex', 'noindex' );
}
$draft    = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'API test draft',
	)
);
$private  = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'private',
		'post_title'  => 'API test private',
	)
);
$protected = wp_insert_post(
	array(
		'post_type'     => 'post',
		'post_status'   => 'publish',
		'post_title'    => 'API test protected',
		'post_password' => 'pw',
	)
);
$redirect = oryxseo_redirect_save(
	array(
		'source' => '/api-test-old/',
		'dest'   => '/api-test-new/',
		'code'   => 301,
		'note'   => 'API test',
	)
);
$gone     = oryxseo_redirect_save(
	array(
		'source' => '/api-test-gone/',
		'code'   => 410,
	)
);
$log_before = get_option( 'oryxseo_404_log', null );
$log        = is_array( $log_before ) ? $log_before : array();
$log['/api-test-recent/'] = array( 3, time() - 3 * DAY_IN_SECONDS, time() - DAY_IN_SECONDS );
$log['/api-test-old/x']   = array( 1, time() - 200 * DAY_IN_SECONDS, time() - 100 * DAY_IN_SECONDS );
update_option( 'oryxseo_404_log', $log, false );
$prev_links_built = get_option( 'oryxseo_links_built', null );
update_option( 'oryxseo_links_built', time(), false );
delete_transient( 'oryxseo_link_counts' );

/* ---- 12. Content, drafts, passwords ---- */
$all  = $body( $req( '/seo/items', $good, array( 'search' => 'API test', 'per_page' => 100 ) ) );
$ids  = array_map( 'intval', wp_list_pluck( (array) $all->data, 'id' ) );
$json = (string) wp_json_encode( $all );
$check( ! str_contains( $json, 'SECRET-CONTENT-MARKER' ), 'the items never contain the content' );
$check( ! in_array( $draft, $ids, true ) && ! in_array( $private, $ids, true ), 'drafts and private items are not in the list by default' );
$check( ! in_array( $protected, $ids, true ), 'password-protected items are never in the list' );
$check( 404 === $req( '/seo/items/' . $draft, $good )->get_status() && 404 === $req( '/seo/items/' . $protected, $good )->get_status(), 'a draft and a password-protected item give 404 by default' );
$with = array_map( 'intval', wp_list_pluck( (array) $body( $req( '/seo/items', $good, array( 'search' => 'API test', 'status' => 'draft,private' ) ) )->data, 'id' ) );
$check( in_array( $draft, $with, true ) && in_array( $private, $with, true ) && ! in_array( $made[0], $with, true ), 'status=draft,private gives drafts and private items' );
$check( 200 === $req( '/seo/items/' . $draft, $good, array( 'status' => 'draft' ) )->get_status(), 'a draft with status=draft gives 200' );
$check( 404 === $req( '/seo/items/' . $protected, $good, array( 'status' => 'publish,draft' ) )->get_status(), 'a password-protected item stays 404 with any status' );

/* ---- 13. Values and filters ---- */
$one = $body( $req( '/seo/items/' . $made[0], $good ) );
$check( 'api test' === $one->focus_keyphrase && 80 === $one->seo_score && 'good' === $one->seo_band && 'bad' === $one->readability_band && true === $one->cornerstone, 'item values: keyphrase, score, bands, cornerstone' );
$check( array( 'x', 'y' ) === $one->synonyms && 'rel one' === $one->related_keyphrases[0]->keyphrase && array( 'a', 'b' ) === $one->related_keyphrases[0]->synonyms, 'item values: synonyms and related keyphrases' );
$check( 'Own title %%sep%% %%sitename%%' === $one->seo_title && str_starts_with( $one->seo_title_rendered, 'Own title ' ) && ! str_contains( $one->seo_title_rendered, '%%' ), 'item values: stored and rendered SEO title' );
$check( ORYXSEO_SCORE_VERSION === $one->analysis->rules_version && false === $one->analysis->outdated, 'item detail: the analysis' );
$check( in_array( $made[2], array_map( 'intval', wp_list_pluck( (array) $one->links_in, 'id' ) ), true ), 'item detail: links in from the link index' );
$two = $body( $req( '/seo/items/' . $made[2], $good ) );
$check( in_array( $made[0], array_map( 'intval', wp_list_pluck( (array) $two->links_out, 'id' ) ), true ) && 1 === $two->links->outbound_external, 'item detail: links out and the outbound counts' );
$noi = $body( $req( '/seo/items/' . $made[1], $good ) );
$check( true === $noi->noindex && 'noindex' === $noi->noindex_setting && array( 'noarchive', 'nosnippet' ) === $noi->robots_advanced && false === $noi->in_sitemap && null === $noi->noindex_reason, 'item values: noindex, robots, sitemap' );
$f = static function ( array $q ) use ( $req, $good, $body ) {
	return array_map( 'intval', wp_list_pluck( (array) $body( $req( '/seo/items', $good, $q + array( 'search' => 'API test item' ) ) )->data, 'id' ) );
};
$check( array( $made[1] ) === $f( array( 'noindex' => 'true' ) ), 'filter noindex=true' );
$check( array( $made[0] ) === $f( array( 'cornerstone' => 'true' ) ), 'filter cornerstone=true' );
$check( array( $made[0] ) === $f( array( 'band' => 'good' ) ), 'filter band=good' );
$check( array( $made[0] ) === $f( array( 'readability_band' => 'bad' ) ), 'filter readability_band=bad' );
$check( array() === $f( array( 'type' => 'page' ) ), 'filter type=page' );
$check( 400 === $req( '/seo/items', $good, array( 'band' => 'great' ) )->get_status(), 'an unknown band gives 400' );

/* ---- 14. Pagination ---- */
$p1 = $req( '/seo/items', $good, array( 'search' => 'API test item', 'per_page' => 2 ) );
$b1 = $body( $p1 );
$check( 5 === $b1->meta->total && 3 === $b1->meta->total_pages && 2 === count( $b1->data ) && 1 === $b1->meta->page, 'pagination: total, total_pages, per_page' );
$link = (string) ( $p1->get_headers()['Link'] ?? '' );
$check( str_contains( $link, 'rel="next"' ) && str_contains( $link, 'page=2' ) && str_contains( $link, 'per_page=2' ), 'pagination: Link rel="next" keeps the parameters' );
$p3 = $req( '/seo/items', $good, array( 'search' => 'API test item', 'per_page' => 2, 'page' => 3 ) );
$check( 1 === count( $body( $p3 )->data ) && ! str_contains( (string) ( $p3->get_headers()['Link'] ?? '' ), 'rel="next"' ), 'pagination: the last page has no rel="next"' );
$ids_all = array_merge( wp_list_pluck( (array) $b1->data, 'id' ), wp_list_pluck( (array) $body( $req( '/seo/items', $good, array( 'search' => 'API test item', 'per_page' => 2, 'page' => 2 ) ) )->data, 'id' ), wp_list_pluck( (array) $body( $p3 )->data, 'id' ) );
$sorted  = $ids_all;
sort( $sorted );
$check( $sorted === $ids_all && 5 === count( array_unique( $ids_all ) ), 'pagination: stable sort by id, each item one time' );
$check( 400 === $req( '/seo/items', $good, array( 'per_page' => 201 ) )->get_status() && 400 === $req( '/seo/items', $good, array( 'per_page' => 0 ) )->get_status(), 'per_page above 200 or below 1 gives 400' );

/* ---- 15. modified_after ---- */
foreach ( $made as $id ) {
	$wpdb->update(
		$wpdb->posts,
		array(
			'post_modified_gmt' => '2020-01-01 00:00:00',
			'post_modified'     => '2020-01-01 00:00:00',
		),
		array( 'ID' => $id )
	);
	delete_post_meta( $id, '_oryxseo_modified' );
	clean_post_cache( $id );
}
$check( array() === $f( array( 'modified_after' => '2025-01-01T00:00:00Z' ) ), 'modified_after: no item changed after the time' );
update_post_meta( $made[3], 'oryxseo_description', 'Changed by the API test.' );
$check( array( $made[3] ) === $f( array( 'modified_after' => '2025-01-01T00:00:00Z' ) ), 'modified_after: a change of an SEO field counts' );
$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( 'ID' => $made[4] ) );
clean_post_cache( $made[4] );
$check( array( $made[3], $made[4] ) === $f( array( 'modified_after' => '2025-01-01T00:00:00Z' ) ), 'modified_after: a change of the item counts' );
$check( 400 === $req( '/seo/items', $good, array( 'modified_after' => '2025-01-01' ) )->get_status() && 400 === $req( '/seo/items', $good, array( 'modified_after' => '2025-01-01T00:00:00+01:00' ) )->get_status(), 'modified_after must be UTC with Z' );
$red = $body( $req( '/redirects', $good, array( 'modified_after' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 ) ) ) );
$check( in_array( '/api-test-old/', wp_list_pluck( (array) $red->data, 'source' ), true ), 'modified_after on /redirects' );
$red_none = $body( $req( '/redirects', $good, array( 'modified_after' => gmdate( 'Y-m-d\TH:i:s\Z', time() + 3600 ) ) ) );
$check( 0 === $red_none->meta->total, 'modified_after in the future gives an empty list' );
if ( $tid ) {
	$terms = $body( $req( '/seo/terms', $good, array( 'modified_after' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 ), 'search' => 'API test' ) ) );
	$check( array( $tid ) === array_map( 'intval', wp_list_pluck( (array) $terms->data, 'id' ) ) && 'Category SEO title' === $terms->data[0]->seo_title && true === $terms->data[0]->noindex, 'modified_after and values on /seo/terms' );
}

/* ---- 16. Date ranges ---- */
$nf = $body( $req( '/not-found', $good ) );
$paths = wp_list_pluck( (array) $nf->data, 'path' );
$check( in_array( '/api-test-recent/', $paths, true ) && ! in_array( '/api-test-old/x', $paths, true ), 'the 404 log: default range is the last 30 days' );
$today = wp_date( 'Y-m-d' );
$check( $today === $nf->meta->to && wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) === $nf->meta->from, 'the default range: from 29 days before today to today' );
$wide = $body( $req( '/not-found', $good, array( 'from' => wp_date( 'Y-m-d', time() - 399 * DAY_IN_SECONDS ) ) ) );
$check( in_array( '/api-test-old/x', wp_list_pluck( (array) $wide->data, 'path' ), true ), 'a range of 400 days is allowed' );
$res = $req( '/not-found', $good, array( 'from' => wp_date( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) );
$check( 400 === $res->get_status() && 'invalid_date_range' === $err_code( $res ), 'a range of 401 days gives 400 invalid_date_range' );
$res = $req( '/not-found', $good, array( 'from' => '2026-05-02', 'to' => '2026-05-01' ) );
$check( 400 === $res->get_status() && 'invalid_date_range' === $err_code( $res ), '"from" after "to" gives 400 invalid_date_range' );
$check( 'invalid_parameter' === $err_code( $req( '/not-found', $good, array( 'from' => '2026-02-30' ) ) ) && 'invalid_parameter' === $err_code( $req( '/not-found', $good, array( 'to' => '02/05/2026' ) ) ), 'a date that is not valid gives 400 invalid_parameter' );

/* ---- 17. Each answer against its OpenAPI schema ---- */
$doc     = json_decode( oryxseo_api_openapi_json() );
$schemas = $doc->components->schemas;
$validate = static function ( $value, $schema, $path, array &$errors ) use ( &$validate, $schemas ) {
	if ( isset( $schema->{'$ref'} ) ) {
		$name = substr( $schema->{'$ref'}, strlen( '#/components/schemas/' ) );
		$validate( $value, $schemas->$name, $path, $errors );
		return;
	}
	if ( isset( $schema->anyOf ) ) {
		foreach ( $schema->anyOf as $branch ) {
			$branch_errors = array();
			$validate( $value, $branch, $path, $branch_errors );
			if ( ! $branch_errors ) {
				return;
			}
		}
		$errors[] = "{$path}: matches no branch of anyOf";
		return;
	}
	if ( isset( $schema->type ) ) {
		$types = (array) $schema->type;
		$ok    = false;
		foreach ( $types as $t ) {
			$ok = $ok || ( 'null' === $t && null === $value ) || ( 'string' === $t && is_string( $value ) ) || ( 'integer' === $t && is_int( $value ) )
				|| ( 'number' === $t && ( is_int( $value ) || is_float( $value ) ) ) || ( 'boolean' === $t && is_bool( $value ) )
				|| ( 'array' === $t && is_array( $value ) ) || ( 'object' === $t && is_object( $value ) );
		}
		if ( ! $ok ) {
			$errors[] = "{$path}: type " . implode( '|', $types ) . ', got ' . gettype( $value );
			return;
		}
	}
	if ( isset( $schema->enum ) && ! in_array( $value, $schema->enum, true ) ) {
		$errors[] = "{$path}: not in enum";
	}
	if ( is_string( $value ) && 'date-time' === ( $schema->format ?? '' ) && ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value ) ) {
		$errors[] = "{$path}: not ISO 8601 UTC with Z: {$value}";
	}
	if ( is_int( $value ) && ( ( isset( $schema->minimum ) && $value < $schema->minimum ) || ( isset( $schema->maximum ) && $value > $schema->maximum ) ) ) {
		$errors[] = "{$path}: out of range";
	}
	if ( is_array( $value ) && isset( $schema->items ) ) {
		foreach ( $value as $i => $v ) {
			$validate( $v, $schema->items, "{$path}[{$i}]", $errors );
		}
	}
	if ( is_object( $value ) && ( isset( $schema->properties ) || isset( $schema->additionalProperties ) ) ) {
		foreach ( (array) ( $schema->required ?? array() ) as $req_name ) {
			if ( ! property_exists( $value, $req_name ) ) {
				$errors[] = "{$path}.{$req_name}: missing";
			}
		}
		foreach ( get_object_vars( $value ) as $k => $v ) {
			if ( isset( $schema->properties->$k ) ) {
				$validate( $v, $schema->properties->$k, "{$path}.{$k}", $errors );
			} elseif ( isset( $schema->additionalProperties ) && is_object( $schema->additionalProperties ) ) {
				$validate( $v, $schema->additionalProperties, "{$path}.{$k}", $errors );
			} else {
				$errors[] = "{$path}.{$k}: not in the schema";
			}
		}
	}
};
foreach ( $doc->paths as $path => $item ) {
	$url    = str_replace( '{id}', (string) $made[0], $path );
	$res    = $req( $url, $good );
	$schema = $item->get->responses->{'200'}->content->{'application/json'}->schema;
	$errors = array();
	$validate( $body( $res ), $schema, $path, $errors );
	$check( 200 === $res->get_status() && ! $errors, "{$path} matches its OpenAPI schema" . ( $errors ? ': ' . implode( '; ', array_slice( $errors, 0, 5 ) ) : '' ) );
}
foreach ( $schemas as $name => $schema ) {
	foreach ( (array) ( $schema->examples ?? array() ) as $ex ) {
		$errors = array();
		$validate( $ex, $schema, "example of {$name}", $errors );
		$check( ! $errors, "the example of {$name} matches its schema" . ( $errors ? ': ' . implode( '; ', array_slice( $errors, 0, 5 ) ) : '' ) );
	}
}
foreach ( array( 'invalid' => $req( '/', 'x' ), 'scope' => $req( '/settings', $make( array( 'seo:read' ) ) ) ) as $what => $res ) {
	$errors = array();
	$validate( $body( $res ), $schemas->Error, 'Error', $errors );
	$check( ! $errors, "the {$what} error matches the Error schema" );
}
$check( oryxseo_api_openapi() === $req( '/openapi.json', $good )->get_data(), '/openapi.json gives the generated document' );
$check( 1 === preg_match( '/^\{\n {2}"openapi": "3\.1\.0",/', oryxseo_api_openapi_json() ) && ! str_contains( oryxseo_api_openapi_json(), home_url() ), 'the document is pretty JSON and has no site address' );

/* ---- 18. REST index ---- */
$index = rest_do_request( new WP_REST_Request( 'GET', '/' ) )->get_data();
$check( ! in_array( ORYXSEO_API_NS, (array) $index['namespaces'], true ), 'the REST index does not list the namespace' );
$check( ! array_filter( array_keys( (array) $index['routes'] ), 'oryxseo_api_is_own_route' ), 'the REST index does not list the routes' );
$res = $req( '/', null );
$check( 401 === $res->get_status() && ! isset( $res->get_data()['routes'] ), 'the namespace address without a key gives 401, not the route list' );
$clear_fails( $ip );

/* ---- Clean up ---- */
$deleted = array_merge( $made, array( $draft, $private, $protected, $pid_scope ) );
foreach ( $deleted as $id ) {
	wp_delete_post( $id, true );
}
// The 410 suggestions that the deletion made.
oryxseo_redirect_delete(
	array_keys(
		array_filter(
			oryxseo_redirects(),
			static function ( $r ) use ( $deleted ) {
				return in_array( (int) $r['post'], $deleted, true );
			}
		)
	)
);
if ( $tid ) {
	wp_delete_term( $tid, 'category' );
}
$orphan_meta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL AND m.meta_key = '_oryxseo_modified'" )
	+ (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} m LEFT JOIN {$wpdb->terms} t ON t.term_id = m.term_id WHERE t.term_id IS NULL AND m.meta_key = '_oryxseo_modified'" );
$check( 0 === $orphan_meta, 'deleting posts and terms leaves no change-time meta behind' );
oryxseo_redirect_delete( array_filter( array( is_array( $redirect ) ? $redirect[0]['id'] : 0, is_array( $gone ) ? $gone[0]['id'] : 0 ) ) );
if ( null === $log_before ) {
	delete_option( 'oryxseo_404_log' );
} else {
	update_option( 'oryxseo_404_log', $log_before, false );
}
if ( null === $prev_links_built ) {
	delete_option( 'oryxseo_links_built' );
} else {
	update_option( 'oryxseo_links_built', $prev_links_built, false );
}
delete_transient( 'oryxseo_link_counts' );
foreach ( array_keys( oryxseo_api_keys() ) as $id ) {
	delete_transient( 'oryxseo_api_rl_' . $id );
}
if ( null === $keys_before ) {
	delete_option( 'oryxseo_api_keys' );
} else {
	update_option( 'oryxseo_api_keys', $keys_before, false );
}
oryxseo_api_set_enabled( $was_on );
WP_CLI::log( "api-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
