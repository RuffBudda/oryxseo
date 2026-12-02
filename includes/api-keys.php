<?php
/**
 * API keys of the read-only data API (the routes are in api-data.php, the screen in api-keys-admin.php).
 *
 * Key format: oryxseo_<8 hex key id>_<43 characters base64url of 32 random bytes>. The plugin shows a key one time,
 * when it is made or rolled. It stores only an HMAC-SHA256 of the secret part, made with a site key (the option
 * oryxseo_api_secret, 32 random bytes, not autoloaded). The secret is never stored and never logged.
 *
 * Storage (options of the current site; multisite: each site has its own keys):
 *   oryxseo_api_enabled  '1' when the data API is on (off by default)
 *   oryxseo_api_secret   the site key for the HMAC (made on first use)
 *   oryxseo_api_keys     key id => record (not autoloaded)
 *   oryxseo_api_events   the last 50 events (not autoloaded): no secrets, no addresses, no user data
 * Transients: oryxseo_api_rl_<key id> (rate limit and request counter), oryxseo_api_fail_<hash> (failed logins of
 * one address), oryxseo_api_form_<token> (stops a second key when the browser sends a form again).
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_API_KEY_PREFIX     = 'oryxseo';
const ORYXSEO_API_KEY_PATTERN    = '/^oryxseo_([0-9a-f]{8})_([A-Za-z0-9_-]{43})$/';
const ORYXSEO_API_MAX_KEYS       = 50;
const ORYXSEO_API_MAX_ADDRESSES  = 20;
const ORYXSEO_API_MAX_EVENTS     = 50;
const ORYXSEO_API_MAX_SEEN       = 50;
const ORYXSEO_API_USED_INTERVAL  = 300; // Write "last used" at most once in 5 minutes.
const ORYXSEO_API_FAIL_LIMIT     = 20;  // Failed authentications of one address ...
const ORYXSEO_API_FAIL_WINDOW    = 600; // ... in 10 minutes ...
const ORYXSEO_API_FAIL_BLOCK     = 600; // ... block the address for 10 minutes.

/**
 * The scopes. A key gets one or more of them.
 *
 * @return array Scope => [label, description] (translated, for the screen).
 */
function oryxseo_api_scopes() {
	return array(
		'seo:read'       => array( __( 'SEO data', 'oryxseo' ), __( 'Items, terms, scores, the dashboard summary, the link index and the sitemaps.', 'oryxseo' ) ),
		'redirects:read' => array( __( 'Redirects and 404 log', 'oryxseo' ), __( 'The redirects and the 404 log. The 404 log can hold addresses that visitors typed.', 'oryxseo' ) ),
		'settings:read'  => array( __( 'Settings', 'oryxseo' ), __( 'The settings that are not secret: content types, title templates, organisation data. Never the IndexNow key.', 'oryxseo' ) ),
	);
}

/**
 * Is the data API on? Off by default: while it is off, its routes are not registered.
 *
 * @return bool
 */
function oryxseo_api_enabled() {
	return '1' === (string) get_option( 'oryxseo_api_enabled', '0' );
}

/**
 * Turn the data API on or off.
 *
 * @param bool $on On.
 */
function oryxseo_api_set_enabled( $on ) {
	update_option( 'oryxseo_api_enabled', $on ? '1' : '0', true );
}

/**
 * The site key for the HMAC of the secrets. Made with random_bytes() on first use; not autoloaded.
 *
 * @return string 32 bytes.
 */
function oryxseo_api_site_key() {
	$stored = get_option( 'oryxseo_api_secret', '' );
	$raw    = is_string( $stored ) && '' !== $stored ? base64_decode( $stored, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored random site key.
	if ( is_string( $raw ) && 32 === strlen( $raw ) ) {
		return $raw;
	}
	$raw = random_bytes( 32 );
	update_option( 'oryxseo_api_secret', base64_encode( $raw ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary site key, stored as text.
	return $raw;
}

/**
 * Base64url without padding.
 *
 * @param string $bytes Binary data.
 * @return string
 */
function oryxseo_api_b64url( $bytes ) {
	return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the text form of the random secret.
}

/**
 * The HMAC of the secret part of a key.
 *
 * @param string $secret The 43 characters after the key id.
 * @return string Hex.
 */
function oryxseo_api_hash( $secret ) {
	return hash_hmac( 'sha256', (string) $secret, oryxseo_api_site_key() );
}

/**
 * Split a key into its id and its secret part.
 *
 * @param mixed $key The key as sent.
 * @return array|null [id, secret] or null when the format is wrong.
 */
function oryxseo_api_parse_key( $key ) {
	if ( ! is_string( $key ) || ! preg_match( ORYXSEO_API_KEY_PATTERN, trim( $key ), $m ) ) {
		return null;
	}
	return array( $m[1], $m[2] );
}

/**
 * All key records of this site.
 *
 * @return array Key id => record.
 */
function oryxseo_api_keys() {
	$keys = get_option( 'oryxseo_api_keys', array() );
	return is_array( $keys ) ? $keys : array();
}

/**
 * Save all key records.
 *
 * @param array $keys Key id => record.
 */
function oryxseo_api_keys_save( array $keys ) {
	update_option( 'oryxseo_api_keys', $keys, false );
}

/**
 * The fields of a record that are safe to give to an action or to show: never the hash and never the addresses
 * that used the key.
 *
 * @param array $r Record.
 * @return array
 */
function oryxseo_api_key_public( array $r ) {
	return array(
		'id'                => (string) $r['id'],
		'name'              => (string) $r['name'],
		'scopes'            => array_values( (array) $r['scopes'] ),
		'created'           => (int) $r['created'],
		'created_by'        => (int) $r['created_by'],
		'expires'           => (int) $r['expires'],
		'allowed_addresses' => array_values( (array) $r['ips'] ),
		'last_used'         => (int) $r['last_used'],
		'requests'          => (int) $r['requests'],
		'revoked'           => (int) $r['revoked'],
		'rolled'            => (int) $r['rolled'],
	);
}

/**
 * The status of a key.
 *
 * @param array    $r   Record.
 * @param int|null $now Time.
 * @return string active, expired or revoked.
 */
function oryxseo_api_key_status( array $r, $now = null ) {
	$now = null === $now ? time() : (int) $now;
	if ( ! empty( $r['revoked'] ) ) {
		return 'revoked';
	}
	return ! empty( $r['expires'] ) && (int) $r['expires'] <= $now ? 'expired' : 'active';
}

/**
 * Clean the fields of a key from a form.
 *
 * @param array $in name, scopes (list), expires (YYYY-MM-DD or ''), ips (text, one address or range on each line).
 * @return array|WP_Error [name, scopes, expires (Unix time, 0 = never), ips].
 */
function oryxseo_api_clean_fields( array $in ) {
	$name = mb_substr( sanitize_text_field( (string) ( $in['name'] ?? '' ) ), 0, 100 );
	if ( '' === $name ) {
		return new WP_Error( 'name', __( 'Type a name for the key, for example the name of the service that uses it.', 'oryxseo' ) );
	}
	$scopes = array_values( array_intersect( array_keys( oryxseo_api_scopes() ), array_map( 'strval', (array) ( $in['scopes'] ?? array() ) ) ) );
	if ( ! $scopes ) {
		return new WP_Error( 'scopes', __( 'Select one or more scopes.', 'oryxseo' ) );
	}
	$expires = 0;
	$date    = trim( (string) ( $in['expires'] ?? '' ) );
	if ( '' !== $date ) {
		$dt = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? date_create_immutable_from_format( '!Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() ) : false;
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'expires', __( 'The expiry date is not valid. Use the format YYYY-MM-DD.', 'oryxseo' ) );
		}
		$expires = $dt->getTimestamp();
		if ( $expires <= time() ) {
			return new WP_Error( 'expires', __( 'The expiry date must be in the future.', 'oryxseo' ) );
		}
	}
	$ips = oryxseo_api_clean_addresses( (string) ( $in['ips'] ?? '' ) );
	if ( is_wp_error( $ips ) ) {
		return $ips;
	}
	return array( $name, $scopes, $expires, $ips );
}

/**
 * Parse the allowed addresses: one IPv4 or IPv6 address or CIDR range on each line (commas also separate).
 *
 * @param string $text Text.
 * @return string[]|WP_Error
 */
function oryxseo_api_clean_addresses( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
		$item = strtolower( trim( $item ) );
		if ( ! oryxseo_api_valid_range( $item ) ) {
			/* translators: %s: the text that is not an address. */
			return new WP_Error( 'ips', sprintf( __( 'This is not an IP address or a CIDR range: %s', 'oryxseo' ), mb_substr( $item, 0, 60 ) ) );
		}
		$out[ $item ] = true;
	}
	if ( count( $out ) > ORYXSEO_API_MAX_ADDRESSES ) {
		/* translators: %d: maximum number. */
		return new WP_Error( 'ips', sprintf( __( 'Type %d addresses or ranges or less.', 'oryxseo' ), ORYXSEO_API_MAX_ADDRESSES ) );
	}
	return array_keys( $out );
}

/**
 * Is this an IP address or a CIDR range (203.0.113.0/24, 2001:db8::/32)?
 *
 * @param string $item Text.
 * @return bool
 */
function oryxseo_api_valid_range( $item ) {
	$parts = explode( '/', (string) $item, 2 );
	if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
		return false;
	}
	if ( ! isset( $parts[1] ) ) {
		return true;
	}
	$max = str_contains( $parts[0], ':' ) ? 128 : 32;
	return ctype_digit( $parts[1] ) && (int) $parts[1] <= $max;
}

/**
 * Is the address in one of the ranges? An empty list allows each address.
 *
 * @param string   $ip     Address.
 * @param string[] $ranges Addresses and CIDR ranges.
 * @return bool
 */
function oryxseo_api_ip_allowed( $ip, array $ranges ) {
	if ( ! $ranges ) {
		return true;
	}
	$bin = '' !== (string) $ip ? @inet_pton( (string) $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address gives false.
	if ( false === $bin ) {
		return false;
	}
	foreach ( $ranges as $range ) {
		$parts = explode( '/', (string) $range, 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address gives false.
		if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
			continue;
		}
		$bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $bin ) * 8;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
			continue;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		if ( ( $bin[ $bytes ] & $mask ) === ( $net[ $bytes ] & $mask ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The address of the client: REMOTE_ADDR only. Forwarding headers (X-Forwarded-For and others) are not read by
 * default, because each client can send them with any value. A site behind a proxy or a CDN can use the filter.
 *
 * @return string The address, or '' when it is not known.
 */
function oryxseo_api_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	/**
	 * Filters the client address that the data API uses for the allowed addresses, the failed logins and the
	 * "new address" event. Default: $_SERVER['REMOTE_ADDR']. Read a forwarding header only when a proxy that you
	 * control sets it, and only when the request comes from that proxy.
	 *
	 * @param string $ip The address from REMOTE_ADDR ('' when unknown).
	 */
	$ip = (string) apply_filters( 'oryxseo_api_client_ip', $ip );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * A shortened address for the events: IPv4 /24 (203.0.113.0/24), IPv6 /48.
 *
 * @param string $ip Address.
 * @return string
 */
function oryxseo_api_short_ip( $ip ) {
	$bin = '' !== (string) $ip ? @inet_pton( (string) $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid address gives false.
	if ( false === $bin ) {
		return 'unknown';
	}
	if ( 4 === strlen( $bin ) ) {
		return inet_ntop( substr( $bin, 0, 3 ) . "\0" ) . '/24';
	}
	return inet_ntop( substr( $bin, 0, 6 ) . str_repeat( "\0", 10 ) ) . '/48';
}

/**
 * A short keyed hash of an address (never the address itself).
 *
 * @param string $ip Address.
 * @return string 16 hex characters.
 */
function oryxseo_api_ip_hash( $ip ) {
	return substr( hash_hmac( 'sha256', 'ip|' . (string) $ip, oryxseo_api_site_key() ), 0, 16 );
}

/**
 * Add an event to the list on the screen (the last 50). No secrets, no addresses, no user data.
 *
 * @param string $type   created, changed, rolled, revoked, deleted, new_address or auth_failed_burst.
 * @param string $key_id Key id or ''.
 * @param string $name   Key name or ''.
 * @param string $detail Short text, for example the scopes.
 */
function oryxseo_api_event( $type, $key_id = '', $name = '', $detail = '' ) {
	$events   = get_option( 'oryxseo_api_events', array() );
	$events   = is_array( $events ) ? $events : array();
	$events[] = array( time(), (string) $type, (string) $key_id, mb_substr( (string) $name, 0, 100 ), mb_substr( (string) $detail, 0, 200 ) );
	update_option( 'oryxseo_api_events', array_slice( $events, -ORYXSEO_API_MAX_EVENTS ), false );
}

/**
 * Make a new key.
 *
 * @param array $in      Form fields (see oryxseo_api_clean_fields()).
 * @param int   $user_id The user who makes it.
 * @return array|WP_Error [public record, the full key]. Show the key one time; it is not stored.
 */
function oryxseo_api_key_create( array $in, $user_id ) {
	$clean = oryxseo_api_clean_fields( $in );
	if ( is_wp_error( $clean ) ) {
		return $clean;
	}
	$keys = oryxseo_api_keys();
	if ( count( $keys ) >= ORYXSEO_API_MAX_KEYS ) {
		/* translators: %d: maximum number of keys. */
		return new WP_Error( 'max', sprintf( __( 'The maximum of %d keys is reached. Delete a key that you do not use.', 'oryxseo' ), ORYXSEO_API_MAX_KEYS ) );
	}
	do {
		$id = bin2hex( random_bytes( 4 ) );
	} while ( isset( $keys[ $id ] ) );
	$secret      = oryxseo_api_b64url( random_bytes( 32 ) );
	$keys[ $id ] = array(
		'id'         => $id,
		'name'       => $clean[0],
		'scopes'     => $clean[1],
		'expires'    => $clean[2],
		'ips'        => $clean[3],
		'created'    => time(),
		'created_by' => (int) $user_id,
		'hash'       => oryxseo_api_hash( $secret ),
		'last_used'  => 0,
		'requests'   => 0,
		'revoked'    => 0,
		'rolled'     => 0,
		'seen'       => array(),
	);
	oryxseo_api_keys_save( $keys );
	$public = oryxseo_api_key_public( $keys[ $id ] );
	oryxseo_api_event( 'created', $id, $clean[0], implode( ' ', $clean[1] ) );
	/**
	 * Fires after an API key was made. The arguments never contain the key or its hash.
	 *
	 * @param array $key     id, name, scopes, created, created_by, expires, allowed_addresses, last_used, requests, revoked, rolled.
	 * @param int   $user_id The user who made it.
	 */
	do_action( 'oryxseo_api_key_created', $public, (int) $user_id );
	return array( $public, ORYXSEO_API_KEY_PREFIX . '_' . $id . '_' . $secret );
}

/**
 * Change the name, scopes, expiry and allowed addresses of a key. The secret does not change.
 *
 * @param string $id      Key id.
 * @param array  $in      Form fields.
 * @param int    $user_id The user.
 * @return array|WP_Error The public record.
 */
function oryxseo_api_key_update( $id, array $in, $user_id ) {
	$keys = oryxseo_api_keys();
	if ( ! isset( $keys[ $id ] ) ) {
		return new WP_Error( 'id', __( 'This key does not exist any more.', 'oryxseo' ) );
	}
	if ( 'revoked' === oryxseo_api_key_status( $keys[ $id ] ) ) {
		return new WP_Error( 'revoked', __( 'A revoked key cannot be changed. Make a new key.', 'oryxseo' ) );
	}
	$clean = oryxseo_api_clean_fields( $in );
	if ( is_wp_error( $clean ) ) {
		return $clean;
	}
	list( $keys[ $id ]['name'], $keys[ $id ]['scopes'], $keys[ $id ]['expires'], $keys[ $id ]['ips'] ) = $clean;
	oryxseo_api_keys_save( $keys );
	$public = oryxseo_api_key_public( $keys[ $id ] );
	oryxseo_api_event( 'changed', $id, $clean[0], implode( ' ', $clean[1] ) );
	/**
	 * Fires after an API key was changed (edited) or got a new secret (rolled).
	 *
	 * @param array  $key     The public record (no key, no hash).
	 * @param int    $user_id The user.
	 * @param string $change  edited or rolled.
	 */
	do_action( 'oryxseo_api_key_changed', $public, (int) $user_id, 'edited' );
	return $public;
}

/**
 * Make a new secret for the same key id ("roll"). The old secret stops at once.
 *
 * @param string $id      Key id.
 * @param int    $user_id The user.
 * @return array|WP_Error [public record, the full key].
 */
function oryxseo_api_key_roll( $id, $user_id ) {
	$keys = oryxseo_api_keys();
	if ( ! isset( $keys[ $id ] ) ) {
		return new WP_Error( 'id', __( 'This key does not exist any more.', 'oryxseo' ) );
	}
	if ( 'revoked' === oryxseo_api_key_status( $keys[ $id ] ) ) {
		return new WP_Error( 'revoked', __( 'A revoked key cannot get a new secret. Make a new key.', 'oryxseo' ) );
	}
	$secret              = oryxseo_api_b64url( random_bytes( 32 ) );
	$keys[ $id ]['hash'] = oryxseo_api_hash( $secret );
	$keys[ $id ]['rolled'] = time();
	oryxseo_api_keys_save( $keys );
	$public = oryxseo_api_key_public( $keys[ $id ] );
	oryxseo_api_event( 'rolled', $id, $keys[ $id ]['name'], implode( ' ', $keys[ $id ]['scopes'] ) );
	/** This action is documented in includes/api-keys.php */
	do_action( 'oryxseo_api_key_changed', $public, (int) $user_id, 'rolled' );
	return array( $public, ORYXSEO_API_KEY_PREFIX . '_' . $id . '_' . $secret );
}

/**
 * Revoke a key. It stays in the list with the date.
 *
 * @param string $id      Key id.
 * @param int    $user_id The user.
 * @return array|WP_Error The public record.
 */
function oryxseo_api_key_revoke( $id, $user_id ) {
	$keys = oryxseo_api_keys();
	if ( ! isset( $keys[ $id ] ) ) {
		return new WP_Error( 'id', __( 'This key does not exist any more.', 'oryxseo' ) );
	}
	if ( empty( $keys[ $id ]['revoked'] ) ) {
		$keys[ $id ]['revoked'] = time();
		oryxseo_api_keys_save( $keys );
		oryxseo_api_event( 'revoked', $id, $keys[ $id ]['name'] );
		/**
		 * Fires after an API key was revoked.
		 *
		 * @param array $key     The public record (no key, no hash).
		 * @param int   $user_id The user.
		 */
		do_action( 'oryxseo_api_key_revoked', oryxseo_api_key_public( $keys[ $id ] ), (int) $user_id );
	}
	return oryxseo_api_key_public( $keys[ $id ] );
}

/**
 * Delete a key.
 *
 * @param string $id      Key id.
 * @param int    $user_id The user.
 * @return bool|WP_Error
 */
function oryxseo_api_key_delete( $id, $user_id ) {
	$keys = oryxseo_api_keys();
	if ( ! isset( $keys[ $id ] ) ) {
		return new WP_Error( 'id', __( 'This key does not exist any more.', 'oryxseo' ) );
	}
	$public = oryxseo_api_key_public( $keys[ $id ] );
	unset( $keys[ $id ] );
	oryxseo_api_keys_save( $keys );
	delete_transient( 'oryxseo_api_rl_' . $id );
	oryxseo_api_event( 'deleted', $id, $public['name'] );
	/**
	 * Fires after an API key was deleted.
	 *
	 * @param array $key     The public record (no key, no hash).
	 * @param int   $user_id The user.
	 */
	do_action( 'oryxseo_api_key_deleted', $public, (int) $user_id );
	return true;
}

/**
 * Find the record of a key. Each failure gives null, with no reason: unknown key, wrong secret, revoked, expired or
 * an address that is not on the list of the key.
 *
 * @param mixed  $raw The key as sent.
 * @param string $ip  The client address.
 * @return array|null The record.
 */
function oryxseo_api_authenticate( $raw, $ip ) {
	$parts = oryxseo_api_parse_key( $raw );
	if ( ! $parts ) {
		return null;
	}
	$keys = oryxseo_api_keys();
	$r    = $keys[ $parts[0] ] ?? null;
	// Compute the HMAC also for an unknown id, so the time of the answer does not tell which ids exist.
	$hash = oryxseo_api_hash( $parts[1] );
	if ( ! is_array( $r ) || ! hash_equals( (string) $r['hash'], $hash ) ) {
		return null;
	}
	if ( 'active' !== oryxseo_api_key_status( $r ) || ! oryxseo_api_ip_allowed( $ip, (array) $r['ips'] ) ) {
		return null;
	}
	return $r;
}

/**
 * Record one request of a key: the request counter, "last used" (written at most once in 5 minutes) and the first
 * use from a new address.
 *
 * @param array  $r  Record.
 * @param string $ip The client address.
 */
function oryxseo_api_key_used( array $r, $ip ) {
	$id      = (string) $r['id'];
	$state   = oryxseo_api_rate_state( $id );
	$now     = time();
	$hash    = '' !== $ip ? oryxseo_api_ip_hash( $ip ) : '';
	$new     = '' !== $hash && ! in_array( $hash, (array) ( $r['seen'] ?? array() ), true );
	$pending = (int) $state['pending'] + 1;
	if ( $new || $now - (int) $r['last_used'] >= ORYXSEO_API_USED_INTERVAL ) {
		$keys = oryxseo_api_keys();
		if ( isset( $keys[ $id ] ) ) {
			$keys[ $id ]['last_used'] = $now;
			$keys[ $id ]['requests']  = (int) $keys[ $id ]['requests'] + $pending;
			if ( $new ) {
				$keys[ $id ]['seen']   = array_slice( array_merge( (array) ( $keys[ $id ]['seen'] ?? array() ), array( $hash ) ), -ORYXSEO_API_MAX_SEEN );
			}
			oryxseo_api_keys_save( $keys );
			$pending = 0;
			if ( $new ) {
				$short = oryxseo_api_short_ip( $ip );
				oryxseo_api_event( 'new_address', $id, (string) $r['name'] );
				/**
				 * Fires on the first request of a key from an address that the key did not use before.
				 *
				 * @param array  $key          The public record (no key, no hash).
				 * @param string $address      The shortened address (IPv4 /24, IPv6 /48).
				 * @param string $address_hash A keyed hash of the full address (16 hex characters).
				 */
				do_action( 'oryxseo_api_key_new_address', oryxseo_api_key_public( $keys[ $id ] ), $short, $hash );
			}
		}
	}
	$state['pending'] = $pending;
	set_transient( 'oryxseo_api_rl_' . $id, $state, 2 * DAY_IN_SECONDS );
}

/**
 * The limits of a key: requests in a minute and in a day.
 *
 * @param array $r Record.
 * @return array [minute, day].
 */
function oryxseo_api_limits( array $r ) {
	/**
	 * Filters the rate limits of an API key.
	 *
	 * @param array $limits array( 'minute' => 120, 'day' => 5000 ).
	 * @param array $key    The public record of the key.
	 */
	$l = (array) apply_filters(
		'oryxseo_api_rate_limits',
		array(
			'minute' => 120,
			'day'    => 5000,
		),
		oryxseo_api_key_public( $r )
	);
	return array( max( 1, (int) ( $l['minute'] ?? 120 ) ), max( 1, (int) ( $l['day'] ?? 5000 ) ) );
}

/**
 * The counters of a key: the current minute and day (UTC) and the requests not yet added to the record.
 *
 * @param string $id Key id.
 * @return array minute, m, day, d, pending.
 */
function oryxseo_api_rate_state( $id ) {
	$s      = get_transient( 'oryxseo_api_rl_' . $id );
	$s      = is_array( $s ) ? $s : array();
	$minute = gmdate( 'YmdHi' );
	$day    = gmdate( 'Ymd' );
	return array(
		'minute'  => $minute,
		'm'       => ( $s['minute'] ?? '' ) === $minute ? (int) $s['m'] : 0,
		'day'     => $day,
		'd'       => ( $s['day'] ?? '' ) === $day ? (int) $s['d'] : 0,
		'pending' => (int) ( $s['pending'] ?? 0 ),
	);
}

/**
 * Count one request against the limits of a key.
 *
 * @param array $r Record.
 * @return array [allowed (bool), limit, remaining, retry after (seconds)].
 */
function oryxseo_api_rate_hit( array $r ) {
	list( $per_minute, $per_day ) = oryxseo_api_limits( $r );
	$id = (string) $r['id'];
	$s  = oryxseo_api_rate_state( $id );
	$now = time();
	if ( $s['d'] >= $per_day ) {
		return array( false, $per_minute, 0, max( 1, (int) ( strtotime( 'tomorrow', $now ) - $now ) ) ); // strtotime() uses UTC in WordPress.
	}
	if ( $s['m'] >= $per_minute ) {
		return array( false, $per_minute, 0, max( 1, 60 - (int) gmdate( 's', $now ) ) );
	}
	++$s['m'];
	++$s['d'];
	set_transient( 'oryxseo_api_rl_' . $id, $s, 2 * DAY_IN_SECONDS );
	return array( true, $per_minute, max( 0, min( $per_minute - $s['m'], $per_day - $s['d'] ) ), 0 );
}

/**
 * The failed logins of an address.
 *
 * @param string $ip Address.
 * @return array [transient name, state: n, first, blocked].
 */
function oryxseo_api_fail_state( $ip ) {
	$name = 'oryxseo_api_fail_' . oryxseo_api_ip_hash( '' !== $ip ? $ip : 'unknown' );
	$s    = get_transient( $name );
	$s    = is_array( $s ) ? $s : array();
	$now  = time();
	if ( empty( $s['first'] ) || ( $now - (int) $s['first'] > ORYXSEO_API_FAIL_WINDOW && (int) ( $s['blocked'] ?? 0 ) <= $now ) ) {
		$s = array(
			'n'       => 0,
			'first'   => $now,
			'blocked' => 0,
		);
	}
	return array( $name, $s );
}

/**
 * Is the address blocked after too many failed logins?
 *
 * @param string $ip Address.
 * @return int Seconds until the block ends, or 0.
 */
function oryxseo_api_blocked( $ip ) {
	list( , $s ) = oryxseo_api_fail_state( $ip );
	return max( 0, (int) $s['blocked'] - time() );
}

/**
 * Count one failed login. After ORYXSEO_API_FAIL_LIMIT failures in 10 minutes, block the address for 10 minutes.
 *
 * @param string $ip Address.
 * @return int The remaining failures before the block.
 */
function oryxseo_api_fail( $ip ) {
	list( $name, $s ) = oryxseo_api_fail_state( $ip );
	++$s['n'];
	if ( $s['n'] >= ORYXSEO_API_FAIL_LIMIT && ! $s['blocked'] ) {
		$s['blocked'] = time() + ORYXSEO_API_FAIL_BLOCK;
		oryxseo_api_event( 'auth_failed_burst', '', '', sprintf( '%1$d / %2$d min', $s['n'], ORYXSEO_API_FAIL_WINDOW / 60 ) );
		/**
		 * Fires when an address reaches the limit of failed authentications and is blocked for 10 minutes.
		 *
		 * @param string $address  The shortened address (IPv4 /24, IPv6 /48).
		 * @param int    $failures The number of failures.
		 * @param int    $window   The time window in seconds.
		 */
		do_action( 'oryxseo_api_auth_failed_burst', oryxseo_api_short_ip( $ip ), (int) $s['n'], ORYXSEO_API_FAIL_WINDOW );
	}
	set_transient( $name, $s, ORYXSEO_API_FAIL_WINDOW + ORYXSEO_API_FAIL_BLOCK );
	return max( 0, ORYXSEO_API_FAIL_LIMIT - $s['n'] );
}
