<?php
/**
 * The read-only data API: /wp-json/oryxseo/data/v1/ (namespace oryxseo/data/v1).
 *
 * - Off by default. While "Data API" is off (SEO → API keys), the namespace is not registered.
 * - Each route is GET. An API key (api-keys.php) is the only way in: the request runs with no WordPress user, and a
 *   logged-in cookie session gives no access.
 * - One registry (oryxseo_api_routes()) registers the routes and generates the OpenAPI 3.1 document, so the
 *   document cannot drift from the routes.
 * - The data comes from the same functions as the wp-admin screens: dashboard.php, data.php, links.php,
 *   redirects.php, sitemaps.php and settings.php.
 * - The routes never output post content, password-protected items or (by default) items that are not published.
 *
 * Documentation: docs/api.md and docs/openapi.json.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_API_NS          = 'oryxseo/data/v1';
const ORYXSEO_API_VERSION     = '1';
const ORYXSEO_API_ANY_KEY     = 'any';
const ORYXSEO_API_PER_PAGE    = 50;
const ORYXSEO_API_MAX_PAGE    = 200;
const ORYXSEO_API_MAX_DAYS    = 400;
const ORYXSEO_API_DEFAULT_DAYS = 30;
const ORYXSEO_API_DOCS_URL    = 'https://github.com/RuffBudda/oryxseo/blob/main/docs/api.md';

/* ------------------------------------------------------------------ */
/* Change time of the SEO fields (for modified_after)                  */
/* ------------------------------------------------------------------ */

/**
 * Record when an SEO field of a post or a term changed (_oryxseo_modified, Unix time). The data API uses it for
 * modified_after: an SEO change does not always change the post (for example "Analyse all content").
 *
 * @param int    $meta_id   Meta ID.
 * @param int    $object_id Post or term ID.
 * @param string $key       Meta key.
 */
function oryxseo_api_touch_post( $meta_id, $object_id, $key ) {
	if ( ( isset( oryxseo_fields()[ $key ] ) || 'oryxseo_score_version' === $key ) && ! oryxseo_api_deleting( 'post', (int) $object_id ) ) {
		update_post_meta( (int) $object_id, '_oryxseo_modified', time() );
	}
}
add_action( 'added_post_meta', 'oryxseo_api_touch_post', 10, 3 );
add_action( 'updated_post_meta', 'oryxseo_api_touch_post', 10, 3 );
add_action( 'deleted_post_meta', 'oryxseo_api_touch_post', 10, 3 );

/**
 * The same for terms.
 *
 * @param int    $meta_id   Meta ID.
 * @param int    $object_id Term ID.
 * @param string $key       Meta key.
 */
function oryxseo_api_touch_term( $meta_id, $object_id, $key ) {
	if ( isset( oryxseo_fields()[ $key ] ) && ! oryxseo_api_deleting( 'term', (int) $object_id ) ) {
		update_term_meta( (int) $object_id, '_oryxseo_modified', time() );
	}
}
/**
 * Posts and terms that WordPress deletes in this request. Their meta goes away: no new change time for them.
 *
 * @param string   $type post or term.
 * @param int      $id   ID.
 * @param bool|null $add True: add the ID to the list.
 * @return bool Is the object in the list?
 */
function oryxseo_api_deleting( $type, $id, $add = null ) {
	static $list = array();
	if ( $add ) {
		$list[ $type . ':' . $id ] = true;
	}
	return isset( $list[ $type . ':' . $id ] );
}
add_action(
	'before_delete_post',
	static function ( $id ) {
		oryxseo_api_deleting( 'post', (int) $id, true );
	}
);
add_action(
	'pre_delete_term',
	static function ( $id ) {
		oryxseo_api_deleting( 'term', (int) $id, true );
	}
);
add_action( 'added_term_meta', 'oryxseo_api_touch_term', 10, 3 );
add_action( 'updated_term_meta', 'oryxseo_api_touch_term', 10, 3 );
add_action( 'deleted_term_meta', 'oryxseo_api_touch_term', 10, 3 );

/* ------------------------------------------------------------------ */
/* Small helpers                                                       */
/* ------------------------------------------------------------------ */

/**
 * ISO 8601 UTC time with "Z", or null.
 *
 * @param int $ts Unix time.
 * @return string|null
 */
function oryxseo_api_time( $ts ) {
	return $ts ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $ts ) : null;
}

/**
 * Unix time of a GMT MySQL date, or 0.
 *
 * @param string $gmt Date.
 * @return int
 */
function oryxseo_api_gmt_ts( $gmt ) {
	return ( ! $gmt || '0000-00-00 00:00:00' === $gmt ) ? 0 : (int) strtotime( $gmt . ' UTC' );
}

/**
 * A string, or null when it is empty.
 *
 * @param mixed $v Value.
 * @return string|null
 */
function oryxseo_api_str( $v ) {
	$v = is_scalar( $v ) ? trim( (string) $v ) : '';
	return '' === $v ? null : $v;
}

/**
 * A comma list as a list of strings.
 *
 * @param string $v Comma list.
 * @return string[]
 */
function oryxseo_api_list( $v ) {
	return array_values( array_filter( array_map( 'trim', explode( ',', (string) $v ) ), 'strlen' ) );
}

/**
 * Is the route of a request in the namespace of the data API?
 *
 * @param string $route Route, for example /oryxseo/data/v1/seo/items.
 * @return bool
 */
function oryxseo_api_is_own_route( $route ) {
	$route = strtolower( untrailingslashit( (string) $route ) ) . '/';
	return 0 === strpos( $route, '/' . ORYXSEO_API_NS . '/' );
}

/* ------------------------------------------------------------------ */
/* The route registry                                                  */
/* ------------------------------------------------------------------ */

/** The arguments of each list route. */
function oryxseo_api_page_args() {
	return array(
		'page'     => array(
			'type'        => 'integer',
			'default'     => 1,
			'minimum'     => 1,
			'description' => 'The page number.',
		),
		'per_page' => array(
			'type'        => 'integer',
			'default'     => ORYXSEO_API_PER_PAGE,
			'minimum'     => 1,
			'maximum'     => ORYXSEO_API_MAX_PAGE,
			'description' => 'The number of objects on one page.',
		),
	);
}

/** The argument modified_after. */
function oryxseo_api_modified_arg() {
	return array(
		'modified_after' => array(
			'type'        => 'string',
			'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$',
			'description' => 'Only objects that changed at this time (UTC, ISO 8601 with Z) or later.',
		),
	);
}

/** The arguments from and to. */
function oryxseo_api_range_args() {
	return array(
		'from' => array(
			'type'        => 'string',
			'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
			'description' => 'The first day (YYYY-MM-DD, time zone of the site). Default: 29 days before "to".',
		),
		'to'   => array(
			'type'        => 'string',
			'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
			'description' => 'The last day (YYYY-MM-DD, time zone of the site). Default: today. The range is 400 days or less.',
		),
	);
}

/** The values of the status filter of items. */
const ORYXSEO_API_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

/** The SEO bands and the readability bands. */
const ORYXSEO_API_SEO_BANDS  = array( 'good', 'ok', 'bad', 'no_keyphrase', 'not_analysed', 'outdated' );
const ORYXSEO_API_READ_BANDS = array( 'good', 'ok', 'bad', 'not_analysed', 'outdated' );

/**
 * The routes of the data API. One source for the registration, the scope check, the list in the root route, the
 * OpenAPI document and the tests. Key: the path in OpenAPI form ("/seo/items/{id}").
 *
 * Each route: scope (a scope, or ORYXSEO_API_ANY_KEY), summary, description, args (WordPress REST arguments),
 * callback, list (true: the answer is the list envelope), schema (the component of the data), tag.
 *
 * @return array
 */
function oryxseo_api_routes() {
	$items_args = array(
		'type'              => array(
			'type'        => 'string',
			'description' => 'Only this content type (a post type name, for example "page").',
		),
		'band'              => array(
			'type'        => 'string',
			'enum'        => ORYXSEO_API_SEO_BANDS,
			'description' => 'Only items with this SEO band.',
		),
		'readability_band'  => array(
			'type'        => 'string',
			'enum'        => ORYXSEO_API_READ_BANDS,
			'description' => 'Only items with this readability band.',
		),
		'noindex'           => array(
			'type'        => 'boolean',
			'description' => 'true: only items that are not in search results. false: only items that are.',
		),
		'cornerstone'       => array(
			'type'        => 'boolean',
			'description' => 'true: only cornerstone content. false: only other content.',
		),
		'search'            => array(
			'type'        => 'string',
			'maxLength'   => 100,
			'description' => 'Only items with this text in the title.',
		),
		'status'            => array(
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
				'enum' => ORYXSEO_API_STATUSES,
			),
			'default'     => array( 'publish' ),
			'description' => 'The post statuses, as a comma list. Default: publish. Password-protected items are never in the answer.',
		),
	);
	return array(
		'/'                  => array(
			'scope'       => ORYXSEO_API_ANY_KEY,
			'tag'         => 'General',
			'summary'     => 'About the API and the calling key',
			'description' => 'The name and version of the API, the scopes of the calling key, the routes that the key can use, the time zone of the site and the links to the documentation.',
			'args'        => array(),
			'callback'    => 'oryxseo_api_get_root',
			'list'        => false,
			'schema'      => 'Root',
		),
		'/openapi.json'      => array(
			'scope'       => ORYXSEO_API_ANY_KEY,
			'tag'         => 'General',
			'summary'     => 'The OpenAPI 3.1 document of this API',
			'description' => 'This document. Each valid key can read it.',
			'args'        => array(),
			'callback'    => 'oryxseo_api_get_openapi',
			'list'        => false,
			'schema'      => 'OpenApi',
		),
		'/seo/summary'       => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'The figures of the SEO dashboard',
			'description' => 'The score bands, the items without keyphrase, title or description, noindex, orphaned and cornerstone content. Only published items of the content types with SEO fields.',
			'args'        => array(),
			'callback'    => 'oryxseo_api_get_summary',
			'list'        => false,
			'schema'      => 'Summary',
		),
		'/seo/items'         => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'The SEO data of the items',
			'description' => 'Items of the content types with SEO fields. Default: published items only. Sorted by id. modified_after compares the change time of the item and the change time of its SEO fields.',
			'args'        => oryxseo_api_page_args() + oryxseo_api_modified_arg() + $items_args,
			'callback'    => 'oryxseo_api_get_items',
			'list'        => true,
			'schema'      => 'Item',
		),
		'/seo/items/{id}'    => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'The SEO data of one item, with its analysis and its links',
			'description' => 'One item. 404 when the item does not exist, has no SEO fields, has a password or does not have one of the requested statuses.',
			'args'        => array(
				'id'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'required'    => true,
					'description' => 'The id of the item.',
				),
				'status' => $items_args['status'],
			),
			'callback'    => 'oryxseo_api_get_item',
			'list'        => false,
			'schema'      => 'ItemDetail',
		),
		'/seo/terms'         => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'The SEO data of the terms',
			'description' => 'Terms of the taxonomies with SEO fields (also empty terms). Sorted by id. modified_after compares the change time of the SEO fields of the term (terms have no other change time).',
			'args'        => oryxseo_api_page_args() + oryxseo_api_modified_arg() + array(
				'taxonomy' => array(
					'type'        => 'string',
					'description' => 'Only this taxonomy (for example "category").',
				),
				'noindex'  => $items_args['noindex'],
				'search'   => array(
					'type'        => 'string',
					'maxLength'   => 100,
					'description' => 'Only terms with this text in the name.',
				),
			),
			'callback'    => 'oryxseo_api_get_terms',
			'list'        => true,
			'schema'      => 'Term',
		),
		'/seo/links/orphans' => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'Orphaned content from the link index',
			'description' => 'kind=orphaned: published items that nothing links to (no item, listing, archive page or menu). kind=listing_only: items that only listings, archive pages or menus link to. The front page and items that are not in search results are not in these lists. Empty until the link index was built one time.',
			'args'        => oryxseo_api_page_args() + array(
				'kind' => array(
					'type'        => 'string',
					'enum'        => array( 'orphaned', 'listing_only' ),
					'default'     => 'orphaned',
					'description' => 'The list.',
				),
			),
			'callback'    => 'oryxseo_api_get_orphans',
			'list'        => true,
			'schema'      => 'LinkedItem',
		),
		'/seo/sitemaps'      => array(
			'scope'       => 'seo:read',
			'tag'         => 'SEO',
			'summary'     => 'The XML sitemaps and their item counts',
			'description' => 'The sitemap index and each sitemap file with the number of URLs in it.',
			'args'        => array(),
			'callback'    => 'oryxseo_api_get_sitemaps',
			'list'        => false,
			'schema'      => 'Sitemaps',
		),
		'/redirects'         => array(
			'scope'       => 'redirects:read',
			'tag'         => 'Redirects',
			'summary'     => 'The redirects',
			'description' => 'All redirects, also the ones that are off and the suggestions. Sorted by id.',
			'args'        => oryxseo_api_page_args() + oryxseo_api_modified_arg() + array(
				'status' => array(
					'type'        => 'string',
					'enum'        => array( 'active', 'off', 'suggested' ),
					'description' => 'Only redirects with this status.',
				),
				'code'   => array(
					'type'        => 'integer',
					'enum'        => ORYXSEO_REDIRECT_CODES,
					'description' => 'Only redirects with this HTTP status code.',
				),
			),
			'callback'    => 'oryxseo_api_get_redirects',
			'list'        => true,
			'schema'      => 'Redirect',
		),
		'/not-found'         => array(
			'scope'       => 'redirects:read',
			'tag'         => 'Redirects',
			'summary'     => 'The 404 log',
			'description' => 'The paths that gave "page not found", with the hits. The log keeps only the path: no query string, no IP address, no browser data. A path can contain text that a visitor typed. Only paths with a last hit in the date range. Sorted by the last hit, newest first.',
			'args'        => oryxseo_api_page_args() + oryxseo_api_range_args(),
			'callback'    => 'oryxseo_api_get_not_found',
			'list'        => true,
			'schema'      => 'NotFound',
		),
		'/settings'          => array(
			'scope'       => 'settings:read',
			'tag'         => 'Settings',
			'summary'     => 'The settings that are not secret',
			'description' => 'Content types, title templates, social and organisation data, sitemap, redirects and breadcrumbs settings. Never the IndexNow key and never the verification codes (only whether they are set).',
			'args'        => array(),
			'callback'    => 'oryxseo_api_get_settings',
			'list'        => false,
			'schema'      => 'Settings',
		),
	);
}

/**
 * The WordPress route of an OpenAPI path: "/seo/items/{id}" → "/seo/items/(?P<id>\d+)".
 *
 * @param string $path OpenAPI path.
 * @return string
 */
function oryxseo_api_wp_route( $path ) {
	return preg_replace( '/\{(\w+)\}/', '(?P<$1>\d+)', $path );
}

/* ------------------------------------------------------------------ */
/* Registration                                                        */
/* ------------------------------------------------------------------ */

add_action( 'rest_api_init', 'oryxseo_api_register', 20 );
/** Register the routes while the data API is on. */
function oryxseo_api_register() {
	if ( ! oryxseo_api_enabled() ) {
		return;
	}
	foreach ( oryxseo_api_routes() as $path => $def ) {
		if ( '/' === $path ) {
			continue; // The root takes the address of the namespace: see oryxseo_api_endpoints().
		}
		register_rest_route( ORYXSEO_API_NS, oryxseo_api_wp_route( $path ), oryxseo_api_handler( $path, $def ) );
	}
}

/**
 * The handler of one route.
 *
 * @param string $path OpenAPI path.
 * @param array  $def  Route definition.
 * @return array
 */
function oryxseo_api_handler( $path, array $def ) {
	return array(
		'methods'             => 'GET',
		'callback'            => static function ( WP_REST_Request $request ) use ( $path, $def ) {
			return call_user_func( $def['callback'], $request, $path );
		},
		'permission_callback' => static function () use ( $def ) {
			return oryxseo_api_permission( $def['scope'] );
		},
		'args'                => $def['args'],
		'show_in_index'       => false,
	);
}

/*
 * WordPress answers /wp-json/oryxseo/data/v1/ with the index of the namespace (it removes the trailing slash). The
 * root route of the API takes that address, so the index never lists the routes.
 */
add_filter(
	'rest_endpoints',
	static function ( $endpoints ) {
		if ( ! oryxseo_api_enabled() || ! isset( $endpoints[ '/' . ORYXSEO_API_NS ] ) ) {
			return $endpoints;
		}
		$routes                              = oryxseo_api_routes();
		$endpoints[ '/' . ORYXSEO_API_NS ]   = array( oryxseo_api_handler( '/', $routes['/'] ) );
		unset( $endpoints[ '/' . ORYXSEO_API_NS . '/' ] );
		return $endpoints;
	}
);

/* The public index (/wp-json/) does not list the namespace or its routes. */
add_filter(
	'rest_index',
	static function ( $response ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['namespaces'] ) && is_array( $data['namespaces'] ) ) {
			$data['namespaces'] = array_values( array_diff( $data['namespaces'], array( ORYXSEO_API_NS ) ) );
		}
		if ( isset( $data['routes'] ) && is_array( $data['routes'] ) ) {
			foreach ( array_keys( $data['routes'] ) as $route ) {
				if ( oryxseo_api_is_own_route( $route ) ) {
					unset( $data['routes'][ $route ] );
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}
);

/* ------------------------------------------------------------------ */
/* The gate: HTTPS, key, limits                                        */
/* ------------------------------------------------------------------ */

/**
 * The state of the current request: the key record and the rate limit numbers for the headers.
 *
 * @param array|null $set New values to merge.
 * @return array key, limit, remaining, retry.
 */
function oryxseo_api_state( $set = null ) {
	static $state = array();
	if ( 'reset' === $set ) {
		$state = array(
			'key'       => null,
			'limit'     => null,
			'remaining' => null,
			'retry'     => 0,
		);
	} elseif ( is_array( $set ) ) {
		$state = array_merge( $state, $set );
	}
	return $state;
}

/**
 * Does the request use HTTPS, or come from this computer, or is the site a local or development site?
 *
 * @param string $ip Client address.
 * @return bool
 */
function oryxseo_api_https_ok( $ip ) {
	if ( is_ssl() || in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
		return true;
	}
	return '::1' === $ip || oryxseo_api_ip_allowed( $ip, array( '127.0.0.0/8' ) );
}

/**
 * The key from the headers: "Authorization: Bearer <key>", else "X-Api-Key: <key>".
 *
 * @param WP_REST_Request $request Request.
 * @return string '' when there is none.
 */
function oryxseo_api_request_key( WP_REST_Request $request ) {
	$auth = (string) $request->get_header( 'authorization' );
	if ( '' === $auth && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
		$auth = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
	}
	if ( preg_match( '/^Bearer\s+(\S+)\s*$/i', trim( $auth ), $m ) ) {
		return $m[1];
	}
	return trim( (string) $request->get_header( 'x_api_key' ) );
}

/**
 * Is there a key in the query string? A key in the URL lands in server logs, so the API refuses it.
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function oryxseo_api_key_in_query( WP_REST_Request $request ) {
	foreach ( (array) $request->get_query_params() as $name => $value ) {
		if ( in_array( strtolower( (string) $name ), array( 'key', 'api_key', 'apikey', 'x-api-key', 'x_api_key', 'access_token', 'token', 'authorization', 'bearer' ), true ) ) {
			return true;
		}
		foreach ( (array) $value as $v ) {
			if ( is_string( $v ) && preg_match( '/oryxseo_[0-9a-f]{8}_/i', $v ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * An error answer of the data API.
 *
 * @param string $code    snake_case code.
 * @param string $message A plain sentence.
 * @param int    $status  HTTP status.
 * @return WP_Error
 */
function oryxseo_api_error( $code, $message, $status ) {
	return new WP_Error( $code, $message, array( 'status' => (int) $status ) );
}

add_filter( 'rest_pre_dispatch', 'oryxseo_api_gate', 5, 3 );
/**
 * Check each request to the data API before WordPress finds the route: blocked address, HTTPS, key in the query,
 * the key, the rate limit. Also for unknown routes and OPTIONS requests in the namespace.
 *
 * @param mixed           $result  Earlier result.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function oryxseo_api_gate( $result, $server, $request ) {
	if ( ! $request instanceof WP_REST_Request || ! oryxseo_api_enabled() || ! oryxseo_api_is_own_route( $request->get_route() ) ) {
		return $result;
	}
	oryxseo_api_state( 'reset' );
	// A key is not a user: the request runs with no current user, also when a cookie or a password logged someone in.
	wp_set_current_user( 0 );
	$ip = oryxseo_api_client_ip();
	// Until a key is known, the rate limit headers show the failed authentications that this address has left.
	list( , $fails ) = oryxseo_api_fail_state( $ip );
	oryxseo_api_state(
		array(
			'limit'     => ORYXSEO_API_FAIL_LIMIT,
			'remaining' => max( 0, ORYXSEO_API_FAIL_LIMIT - (int) $fails['n'] ),
		)
	);
	$blocked = oryxseo_api_blocked( $ip );
	if ( $blocked ) {
		oryxseo_api_state(
			array(
				'limit'     => ORYXSEO_API_FAIL_LIMIT,
				'remaining' => 0,
				'retry'     => $blocked,
			)
		);
		return oryxseo_api_finish( oryxseo_api_error( 'too_many_failures', 'Too many failed authentications from this address. Try again later.', 429 ) );
	}
	if ( ! oryxseo_api_https_ok( $ip ) ) {
		return oryxseo_api_finish( oryxseo_api_error( 'https_required', 'This API answers only over HTTPS.', 403 ) );
	}
	if ( oryxseo_api_key_in_query( $request ) ) {
		return oryxseo_api_finish( oryxseo_api_error( 'key_in_query', 'Do not put the API key in the URL: URLs go into server logs. Send it in the header "Authorization: Bearer <key>" or "X-Api-Key: <key>".', 400 ) );
	}
	$record = oryxseo_api_authenticate( oryxseo_api_request_key( $request ), $ip );
	if ( ! $record ) {
		$left = oryxseo_api_fail( $ip );
		oryxseo_api_state(
			array(
				'limit'     => ORYXSEO_API_FAIL_LIMIT,
				'remaining' => $left,
			)
		);
		return oryxseo_api_finish( oryxseo_api_error( 'invalid_key', 'The API key is missing or not valid.', 401 ) );
	}
	list( $allowed, $limit, $remaining, $retry ) = oryxseo_api_rate_hit( $record );
	oryxseo_api_state(
		array(
			'limit'     => $limit,
			'remaining' => $remaining,
			'retry'     => $retry,
		)
	);
	if ( ! $allowed ) {
		return oryxseo_api_finish( oryxseo_api_error( 'rate_limited', 'This key sent too many requests. Wait for the time in the Retry-After header.', 429 ) );
	}
	oryxseo_api_key_used( $record, $ip );
	oryxseo_api_state( array( 'key' => $record ) );
	return $result;
}

/**
 * The permission check of a route: the key of the request and the scope. Never a WordPress capability.
 *
 * @param string $scope The scope of the route, or ORYXSEO_API_ANY_KEY.
 * @return true|WP_Error
 */
function oryxseo_api_permission( $scope ) {
	$state = oryxseo_api_state();
	$key   = $state['key'] ?? null;
	if ( ! is_array( $key ) ) {
		return oryxseo_api_error( 'invalid_key', 'The API key is missing or not valid.', 401 );
	}
	if ( ORYXSEO_API_ANY_KEY === $scope || in_array( $scope, (array) $key['scopes'], true ) ) {
		return true;
	}
	return oryxseo_api_error( 'scope_required', sprintf( 'This key does not have the scope "%s". Give the key this scope in SEO → API keys.', $scope ), 403 );
}

/** The codes of WordPress errors, as the codes of this API. */
function oryxseo_api_error_codes() {
	return array(
		'rest_no_route'               => 'not_found',
		'rest_invalid_param'          => 'invalid_parameter',
		'rest_missing_callback_param' => 'invalid_parameter',
		'rest_cookie_invalid_nonce'   => 'invalid_nonce',
		'rest_forbidden'              => 'forbidden',
		'rest_not_logged_in'          => 'invalid_key',
	);
}

/**
 * Make the final answer: the error format of the API and the headers of each answer. Safe to call two times.
 *
 * @param mixed $response WP_REST_Response, WP_Error or data.
 * @return WP_REST_Response
 */
function oryxseo_api_finish( $response ) {
	if ( is_wp_error( $response ) ) {
		$response = rest_convert_error_to_response( $response );
	}
	$response = rest_ensure_response( $response );
	$data     = $response->get_data();
	$status   = $response->get_status();
	if ( $status >= 400 && is_array( $data ) && isset( $data['code'] ) && ! isset( $data['error'] ) ) {
		$codes   = oryxseo_api_error_codes();
		$code    = (string) $data['code'];
		$code    = $codes[ $code ] ?? preg_replace( '/^rest_/', '', $code );
		$message = (string) ( $data['message'] ?? '' );
		if ( 'invalid_parameter' === $code && ! empty( $data['data']['params'] ) && is_array( $data['data']['params'] ) ) {
			$message = 'Invalid parameter: ' . implode( ' ', array_map( 'wp_strip_all_tags', array_map( 'strval', array_values( $data['data']['params'] ) ) ) );
		} elseif ( 'not_found' === $code && '' === $message ) {
			$message = 'Not found.';
		}
		$response->set_data(
			array(
				'error' => array(
					'code'    => $code,
					'message' => $message,
					'status'  => $status,
				),
			)
		);
	}
	$state = oryxseo_api_state();
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'X-Robots-Tag', 'noindex' );
	$response->header( 'X-Content-Type-Options', 'nosniff' );
	if ( null !== ( $state['limit'] ?? null ) ) {
		$response->header( 'X-RateLimit-Limit', (string) (int) $state['limit'] );
		$response->header( 'X-RateLimit-Remaining', (string) (int) $state['remaining'] );
	}
	if ( 429 === $status && ! empty( $state['retry'] ) ) {
		$response->header( 'Retry-After', (string) (int) $state['retry'] );
	}
	return $response;
}

/* The answers of the routes (also errors from the parameters and the permission check). */
add_filter(
	'rest_request_after_callbacks',
	static function ( $response, $handler, $request ) {
		return $request instanceof WP_REST_Request && oryxseo_api_enabled() && oryxseo_api_is_own_route( $request->get_route() ) ? oryxseo_api_finish( $response ) : $response;
	},
	99,
	3
);

/* Answers that no route made (unknown route in the namespace, cookie errors). */
add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		return $request instanceof WP_REST_Request && oryxseo_api_enabled() && oryxseo_api_is_own_route( $request->get_route() ) ? oryxseo_api_finish( $response ) : $response;
	},
	99,
	3
);

/*
 * No CORS: the API is for server-to-server use. Remove the CORS headers that WordPress sends for each REST answer
 * (rest_send_cors_headers), also for OPTIONS. Serve the OpenAPI document byte for byte as docs/openapi.json.
 */
add_filter(
	'rest_pre_serve_request',
	static function ( $served, $result, $request ) {
		if ( ! $request instanceof WP_REST_Request || ! oryxseo_api_enabled() || ! oryxseo_api_is_own_route( $request->get_route() ) ) {
			return $served;
		}
		if ( ! headers_sent() ) {
			foreach ( array( 'Access-Control-Allow-Origin', 'Access-Control-Allow-Methods', 'Access-Control-Allow-Credentials', 'Access-Control-Allow-Headers', 'Access-Control-Expose-Headers' ) as $h ) {
				header_remove( $h );
			}
		}
		if ( ! $served && $result instanceof WP_REST_Response && 200 === $result->get_status() && '/' . ORYXSEO_API_NS . '/openapi.json' === strtolower( untrailingslashit( $request->get_route() ) ) && 'GET' === $request->get_method() ) {
			echo oryxseo_api_openapi_json(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON document (Content-Type application/json), made by wp_json_encode().
			return true;
		}
		return $served;
	},
	20,
	3
);

/* ------------------------------------------------------------------ */
/* Lists                                                               */
/* ------------------------------------------------------------------ */

/**
 * The list envelope with the Link header.
 *
 * @param WP_REST_Request $request Request.
 * @param array           $rows    All rows (already filtered and sorted), or the rows of the page when $total is set.
 * @param callable|null   $build   Turns one row into the output object (called for the rows of the page only).
 * @param array           $meta    More meta fields.
 * @param int|null        $total   The total, when $rows holds only the page.
 * @return WP_REST_Response
 */
function oryxseo_api_list_response( WP_REST_Request $request, array $rows, $build = null, array $meta = array(), $total = null ) {
	$page     = max( 1, (int) $request['page'] );
	$per_page = min( ORYXSEO_API_MAX_PAGE, max( 1, (int) $request['per_page'] ) );
	if ( null === $total ) {
		$total = count( $rows );
		$rows  = array_slice( array_values( $rows ), ( $page - 1 ) * $per_page, $per_page );
	}
	$pages = (int) ceil( $total / $per_page );
	$data  = $build ? array_map( $build, $rows ) : array_values( $rows );
	$out   = new WP_REST_Response(
		array(
			'data' => array_values( $data ),
			'meta' => array_merge(
				array(
					'page'         => $page,
					'per_page'     => $per_page,
					'total'        => (int) $total,
					'total_pages'  => $pages,
					'generated_at' => oryxseo_api_time( time() ),
				),
				$meta
			),
		)
	);
	$links = array();
	$base  = rest_url( ltrim( untrailingslashit( $request->get_route() ), '/' ) );
	$query = (array) $request->get_query_params();
	if ( $page < $pages ) {
		$links[] = '<' . add_query_arg( array_map( 'rawurlencode', array_map( 'oryxseo_api_query_value', array_merge( $query, array( 'page' => $page + 1 ) ) ) ), $base ) . '>; rel="next"';
	}
	if ( $page > 1 && $page <= $pages ) {
		$links[] = '<' . add_query_arg( array_map( 'rawurlencode', array_map( 'oryxseo_api_query_value', array_merge( $query, array( 'page' => $page - 1 ) ) ) ), $base ) . '>; rel="prev"';
	}
	if ( $links ) {
		$out->header( 'Link', implode( ', ', $links ) );
	}
	return $out;
}

/**
 * One query value as text (a list becomes a comma list).
 *
 * @param mixed $v Value.
 * @return string
 */
function oryxseo_api_query_value( $v ) {
	return is_array( $v ) ? implode( ',', array_map( 'strval', $v ) ) : (string) $v;
}

/**
 * Unix time of modified_after, or 0.
 *
 * @param WP_REST_Request $request Request.
 * @return int
 */
function oryxseo_api_modified_after( WP_REST_Request $request ) {
	$v = (string) $request['modified_after'];
	return '' === $v ? 0 : (int) strtotime( $v );
}

/* ------------------------------------------------------------------ */
/* Items                                                               */
/* ------------------------------------------------------------------ */

/**
 * The SEO band of a post, as on the dashboard.
 *
 * @param int    $id  Post ID.
 * @param string $key oryxseo_score or oryxseo_readability.
 * @return array [score or null, band].
 */
function oryxseo_api_band( $id, $key ) {
	$has   = metadata_exists( 'post', $id, $key );
	$score = $has ? (int) get_post_meta( $id, $key, true ) : null;
	if ( oryxseo_score_stale( $id ) ) {
		return array( $score, 'outdated' );
	}
	if ( null === $score ) {
		return array( null, 'oryxseo_score' === $key && '' === trim( oryxseo_get( $id, 'oryxseo_focuskw' ) ) ? 'no_keyphrase' : 'not_analysed' );
	}
	return array( $score, oryxseo_rating( $score ) );
}

/**
 * The noindex field as an enum.
 *
 * @param string $v '', noindex or index.
 * @return string default, noindex or index.
 */
function oryxseo_api_noindex_setting( $v ) {
	return in_array( $v, array( 'noindex', 'index' ), true ) ? $v : 'default';
}

/**
 * The link counts of an item, or null when the link index does not know it.
 *
 * @param array|null $c Counts from oryxseo_link_counts().
 * @return array|null
 */
function oryxseo_api_links( $c ) {
	if ( ! is_array( $c ) || empty( $c['indexed'] ) ) {
		return null;
	}
	return array(
		'inbound_total'     => (int) $c['total'],
		'inbound_text'      => (int) $c['text'],
		'inbound_listing'   => (int) $c['listing'],
		'inbound_archive'   => (int) $c['archive'],
		'inbound_menu'      => (int) $c['menu'],
		'outbound_internal' => (int) $c['int'],
		'outbound_external' => (int) $c['ext'],
	);
}

/**
 * The output object of one item. Never the content.
 *
 * @param WP_Post $p      Post.
 * @param array   $counts Link counts.
 * @return array
 */
function oryxseo_api_item( WP_Post $p, array $counts ) {
	$id                    = (int) $p->ID;
	list( $seo, $seo_b )   = oryxseo_api_band( $id, 'oryxseo_score' );
	list( $read, $read_b ) = oryxseo_api_band( $id, 'oryxseo_readability' );
	$related               = json_decode( (string) oryxseo_get( $id, 'oryxseo_related' ), true );
	$image                 = oryxseo_post_image( $p );
	$desc                  = oryxseo_post_description( $p );
	$seo_mod               = (int) get_post_meta( $id, '_oryxseo_modified', true );
	return array(
		'id'                        => $id,
		'type'                      => $p->post_type,
		'title'                     => oryxseo_plain( get_the_title( $p ) ),
		'url'                       => (string) get_permalink( $p ),
		'status'                    => $p->post_status,
		'published'                 => 'publish' === $p->post_status || 'future' === $p->post_status || 'private' === $p->post_status ? oryxseo_api_time( oryxseo_api_gmt_ts( $p->post_date_gmt ) ) : null,
		'modified'                  => oryxseo_api_time( oryxseo_api_gmt_ts( $p->post_modified_gmt ) ),
		'seo_modified'              => oryxseo_api_time( $seo_mod ),
		'focus_keyphrase'           => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_focuskw' ) ),
		'synonyms'                  => oryxseo_api_list( oryxseo_get( $id, 'oryxseo_synonyms' ) ),
		'related_keyphrases'        => array_map(
			static function ( $r ) {
				return array(
					'keyphrase' => (string) ( $r['keyphrase'] ?? '' ),
					'synonyms'  => oryxseo_api_list( (string) ( $r['synonyms'] ?? '' ) ),
				);
			},
			is_array( $related ) ? array_values( $related ) : array()
		),
		'seo_title'                 => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_title' ) ),
		'seo_title_rendered'        => oryxseo_post_title( $p ),
		'meta_description'          => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_description' ) ),
		'meta_description_rendered' => oryxseo_api_str( $desc ),
		'seo_score'                 => $seo,
		'seo_band'                  => $seo_b,
		'readability_score'         => $read,
		'readability_band'          => $read_b,
		'noindex'                   => oryxseo_post_noindex( $p ),
		'noindex_setting'           => oryxseo_api_noindex_setting( oryxseo_get( $id, 'oryxseo_noindex' ) ),
		'nofollow'                  => (bool) oryxseo_get( $id, 'oryxseo_nofollow' ),
		'robots_advanced'           => oryxseo_api_list( oryxseo_get( $id, 'oryxseo_robots_adv' ) ),
		'canonical'                 => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_canonical' ) ),
		'cornerstone'               => (bool) oryxseo_get( $id, 'oryxseo_cornerstone' ),
		'breadcrumbs_title'         => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_bctitle' ) ),
		'social_title'              => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_og_title' ) ),
		'social_description'        => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_og_description' ) ),
		'social_image'              => oryxseo_api_social_image( $id, 'og' ),
		'social_image_rendered'     => $image ? oryxseo_api_str( $image[0] ) : null,
		'x_title'                   => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_tw_title' ) ),
		'x_description'             => oryxseo_api_str( oryxseo_get( $id, 'oryxseo_tw_description' ) ),
		'x_image'                   => oryxseo_api_social_image( $id, 'tw' ),
		'in_sitemap'                => isset( oryxseo_sitemap_sources()[ $p->post_type ] ) && oryxseo_post_in_sitemap( $p ),
		'links'                     => oryxseo_api_links( $counts[ $id ] ?? null ),
	);
}

/**
 * The social image that the item stores (media ID first, then the URL), or null.
 *
 * @param int    $id      Post ID.
 * @param string $network og or tw.
 * @return string|null
 */
function oryxseo_api_social_image( $id, $network ) {
	$media = (int) oryxseo_get( $id, "oryxseo_{$network}_image_id" );
	if ( $media && wp_attachment_is_image( $media ) ) {
		$url = wp_get_attachment_url( $media );
		if ( $url ) {
			return $url;
		}
	}
	return oryxseo_api_str( oryxseo_get( $id, "oryxseo_{$network}_image" ) );
}

/**
 * The statuses of the request (default: publish).
 *
 * @param WP_REST_Request $request Request.
 * @return string[]
 */
function oryxseo_api_statuses( WP_REST_Request $request ) {
	$list = array_values( array_intersect( ORYXSEO_API_STATUSES, (array) $request['status'] ) );
	return $list ? $list : array( 'publish' );
}

/**
 * GET /seo/items.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function oryxseo_api_get_items( WP_REST_Request $request ) {
	$types = oryxseo_post_types();
	$type  = (string) $request['type'];
	if ( '' !== $type ) {
		$types = in_array( $type, $types, true ) ? array( $type ) : array();
	}
	$ids = array();
	if ( $types ) {
		$base = array(
			'post_type'              => $types,
			'post_status'            => oryxseo_api_statuses( $request ),
			'has_password'           => false,
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( '' !== (string) $request['search'] ) {
			$base['s']              = (string) $request['search'];
			$base['search_columns'] = array( 'post_title' );
		}
		$after = oryxseo_api_modified_after( $request );
		if ( $after ) {
			$by_post = get_posts(
				$base + array(
					'date_query' => array(
						array(
							'column'    => 'post_modified_gmt',
							'after'     => gmdate( 'Y-m-d H:i:s', $after ),
							'inclusive' => true,
						),
					),
				)
			);
			$by_meta = get_posts(
				$base + array(
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an API filter on demand.
						array(
							'key'     => '_oryxseo_modified',
							'value'   => $after,
							'compare' => '>=',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
			$ids = array_values( array_unique( array_map( 'intval', array_merge( $by_post, $by_meta ) ) ) );
			sort( $ids );
		} else {
			$ids = array_map( 'intval', get_posts( $base ) );
		}
	}
	$band = (string) $request['band'];
	$read = (string) $request['readability_band'];
	$noi  = $request['noindex'];
	$cor  = $request['cornerstone'];
	if ( '' !== $band || '' !== $read || null !== $noi || null !== $cor ) {
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );
		}
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $band, $read, $noi, $cor ) {
					return ( '' === $band || oryxseo_api_band( $id, 'oryxseo_score' )[1] === $band )
						&& ( '' === $read || oryxseo_api_band( $id, 'oryxseo_readability' )[1] === $read )
						&& ( null === $noi || oryxseo_post_noindex( $id ) === (bool) $noi )
						&& ( null === $cor || (bool) oryxseo_get( $id, 'oryxseo_cornerstone' ) === (bool) $cor );
				}
			)
		);
	}
	$counts = oryxseo_link_counts();
	return oryxseo_api_list_response(
		$request,
		$ids,
		static function ( $id ) use ( $counts ) {
			return oryxseo_api_item( get_post( $id ), $counts );
		}
	);
}

/**
 * GET /seo/items/{id}.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function oryxseo_api_get_item( WP_REST_Request $request ) {
	$p = get_post( (int) $request['id'] );
	if ( ! $p || ! in_array( $p->post_type, oryxseo_post_types(), true ) || '' !== $p->post_password || ! in_array( $p->post_status, oryxseo_api_statuses( $request ), true ) ) {
		return oryxseo_api_error( 'not_found', 'No item with this id, or the item is not available through the API.', 404 );
	}
	$counts = oryxseo_link_counts();
	$item   = oryxseo_api_item( $p, $counts );
	$id     = (int) $p->ID;
	$has    = metadata_exists( 'post', $id, 'oryxseo_score_version' );
	$reason = $item['noindex'] ? oryxseo_noindex_reason( $p ) : '';

	$item['analysis'] = array(
		'seo_score'             => metadata_exists( 'post', $id, 'oryxseo_score' ) ? (int) get_post_meta( $id, 'oryxseo_score', true ) : null,
		'readability_score'     => metadata_exists( 'post', $id, 'oryxseo_readability' ) ? (int) get_post_meta( $id, 'oryxseo_readability', true ) : null,
		'rules_version'         => $has ? (int) get_post_meta( $id, 'oryxseo_score_version', true ) : null,
		'current_rules_version' => ORYXSEO_SCORE_VERSION,
		'outdated'              => oryxseo_score_stale( $id ),
	);
	$item['noindex_reason']    = $item['noindex'] ? oryxseo_api_str( $reason ) : null;
	$item['noindex_confirmed'] = $item['noindex'] && null !== oryxseo_noindex_confirmed( $id );

	// Links out: the items that its text links to, and the items that its rendered page links to (listings, cards).
	$own = json_decode( (string) get_post_meta( $id, '_oryxseo_links', true ), true );
	$out = array();
	if ( is_array( $own ) ) {
		foreach ( array( 'text' => 'out', 'listing' => 'dyn' ) as $via => $field ) {
			foreach ( array_unique( array_map( 'intval', (array) ( $own[ $field ] ?? array() ) ) ) as $target ) {
				if ( $target !== $id && isset( $counts[ $target ] ) && ! isset( $out[ $target ] ) ) {
					$out[ $target ] = oryxseo_api_link_ref( $target, $via );
				}
			}
		}
	}
	// Links in: each published item whose text or page links to this one.
	foreach ( array_chunk( array_keys( $counts ), 500 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
	}
	$in = array();
	foreach ( array_keys( $counts ) as $source ) {
		if ( $source === $id ) {
			continue;
		}
		$data = json_decode( (string) get_post_meta( $source, '_oryxseo_links', true ), true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		if ( in_array( $id, array_map( 'intval', (array) ( $data['out'] ?? array() ) ), true ) ) {
			$in[] = oryxseo_api_link_ref( $source, 'text' );
		} elseif ( in_array( $id, array_map( 'intval', (array) ( $data['dyn'] ?? array() ) ), true ) ) {
			$in[] = oryxseo_api_link_ref( $source, 'listing' );
		}
	}
	$item['links_in']  = $in;
	$item['links_out'] = array_values( $out );
	return new WP_REST_Response( $item );
}

/**
 * A short reference to a linked item.
 *
 * @param int    $id  Post ID.
 * @param string $via text or listing.
 * @return array
 */
function oryxseo_api_link_ref( $id, $via ) {
	return array(
		'id'    => (int) $id,
		'type'  => (string) get_post_type( $id ),
		'title' => oryxseo_plain( get_the_title( $id ) ),
		'url'   => (string) get_permalink( $id ),
		'via'   => $via,
	);
}

/* ------------------------------------------------------------------ */
/* Terms                                                               */
/* ------------------------------------------------------------------ */

/**
 * The output object of one term.
 *
 * @param WP_Term $t Term.
 * @return array
 */
function oryxseo_api_term( WP_Term $t ) {
	$link = get_term_link( $t );
	return array(
		'id'                        => (int) $t->term_id,
		'taxonomy'                  => $t->taxonomy,
		'name'                      => oryxseo_plain( $t->name ),
		'slug'                      => $t->slug,
		'url'                       => is_wp_error( $link ) ? null : (string) $link,
		'count'                     => (int) $t->count,
		'seo_modified'              => oryxseo_api_time( (int) get_term_meta( $t->term_id, '_oryxseo_modified', true ) ),
		'focus_keyphrase'           => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_focuskw' ) ),
		'seo_title'                 => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_title' ) ),
		'seo_title_rendered'        => oryxseo_term_title( $t ),
		'meta_description'          => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_description' ) ),
		'meta_description_rendered' => oryxseo_api_str( oryxseo_term_description( $t ) ),
		'noindex'                   => oryxseo_term_noindex( $t ),
		'noindex_setting'           => oryxseo_api_noindex_setting( oryxseo_get_term( $t, 'oryxseo_noindex' ) ),
		'canonical'                 => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_canonical' ) ),
		'breadcrumbs_title'         => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_bctitle' ) ),
		'social_title'              => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_og_title' ) ),
		'social_description'        => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_og_description' ) ),
		'social_image'              => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_og_image' ) ),
		'x_title'                   => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_tw_title' ) ),
		'x_description'             => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_tw_description' ) ),
		'x_image'                   => oryxseo_api_str( oryxseo_get_term( $t, 'oryxseo_tw_image' ) ),
		'in_sitemap'                => isset( oryxseo_sitemap_sources()[ $t->taxonomy ] ) && $t->count > 0 && ! oryxseo_term_noindex( $t ) && '' === oryxseo_get_term( $t, 'oryxseo_canonical' ),
	);
}

/**
 * GET /seo/terms.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function oryxseo_api_get_terms( WP_REST_Request $request ) {
	$taxes = oryxseo_taxonomies();
	$tax   = (string) $request['taxonomy'];
	if ( '' !== $tax ) {
		$taxes = in_array( $tax, $taxes, true ) ? array( $tax ) : array();
	}
	$terms = array();
	if ( $taxes ) {
		$args  = array(
			'taxonomy'   => $taxes,
			'hide_empty' => false,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
		);
		$after = oryxseo_api_modified_after( $request );
		if ( $after ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an API filter on demand.
				array(
					'key'     => '_oryxseo_modified',
					'value'   => $after,
					'compare' => '>=',
					'type'    => 'NUMERIC',
				),
			);
		}
		if ( '' !== (string) $request['search'] ) {
			$args['name__like'] = (string) $request['search'];
		}
		$found = get_terms( $args );
		$terms = is_array( $found ) ? $found : array();
	}
	$noi = $request['noindex'];
	if ( null !== $noi ) {
		$terms = array_values(
			array_filter(
				$terms,
				static function ( $t ) use ( $noi ) {
					return oryxseo_term_noindex( $t ) === (bool) $noi;
				}
			)
		);
	}
	return oryxseo_api_list_response( $request, $terms, 'oryxseo_api_term' );
}

/* ------------------------------------------------------------------ */
/* Summary, orphans, sitemaps                                          */
/* ------------------------------------------------------------------ */

/**
 * GET /seo/summary: the figures of the SEO dashboard (oryxseo_dashboard_data()).
 *
 * @return WP_REST_Response
 */
function oryxseo_api_get_summary() {
	$rows    = oryxseo_dashboard_data();
	$indexed = array_filter(
		$rows,
		static function ( $r ) {
			return ! $r['noindex'];
		}
	);
	$seo     = array_fill_keys( ORYXSEO_API_SEO_BANDS, 0 );
	$read    = array_fill_keys( ORYXSEO_API_READ_BANDS, 0 );
	$by_type = array();
	foreach ( $rows as $id => $r ) {
		++$seo[ oryxseo_api_band( $id, 'oryxseo_score' )[1] ];
		++$read[ oryxseo_api_band( $id, 'oryxseo_readability' )[1] ];
		$by_type[ $r['post']->post_type ] = ( $by_type[ $r['post']->post_type ] ?? 0 ) + 1;
	}
	$count = static function ( array $list, callable $test ) {
		return count( array_filter( $list, $test ) );
	};
	$built   = (int) get_option( 'oryxseo_links_built' );
	$site    = get_option( 'oryxseo_links_site' );
	$stale   = (int) get_option( 'oryxseo_links_stale' );
	$has_idx = $built && oryxseo_link_counts();
	$dups    = static function ( $field ) use ( $rows ) {
		$groups = oryxseo_duplicates( $rows, $field );
		return array(
			'groups' => count( $groups ),
			'items'  => array_sum( array_map( 'count', $groups ) ),
		);
	};
	$noindex = $count(
		$rows,
		static function ( $r ) {
			return $r['noindex'];
		}
	);
	ksort( $by_type );
	return new WP_REST_Response(
		array(
			'generated_at'                => oryxseo_api_time( time() ),
			'items'                       => count( $rows ),
			'items_by_type'               => (object) $by_type,
			'seo_bands'                   => $seo,
			'readability_bands'           => $read,
			'without_focus_keyphrase'     => $count(
				$indexed,
				static function ( $r ) {
					return '' === $r['kw'];
				}
			),
			'without_seo_title'           => $count(
				$indexed,
				static function ( $r ) {
					return '' === trim( oryxseo_get( $r['post']->ID, 'oryxseo_title' ) );
				}
			),
			'without_meta_description'    => $count(
				$indexed,
				static function ( $r ) {
					return '' === trim( $r['desc'] );
				}
			),
			'meta_description_length_off' => $count(
				$indexed,
				static function ( $r ) {
					$n = mb_strlen( $r['desc'] );
					return '' !== trim( $r['desc'] ) && ( $n < 120 || $n > 156 );
				}
			),
			'without_own_social_image'    => $count(
				$indexed,
				static function ( $r ) {
					return ! $r['image'];
				}
			),
			'noindex'                     => $noindex,
			'noindex_to_check'            => count( oryxseo_noindex_to_check() ),
			'orphaned'                    => $has_idx ? count( oryxseo_orphans() ) : null,
			'linked_only_from_listings'   => $has_idx ? count( oryxseo_listing_only() ) : null,
			'cornerstone'                 => $count(
				$rows,
				static function ( $r ) {
					return (bool) $r['cornerstone'];
				}
			),
			'cornerstone_not_updated'     => $count(
				$rows,
				static function ( $r ) {
					return $r['cornerstone'] && strtotime( $r['post']->post_modified_gmt . ' UTC' ) < time() - 182 * DAY_IN_SECONDS;
				}
			),
			'duplicate_seo_titles'        => $dups( 'title' ),
			'duplicate_meta_descriptions' => $dups( 'desc' ),
			'duplicate_focus_keyphrases'  => $dups( 'kw' ),
			'link_index'                  => array(
				'built_at'    => oryxseo_api_time( $built ),
				'stale_since' => oryxseo_api_time( $stale ),
				'errors'      => is_array( $site ) ? count( (array) ( $site['err'] ?? array() ) ) : 0,
			),
			'sitemap_enabled'             => oryxseo_sitemap_on(),
			'indexnow_enabled'            => (bool) oryxseo_setting( 'indexnow.enabled' ),
			'score_rules_version'         => ORYXSEO_SCORE_VERSION,
		)
	);
}

/**
 * GET /seo/links/orphans.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function oryxseo_api_get_orphans( WP_REST_Request $request ) {
	$built  = (int) get_option( 'oryxseo_links_built' );
	$counts = oryxseo_link_counts();
	$ids    = array();
	if ( $built && $counts ) {
		$ids = 'listing_only' === (string) $request['kind'] ? oryxseo_listing_only() : oryxseo_orphans();
		$ids = array_map( 'intval', $ids );
		sort( $ids );
	}
	return oryxseo_api_list_response(
		$request,
		$ids,
		static function ( $id ) use ( $counts ) {
			$p = get_post( $id );
			return array(
				'id'       => (int) $id,
				'type'     => $p ? $p->post_type : '',
				'title'    => oryxseo_plain( get_the_title( $id ) ),
				'url'      => (string) get_permalink( $id ),
				'modified' => $p ? oryxseo_api_time( oryxseo_api_gmt_ts( $p->post_modified_gmt ) ) : null,
				'links'    => oryxseo_api_links( $counts[ $id ] ?? null ),
			);
		},
		array(
			'link_index_built_at' => oryxseo_api_time( $built ),
		)
	);
}

/**
 * GET /seo/sitemaps.
 *
 * @return WP_REST_Response
 */
function oryxseo_api_get_sitemaps() {
	$on    = oryxseo_sitemap_on();
	$files = array();
	if ( $on ) {
		foreach ( oryxseo_sitemap_sources() as $name => $kind ) {
			$count = 'post' === $kind ? count( oryxseo_sitemap_post_ids( $name ) ) : count( oryxseo_sitemap_term_ids( $name ) );
			$pages = (int) ceil( $count / ORYXSEO_SITEMAP_PER_PAGE );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$files[] = array(
					'name'  => (string) $name,
					'kind'  => 'post' === $kind ? 'post_type' : 'taxonomy',
					'page'  => $i,
					'url'   => oryxseo_sitemap_file_url( $name, $i ),
					'items' => min( ORYXSEO_SITEMAP_PER_PAGE, $count - ( $i - 1 ) * ORYXSEO_SITEMAP_PER_PAGE ),
				);
			}
		}
	}
	return new WP_REST_Response(
		array(
			'enabled'   => $on,
			'index_url' => $on ? oryxseo_sitemap_url() : null,
			'images'    => (bool) oryxseo_setting( 'sitemap.images', true ),
			'total'     => array_sum( wp_list_pluck( $files, 'items' ) ),
			'sitemaps'  => $files,
		)
	);
}

/* ------------------------------------------------------------------ */
/* Redirects and the 404 log                                           */
/* ------------------------------------------------------------------ */

/**
 * GET /redirects.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function oryxseo_api_get_redirects( WP_REST_Request $request ) {
	$records = oryxseo_redirects();
	ksort( $records );
	$status = (string) $request['status'];
	$code   = (int) $request['code'];
	$after  = oryxseo_api_modified_after( $request );
	$hits   = get_option( 'oryxseo_redirect_hits', array() );
	$hits   = is_array( $hits ) ? $hits : array();
	$rows   = array_filter(
		$records,
		static function ( $r ) use ( $status, $code, $after ) {
			return ( '' === $status || $status === $r['status'] ) && ( ! $code || $code === (int) $r['code'] )
				&& ( ! $after || (int) ( $r['modified'] ?? $r['created'] ) >= $after );
		}
	);
	return oryxseo_api_list_response(
		$request,
		$rows,
		static function ( $r ) use ( $hits ) {
			$id = (int) $r['id'];
			return array(
				'id'          => $id,
				'source'      => (string) $r['source'],
				'regex'       => (bool) $r['regex'],
				'destination' => oryxseo_api_str( $r['dest'] ),
				'code'        => (int) $r['code'],
				'query'       => (string) $r['query'],
				'status'      => (string) $r['status'],
				'automatic'   => oryxseo_api_str( $r['auto'] ),
				'post_id'     => ! empty( $r['post'] ) ? (int) $r['post'] : null,
				'note'        => oryxseo_api_str( $r['note'] ),
				'created'     => oryxseo_api_time( (int) $r['created'] ),
				'modified'    => oryxseo_api_time( (int) ( $r['modified'] ?? $r['created'] ) ),
				'hits'        => (int) ( $hits[ $id ][0] ?? 0 ),
				'last_hit'    => oryxseo_api_time( (int) ( $hits[ $id ][1] ?? 0 ) ),
			);
		}
	);
}

/**
 * The date range of the request: [from, to] as Unix times (start of "from", end of "to", site time zone).
 *
 * @param WP_REST_Request $request Request.
 * @return array|WP_Error [from ts, to ts, from Y-m-d, to Y-m-d].
 */
function oryxseo_api_range( WP_REST_Request $request ) {
	$tz   = wp_timezone();
	$read = static function ( $v ) use ( $tz ) {
		$d = date_create_immutable_from_format( '!Y-m-d', (string) $v, $tz );
		return $d && $d->format( 'Y-m-d' ) === $v ? $d : null;
	};
	$to   = '' !== (string) $request['to'] ? $read( (string) $request['to'] ) : new DateTimeImmutable( 'today', $tz );
	if ( ! $to ) {
		return oryxseo_api_error( 'invalid_parameter', 'Invalid parameter: "to" is not a valid date (YYYY-MM-DD).', 400 );
	}
	$from = '' !== (string) $request['from'] ? $read( (string) $request['from'] ) : $to->modify( '-' . ( ORYXSEO_API_DEFAULT_DAYS - 1 ) . ' days' );
	if ( ! $from ) {
		return oryxseo_api_error( 'invalid_parameter', 'Invalid parameter: "from" is not a valid date (YYYY-MM-DD).', 400 );
	}
	if ( $from > $to ) {
		return oryxseo_api_error( 'invalid_date_range', '"from" is after "to".', 400 );
	}
	$days = (int) $from->diff( $to )->days + 1;
	if ( $days > ORYXSEO_API_MAX_DAYS ) {
		return oryxseo_api_error( 'invalid_date_range', sprintf( 'The date range has %1$d days. The maximum is %2$d days.', $days, ORYXSEO_API_MAX_DAYS ), 400 );
	}
	return array( $from->getTimestamp(), $to->modify( '+1 day' )->getTimestamp() - 1, $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) );
}

/**
 * GET /not-found.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function oryxseo_api_get_not_found( WP_REST_Request $request ) {
	$range = oryxseo_api_range( $request );
	if ( is_wp_error( $range ) ) {
		return $range;
	}
	$log  = get_option( 'oryxseo_404_log', array() );
	$rows = array();
	foreach ( is_array( $log ) ? $log : array() as $path => $row ) {
		$last = (int) ( $row[2] ?? 0 );
		if ( $last >= $range[0] && $last <= $range[1] ) {
			$rows[] = array(
				'path'       => (string) $path,
				'hits'       => (int) ( $row[0] ?? 0 ),
				'first_seen' => oryxseo_api_time( (int) ( $row[1] ?? 0 ) ),
				'last_seen'  => oryxseo_api_time( $last ),
				'_last'      => $last,
			);
		}
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			return array( $b['_last'], $a['path'] ) <=> array( $a['_last'], $b['path'] );
		}
	);
	return oryxseo_api_list_response(
		$request,
		$rows,
		static function ( $r ) {
			unset( $r['_last'] );
			return $r;
		},
		array(
			'from' => $range[2],
			'to'   => $range[3],
		)
	);
}

/* ------------------------------------------------------------------ */
/* Settings, root, OpenAPI                                             */
/* ------------------------------------------------------------------ */

/**
 * GET /settings: the settings without secrets.
 *
 * @return WP_REST_Response
 */
function oryxseo_api_get_settings() {
	$s     = oryxseo_settings();
	$named = static function ( array $names, array $labels ) {
		$out = array();
		foreach ( $names as $n ) {
			$out[] = array(
				'name'  => (string) $n,
				'label' => (string) ( $labels[ $n ] ?? $n ),
			);
		}
		return $out;
	};
	$titles = array();
	foreach ( $s['titles'] as $key => $row ) {
		$titles[ (string) $key ] = array(
			'title'       => (string) $row['title'],
			'description' => oryxseo_api_str( $row['desc'] ),
			'noindex'     => (bool) $row['noindex'],
			'sitemap'     => (bool) $row['sitemap'],
			'schema'      => oryxseo_api_str( $row['schema'] ),
		);
	}
	ksort( $titles );
	$logo = (int) $s['org']['logo_id'] ? wp_get_attachment_url( (int) $s['org']['logo_id'] ) : '';
	$img  = (int) $s['social']['image_id'] ? wp_get_attachment_url( (int) $s['social']['image_id'] ) : '';
	$o    = $s['org'];
	return new WP_REST_Response(
		array(
			'separator'        => (string) $s['separator'],
			'content_types'    => $named( oryxseo_post_types(), oryxseo_available_post_types() ),
			'taxonomies'       => $named( oryxseo_taxonomies(), oryxseo_available_taxonomies() ),
			'title_templates'  => (object) $titles,
			'social'           => array(
				'opengraph'     => (bool) $s['social']['opengraph'],
				'x_cards'       => (bool) $s['social']['twitter'],
				'default_image' => oryxseo_api_str( $img ? $img : $s['social']['image'] ),
				'facebook_page' => oryxseo_api_str( $s['social']['facebook'] ),
				'x_site'        => oryxseo_api_str( $s['social']['twitter_site'] ),
				'profiles'      => array_values( array_map( 'strval', (array) $s['social']['profiles'] ) ),
			),
			'organisation'     => array(
				'type'                   => oryxseo_api_str( $o['type'] ),
				'name'                   => oryxseo_api_str( $o['name'] ),
				'alternate_name'         => oryxseo_api_str( $o['alternate'] ),
				'website_alternate_name' => oryxseo_api_str( $o['website_alternate'] ),
				'logo'                   => oryxseo_api_str( $logo ? $logo : $o['logo'] ),
				'description'            => oryxseo_api_str( $o['description'] ),
				'email'                  => oryxseo_api_str( $o['email'] ),
				'phone'                  => oryxseo_api_str( $o['phone'] ),
				'street'                 => oryxseo_api_str( $o['street'] ),
				'locality'               => oryxseo_api_str( $o['locality'] ),
				'region'                 => oryxseo_api_str( $o['region'] ),
				'postal_code'            => oryxseo_api_str( $o['postal'] ),
				'country'                => oryxseo_api_str( $o['country'] ),
				'opening_hours'          => array_values( array_map( 'strval', (array) $o['hours'] ) ),
				'price_range'            => oryxseo_api_str( $o['price_range'] ),
			),
			'verification'     => array(
				'google' => '' !== (string) $s['verify']['google'],
				'bing'   => '' !== (string) $s['verify']['bing'],
			),
			'sitemap'          => array(
				'enabled' => (bool) $s['sitemap']['enabled'],
				'images'  => (bool) $s['sitemap']['images'],
			),
			'indexnow'         => array( 'enabled' => (bool) $s['indexnow']['enabled'] ),
			'redirects'        => array(
				'auto_slug'     => (bool) $s['redirects']['auto_slug'],
				'trash_410'     => (bool) $s['redirects']['trash_410'],
				'log_404'       => (bool) $s['redirects']['log_404'],
				'allowed_hosts' => array_values( array_map( 'strval', (array) $s['redirects']['hosts'] ) ),
			),
			'breadcrumbs'      => array(
				'home_text' => (string) $s['breadcrumbs']['home'],
				'separator' => (string) $s['breadcrumbs']['sep'],
			),
			'attachment_pages' => (string) $s['attachments'],
		)
	);
}

/**
 * GET / (the address of the namespace).
 *
 * @return WP_REST_Response
 */
function oryxseo_api_get_root() {
	$state  = oryxseo_api_state();
	$key    = (array) ( $state['key'] ?? array() );
	$scopes = array_values( (array) ( $key['scopes'] ?? array() ) );
	$routes = array();
	foreach ( oryxseo_api_routes() as $path => $def ) {
		if ( ORYXSEO_API_ANY_KEY === $def['scope'] || in_array( $def['scope'], $scopes, true ) ) {
			$routes[] = array(
				'path'    => $path,
				'method'  => 'GET',
				'scope'   => ORYXSEO_API_ANY_KEY === $def['scope'] ? null : $def['scope'],
				'summary' => $def['summary'],
			);
		}
	}
	list( $per_minute, $per_day ) = $key ? oryxseo_api_limits( $key ) : array( 120, 5000 );
	return new WP_REST_Response(
		array(
			'name'              => 'OryxSEO data API',
			'api_version'       => ORYXSEO_API_VERSION,
			'plugin_version'    => ORYXSEO_VERSION,
			'base_url'          => rest_url( ORYXSEO_API_NS . '/' ),
			'site_url'          => home_url( '/' ),
			'timezone'          => wp_timezone_string(),
			'key_id'            => (string) ( $key['id'] ?? '' ),
			'scopes'            => $scopes,
			'limits'            => array(
				'per_minute' => $per_minute,
				'per_day'    => $per_day,
			),
			'routes'            => $routes,
			'documentation_url' => ORYXSEO_API_DOCS_URL,
			'openapi_url'       => rest_url( ORYXSEO_API_NS . '/openapi.json' ),
		)
	);
}

/**
 * GET /openapi.json. The REST server prints the same document as docs/openapi.json (see rest_pre_serve_request).
 *
 * @return WP_REST_Response
 */
function oryxseo_api_get_openapi() {
	return new WP_REST_Response( oryxseo_api_openapi() );
}

/**
 * The OpenAPI document as text (pretty JSON and a new line at the end). The same bytes on each site: the document
 * has no site address, no date and no translated text.
 *
 * @return string
 */
function oryxseo_api_openapi_json() {
	$json = (string) wp_json_encode( oryxseo_api_openapi(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	// Indent with 2 spaces, not 4 (JSON strings have no line breaks, so only the indentation changes).
	return preg_replace_callback(
		'/^(?: {4})+/m',
		static function ( $m ) {
			return str_repeat( ' ', (int) ( strlen( $m[0] ) / 2 ) );
		},
		$json
	) . "\n";
}

/**
 * The OpenAPI 3.1 document, generated from oryxseo_api_routes() and oryxseo_api_schemas().
 *
 * @return array
 */
function oryxseo_api_openapi() {
	$schemas = oryxseo_api_schemas();
	$paths   = array();
	foreach ( oryxseo_api_routes() as $path => $def ) {
		$params = array();
		foreach ( $def['args'] as $name => $arg ) {
			$in       = str_contains( $path, '{' . $name . '}' ) ? 'path' : 'query';
			$schema   = array_intersect_key( $arg, array_flip( array( 'type', 'enum', 'default', 'minimum', 'maximum', 'pattern', 'maxLength', 'items' ) ) );
			$params[] = array(
				'name'        => $name,
				'in'          => $in,
				'required'    => 'path' === $in,
				'description' => $arg['description'],
				'schema'      => $schema,
			) + ( 'array' === ( $arg['type'] ?? '' ) ? array(
				'style'   => 'form',
				'explode' => false,
			) : array() );
		}
		$data_ref = array( '$ref' => '#/components/schemas/' . $def['schema'] );
		$body     = $def['list'] ? array(
			'type'                 => 'object',
			'required'             => array( 'data', 'meta' ),
			'properties'           => array(
				'data' => array(
					'type'  => 'array',
					'items' => $data_ref,
				),
				'meta' => array( '$ref' => '#/components/schemas/ListMeta' ),
			),
			'additionalProperties' => false,
		) : $data_ref;
		$ok       = array(
			'description' => $def['list'] ? 'A page of the list. The Link header has rel="next" when there is a next page.' : 'The answer.',
			'headers'     => oryxseo_api_openapi_headers( $def['list'] ),
			'content'     => array( 'application/json' => array( 'schema' => $body ) ),
		);
		$responses = array( '200' => $ok );
		foreach ( oryxseo_api_route_errors( $path, $def ) as $status ) {
			$responses[ (string) $status ] = array( '$ref' => '#/components/responses/Error' . $status );
		}
		$paths[ $path ] = array(
			'get' => array(
				'operationId' => oryxseo_api_operation_id( $path ),
				'tags'        => array( $def['tag'] ),
				'summary'     => $def['summary'],
				'description' => $def['description'] . ( ORYXSEO_API_ANY_KEY === $def['scope'] ? ' Scope: any valid key.' : ' Scope: ' . $def['scope'] . '.' ),
				'x-scope'     => ORYXSEO_API_ANY_KEY === $def['scope'] ? null : $def['scope'],
				'parameters'  => $params,
				'responses'   => $responses,
			),
		);
	}
	$responses = array();
	$texts     = array(
		400 => 'A parameter is not valid, the date range is not valid, or the request has a key in the query string.',
		401 => 'The key is missing, unknown, wrong, revoked or expired, or the address is not allowed. The body is the same in each case.',
		403 => 'The key does not have the scope of the route (scope_required), or the request did not use HTTPS (https_required).',
		404 => 'The route or the object does not exist.',
		429 => 'Too many requests for this key (rate_limited), or too many failed authentications from this address (too_many_failures). Wait for the seconds in Retry-After.',
	);
	foreach ( $texts as $status => $text ) {
		$responses[ 'Error' . $status ] = array(
			'description' => $text,
			'headers'     => oryxseo_api_openapi_headers( false, 429 === $status ),
			'content'     => array( 'application/json' => array( 'schema' => array( '$ref' => '#/components/schemas/Error' ) ) ),
		);
	}
	return array(
		'openapi'           => '3.1.0',
		'info'              => array(
			'title'       => 'OryxSEO data API',
			'version'     => ORYXSEO_VERSION,
			'summary'     => 'Read-only access to the SEO data of a WordPress site that runs OryxSEO.',
			'description' => "Each route is GET and needs an API key (SEO → API keys in wp-admin). Send the key in the header \"Authorization: Bearer <key>\" or \"X-Api-Key: <key>\", never in the URL. Only HTTPS.\n\nLimits for each key: 120 requests in a minute and 5,000 in a day (defaults; the site can change them). 20 failed authentications from one address in 10 minutes block the address for 10 minutes.\n\nLists: page and per_page (default 50, maximum 200), the envelope {data, meta} and a Link header with rel=\"next\". Times: ISO 8601 UTC with Z. Missing values: null.\n\nDocumentation: " . ORYXSEO_API_DOCS_URL,
			'license'     => array(
				'name'       => 'GPL-3.0-or-later',
				'identifier' => 'GPL-3.0-or-later',
			),
		),
		'servers'           => array(
			array(
				'url'         => '{site}/wp-json/' . ORYXSEO_API_NS,
				'description' => 'The address of the WordPress site, without a slash at the end.',
				'variables'   => array(
					'site' => array( 'default' => 'https://example.com' ),
				),
			),
		),
		'security'          => array(
			array( 'bearerKey' => array() ),
			array( 'headerKey' => array() ),
		),
		'tags'              => array(
			array(
				'name'        => 'General',
				'description' => 'The API itself.',
			),
			array(
				'name'        => 'SEO',
				'description' => 'Scope seo:read.',
			),
			array(
				'name'        => 'Redirects',
				'description' => 'Scope redirects:read.',
			),
			array(
				'name'        => 'Settings',
				'description' => 'Scope settings:read.',
			),
		),
		'paths'             => $paths,
		'components'        => array(
			'securitySchemes' => array(
				'bearerKey' => array(
					'type'        => 'http',
					'scheme'      => 'bearer',
					'description' => 'Authorization: Bearer oryxseo_<key id>_<secret>',
				),
				'headerKey' => array(
					'type'        => 'apiKey',
					'in'          => 'header',
					'name'        => 'X-Api-Key',
					'description' => 'For hosts that remove the Authorization header.',
				),
			),
			'headers'         => oryxseo_api_openapi_header_defs(),
			'responses'       => $responses,
			'schemas'         => $schemas,
		),
		'x-scopes'          => array(
			'seo:read'       => 'Items, terms, scores, the dashboard summary, the link index and the sitemaps.',
			'redirects:read' => 'The redirects and the 404 log. The 404 log can hold addresses that visitors typed.',
			'settings:read'  => 'The settings that are not secret.',
		),
		'x-rate-limits'     => array(
			'per_minute'            => 120,
			'per_day'               => 5000,
			'failed_auth_limit'     => ORYXSEO_API_FAIL_LIMIT,
			'failed_auth_window_s'  => ORYXSEO_API_FAIL_WINDOW,
			'failed_auth_block_s'   => ORYXSEO_API_FAIL_BLOCK,
		),
	);
}

/**
 * The error statuses that a route can give.
 *
 * @param string $path Path.
 * @param array  $def  Route definition.
 * @return int[]
 */
function oryxseo_api_route_errors( $path, array $def ) {
	$out = array( 400, 401, 403 ); // 403: scope_required, or https_required on each route.
	if ( str_contains( $path, '{' ) ) {
		$out[] = 404;
	}
	$out[] = 429;
	return $out;
}

/**
 * The operationId of a path: "/seo/items/{id}" → "getSeoItemsById".
 *
 * @param string $path Path.
 * @return string
 */
function oryxseo_api_operation_id( $path ) {
	if ( '/' === $path ) {
		return 'getRoot';
	}
	$path  = str_replace( array( '.json', '{id}' ), array( '', 'by-id' ), $path );
	$parts = preg_split( '/[\/_-]+/', $path, -1, PREG_SPLIT_NO_EMPTY );
	return 'get' . implode( '', array_map( 'ucfirst', $parts ) );
}

/**
 * The headers of an answer in the OpenAPI document.
 *
 * @param bool $list  A list (Link header).
 * @param bool $retry A 429 (Retry-After header).
 * @return array
 */
function oryxseo_api_openapi_headers( $list, $retry = false ) {
	$names = array( 'Cache-Control', 'X-RateLimit-Limit', 'X-RateLimit-Remaining' );
	if ( $list ) {
		$names[] = 'Link';
	}
	if ( $retry ) {
		$names[] = 'Retry-After';
	}
	$h = array();
	foreach ( $names as $name ) {
		$h[ $name ] = array( '$ref' => '#/components/headers/' . $name );
	}
	return $h;
}

/** The headers of the answers, for components/headers. */
function oryxseo_api_openapi_header_defs() {
	$int = array( 'type' => 'integer' );
	return array(
		'Cache-Control'         => array(
			'description' => 'Always no-store.',
			'schema'      => array( 'type' => 'string' ),
		),
		'X-RateLimit-Limit'     => array(
			'description' => 'The requests that the key can send in one minute. Before the key is checked (400 key_in_query, 401, 403 https_required, 429 too_many_failures): the failed authentications that an address can have in 10 minutes.',
			'schema'      => $int,
		),
		'X-RateLimit-Remaining' => array(
			'description' => 'The requests that are left: the smaller of the minute and the day. Before the key is checked: the failed authentications that the address has left.',
			'schema'      => $int,
		),
		'Link'                  => array(
			'description' => 'The next and the previous page (rel="next", rel="prev").',
			'schema'      => array( 'type' => 'string' ),
		),
		'Retry-After'           => array(
			'description' => 'Seconds to wait.',
			'schema'      => $int,
		),
	);
}

/**
 * The schemas of the answers (JSON Schema 2020-12, as OpenAPI 3.1 uses). Each has one example with invented data.
 *
 * @return array
 */
function oryxseo_api_schemas() {
	$s     = static function ( $type, $desc, array $extra = array() ) {
		return array(
			'type'        => $type,
			'description' => $desc,
		) + $extra;
	};
	$ns    = static function ( $desc, array $extra = array() ) use ( $s ) {
		return $s( array( 'string', 'null' ), $desc, $extra );
	};
	$time  = static function ( $desc, $nullable = false ) use ( $s ) {
		return $s( $nullable ? array( 'string', 'null' ) : 'string', $desc, array( 'format' => 'date-time' ) );
	};
	$obj   = static function ( $desc, array $props, array $extra = array() ) {
		return array(
			'type'        => 'object',
			'description' => $desc,
			'required'    => array_keys( $props ),
			'properties'  => $props,
		) + $extra;
	};
	$strs  = static function ( $desc ) {
		return array(
			'type'        => 'array',
			'description' => $desc,
			'items'       => array( 'type' => 'string' ),
		);
	};
	$ref   = static function ( $name ) {
		return array( '$ref' => '#/components/schemas/' . $name );
	};
	$links = $obj(
		'The link counts from the link index. null when the link index does not know the item yet.',
		array(
			'inbound_total'     => $s( 'integer', 'The number of sources that link to the item: items, listings, archive pages and the menu.' ),
			'inbound_text'      => $s( 'integer', 'Other items that link to it in their text.' ),
			'inbound_listing'   => $s( 'integer', 'Other items that link to it only in their rendered page (listings, cards).' ),
			'inbound_archive'   => $s( 'integer', 'Archive pages (category pages, content type archives) that link to it.' ),
			'inbound_menu'      => $s( 'integer', '1 when the header or footer menu links to it, else 0.' ),
			'outbound_internal' => $s( 'integer', 'Links in its text to pages of this site.' ),
			'outbound_external' => $s( 'integer', 'Links in its text to other sites.' ),
		)
	);
	$links_ref     = array(
		'anyOf'       => array(
			$ref( 'ItemLinks' ),
			array( 'type' => 'null' ),
		),
		'description' => 'The link counts. null when the link index does not know the item yet.',
	);
	$links_example = array(
		'inbound_total'     => 4,
		'inbound_text'      => 2,
		'inbound_listing'   => 0,
		'inbound_archive'   => 1,
		'inbound_menu'      => 1,
		'outbound_internal' => 3,
		'outbound_external' => 1,
	);

	$item_props = array(
		'id'                        => $s( 'integer', 'The post ID.' ),
		'type'                      => $s( 'string', 'The content type (post type name).' ),
		'title'                     => $s( 'string', 'The title of the item (plain text).' ),
		'url'                       => $s( 'string', 'The permalink.' ),
		'status'                    => $s( 'string', 'The post status.', array( 'enum' => ORYXSEO_API_STATUSES ) ),
		'published'                 => $time( 'The publication time. null for drafts and pending items.', true ),
		'modified'                  => $time( 'The last change of the item.' ),
		'seo_modified'              => $time( 'The last change of an SEO field or score. null when no change was recorded (before version 1.1.0).', true ),
		'focus_keyphrase'           => $ns( 'The focus keyphrase.' ),
		'synonyms'                  => $strs( 'The synonyms of the focus keyphrase.' ),
		'related_keyphrases'        => array(
			'type'        => 'array',
			'description' => 'Up to 4 related keyphrases.',
			'items'       => $obj(
				'A related keyphrase.',
				array(
					'keyphrase' => $s( 'string', 'The keyphrase.' ),
					'synonyms'  => $strs( 'Its synonyms.' ),
				)
			),
		),
		'seo_title'                 => $ns( 'The SEO title that the item stores (can contain variables such as %%title%%). null: the template of the content type is used.' ),
		'seo_title_rendered'        => $s( 'string', 'The SEO title as the page head prints it.' ),
		'meta_description'          => $ns( 'The meta description that the item stores. null: the template is used.' ),
		'meta_description_rendered' => $ns( 'The meta description as the page head prints it. null: no description.' ),
		'seo_score'                 => $s( array( 'integer', 'null' ), 'The SEO score, 0 to 100. null: not analysed or no focus keyphrase.', array( 'minimum' => 0, 'maximum' => 100 ) ),
		'seo_band'                  => $s( 'string', 'good (71-100), ok (41-70), bad (0-40), no_keyphrase, not_analysed, or outdated (the score comes from older rules).', array( 'enum' => ORYXSEO_API_SEO_BANDS ) ),
		'readability_score'         => $s( array( 'integer', 'null' ), 'The readability score, 0 to 100. null: not analysed.', array( 'minimum' => 0, 'maximum' => 100 ) ),
		'readability_band'          => $s( 'string', 'good, ok, bad, not_analysed or outdated.', array( 'enum' => ORYXSEO_API_READ_BANDS ) ),
		'noindex'                   => $s( 'boolean', 'true: the item is not in search results (its own setting, else the setting of the content type).' ),
		'noindex_setting'           => $s( 'string', 'The setting of the item: default (the content type decides), noindex or index.', array( 'enum' => array( 'default', 'noindex', 'index' ) ) ),
		'nofollow'                  => $s( 'boolean', 'true: the robots meta tag has nofollow.' ),
		'robots_advanced'           => $strs( 'More robots values: noarchive, nosnippet, noimageindex.' ),
		'canonical'                 => $ns( 'The canonical URL that the item stores. null: its own URL.' ),
		'cornerstone'               => $s( 'boolean', 'true: cornerstone content.' ),
		'breadcrumbs_title'         => $ns( 'The breadcrumbs title.' ),
		'social_title'              => $ns( 'The Facebook (Open Graph) title.' ),
		'social_description'        => $ns( 'The Facebook (Open Graph) description.' ),
		'social_image'              => $ns( 'The Facebook (Open Graph) image that the item stores.' ),
		'social_image_rendered'     => $ns( 'The image that the page head prints: the stored image, else the featured image, the first image or the default image.' ),
		'x_title'                   => $ns( 'The X title.' ),
		'x_description'             => $ns( 'The X description.' ),
		'x_image'                   => $ns( 'The X image.' ),
		'in_sitemap'                => $s( 'boolean', 'true: the item is in the XML sitemap.' ),
		'links'                     => $links_ref,
	);
	$item_example = array(
		'id'                        => 42,
		'type'                      => 'post',
		'title'                     => 'How to choose solar garden lights',
		'url'                       => 'https://example.com/solar-garden-lights/',
		'status'                    => 'publish',
		'published'                 => '2026-10-14T08:30:00Z',
		'modified'                  => '2026-11-20T16:05:12Z',
		'seo_modified'              => '2026-11-20T16:05:13Z',
		'focus_keyphrase'           => 'solar garden lights',
		'synonyms'                  => array( 'solar lamps', 'garden lamps' ),
		'related_keyphrases'        => array(
			array(
				'keyphrase' => 'outdoor lighting',
				'synonyms'  => array(),
			),
		),
		'seo_title'                 => '%%title%% %%sep%% %%sitename%%',
		'seo_title_rendered'        => 'How to choose solar garden lights - Example Garden Shop',
		'meta_description'          => 'Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them.',
		'meta_description_rendered' => 'Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them.',
		'seo_score'                 => 78,
		'seo_band'                  => 'good',
		'readability_score'         => 64,
		'readability_band'          => 'ok',
		'noindex'                   => false,
		'noindex_setting'           => 'default',
		'nofollow'                  => false,
		'robots_advanced'           => array(),
		'canonical'                 => null,
		'cornerstone'               => true,
		'breadcrumbs_title'         => null,
		'social_title'              => null,
		'social_description'        => null,
		'social_image'              => null,
		'social_image_rendered'     => 'https://example.com/wp-content/uploads/2026/10/garden-lights.jpg',
		'x_title'                   => null,
		'x_description'             => null,
		'x_image'                   => null,
		'in_sitemap'                => true,
		'links'                     => $links_example,
	);
	$item                = $obj( 'The SEO data of one item. Never the content of the item.', $item_props );
	$item['examples']    = array( $item_example );
	$link_ref            = $obj(
		'A linked item.',
		array(
			'id'    => $s( 'integer', 'The post ID.' ),
			'type'  => $s( 'string', 'The content type.' ),
			'title' => $s( 'string', 'The title.' ),
			'url'   => $s( 'string', 'The permalink.' ),
			'via'   => $s( 'string', 'text: a link in the text. listing: a link only in the rendered page (a listing or a card).', array( 'enum' => array( 'text', 'listing' ) ) ),
		)
	);
	$detail_props        = $item_props + array(
		'analysis'          => $obj(
			'The stored results of the analysis. The analysis runs in the editor; the plugin stores the two scores and the rules version.',
			array(
				'seo_score'             => $s( array( 'integer', 'null' ), 'The stored SEO score, also when it is outdated.' ),
				'readability_score'     => $s( array( 'integer', 'null' ), 'The stored readability score, also when it is outdated.' ),
				'rules_version'         => $s( array( 'integer', 'null' ), 'The version of the rules that made the scores.' ),
				'current_rules_version' => $s( 'integer', 'The version of the rules of this plugin version.' ),
				'outdated'              => $s( 'boolean', 'true: the scores come from older rules. Run "Analyse all content" again.' ),
			)
		),
		'noindex_reason'    => $ns( 'Why the item is not in search results on purpose (for example the setting of its content type). null when there is no known reason.' ),
		'noindex_confirmed' => $s( 'boolean', 'true: a person confirmed on the dashboard that the noindex is correct.' ),
		'links_in'          => array(
			'type'        => 'array',
			'description' => 'The published items that link to this item.',
			'items'       => $ref( 'LinkRef' ),
		),
		'links_out'         => array(
			'type'        => 'array',
			'description' => 'The published items that this item links to.',
			'items'       => $ref( 'LinkRef' ),
		),
	);
	$detail              = $obj( 'The SEO data of one item, with the stored analysis results and the links in and out.', $detail_props );
	$detail['examples']  = array(
		$item_example + array(
			'analysis'          => array(
				'seo_score'             => 78,
				'readability_score'     => 64,
				'rules_version'         => ORYXSEO_SCORE_VERSION,
				'current_rules_version' => ORYXSEO_SCORE_VERSION,
				'outdated'              => false,
			),
			'noindex_reason'    => null,
			'noindex_confirmed' => false,
			'links_in'          => array(
				array(
					'id'    => 17,
					'type'  => 'page',
					'title' => 'Garden lighting',
					'url'   => 'https://example.com/garden-lighting/',
					'via'   => 'text',
				),
			),
			'links_out'         => array(),
		),
	);
	$term                = $obj(
		'The SEO data of one term.',
		array(
			'id'                        => $s( 'integer', 'The term ID.' ),
			'taxonomy'                  => $s( 'string', 'The taxonomy.' ),
			'name'                      => $s( 'string', 'The name.' ),
			'slug'                      => $s( 'string', 'The slug.' ),
			'url'                       => $ns( 'The address of the term archive.' ),
			'count'                     => $s( 'integer', 'The number of items with this term.' ),
			'seo_modified'              => $time( 'The last change of an SEO field. null when no change was recorded.', true ),
			'focus_keyphrase'           => $ns( 'The focus keyphrase.' ),
			'seo_title'                 => $ns( 'The stored SEO title.' ),
			'seo_title_rendered'        => $s( 'string', 'The SEO title as the page head prints it.' ),
			'meta_description'          => $ns( 'The stored meta description.' ),
			'meta_description_rendered' => $ns( 'The meta description as the page head prints it.' ),
			'noindex'                   => $s( 'boolean', 'true: not in search results.' ),
			'noindex_setting'           => $s( 'string', 'default, noindex or index.', array( 'enum' => array( 'default', 'noindex', 'index' ) ) ),
			'canonical'                 => $ns( 'The stored canonical URL.' ),
			'breadcrumbs_title'         => $ns( 'The breadcrumbs title.' ),
			'social_title'              => $ns( 'The Facebook (Open Graph) title.' ),
			'social_description'        => $ns( 'The Facebook (Open Graph) description.' ),
			'social_image'              => $ns( 'The Facebook (Open Graph) image URL.' ),
			'x_title'                   => $ns( 'The X title.' ),
			'x_description'             => $ns( 'The X description.' ),
			'x_image'                   => $ns( 'The X image URL.' ),
			'in_sitemap'                => $s( 'boolean', 'true: the term is in the XML sitemap.' ),
		)
	);
	$term['examples']    = array(
		array(
			'id'                        => 5,
			'taxonomy'                  => 'category',
			'name'                      => 'Lighting',
			'slug'                      => 'lighting',
			'url'                       => 'https://example.com/category/lighting/',
			'count'                     => 12,
			'seo_modified'              => null,
			'focus_keyphrase'           => null,
			'seo_title'                 => null,
			'seo_title_rendered'        => 'Lighting - Example Garden Shop',
			'meta_description'          => null,
			'meta_description_rendered' => null,
			'noindex'                   => false,
			'noindex_setting'           => 'default',
			'canonical'                 => null,
			'breadcrumbs_title'         => null,
			'social_title'              => null,
			'social_description'        => null,
			'social_image'              => null,
			'x_title'                   => null,
			'x_description'             => null,
			'x_image'                   => null,
			'in_sitemap'                => true,
		),
	);
	$linked              = $obj(
		'An item from the link index.',
		array(
			'id'       => $s( 'integer', 'The post ID.' ),
			'type'     => $s( 'string', 'The content type.' ),
			'title'    => $s( 'string', 'The title.' ),
			'url'      => $s( 'string', 'The permalink.' ),
			'modified' => $time( 'The last change of the item.', true ),
			'links'    => $links_ref,
		)
	);
	$linked['examples']  = array(
		array(
			'id'       => 88,
			'type'     => 'page',
			'title'    => 'Old price list',
			'url'      => 'https://example.com/old-price-list/',
			'modified' => '2025-03-02T10:00:00Z',
			'links'    => array(
				'inbound_total'     => 0,
				'inbound_text'      => 0,
				'inbound_listing'   => 0,
				'inbound_archive'   => 0,
				'inbound_menu'      => 0,
				'outbound_internal' => 2,
				'outbound_external' => 0,
			),
		),
	);
	$band_counts = static function ( array $bands, $desc ) use ( $s ) {
		$props = array();
		foreach ( $bands as $b ) {
			$props[ $b ] = $s( 'integer', 'Items in the band ' . $b . '.' );
		}
		return array(
			'type'        => 'object',
			'description' => $desc,
			'required'    => $bands,
			'properties'  => $props,
		);
	};
	$dup                 = $obj(
		'Groups of items that share the same value (items that are not in search results do not count).',
		array(
			'groups' => $s( 'integer', 'The number of groups.' ),
			'items'  => $s( 'integer', 'The number of items in the groups.' ),
		)
	);
	$summary             = $obj(
		'The figures of the SEO dashboard. Published items of the content types with SEO fields.',
		array(
			'generated_at'                => $time( 'The time of the answer.' ),
			'items'                       => $s( 'integer', 'Published items.' ),
			'items_by_type'               => array(
				'type'                 => 'object',
				'description'          => 'Published items for each content type.',
				'additionalProperties' => array( 'type' => 'integer' ),
			),
			'seo_bands'                   => $band_counts( ORYXSEO_API_SEO_BANDS, 'Items in each SEO band.' ),
			'readability_bands'           => $band_counts( ORYXSEO_API_READ_BANDS, 'Items in each readability band.' ),
			'without_focus_keyphrase'     => $s( 'integer', 'Items in search results without a focus keyphrase.' ),
			'without_seo_title'           => $s( 'integer', 'Items in search results without an own SEO title (the template is used).' ),
			'without_meta_description'    => $s( 'integer', 'Items in search results without a meta description.' ),
			'meta_description_length_off' => $s( 'integer', 'Items in search results with a meta description shorter than 120 or longer than 156 characters.' ),
			'without_own_social_image'    => $s( 'integer', 'Items in search results that use the default social image or no image.' ),
			'noindex'                     => $s( 'integer', 'Items that are not in search results.' ),
			'noindex_to_check'            => $s( 'integer', 'Items with noindex that nobody confirmed and that have no known reason.' ),
			'orphaned'                    => $s( array( 'integer', 'null' ), 'Orphaned items. null until the link index was built.' ),
			'linked_only_from_listings'   => $s( array( 'integer', 'null' ), 'Items that only listings, archive pages or menus link to. null until the link index was built.' ),
			'cornerstone'                 => $s( 'integer', 'Cornerstone items.' ),
			'cornerstone_not_updated'     => $s( 'integer', 'Cornerstone items not changed in 6 months.' ),
			'duplicate_seo_titles'        => $dup,
			'duplicate_meta_descriptions' => $dup,
			'duplicate_focus_keyphrases'  => $dup,
			'link_index'                  => $obj(
				'The state of the link index.',
				array(
					'built_at'    => $time( 'The last full rebuild. null: never.', true ),
					'stale_since' => $time( 'Content, terms or menus changed after the rebuild at this time. null: up to date.', true ),
					'errors'      => $s( 'integer', 'Pages that the last rebuild could not read.' ),
				)
			),
			'sitemap_enabled'             => $s( 'boolean', 'true: the XML sitemap of OryxSEO is on.' ),
			'indexnow_enabled'            => $s( 'boolean', 'true: IndexNow is on.' ),
			'score_rules_version'         => $s( 'integer', 'The version of the scoring rules.' ),
		)
	);
	$summary['examples'] = array(
		array(
			'generated_at'                => '2026-12-02T03:00:00Z',
			'items'                       => 64,
			'items_by_type'               => array(
				'page' => 14,
				'post' => 50,
			),
			'seo_bands'                   => array(
				'good'         => 31,
				'ok'           => 12,
				'bad'          => 4,
				'no_keyphrase' => 9,
				'not_analysed' => 6,
				'outdated'     => 2,
			),
			'readability_bands'           => array(
				'good'         => 40,
				'ok'           => 13,
				'bad'          => 3,
				'not_analysed' => 6,
				'outdated'     => 2,
			),
			'without_focus_keyphrase'     => 8,
			'without_seo_title'           => 37,
			'without_meta_description'    => 5,
			'meta_description_length_off' => 11,
			'without_own_social_image'    => 7,
			'noindex'                     => 3,
			'noindex_to_check'            => 1,
			'orphaned'                    => 2,
			'linked_only_from_listings'   => 15,
			'cornerstone'                 => 6,
			'cornerstone_not_updated'     => 1,
			'duplicate_seo_titles'        => array(
				'groups' => 1,
				'items'  => 2,
			),
			'duplicate_meta_descriptions' => array(
				'groups' => 0,
				'items'  => 0,
			),
			'duplicate_focus_keyphrases'  => array(
				'groups' => 2,
				'items'  => 4,
			),
			'link_index'                  => array(
				'built_at'    => '2026-12-01T22:10:00Z',
				'stale_since' => null,
				'errors'      => 0,
			),
			'sitemap_enabled'             => true,
			'indexnow_enabled'            => false,
			'score_rules_version'         => ORYXSEO_SCORE_VERSION,
		),
	);
	$sitemaps             = $obj(
		'The XML sitemaps.',
		array(
			'enabled'   => $s( 'boolean', 'true: the XML sitemap of OryxSEO is on.' ),
			'index_url' => $ns( 'The address of the sitemap index. null when the sitemap is off.' ),
			'images'    => $s( 'boolean', 'true: the sitemaps list the images of each item.' ),
			'total'     => $s( 'integer', 'The URLs in all sitemap files.' ),
			'sitemaps'  => array(
				'type'        => 'array',
				'description' => 'The sitemap files. Empty when the sitemap is off.',
				'items'       => $obj(
					'One sitemap file.',
					array(
						'name'  => $s( 'string', 'The post type or the taxonomy.' ),
						'kind'  => $s( 'string', 'post_type or taxonomy.', array( 'enum' => array( 'post_type', 'taxonomy' ) ) ),
						'page'  => $s( 'integer', 'The page of the file (1,000 URLs on each page).' ),
						'url'   => $s( 'string', 'The address of the file.' ),
						'items' => $s( 'integer', 'The URLs in the file.' ),
					)
				),
			),
		)
	);
	$sitemaps['examples'] = array(
		array(
			'enabled'   => true,
			'index_url' => 'https://example.com/sitemap.xml',
			'images'    => true,
			'total'     => 69,
			'sitemaps'  => array(
				array(
					'name'  => 'post',
					'kind'  => 'post_type',
					'page'  => 1,
					'url'   => 'https://example.com/post-sitemap.xml',
					'items' => 50,
				),
				array(
					'name'  => 'page',
					'kind'  => 'post_type',
					'page'  => 1,
					'url'   => 'https://example.com/page-sitemap.xml',
					'items' => 14,
				),
				array(
					'name'  => 'category',
					'kind'  => 'taxonomy',
					'page'  => 1,
					'url'   => 'https://example.com/category-sitemap.xml',
					'items' => 5,
				),
			),
		),
	);
	$redirect             = $obj(
		'One redirect.',
		array(
			'id'          => $s( 'integer', 'The redirect ID.' ),
			'source'      => $s( 'string', 'The path (or the regular expression) that the redirect matches.' ),
			'regex'       => $s( 'boolean', 'true: source is a regular expression.' ),
			'destination' => $ns( 'The destination path or URL. null for 410 and 451.' ),
			'code'        => $s( 'integer', 'The HTTP status code.', array( 'enum' => ORYXSEO_REDIRECT_CODES ) ),
			'query'       => $s( 'string', 'The query string mode: ignore, pass or exact.', array( 'enum' => array( 'ignore', 'pass', 'exact' ) ) ),
			'status'      => $s( 'string', 'active, off or suggested.', array( 'enum' => array( 'active', 'off', 'suggested' ) ) ),
			'automatic'   => $s( array( 'string', 'null' ), 'Why the plugin made it: slug (a changed URL), trash, import or 404. null: a person made it.', array( 'enum' => array( 'slug', 'trash', 'import', '404', null ) ) ),
			'post_id'     => $s( array( 'integer', 'null' ), 'The item that the redirect belongs to.' ),
			'note'        => $ns( 'The note.' ),
			'created'     => $time( 'The time when it was made.' ),
			'modified'    => $time( 'The last change of the redirect.' ),
			'hits'        => $s( 'integer', 'The number of times it redirected.' ),
			'last_hit'    => $time( 'The last time it redirected.', true ),
		)
	);
	$redirect['examples'] = array(
		array(
			'id'          => 3,
			'source'      => '/old-garden-lights/',
			'regex'       => false,
			'destination' => '/solar-garden-lights/',
			'code'        => 301,
			'query'       => 'ignore',
			'status'      => 'active',
			'automatic'   => 'slug',
			'post_id'     => 42,
			'note'        => null,
			'created'     => '2026-10-20T09:12:44Z',
			'modified'    => '2026-10-20T09:12:44Z',
			'hits'        => 17,
			'last_hit'    => '2026-12-01T18:40:02Z',
		),
	);
	$not_found             = $obj(
		'One path of the 404 log.',
		array(
			'path'       => $s( 'string', 'The path, without query string.' ),
			'hits'       => $s( 'integer', 'The number of requests.' ),
			'first_seen' => $time( 'The first request.', true ),
			'last_seen'  => $time( 'The last request.', true ),
		)
	);
	$not_found['examples'] = array(
		array(
			'path'       => '/garden-light/',
			'hits'       => 5,
			'first_seen' => '2026-11-28T07:01:10Z',
			'last_seen'  => '2026-12-01T21:15:00Z',
		),
	);
	$named = $obj(
		'A content type or a taxonomy.',
		array(
			'name'  => $s( 'string', 'The name.' ),
			'label' => $s( 'string', 'The label in the language of the site.' ),
		)
	);
	$settings             = $obj(
		'The settings that are not secret.',
		array(
			'separator'        => $s( 'string', 'The title separator.' ),
			'content_types'    => array(
				'type'        => 'array',
				'description' => 'The content types with SEO fields.',
				'items'       => $named,
			),
			'taxonomies'       => array(
				'type'        => 'array',
				'description' => 'The taxonomies with SEO fields.',
				'items'       => $named,
			),
			'title_templates'  => array(
				'type'                 => 'object',
				'description'          => 'The templates for each content type, each taxonomy (tax-<name>) and the special pages (home, author, ptarchive, archive, search, 404).',
				'additionalProperties' => $obj(
					'The templates of one context.',
					array(
						'title'       => $s( 'string', 'The SEO title template.' ),
						'description' => $ns( 'The meta description template.' ),
						'noindex'     => $s( 'boolean', 'true: noindex by default.' ),
						'sitemap'     => $s( 'boolean', 'true: in the sitemap.' ),
						'schema'      => $ns( 'The schema type, for example Article.' ),
					)
				),
			),
			'social'           => $obj(
				'Social settings.',
				array(
					'opengraph'     => $s( 'boolean', 'Open Graph tags on.' ),
					'x_cards'       => $s( 'boolean', 'X card tags on.' ),
					'default_image' => $ns( 'The default share image.' ),
					'facebook_page' => $ns( 'The Facebook page URL.' ),
					'x_site'        => $ns( 'The X account of the site.' ),
					'profiles'      => $strs( 'Other social profile URLs.' ),
				)
			),
			'organisation'     => $obj(
				'The organisation or local business of the schema (public data that the page head prints).',
				array(
					'type'                   => $ns( 'The schema type. null: no organisation schema.' ),
					'name'                   => $ns( 'The name.' ),
					'alternate_name'         => $ns( 'Another name.' ),
					'website_alternate_name' => $ns( 'Another name of the website.' ),
					'logo'                   => $ns( 'The logo URL.' ),
					'description'            => $ns( 'The description.' ),
					'email'                  => $ns( 'The public e-mail address.' ),
					'phone'                  => $ns( 'The public telephone number.' ),
					'street'                 => $ns( 'The street address.' ),
					'locality'               => $ns( 'The town or city.' ),
					'region'                 => $ns( 'The region.' ),
					'postal_code'            => $ns( 'The postal code.' ),
					'country'                => $ns( 'The country code.' ),
					'opening_hours'          => $strs( 'Opening hours, for example "Mo-Fr 08:00-17:00".' ),
					'price_range'            => $ns( 'The price range.' ),
				)
			),
			'verification'     => $obj(
				'Whether a verification code is set. The codes are not in the answer.',
				array(
					'google' => $s( 'boolean', 'A Google Search Console code is set.' ),
					'bing'   => $s( 'boolean', 'A Bing Webmaster Tools code is set.' ),
				)
			),
			'sitemap'          => $obj(
				'Sitemap settings.',
				array(
					'enabled' => $s( 'boolean', 'The sitemap is on.' ),
					'images'  => $s( 'boolean', 'The sitemap lists images.' ),
				)
			),
			'indexnow'         => $obj( 'IndexNow. The key is never in the answer.', array( 'enabled' => $s( 'boolean', 'IndexNow is on.' ) ) ),
			'redirects'        => $obj(
				'Redirect settings.',
				array(
					'auto_slug'     => $s( 'boolean', 'A 301 when the URL of a published item changes.' ),
					'trash_410'     => $s( 'boolean', 'A 410 suggestion when an item goes to the trash.' ),
					'log_404'       => $s( 'boolean', 'The 404 log is on.' ),
					'allowed_hosts' => $strs( 'Other hosts that redirects can go to.' ),
				)
			),
			'breadcrumbs'      => $obj(
				'Breadcrumbs settings.',
				array(
					'home_text' => $s( 'string', 'The text of the home crumb.' ),
					'separator' => $s( 'string', 'The separator.' ),
				)
			),
			'attachment_pages' => $s( 'string', 'file (redirect to the file), parent (redirect to the item) or off (show the page).', array( 'enum' => array( 'file', 'parent', 'off' ) ) ),
		)
	);
	$settings['examples'] = array(
		array(
			'separator'        => '-',
			'content_types'    => array(
				array(
					'name'  => 'post',
					'label' => 'Posts',
				),
				array(
					'name'  => 'page',
					'label' => 'Pages',
				),
			),
			'taxonomies'       => array(
				array(
					'name'  => 'category',
					'label' => 'Categories',
				),
			),
			'title_templates'  => array(
				'post' => array(
					'title'       => '%%title%% %%page%% %%sep%% %%sitename%%',
					'description' => null,
					'noindex'     => false,
					'sitemap'     => true,
					'schema'      => 'Article',
				),
			),
			'social'           => array(
				'opengraph'     => true,
				'x_cards'       => true,
				'default_image' => null,
				'facebook_page' => null,
				'x_site'        => null,
				'profiles'      => array(),
			),
			'organisation'     => array(
				'type'                   => 'LocalBusiness',
				'name'                   => 'Example Garden Shop',
				'alternate_name'         => null,
				'website_alternate_name' => null,
				'logo'                   => null,
				'description'            => null,
				'email'                  => 'shop@example.com',
				'phone'                  => '+44 20 7946 0000',
				'street'                 => '1 Example Street',
				'locality'               => 'Exampletown',
				'region'                 => null,
				'postal_code'            => null,
				'country'                => 'GB',
				'opening_hours'          => array( 'Mo-Fr 08:00-17:00' ),
				'price_range'            => null,
			),
			'verification'     => array(
				'google' => true,
				'bing'   => false,
			),
			'sitemap'          => array(
				'enabled' => true,
				'images'  => true,
			),
			'indexnow'         => array( 'enabled' => false ),
			'redirects'        => array(
				'auto_slug'     => true,
				'trash_410'     => true,
				'log_404'       => true,
				'allowed_hosts' => array(),
			),
			'breadcrumbs'      => array(
				'home_text' => 'Home',
				'separator' => '»',
			),
			'attachment_pages' => 'file',
		),
	);
	$root             = $obj(
		'About the API and the calling key.',
		array(
			'name'              => $s( 'string', 'OryxSEO data API.' ),
			'api_version'       => $s( 'string', 'The version of the API ("1" for /v1/).' ),
			'plugin_version'    => $s( 'string', 'The version of OryxSEO.' ),
			'base_url'          => $s( 'string', 'The address of the API on this site.' ),
			'site_url'          => $s( 'string', 'The home address of the site.' ),
			'timezone'          => $s( 'string', 'The time zone of the site (for from and to), for example Europe/London or +04:00.' ),
			'key_id'            => $s( 'string', 'The id of the calling key (8 hex characters).' ),
			'scopes'            => $strs( 'The scopes of the calling key.' ),
			'limits'            => $obj(
				'The rate limits of the calling key.',
				array(
					'per_minute' => $s( 'integer', 'Requests in one minute.' ),
					'per_day'    => $s( 'integer', 'Requests in one day (UTC).' ),
				)
			),
			'routes'            => array(
				'type'        => 'array',
				'description' => 'The routes that the calling key can use.',
				'items'       => $obj(
					'A route.',
					array(
						'path'    => $s( 'string', 'The path after the base address.' ),
						'method'  => $s( 'string', 'Always GET.' ),
						'scope'   => $ns( 'The scope that the route needs. null: any valid key.' ),
						'summary' => $s( 'string', 'What the route gives.' ),
					)
				),
			),
			'documentation_url' => $s( 'string', 'The documentation.' ),
			'openapi_url'       => $s( 'string', 'The OpenAPI document.' ),
		)
	);
	$root['examples'] = array(
		array(
			'name'              => 'OryxSEO data API',
			'api_version'       => ORYXSEO_API_VERSION,
			'plugin_version'    => ORYXSEO_VERSION,
			'base_url'          => 'https://example.com/wp-json/oryxseo/data/v1/',
			'site_url'          => 'https://example.com/',
			'timezone'          => 'Europe/London',
			'key_id'            => '00000000',
			'scopes'            => array( 'seo:read' ),
			'limits'            => array(
				'per_minute' => 120,
				'per_day'    => 5000,
			),
			'routes'            => array(
				array(
					'path'    => '/',
					'method'  => 'GET',
					'scope'   => null,
					'summary' => 'About the API and the calling key',
				),
			),
			'documentation_url' => ORYXSEO_API_DOCS_URL,
			'openapi_url'       => 'https://example.com/wp-json/oryxseo/data/v1/openapi.json',
		),
	);
	$meta             = array(
		'type'        => 'object',
		'description' => 'The page of a list.',
		'required'    => array( 'page', 'per_page', 'total', 'total_pages', 'generated_at' ),
		'properties'  => array(
			'page'                => $s( 'integer', 'The page number.' ),
			'per_page'            => $s( 'integer', 'Objects on one page.' ),
			'total'               => $s( 'integer', 'Objects in the whole list.' ),
			'total_pages'         => $s( 'integer', 'Pages in the whole list (0 when the list is empty).' ),
			'generated_at'        => $time( 'The time of the answer. Use it as modified_after of the next pull.' ),
			'link_index_built_at' => $time( 'Only /seo/links/orphans: the last full rebuild of the link index. null: never.', true ),
			'from'                => $s( 'string', 'Only /not-found: the first day of the range.', array( 'format' => 'date' ) ),
			'to'                  => $s( 'string', 'Only /not-found: the last day of the range.', array( 'format' => 'date' ) ),
		),
		'examples'    => array(
			array(
				'page'         => 1,
				'per_page'     => 50,
				'total'        => 1,
				'total_pages'  => 1,
				'generated_at' => '2026-12-02T03:00:00Z',
			),
		),
	);
	$error            = $obj(
		'The error format of each route.',
		array(
			'error' => $obj(
				'The error.',
				array(
					'code'    => $s( 'string', 'A stable snake_case code: invalid_parameter, invalid_date_range, key_in_query, invalid_key, scope_required, https_required, not_found, rate_limited, too_many_failures.' ),
					'message' => $s( 'string', 'A plain sentence. Do not parse it: it can change.' ),
					'status'  => $s( 'integer', 'The HTTP status.' ),
				)
			),
		)
	);
	$error['examples'] = array(
		array(
			'error' => array(
				'code'    => 'scope_required',
				'message' => 'This key does not have the scope "redirects:read". Give the key this scope in SEO → API keys.',
				'status'  => 403,
			),
		),
	);
	return array(
		'Root'       => $root,
		'OpenApi'    => array(
			'type'        => 'object',
			'description' => 'An OpenAPI 3.1 document (this document).',
		),
		'Summary'    => $summary,
		'Item'       => $item,
		'ItemDetail' => $detail,
		'LinkRef'    => $link_ref,
		'ItemLinks'  => $links,
		'Term'       => $term,
		'LinkedItem' => $linked,
		'Sitemaps'   => $sitemaps,
		'Redirect'   => $redirect,
		'NotFound'   => $not_found,
		'Settings'   => $settings,
		'ListMeta'   => $meta,
		'Error'      => $error,
	);
}
