<?php
/**
 * IndexNow. Tells Bing, Yandex, Seznam, Naver and other IndexNow search engines about a new, changed or removed URL.
 * It is off by default: an administrator turns it on in SEO → Settings → Advanced. See "External services" in
 * readme.txt.
 *
 * - The key (32 hex characters) is made once and kept in the option oryxseo_indexnow_key. The site serves it at
 *   /<key>.txt without a file.
 * - Publish, update, unpublish and trash of public content put the URL in a queue. WP-Cron sends the queue 30 seconds
 *   later in one request to https://api.indexnow.org/indexnow, so saving a page never waits for the search engine.
 *   No request on page views.
 * - A local or test site (localhost, 127.0.0.1, *.test, *.local, *.localhost, a private IP address, or an environment
 *   type that is not "production") never sends: the log shows "skipped".
 * - The log keeps the last 50 events (option oryxseo_indexnow_log).
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_INDEXNOW_ENDPOINT = 'https://api.indexnow.org/indexnow';

/** The IndexNow key. It is made on first use. */
function oryxseo_indexnow_key() {
	$key = (string) get_option( 'oryxseo_indexnow_key', '' );
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
		$key = bin2hex( random_bytes( 16 ) );
		update_option( 'oryxseo_indexnow_key', $key, true ); // Autoloaded: the key file route reads it.
	}
	return $key;
}

/** Why this site must not send, or '' when it can. */
function oryxseo_indexnow_skip_reason() {
	if ( ! oryxseo_setting( 'indexnow.enabled', false ) ) {
		return __( 'IndexNow is off', 'oryxseo' );
	}
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true ) || preg_match( '/\.(?:test|local|localhost|example|invalid|internal)$/', $host ) ) {
		/* translators: %s: host name. */
		return sprintf( __( 'local host %s', 'oryxseo' ), $host );
	}
	if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		/* translators: %s: IP address. */
		return sprintf( __( 'private address %s', 'oryxseo' ), $host );
	}
	if ( 'production' !== wp_get_environment_type() ) {
		/* translators: %s: environment type, for example "staging". */
		return sprintf( __( 'not a production site (%s)', 'oryxseo' ), wp_get_environment_type() );
	}
	if ( '1' !== (string) get_option( 'blog_public' ) ) {
		return __( 'search engines are blocked (Settings → Reading)', 'oryxseo' );
	}
	return '';
}

/**
 * Add an event to the log.
 *
 * @param string   $result Result text.
 * @param string[] $urls   The URLs.
 */
function oryxseo_indexnow_log( $result, array $urls ) {
	$log   = get_option( 'oryxseo_indexnow_log', array() );
	$log   = is_array( $log ) ? $log : array();
	$log[] = array( time(), count( $urls ), (string) ( $urls[0] ?? '' ), (string) $result );
	update_option( 'oryxseo_indexnow_log', array_slice( $log, -50 ), false );
}

/**
 * Put URLs in the queue (or log "skipped").
 *
 * @param string[] $urls URLs of this site.
 */
function oryxseo_indexnow_queue( array $urls ) {
	$urls = array_values(
		array_unique(
			array_filter(
				$urls,
				static function ( $u ) {
					return is_string( $u ) && str_starts_with( $u, home_url() );
				}
			)
		)
	);
	if ( ! $urls ) {
		return;
	}
	$skip = oryxseo_indexnow_skip_reason();
	if ( '' !== $skip ) {
		if ( oryxseo_setting( 'indexnow.enabled', false ) ) {
			/* translators: %s: the reason. */
			oryxseo_indexnow_log( sprintf( __( 'skipped: %s', 'oryxseo' ), $skip ), $urls );
		}
		return;
	}
	oryxseo_indexnow_key(); // The key file must exist before the search engines ask for it.
	$queue = get_option( 'oryxseo_indexnow_queue', array() );
	$queue = array_slice( array_values( array_unique( array_merge( is_array( $queue ) ? $queue : array(), $urls ) ) ), -500 );
	update_option( 'oryxseo_indexnow_queue', $queue, false );
	if ( ! wp_next_scheduled( 'oryxseo_indexnow_send' ) ) {
		wp_schedule_single_event( time() + 30, 'oryxseo_indexnow_send' );
	}
}

add_action( 'oryxseo_indexnow_send', 'oryxseo_indexnow_send' );
/** WP-Cron: send the queue in one POST request. */
function oryxseo_indexnow_send() {
	$queue = get_option( 'oryxseo_indexnow_queue', array() );
	delete_option( 'oryxseo_indexnow_queue' );
	$urls = array_slice( is_array( $queue ) ? $queue : array(), 0, 10000 );
	if ( ! $urls ) {
		return;
	}
	$skip = oryxseo_indexnow_skip_reason();
	if ( '' !== $skip ) {
		/* translators: %s: the reason. */
		oryxseo_indexnow_log( sprintf( __( 'skipped: %s', 'oryxseo' ), $skip ), $urls );
		return;
	}
	$key = oryxseo_indexnow_key();
	/**
	 * Filters the IndexNow endpoint. The default endpoint shares the URLs with all IndexNow search engines.
	 *
	 * @param string $endpoint The endpoint URL.
	 */
	$endpoint = (string) apply_filters( 'oryxseo_indexnow_endpoint', ORYXSEO_INDEXNOW_ENDPOINT );
	$resp     = wp_remote_post(
		$endpoint,
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'        => wp_json_encode(
				array(
					'host'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
					'key'         => $key,
					'keyLocation' => home_url( '/' . $key . '.txt' ),
					'urlList'     => $urls,
				)
			),
		)
	);
	if ( is_wp_error( $resp ) ) {
		/* translators: %s: error message. */
		oryxseo_indexnow_log( sprintf( __( 'error: %s', 'oryxseo' ), $resp->get_error_message() ), $urls );
		return;
	}
	$code  = (int) wp_remote_retrieve_response_code( $resp );
	$texts = array(
		200 => __( 'accepted', 'oryxseo' ),
		202 => __( 'accepted (key check pending)', 'oryxseo' ),
		400 => __( 'bad request', 'oryxseo' ),
		403 => __( 'key not valid', 'oryxseo' ),
		422 => __( 'URLs not valid for this host', 'oryxseo' ),
		429 => __( 'too many requests', 'oryxseo' ),
	);
	oryxseo_indexnow_log( 'HTTP ' . $code . ' ' . ( $texts[ $code ] ?? __( 'answer', 'oryxseo' ) ), $urls );
}

/* The key file. */
add_action(
	'parse_request',
	static function () {
		if ( ! oryxseo_setting( 'indexnow.enabled', false ) ) {
			return;
		}
		$key = (string) get_option( 'oryxseo_indexnow_key', '' );
		if ( '' !== $key && oryxseo_request_path() === '/' . $key . '.txt' ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( $key );
			exit;
		}
	},
	2
);

/* The URL of a published item before it goes to the trash (the slug gets "__trashed" after). */
add_action(
	'wp_trash_post',
	static function ( $post_id ) {
		if ( 'publish' === get_post_status( $post_id ) ) {
			$GLOBALS['oryxseo_trash_urls'][ $post_id ] = get_permalink( $post_id );
		}
	}
);

/* URLs of public content that was published, changed or removed. */
add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, oryxseo_post_types(), true ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			if ( '' === $post->post_password && ! oryxseo_post_noindex( $post ) ) {
				oryxseo_indexnow_queue( array( (string) get_permalink( $post ) ) );
			}
		} elseif ( 'publish' === $old_status ) {
			$url = $GLOBALS['oryxseo_trash_urls'][ $post->ID ] ?? get_permalink( (object) array_merge( (array) $post, array( 'post_status' => 'publish' ) ) );
			oryxseo_indexnow_queue( array( (string) $url ) );
		}
	},
	20,
	3
);
