<?php
/**
 * XML sitemaps.
 *
 *   /sitemap.xml                 the index (/sitemap_index.xml and /wp-sitemap.xml redirect here)
 *   /<post type>-sitemap.xml     for example /post-sitemap.xml; /post-sitemap2.xml after 1,000 URLs
 *   /<taxonomy>-sitemap.xml      for example /category-sitemap.xml
 *
 * The file names are the same as the names of Yoast SEO, so the addresses in Search Console stay valid after a
 * change. Each URL has its last change date and its images. Items that are not in search results (noindex, a
 * canonical URL to another address, a password) are not in the sitemap. The output is cached; a change to content,
 * terms or the settings makes a new cache version. The sitemap of core (wp-sitemap.xml) is off while this one is on.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_SITEMAP_PER_PAGE = 1000;

/** Is the OryxSEO sitemap on? */
function oryxseo_sitemap_on() {
	return (bool) oryxseo_setting( 'sitemap.enabled', true );
}

/** The address of the sitemap index (robots.txt and Search Console). */
function oryxseo_sitemap_url() {
	return oryxseo_sitemap_on() ? home_url( '/sitemap.xml' ) : home_url( '/wp-sitemap.xml' );
}

/* The sitemap of core is off while ours is on. */
add_filter(
	'wp_sitemaps_enabled',
	static function ( $on ) {
		return oryxseo_sitemap_on() ? false : $on;
	}
);

/* robots.txt: one Sitemap line for our index. */
add_filter(
	'robots_txt',
	static function ( $txt, $public ) {
		if ( ! $public || ! oryxseo_sitemap_on() ) {
			return $txt;
		}
		$line = 'Sitemap: ' . oryxseo_sitemap_url();
		return str_contains( (string) $txt, $line ) ? $txt : rtrim( (string) $txt ) . "\n\n" . $line . "\n";
	},
	20,
	2
);

/** Make a new cache version: all cached sitemaps and link counts are out of date. */
function oryxseo_flush_caches() {
	update_option( 'oryxseo_sitemap_version', (string) microtime( true ), true );
	delete_transient( 'oryxseo_link_counts' );
}
add_action(
	'save_post',
	static function ( $id, $post ) {
		if ( $post instanceof WP_Post && 'revision' !== $post->post_type && 'auto-draft' !== $post->post_status ) {
			oryxseo_flush_caches();
		}
	},
	20,
	2
);
add_action( 'deleted_post', 'oryxseo_flush_caches' );
add_action( 'trashed_post', 'oryxseo_flush_caches' );
add_action( 'untrashed_post', 'oryxseo_flush_caches' );
add_action( 'created_term', 'oryxseo_flush_caches' );
add_action( 'edited_term', 'oryxseo_flush_caches' );
add_action( 'delete_term', 'oryxseo_flush_caches' );
add_action( 'oryxseo_settings_saved', 'oryxseo_flush_caches' );

/**
 * A change of a field that decides if an item is in the sitemap.
 *
 * @param int    $mid       Meta ID.
 * @param int    $object_id Post ID.
 * @param string $key       Meta key.
 */
function oryxseo_sitemap_meta_changed( $mid, $object_id, $key ) {
	if ( in_array( $key, array( 'oryxseo_noindex', 'oryxseo_canonical', '_thumbnail_id' ), true ) ) {
		oryxseo_flush_caches();
	}
}
add_action( 'added_post_meta', 'oryxseo_sitemap_meta_changed', 10, 3 );
add_action( 'updated_post_meta', 'oryxseo_sitemap_meta_changed', 10, 3 );
add_action( 'deleted_post_meta', 'oryxseo_sitemap_meta_changed', 10, 3 );

/**
 * Post types and taxonomies in the sitemap.
 *
 * @return array Name => post or term.
 */
function oryxseo_sitemap_sources() {
	$out = array();
	foreach ( oryxseo_post_types() as $type ) {
		if ( oryxseo_template( $type, 'sitemap' ) && ! oryxseo_template( $type, 'noindex' ) ) {
			$out[ $type ] = 'post';
		}
	}
	foreach ( oryxseo_taxonomies() as $tax ) {
		if ( oryxseo_template( 'tax-' . $tax, 'sitemap' ) && ! oryxseo_template( 'tax-' . $tax, 'noindex' ) ) {
			$out[ $tax ] = 'term';
		}
	}
	/**
	 * Filters the post types and taxonomies in the sitemap.
	 *
	 * @param array $out Name => 'post' or 'term'.
	 */
	return (array) apply_filters( 'oryxseo_sitemap_sources', $out );
}

/**
 * Can this post be in the sitemap?
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function oryxseo_post_in_sitemap( WP_Post $post ) {
	if ( 'publish' !== $post->post_status || '' !== $post->post_password || oryxseo_post_noindex( $post ) ) {
		return false;
	}
	$canon = oryxseo_get( $post->ID, 'oryxseo_canonical' );
	$in    = '' === $canon || untrailingslashit( $canon ) === untrailingslashit( (string) get_permalink( $post ) );
	/**
	 * Filters whether a post is in the sitemap.
	 *
	 * @param bool    $in   True when the post is in the sitemap.
	 * @param WP_Post $post The post.
	 */
	return (bool) apply_filters( 'oryxseo_sitemap_include_post', $in, $post );
}

/**
 * IDs of the posts of a type that are in the sitemap (newest change last).
 *
 * @param string $type Post type.
 * @return int[]
 */
function oryxseo_sitemap_post_ids( $type ) {
	$ids = get_posts(
		array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'modified',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	update_meta_cache( 'post', $ids );
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				$post = get_post( $id );
				return $post && oryxseo_post_in_sitemap( $post );
			}
		)
	);
}

/**
 * The terms of a taxonomy that are in the sitemap.
 *
 * @param string $tax Taxonomy.
 * @return WP_Term[]
 */
function oryxseo_sitemap_term_ids( $tax ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $tax,
			'hide_empty' => true,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	return array_values(
		array_filter(
			$terms,
			static function ( $t ) {
				return ! oryxseo_term_noindex( $t ) && '' === oryxseo_get_term( $t, 'oryxseo_canonical' );
			}
		)
	);
}

/**
 * Images of a post for the sitemap: the featured image and the media library images in the content (at most 20).
 *
 * @param WP_Post $post Post.
 * @return string[]
 */
function oryxseo_sitemap_images( WP_Post $post ) {
	if ( ! oryxseo_setting( 'sitemap.images', true ) ) {
		return array();
	}
	$ids = array();
	if ( has_post_thumbnail( $post ) ) {
		$ids[] = (int) get_post_thumbnail_id( $post );
	}
	if ( preg_match_all( '/wp-image-(\d+)|"(?:id|mediaId)":(\d+)/', $post->post_content, $m ) ) {
		foreach ( array_filter( array_merge( $m[1], $m[2] ) ) as $id ) {
			$ids[] = (int) $id;
		}
	}
	$urls = array();
	foreach ( array_unique( $ids ) as $id ) {
		if ( count( $urls ) >= 20 ) {
			break;
		}
		if ( wp_attachment_is_image( $id ) ) {
			$url = wp_get_attachment_url( $id );
			if ( $url ) {
				$urls[] = $url;
			}
		}
	}
	return array_values( array_unique( $urls ) );
}

/**
 * The XML of one sitemap file. Cached.
 *
 * @param string $name index, a post type or a taxonomy.
 * @param int    $page Page number.
 * @return string|null Null when the name is unknown.
 */
function oryxseo_sitemap_xml( $name, $page = 1 ) {
	$sources = oryxseo_sitemap_sources();
	if ( 'index' !== $name && ! isset( $sources[ $name ] ) ) {
		return null;
	}
	$key    = 'oryxseo_sm_' . md5( $name . '|' . $page . '|' . get_option( 'oryxseo_sitemap_version', '0' ) . '|' . home_url() );
	$cached = get_transient( $key );
	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}
	$xml = 'index' === $name ? oryxseo_sitemap_build_index( $sources ) : oryxseo_sitemap_build( $name, $sources[ $name ], $page );
	if ( null !== $xml ) {
		set_transient( $key, $xml, DAY_IN_SECONDS );
	}
	return $xml;
}

/**
 * The address of one sitemap file.
 *
 * @param string $name Post type or taxonomy.
 * @param int    $page Page number.
 * @return string
 */
function oryxseo_sitemap_file_url( $name, $page = 1 ) {
	return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml' );
}

/**
 * The sitemap index.
 *
 * @param array $sources Name => post or term.
 * @return string
 */
function oryxseo_sitemap_build_index( array $sources ) {
	$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( $sources as $name => $kind ) {
		if ( 'post' === $kind ) {
			$ids = oryxseo_sitemap_post_ids( $name );
			foreach ( array_chunk( $ids, ORYXSEO_SITEMAP_PER_PAGE ) as $i => $chunk ) {
				$dates = array_map(
					static function ( $id ) {
						return (string) get_post_field( 'post_modified_gmt', $id );
					},
					$chunk
				);
				$out  .= "\t<sitemap>\n\t\t<loc>" . esc_xml( oryxseo_sitemap_file_url( $name, $i + 1 ) ) . "</loc>\n\t\t<lastmod>" . esc_xml( oryxseo_w3c( max( $dates ) ) ) . "</lastmod>\n\t</sitemap>\n";
			}
		} else {
			$terms = oryxseo_sitemap_term_ids( $name );
			foreach ( array_chunk( $terms, ORYXSEO_SITEMAP_PER_PAGE ) as $i => $chunk ) {
				$last = max( array_map( 'oryxseo_term_lastmod', $chunk ) );
				$out .= "\t<sitemap>\n\t\t<loc>" . esc_xml( oryxseo_sitemap_file_url( $name, $i + 1 ) ) . '</loc>' . ( $last ? "\n\t\t<lastmod>" . esc_xml( oryxseo_w3c( $last ) ) . '</lastmod>' : '' ) . "\n\t</sitemap>\n";
			}
		}
	}
	return $out . "</sitemapindex>\n";
}

/**
 * W3C date (UTC) from a GMT MySQL date.
 *
 * @param string $gmt MySQL date in GMT.
 * @return string
 */
function oryxseo_w3c( $gmt ) {
	$ts = strtotime( $gmt . ' UTC' );
	return $ts ? gmdate( 'c', $ts ) : '';
}

/**
 * Newest change of a published post in a term (GMT, MySQL format) or ''.
 *
 * @param WP_Term $term Term.
 * @return string
 */
function oryxseo_term_lastmod( WP_Term $term ) {
	global $wpdb;
	$key  = 'term_lastmod_' . $term->term_taxonomy_id . '_' . get_option( 'oryxseo_sitemap_version', '0' );
	$last = wp_cache_get( $key, 'oryxseo' );
	if ( false === $last ) {
		$last = (string) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one aggregate query per term, cached.
			$wpdb->prepare(
				"SELECT MAX(p.post_modified_gmt) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID WHERE tr.term_taxonomy_id = %d AND p.post_status = 'publish'",
				$term->term_taxonomy_id
			)
		);
		wp_cache_set( $key, $last, 'oryxseo', HOUR_IN_SECONDS );
	}
	return (string) $last;
}

/**
 * One sitemap file.
 *
 * @param string $name Post type or taxonomy.
 * @param string $kind post or term.
 * @param int    $page Page number.
 * @return string|null
 */
function oryxseo_sitemap_build( $name, $kind, $page ) {
	$items = 'post' === $kind ? oryxseo_sitemap_post_ids( $name ) : oryxseo_sitemap_term_ids( $name );
	$items = array_slice( $items, ( $page - 1 ) * ORYXSEO_SITEMAP_PER_PAGE, ORYXSEO_SITEMAP_PER_PAGE );
	if ( ! $items && $page > 1 ) {
		return null;
	}
	$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
	foreach ( $items as $item ) {
		if ( 'post' === $kind ) {
			$post = get_post( $item );
			$loc  = (int) get_option( 'page_on_front' ) === $post->ID ? home_url( '/' ) : get_permalink( $post );
			$mod  = oryxseo_w3c( $post->post_modified_gmt );
			$imgs = oryxseo_sitemap_images( $post );
		} else {
			$loc  = get_term_link( $item );
			$last = oryxseo_term_lastmod( $item );
			$mod  = $last ? oryxseo_w3c( $last ) : '';
			$imgs = array();
		}
		if ( is_wp_error( $loc ) || ! $loc ) {
			continue;
		}
		$out .= "\t<url>\n\t\t<loc>" . esc_xml( $loc ) . "</loc>\n" . ( $mod ? "\t\t<lastmod>" . esc_xml( $mod ) . "</lastmod>\n" : '' );
		foreach ( $imgs as $img ) {
			$out .= "\t\t<image:image>\n\t\t\t<image:loc>" . esc_xml( $img ) . "</image:loc>\n\t\t</image:image>\n";
		}
		$out .= "\t</url>\n";
	}
	return $out . "</urlset>\n";
}

/**
 * The path of the request, relative to the home URL.
 *
 * @return string
 */
function oryxseo_request_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $base && str_starts_with( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return '' === $path ? '/' : $path;
}

/* The routes. parse_request: before the main query, no rewrite rules to flush. */
add_action(
	'parse_request',
	static function () {
		if ( ! oryxseo_sitemap_on() ) {
			return;
		}
		$path = oryxseo_request_path();
		if ( '/sitemap_index.xml' === $path || str_starts_with( $path, '/wp-sitemap' ) ) {
			wp_safe_redirect( home_url( '/sitemap.xml' ), 301, 'OryxSEO' );
			exit;
		}
		$name = null;
		$page = 1;
		if ( '/sitemap.xml' === $path ) {
			$name = 'index';
		} elseif ( preg_match( '#^/([a-z0-9_\-]{1,40})-sitemap(\d{0,4})\.xml$#', $path, $m ) ) {
			$name = $m[1];
			$page = max( 1, (int) $m[2] );
		}
		if ( null === $name ) {
			return;
		}
		$xml = oryxseo_sitemap_xml( $name, $page );
		if ( null === $xml ) {
			return; // An unknown name: the normal 404.
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'Cache-Control: max-age=3600' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with esc_xml().
		exit;
	},
	1
);
