<?php
/**
 * Redirect manager and 404 log (the screen is in redirects-admin.php).
 *
 * Storage (options):
 *   oryxseo_redirects        all records (not autoloaded)
 *   oryxseo_redirects_map    active plain redirects, normalised source => [destination, code, query mode, id] (autoloaded)
 *   oryxseo_redirects_regex  active regex redirects, [compiled pattern, destination, code, query mode, id] (autoloaded)
 *   oryxseo_redirect_hits    id => [hits, last hit] (not autoloaded)
 *   oryxseo_404_log          path => [hits, first, last], at most ORYXSEO_404_MAX paths (not autoloaded)
 *
 * Rules:
 *   - Destinations are paths on this site ("/about/"), or an absolute URL on a host that an administrator put on the
 *     allowlist (SEO → Settings → Advanced). Nothing in a request can change the host of a redirect.
 *   - Plain sources: one array lookup per front-end request. Regex sources: tested only when the request is a 404.
 *   - Regex: opt-in, at most ORYXSEO_REGEX_MAX characters, anchored (^…$), case-insensitive, tested at save time for
 *     errors and for slow (catastrophic) patterns, and run with a low backtrack limit.
 *   - 301, 302, 307 redirect. 410 (gone) and 451 (unavailable for legal reasons) show the 404 page with that status.
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_REDIRECT_CODES = array( 301, 302, 307, 410, 451 );
const ORYXSEO_REGEX_MAX      = 200;
const ORYXSEO_REGEX_COUNT    = 100;
const ORYXSEO_REDIRECT_MAX   = 5000;
const ORYXSEO_404_MAX        = 200;
const ORYXSEO_404_PER_MINUTE = 30;
const ORYXSEO_PATH_MAX       = 2000;

/** All redirect records, id => record. */
function oryxseo_redirects() {
	$all = get_option( 'oryxseo_redirects', array() );
	return is_array( $all ) ? $all : array();
}

/** Run a change on the records under a database lock, then rebuild the lookup options. */
function oryxseo_redirects_update( callable $change ) {
	global $wpdb;
	$lock = 'oryxseo_redirects_' . md5( DB_NAME . $wpdb->options );
	if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, no table.
		return new WP_Error( 'locked', __( 'Another change to the redirects is in progress. Try again.', 'oryxseo' ) );
	}
	try {
		$records = oryxseo_redirects();
		$result  = $change( $records );
		update_option( 'oryxseo_redirects', $records, false );
		oryxseo_redirects_rebuild( $records );
		return $result;
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, no table.
	}
}

/** Write the two compact lookup options from the records. */
function oryxseo_redirects_rebuild( array $records ) {
	$map   = array();
	$regex = array();
	foreach ( $records as $r ) {
		if ( 'active' !== ( $r['status'] ?? '' ) ) {
			continue;
		}
		if ( ! empty( $r['regex'] ) ) {
			$compiled = oryxseo_regex_compile( $r['source'] );
			if ( ! is_wp_error( $compiled ) ) {
				$regex[] = array( $compiled, $r['dest'], (int) $r['code'], $r['query'], (int) $r['id'] );
			}
		} else {
			$map[ oryxseo_redirect_key( $r['source'] ) ] = array( $r['dest'], (int) $r['code'], $r['query'], (int) $r['id'] );
		}
	}
	update_option( 'oryxseo_redirects_map', $map, true );
	update_option( 'oryxseo_redirects_regex', $regex, true );
}

/* ------------------------------------------------------------------ */
/* Normalising and validating                                          */
/* ------------------------------------------------------------------ */

/** Lookup key of a plain source: decoded, lower case, no trailing slash, sorted query (only for "exact"). */
function oryxseo_redirect_key( $source ) {
	$parts = explode( '?', (string) $source, 2 );
	$path  = mb_strtolower( rawurldecode( $parts[0] ) );
	$path  = '/' . trim( preg_replace( '#/+#', '/', $path ), '/' );
	if ( isset( $parts[1] ) && '' !== $parts[1] ) {
		parse_str( $parts[1], $q );
		ksort( $q );
		return $path . '?' . http_build_query( $q );
	}
	return $path;
}

/** No control characters, no backslash, no white space. */
function oryxseo_path_chars_ok( $s ) {
	return ! preg_match( '/[\x00-\x20\x7f\\\\]/', (string) $s );
}

/**
 * A plain source: a path on this site, optionally with a query string. An absolute URL of this site is reduced to
 * its path. Returns the cleaned source or WP_Error.
 */
function oryxseo_redirect_clean_source( $source ) {
	$source = trim( (string) $source );
	if ( preg_match( '#^https?://#i', $source ) ) {
		$host = strtolower( (string) wp_parse_url( $source, PHP_URL_HOST ) );
		if ( $host !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'source', __( 'The source must be a path on this site, for example /old-page/.', 'oryxseo' ) );
		}
		$query  = (string) wp_parse_url( $source, PHP_URL_QUERY );
		$source = (string) wp_parse_url( $source, PHP_URL_PATH ) . ( '' !== $query ? '?' . $query : '' );
	}
	$source = preg_replace( '/#.*$/', '', $source );
	if ( '' === $source || '/' !== $source[0] ) {
		$source = '/' . $source;
	}
	if ( str_starts_with( $source, '//' ) || ! oryxseo_path_chars_ok( $source ) || strlen( $source ) > ORYXSEO_PATH_MAX ) {
		return new WP_Error( 'source', __( 'The source must be a path that starts with one "/", without spaces or backslashes.', 'oryxseo' ) );
	}
	if ( '/' === oryxseo_redirect_key( $source ) ) {
		return new WP_Error( 'source', __( 'The home page cannot be the source of a redirect.', 'oryxseo' ) );
	}
	return $source;
}

/**
 * A destination: a path on this site, or an absolute URL whose host is on the allowlist. The same check runs at save
 * time and, for regex substitutions, again for each request. Returns the cleaned destination or WP_Error.
 */
function oryxseo_redirect_clean_dest( $dest, $code = 301, $allow_vars = false ) {
	$dest = trim( (string) $dest );
	if ( in_array( (int) $code, array( 410, 451 ), true ) ) {
		return '';
	}
	if ( '' === $dest ) {
		return new WP_Error( 'dest', __( 'Enter a destination, or use the type 410.', 'oryxseo' ) );
	}
	if ( strlen( $dest ) > ORYXSEO_PATH_MAX || ! oryxseo_path_chars_ok( $dest ) ) {
		return new WP_Error( 'dest', __( 'The destination cannot have spaces, backslashes or control characters.', 'oryxseo' ) );
	}
	$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( preg_match( '#^https?://#i', $dest ) ) {
		$p    = wp_parse_url( $dest );
		$host = strtolower( (string) ( $p['host'] ?? '' ) );
		if ( '' === $host || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return new WP_Error( 'dest', __( 'The destination URL is not valid.', 'oryxseo' ) );
		}
		if ( $host === $home_host || 'www.' . $host === $home_host || $host === 'www.' . $home_host ) {
			$dest = ( $p['path'] ?? '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' ) . ( isset( $p['fragment'] ) ? '#' . $p['fragment'] : '' );
		} elseif ( ! in_array( $host, oryxseo_redirect_hosts(), true ) ) {
			return new WP_Error( 'dest', __( 'Redirects can only go to a path on this site (for example /about/). An administrator can allow another host in SEO → Settings → Advanced.', 'oryxseo' ) );
		} elseif ( $allow_vars && preg_match( '/\$\d/', $dest ) ) {
			return new WP_Error( 'dest', __( 'A destination on another host cannot use $1 … $9.', 'oryxseo' ) );
		} else {
			return esc_url_raw( $dest, array( 'http', 'https' ) );
		}
	}
	if ( '/' !== ( $dest[0] ?? '' ) || str_starts_with( $dest, '//' ) ) {
		return new WP_Error( 'dest', __( 'The destination must start with one "/" (a path on this site) or with https:// (an allowed host).', 'oryxseo' ) );
	}
	if ( ! $allow_vars && preg_match( '/\$\d/', $dest ) ) {
		return new WP_Error( 'dest', __( '$1 … $9 work only with a regex source.', 'oryxseo' ) );
	}
	return $dest;
}

/** Hosts that an administrator allowed as redirect destinations. */
function oryxseo_redirect_hosts() {
	return array_map( 'strtolower', (array) oryxseo_setting( 'redirects.hosts', array() ) );
}

/**
 * Compile a regex source into a safe pattern: anchored, case-insensitive, UTF-8, "~" as delimiter (so "~" is not
 * allowed in the source). Rejects recursion and callouts, nested quantifiers, compile errors and slow patterns.
 */
function oryxseo_regex_compile( $source ) {
	$source = trim( (string) $source );
	$source = preg_replace( '/^\^|(?<!\\\\)\$$/', '', $source );
	if ( '' === $source || strlen( $source ) > ORYXSEO_REGEX_MAX ) {
		return new WP_Error( 'regex', sprintf( /* translators: %d: maximum number of characters. */ __( 'A regex source must have 1 to %d characters.', 'oryxseo' ), ORYXSEO_REGEX_MAX ) );
	}
	if ( str_contains( $source, '~' ) || preg_match( '/[\x00-\x1f\x7f]/', $source ) ) {
		return new WP_Error( 'regex', __( 'A regex source cannot contain "~" or control characters.', 'oryxseo' ) );
	}
	if ( preg_match( '/\(\?(?:R|C|\d|&|P>|\+|-\d|\|)/', $source ) ) {
		return new WP_Error( 'regex', __( 'Recursion, callouts and branch resets are not allowed in a regex source.', 'oryxseo' ) );
	}
	// Nested quantifiers like (a+)+ or (.*)* can take a very long time on some URLs.
	if ( preg_match( '/\((?:[^()\\\\]|\\\\.)*[+*?}](?:[?+])?\)[+*{]/', $source ) ) {
		return new WP_Error( 'regex', __( 'The regex has a repeated group that contains a repeat, for example (a+)+. Such a pattern can be very slow. Write it without the outer repeat.', 'oryxseo' ) );
	}
	$pattern = '~^(?:' . $source . ')$~iu';
	$ok      = oryxseo_regex_run( $pattern, '/' );
	if ( null === $ok ) {
		return new WP_Error( 'regex', __( 'The regex is not valid.', 'oryxseo' ) );
	}
	// Long subjects made of the characters of the pattern itself, with a last character that does not match.
	$probes = array( str_repeat( 'a', 3000 ) . '!', str_repeat( '/a', 1000 ) . '!', str_repeat( 'a-', 1000 ) . '/', str_repeat( '1', 3000 ) . 'x' );
	preg_match_all( '/[a-z0-9\/\-._]/i', $source, $chars );
	$chars = array_slice( array_unique( $chars[0] ), 0, 12 );
	foreach ( $chars as $c ) {
		$probes[] = str_repeat( $c, 2500 ) . "\x01";
		$probes[] = str_repeat( $c, 2500 ) . implode( '', $chars ) . "\x01"; // With every literal: PCRE cannot skip the work.
	}
	foreach ( $probes as $probe ) {
		if ( null === oryxseo_regex_run( $pattern, $probe ) ) {
			return new WP_Error( 'regex', __( 'The regex is too slow on long URLs (catastrophic backtracking). Make it simpler.', 'oryxseo' ) );
		}
	}
	return $pattern;
}

/**
 * preg_match with a low backtrack limit. Returns the matches (array, empty when no match) or null on an error
 * (invalid pattern, limit reached). Never shows a PHP warning.
 */
function oryxseo_regex_run( $pattern, $subject ) {
	$old_limit = ini_get( 'pcre.backtrack_limit' );
	$old_jit   = ini_get( 'pcre.jit' );
	ini_set( 'pcre.backtrack_limit', '20000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- a low backtrack limit for the regex redirects; restored below.
	ini_set( 'pcre.jit', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- JIT ignores the backtrack limit; restored below.
	set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- an invalid pattern must not print a warning; restored below.
		static function () {
			return true;
		}
	);
	$m  = array();
	$ok = preg_match( $pattern, (string) $subject, $m );
	restore_error_handler();
	ini_set( 'pcre.backtrack_limit', (string) $old_limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- restores the value.
	ini_set( 'pcre.jit', (string) $old_jit ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- restores the value.
	if ( false === $ok || PREG_NO_ERROR !== preg_last_error() ) {
		return null;
	}
	return $ok ? $m : array();
}

/**
 * Validate and save one redirect. $in: source, dest, code, regex (bool), query (ignore|pass|exact), note, status, auto,
 * post, id (to update). Returns [record, warnings] or WP_Error.
 */
function oryxseo_redirect_save( array $in ) {
	$code  = (int) ( $in['code'] ?? 301 );
	$regex = ! empty( $in['regex'] );
	if ( ! in_array( $code, ORYXSEO_REDIRECT_CODES, true ) ) {
		return new WP_Error( 'code', __( 'Unknown redirect type.', 'oryxseo' ) );
	}
	$query    = in_array( $in['query'] ?? '', array( 'ignore', 'pass', 'exact' ), true ) ? $in['query'] : 'ignore';
	$compiled = null;
	if ( $regex ) {
		$source   = trim( (string) ( $in['source'] ?? '' ) );
		$compiled = oryxseo_regex_compile( $source );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$query = 'exact' === $query ? 'ignore' : $query;
	} else {
		$source = oryxseo_redirect_clean_source( $in['source'] ?? '' );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$query = str_contains( $source, '?' ) ? 'exact' : ( 'exact' === $query ? 'ignore' : $query );
	}
	$dest = oryxseo_redirect_clean_dest( $in['dest'] ?? '', $code, $regex );
	if ( is_wp_error( $dest ) ) {
		return $dest;
	}
	$status = in_array( $in['status'] ?? 'active', array( 'active', 'suggested', 'off' ), true ) ? ( $in['status'] ?? 'active' ) : 'active';
	$note   = mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 200 );
	$auto   = in_array( $in['auto'] ?? '', array( 'slug', 'trash', 'import', '404' ), true ) ? $in['auto'] : '';

	$result = oryxseo_redirects_update( static function ( array &$records ) use ( $in, $source, $dest, $code, $regex, $query, $status, $note, $auto, $compiled ) {
		$id = (int) ( $in['id'] ?? 0 );
		if ( $id && ! isset( $records[ $id ] ) ) {
			return new WP_Error( 'id', __( 'This redirect does not exist any more.', 'oryxseo' ) );
		}
		// One record per source.
		foreach ( $records as $other ) {
			if ( (int) $other['id'] !== $id && (bool) $other['regex'] === $regex
				&& ( $regex ? $other['source'] === $source : oryxseo_redirect_key( $other['source'] ) === oryxseo_redirect_key( $source ) ) ) {
				return new WP_Error( 'duplicate', sprintf( /* translators: %s: the source of a redirect. */ __( 'A redirect with this source already exists (%s). Edit that one.', 'oryxseo' ), $other['source'] ) );
			}
		}
		if ( ! $id && count( $records ) >= ORYXSEO_REDIRECT_MAX ) {
			return new WP_Error( 'max', sprintf( /* translators: %d: maximum number of redirects. */ __( 'The maximum of %d redirects is reached.', 'oryxseo' ), ORYXSEO_REDIRECT_MAX ) );
		}
		if ( $regex && ! $id && count( array_filter( $records, static fn( $r ) => ! empty( $r['regex'] ) ) ) >= ORYXSEO_REGEX_COUNT ) {
			return new WP_Error( 'max', sprintf( /* translators: %d: maximum number of regex redirects. */ __( 'The maximum of %d regex redirects is reached.', 'oryxseo' ), ORYXSEO_REGEX_COUNT ) );
		}
		$warnings = array();
		if ( '' !== $dest && '/' === $dest[0] && 'active' === $status ) {
			$check = oryxseo_redirect_chain( $records, $id, $regex ? null : $source, $dest, $regex ? $compiled : null );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			$warnings = $check;
		}
		if ( ! $id ) {
			$id = $records ? max( array_map( 'intval', array_keys( $records ) ) ) + 1 : 1;
		}
		$records[ $id ] = array(
			'id'       => $id,
			'source'   => $source,
			'regex'    => $regex,
			'dest'     => $dest,
			'code'     => $code,
			'query'    => $query,
			'note'     => $note,
			'status'   => $status,
			'auto'     => $auto,
			'post'     => absint( $in['post'] ?? ( $records[ $id ]['post'] ?? 0 ) ),
			'created'  => (int) ( $records[ $id ]['created'] ?? time() ),
			'modified' => time(),
		);
		return array( $records[ $id ], $warnings );
	} );
	if ( is_array( $result ) ) {
		/**
		 * Fires after a redirect was added or changed (for an activity log, for example).
		 *
		 * @param array $record   The redirect: id, source, regex, dest, code, query, note, status, auto, post, created.
		 * @param array $warnings Chain warnings.
		 */
		do_action( 'oryxseo_redirect_saved', $result[0], $result[1] );
	}
	return $result;
}

/**
 * Loop and chain check for a destination path. Returns a list of warnings (chain) or WP_Error (loop).
 * $source: plain source (null for regex). $compiled: the regex pattern (null for plain).
 */
function oryxseo_redirect_chain( array $records, $self_id, $source, $dest, $compiled ) {
	$map = array();
	foreach ( $records as $r ) {
		if ( (int) $r['id'] !== (int) $self_id && empty( $r['regex'] ) && 'active' === $r['status'] && '' !== $r['dest'] && '/' === $r['dest'][0] ) {
			$map[ oryxseo_redirect_key( $r['source'] ) ] = $r['dest'];
		}
	}
	$dest_key = oryxseo_redirect_key( strtok( $dest, '#' ) );
	if ( null !== $compiled ) {
		$path = rawurldecode( (string) wp_parse_url( $dest, PHP_URL_PATH ) );
		if ( ! preg_match( '/\$\d/', $dest ) && oryxseo_regex_run( $compiled, $path ) ) {
			return new WP_Error( 'loop', __( 'Loop: the destination matches the regex source itself.', 'oryxseo' ) );
		}
		return array();
	}
	$src_key = oryxseo_redirect_key( $source );
	$src_path = strtok( $src_key, '?' );
	if ( $dest_key === $src_key || strtok( $dest_key, '?' ) === $src_path ) {
		return new WP_Error( 'loop', __( 'Loop: the destination is the same as the source.', 'oryxseo' ) );
	}
	$warnings = array();
	$seen     = array( $src_path => true );
	$hop      = $dest_key;
	$chain    = array( $dest );
	for ( $i = 0; $i < 10 && isset( $map[ $hop ] ); $i++ ) {
		$next     = $map[ $hop ];
		$chain[]  = $next;
		$next_key = oryxseo_redirect_key( strtok( $next, '#' ) );
		if ( isset( $seen[ strtok( $next_key, '?' ) ] ) ) {
			return new WP_Error( 'loop', sprintf( /* translators: %s: a list of URLs with arrows. */ __( 'Loop: %s.', 'oryxseo' ), $source . ' → ' . implode( ' → ', $chain ) ) );
		}
		$seen[ strtok( $next_key, '?' ) ] = true;
		$hop                             = $next_key;
	}
	if ( count( $chain ) > 1 ) {
		$warnings[] = sprintf( /* translators: %s: a list of URLs with arrows. */ __( 'Chain: %s. Point the redirect to the last URL to save a step.', 'oryxseo' ), $source . ' → ' . implode( ' → ', $chain ) );
	}
	foreach ( $map as $from => $to ) {
		if ( oryxseo_redirect_key( strtok( $to, '#' ) ) === $src_key ) {
			$warnings[] = sprintf( /* translators: 1: source URL of another redirect, 2: source URL of this redirect. */ __( 'Chain: %1$s already redirects to %2$s. That redirect now has two steps.', 'oryxseo' ), $from, $source );
		}
	}
	return $warnings;
}

function oryxseo_redirect_delete( array $ids ) {
	$ids    = array_map( 'intval', $ids );
	$result = oryxseo_redirects_update( static function ( array &$records ) use ( $ids ) {
		$n = 0;
		foreach ( $ids as $id ) {
			if ( isset( $records[ $id ] ) ) {
				unset( $records[ $id ] );
				++$n;
			}
		}
		$hits = get_option( 'oryxseo_redirect_hits', array() );
		if ( is_array( $hits ) && array_intersect_key( $hits, array_flip( $ids ) ) ) {
			update_option( 'oryxseo_redirect_hits', array_diff_key( $hits, array_flip( $ids ) ), false );
		}
		return $n;
	} );
	if ( ! is_wp_error( $result ) && $result ) {
		/**
		 * Fires after redirects were deleted.
		 *
		 * @param int[] $ids The IDs of the deleted redirects.
		 */
		do_action( 'oryxseo_redirects_deleted', $ids );
	}
	return $result;
}

/* ------------------------------------------------------------------ */
/* The request                                                         */
/* ------------------------------------------------------------------ */

/** Path and query of the current request (raw). */
function oryxseo_request_parts() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- parsed and checked below; never printed.
	$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	// A WordPress install in a sub folder: compare paths from the home URL.
	$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $base && str_starts_with( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return array( '' === $path ? '/' : $path, $query );
}

/** Find the redirect for a path and query. Returns [destination, code, id] or null. */
function oryxseo_redirect_match( $path, $query, $is_404 ) {
	if ( strlen( $path ) > ORYXSEO_PATH_MAX || ! oryxseo_path_chars_ok( rawurldecode( $path ) ) ) {
		return null;
	}
	$map = get_option( 'oryxseo_redirects_map', array() );
	$key = oryxseo_redirect_key( $path );
	if ( is_array( $map ) && $map ) {
		$hit = null;
		if ( '' !== $query ) {
			$hit = $map[ oryxseo_redirect_key( $path . '?' . $query ) ] ?? null;
		}
		$hit = $hit ?? ( $map[ $key ] ?? null );
		if ( $hit && ( 'exact' !== $hit[2] || '' !== $query ) ) {
			$dest = $hit[0];
			if ( 'pass' === $hit[2] && '' !== $query && '' !== $dest ) {
				$dest .= ( str_contains( $dest, '?' ) ? '&' : '?' ) . $query;
			}
			return array( $dest, (int) $hit[1], (int) $hit[3] );
		}
	}
	if ( ! $is_404 ) {
		return null;
	}
	$list = get_option( 'oryxseo_redirects_regex', array() );
	$decoded = rawurldecode( $path );
	foreach ( is_array( $list ) ? $list : array() as $r ) {
		$m = oryxseo_regex_run( $r[0], $decoded );
		if ( ! $m ) {
			continue;
		}
		$dest = preg_replace_callback( '/\$(\d)/', static fn( $x ) => isset( $m[ (int) $x[1] ] ) ? rawurlencode( $m[ (int) $x[1] ] ) : '', (string) $r[1] );
		$dest = str_replace( array( '%2F', '%2f' ), '/', $dest );
		if ( '' !== $dest ) {
			$dest = oryxseo_redirect_clean_dest( $dest, (int) $r[2], false );
			if ( is_wp_error( $dest ) ) {
				continue; // A substitution made an unsafe destination: no redirect.
			}
		}
		if ( 'pass' === $r[3] && '' !== $query && '' !== $dest ) {
			$dest .= ( str_contains( $dest, '?' ) ? '&' : '?' ) . $query;
		}
		return array( $dest, (int) $r[2], (int) $r[4] );
	}
	return null;
}

/** Full URL for a destination. Paths always get the home URL in front, so the host is always ours or allowlisted. */
function oryxseo_redirect_target( $dest ) {
	if ( '' === $dest ) {
		return '';
	}
	if ( '/' === $dest[0] ) {
		$dest = '/' . ltrim( $dest, '/' );
		return home_url( $dest );
	}
	return $dest;
}

add_action( 'template_redirect', 'oryxseo_redirect_request', 0 );
function oryxseo_redirect_request() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() ) {
		return;
	}
	list( $path, $query ) = oryxseo_request_parts();
	$hit = oryxseo_redirect_match( $path, $query, is_404() );
	if ( ! $hit ) {
		return;
	}
	oryxseo_redirect_count( $hit[2] );
	if ( in_array( $hit[1], array( 410, 451 ), true ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( $hit[1] );
		nocache_headers();
		$GLOBALS['oryxseo_gone'] = true; // Not logged as a 404.
		return;
	}
	$target = oryxseo_redirect_target( $hit[0] );
	add_filter( 'allowed_redirect_hosts', 'oryxseo_allowed_hosts' );
	add_filter( 'wp_safe_redirect_fallback', static fn() => home_url( '/' ) );
	wp_safe_redirect( $target, $hit[1], 'OryxSEO' );
	exit;
}

function oryxseo_allowed_hosts( $hosts ) {
	return array_merge( (array) $hosts, oryxseo_redirect_hosts() );
}

/** Hit counter and last hit. One small option write per redirect hit. */
function oryxseo_redirect_count( $id ) {
	$hits = get_option( 'oryxseo_redirect_hits', array() );
	$hits = is_array( $hits ) ? $hits : array();
	$hits[ $id ] = array( (int) ( $hits[ $id ][0] ?? 0 ) + 1, time() );
	update_option( 'oryxseo_redirect_hits', $hits, false );
}

/* ------------------------------------------------------------------ */
/* 404 log                                                             */
/* ------------------------------------------------------------------ */

add_action( 'template_redirect', static function () {
	if ( ! is_404() || ! empty( $GLOBALS['oryxseo_gone'] ) || is_admin() || ! oryxseo_setting( 'redirects.log_404', true ) ) {
		return;
	}
	list( $path ) = oryxseo_request_parts();
	oryxseo_log_404( $path );
}, 99 );

/** Log a missing path: no query string, no IP address, no user agent. Rate-limited, at most ORYXSEO_404_MAX paths. */
function oryxseo_log_404( $path ) {
	$path = mb_substr( (string) preg_replace( '/[\x00-\x1f\x7f]/', '', (string) $path ), 0, 255 );
	if ( '' === $path ) {
		return false;
	}
	$minute = 'oryxseo_404_rate_' . gmdate( 'YmdHi' );
	$count  = (int) get_transient( $minute );
	if ( $count >= ORYXSEO_404_PER_MINUTE ) {
		return false;
	}
	set_transient( $minute, $count + 1, 120 );
	$log = get_option( 'oryxseo_404_log', array() );
	$log = is_array( $log ) ? $log : array();
	$now = time();
	$log[ $path ] = array( (int) ( $log[ $path ][0] ?? 0 ) + 1, (int) ( $log[ $path ][1] ?? $now ), $now );
	if ( count( $log ) > ORYXSEO_404_MAX ) {
		uasort( $log, static fn( $a, $b ) => $b[2] <=> $a[2] );
		$log = array_slice( $log, 0, ORYXSEO_404_MAX, true );
	}
	update_option( 'oryxseo_404_log', $log, false );
	return true;
}

/* ------------------------------------------------------------------ */
/* Automatic redirects and suggestions                                 */
/* ------------------------------------------------------------------ */

/** Path of a permalink on this site ("/products/x/"), or '' for another host. */
function oryxseo_url_path( $url ) {
	$url = (string) $url;
	if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		return '';
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	return '' !== $base && str_starts_with( $path, $base . '/' ) ? substr( $path, strlen( $base ) ) : $path;
}

/* A published item gets a new URL (slug or parent changed): 301 from the old URL. */
add_action( 'post_updated', static function ( $post_id, $after, $before ) {
	if ( ! oryxseo_setting( 'redirects.auto_slug', true ) || 'publish' !== $before->post_status || 'publish' !== $after->post_status
		|| ! in_array( $after->post_type, oryxseo_post_types(), true ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	$old = oryxseo_url_path( get_permalink( $before ) );
	$new = oryxseo_url_path( get_permalink( $after ) );
	if ( '' === $old || '' === $new || oryxseo_redirect_key( $old ) === oryxseo_redirect_key( $new ) || '/' === oryxseo_redirect_key( $old ) ) {
		return;
	}
	oryxseo_redirect_auto_slug( $old, $new, (int) $post_id );
}, 10, 3 );

/** Add old → new, remove a redirect away from the new URL (it would loop), and point redirects to old at new. */
function oryxseo_redirect_auto_slug( $old, $new, $post_id ) {
	oryxseo_redirects_update( static function ( array &$records ) use ( $old, $new ) {
		$new_key = oryxseo_redirect_key( $new );
		$old_key = oryxseo_redirect_key( $old );
		foreach ( $records as $id => $r ) {
			if ( empty( $r['regex'] ) && oryxseo_redirect_key( $r['source'] ) === $new_key ) {
				unset( $records[ $id ] );
			} elseif ( '' !== $r['dest'] && '/' === $r['dest'][0] && oryxseo_redirect_key( $r['dest'] ) === $old_key ) {
				$records[ $id ]['dest'] = $new;
			}
		}
		return true;
	} );
	$existing = array_filter( oryxseo_redirects(), static fn( $r ) => empty( $r['regex'] ) && oryxseo_redirect_key( $r['source'] ) === oryxseo_redirect_key( $old ) );
	if ( $existing ) {
		$r = reset( $existing );
		return oryxseo_redirect_save( array_merge( $r, array( 'dest' => $new, 'code' => 301, 'status' => 'active' ) ) );
	}
	return oryxseo_redirect_save( array( 'source' => $old, 'dest' => $new, 'code' => 301, 'auto' => 'slug', 'post' => $post_id, 'note' => sprintf( /* translators: %d: post ID. */ __( 'The URL changed (item #%d).', 'oryxseo' ), $post_id ) ) );
}

/* A published item goes to the trash: suggest a 410 that staff confirm (SEO → Redirects → Suggestions). */
add_action( 'wp_trash_post', 'oryxseo_redirect_suggest_gone' );
add_action( 'before_delete_post', 'oryxseo_redirect_suggest_gone' );
function oryxseo_redirect_suggest_gone( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, oryxseo_post_types(), true ) || ! oryxseo_setting( 'redirects.trash_410', true ) ) {
		return;
	}
	$path = oryxseo_url_path( get_permalink( $post ) );
	if ( '' === $path || '/' === oryxseo_redirect_key( $path ) ) {
		return;
	}
	foreach ( oryxseo_redirects() as $r ) {
		if ( empty( $r['regex'] ) && oryxseo_redirect_key( $r['source'] ) === oryxseo_redirect_key( $path ) ) {
			return; // Already handled.
		}
	}
	oryxseo_redirect_save( array( 'source' => $path, 'code' => 410, 'status' => 'suggested', 'auto' => 'trash', 'post' => $post_id, 'note' => sprintf( /* translators: %s: title of an item. */ __( '"%s" went to the trash.', 'oryxseo' ), oryxseo_plain( $post->post_title ) ) ) );
}

/* Restored from the trash: the suggestion is no longer needed. */
add_action( 'untrashed_post', static function ( $post_id ) {
	$ids = array_keys( array_filter( oryxseo_redirects(), static fn( $r ) => 'suggested' === $r['status'] && 'trash' === $r['auto'] && (int) $r['post'] === (int) $post_id ) );
	if ( $ids ) {
		oryxseo_redirect_delete( $ids );
	}
} );

/* ------------------------------------------------------------------ */
/* CSV                                                                 */
/* ------------------------------------------------------------------ */

const ORYXSEO_CSV_COLUMNS = array( 'source', 'destination', 'code', 'type', 'query', 'note', 'status' );

/** CSV text of all redirects. Cells that a spreadsheet would read as a formula get a leading apostrophe. */
function oryxseo_redirects_csv() {
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- memory stream, no file.
	fputcsv( $fh, ORYXSEO_CSV_COLUMNS, ',', '"', '' );
	$safe = static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : (string) $v;
	foreach ( oryxseo_redirects() as $r ) {
		fputcsv( $fh, array_map( $safe, array( $r['source'], $r['dest'], $r['code'], $r['regex'] ? 'regex' : 'plain', $r['query'], $r['note'], $r['status'] ) ), ',', '"', '' );
	}
	rewind( $fh );
	$csv = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $csv;
}

/** Import CSV text (same columns as the export; a header row is optional). Returns [added, updated, errors[]]. */
function oryxseo_redirects_import_csv( $text ) {
	$text = (string) $text;
	if ( strlen( $text ) > 1048576 ) {
		return array( 0, 0, array( __( 'The file is larger than 1 MB.', 'oryxseo' ) ) );
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- memory stream.
	fwrite( $fh, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	$added  = 0;
	$errors = array();
	$line   = 0;
	$by_key = array();
	foreach ( oryxseo_redirects() as $r ) {
		$by_key[ ( $r['regex'] ? 'r:' . $r['source'] : 'p:' . oryxseo_redirect_key( $r['source'] ) ) ] = (int) $r['id'];
	}
	$updated = 0;
	while ( false !== ( $row = fgetcsv( $fh, 4096, ',', '"', '' ) ) ) {
		++$line;
		if ( $line > ORYXSEO_REDIRECT_MAX + 1 ) {
			$errors[] = sprintf( /* translators: %d: number of rows. */ __( 'Stopped after %d rows.', 'oryxseo' ), ORYXSEO_REDIRECT_MAX );
			break;
		}
		if ( ! $row || ( 1 === $line && 'source' === strtolower( trim( (string) $row[0] ) ) ) || '' === trim( implode( '', $row ) ) ) {
			continue;
		}
		$row    = array_map( static fn( $v ) => preg_replace( "/^'(?=[=+\-@])/", '', trim( (string) $v ) ), $row );
		$regex  = 'regex' === strtolower( $row[3] ?? 'plain' );
		$source = $row[0] ?? '';
		$key    = $regex ? 'r:' . trim( $source ) : ( is_wp_error( oryxseo_redirect_clean_source( $source ) ) ? '' : 'p:' . oryxseo_redirect_key( oryxseo_redirect_clean_source( $source ) ) );
		$result = oryxseo_redirect_save( array(
			'id'     => $by_key[ $key ] ?? 0,
			'source' => $source,
			'dest'   => $row[1] ?? '',
			'code'   => (int) ( $row[2] ?? 301 ) ?: 301,
			'regex'  => $regex,
			'query'  => $row[4] ?? 'ignore',
			'note'   => $row[5] ?? '',
			'status' => $row[6] ?? 'active',
			'auto'   => 'import',
		) );
		if ( is_wp_error( $result ) ) {
			$errors[] = sprintf( /* translators: 1: line number, 2: error message. */ __( 'Line %1$d: %2$s', 'oryxseo' ), $line, $result->get_error_message() );
		} elseif ( isset( $by_key[ $key ] ) ) {
			++$updated;
		} else {
			++$added;
			$by_key[ $key ] = (int) $result[0]['id'];
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return array( $added, $updated, array_slice( $errors, 0, 50 ) );
}
