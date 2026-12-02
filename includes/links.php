<?php
/**
 * Internal link index, prominent words and internal linking suggestions.
 *
 * On each save of SEO content:
 *   _oryxseo_links  JSON {"out":[items linked in its text],"dyn":[items linked only in its rendered page],"int","ext"}
 *                    (a save updates "out", "int" and "ext"; "dyn" comes from the last full rebuild)
 *   _oryxseo_words  "stem:count,…" the 20 most frequent content words (the same stemmer as assets/js/analysis.js)
 * The full rebuild (`wp oryxseo reindex` or the "Rebuild" button on the SEO dashboard) also renders each published
 * item as a visitor sees it (dynamic blocks, query loops with all their pages, "Explore more" cards), every category
 * page with all its pages, and the header and footer. Option oryxseo_links_site holds the category page and menu
 * links. Rendering never happens on a front-end request.
 * Inbound counts by source type (text, listing, archive, menu) are cached (transient oryxseo_link_counts).
 *
 * REST: POST oryxseo/v1/suggestions {id, words:["stem:count",…]} → up to 10 published items about the same words.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/** English function words (the same list as PROMINENT_STOP_WORDS in assets/js/analysis.js). */
function oryxseo_function_words() {
	static $set = null;
	if ( null === $set ) {
		$set = array_flip( explode( ' ', 'a about above after again against all am an and any are as at be because been before being below between both but by '
			. 'can could did do does doing down during each few for from further had has have having he her here hers herself him himself his how i if in into is '
			. 'it its itself just me more most my myself no nor not now of off on once only or other our ours ourselves out over own same she should so some such '
			. 'than that the their theirs them themselves then there these they this those through to too under until up very was we were what when where which '
			. "while who whom why will with you your yours yourself yourselves also get got may might must shall would per via its it's let us one" ) );
	}
	return $set;
}

/** PHP copy of stem() in assets/js/analysis.js. Keep the two the same (tests/ checks both). */
function oryxseo_stem( $word ) {
	$w = str_replace( array( '’', '‘', '`' ), "'", mb_strtolower( (string) $word ) );
	$w = preg_replace( "/'s$|'$/", '', $w );
	if ( mb_strlen( $w ) <= 3 || preg_match( '/\d/', $w ) ) {
		return $w;
	}
	$len = static fn( $s ) => mb_strlen( $s );
	if ( preg_match( '/ies$/', $w ) && $len( $w ) > 4 ) {
		$w = mb_substr( $w, 0, -3 ) . 'y';
	} elseif ( preg_match( '/sses$/', $w ) ) {
		$w = mb_substr( $w, 0, -2 );
	} elseif ( preg_match( '/(?:xes|ches|shes|zes)$/', $w ) ) {
		$w = mb_substr( $w, 0, -2 );
	} elseif ( preg_match( '/s$/', $w ) && ! preg_match( '/(?:ss|us|is)$/', $w ) ) {
		$w = mb_substr( $w, 0, -1 );
	}
	if ( preg_match( '/ing$/', $w ) && $len( $w ) > 5 ) {
		$w = mb_substr( $w, 0, -3 );
		if ( preg_match( '/([bdgmnprt])\1$/', $w ) ) {
			$w = mb_substr( $w, 0, -1 );
		}
	} elseif ( preg_match( '/ied$/', $w ) && $len( $w ) > 4 ) {
		$w = mb_substr( $w, 0, -3 ) . 'y';
	} elseif ( preg_match( '/ed$/', $w ) && $len( $w ) > 4 ) {
		$w = mb_substr( $w, 0, -2 );
		if ( preg_match( '/([bdgmnprt])\1$/', $w ) ) {
			$w = mb_substr( $w, 0, -1 );
		}
	}
	if ( preg_match( '/e$/', $w ) && $len( $w ) > 3 ) {
		$w = mb_substr( $w, 0, -1 );
	}
	if ( preg_match( '/y$/', $w ) && $len( $w ) > 3 ) {
		$w = mb_substr( $w, 0, -1 ) . 'i';
	}
	return $w;
}

/** Lower-case words of a text (letters, digits, inner apostrophes). */
function oryxseo_words( $text ) {
	$text = str_replace( array( '’', '‘', '`' ), "'", mb_strtolower( (string) $text ) );
	preg_match_all( "/[\p{L}\p{N}]+(?:'[\p{L}\p{N}]+)*/u", $text, $m );
	return $m[0];
}

/** stem => count of the most frequent content words (count 2 or more), at most $limit. */
function oryxseo_prominent_words( $text, $limit = 20 ) {
	$fw    = oryxseo_function_words();
	$count = array();
	foreach ( oryxseo_words( $text ) as $w ) {
		if ( mb_strlen( $w ) < 3 || isset( $fw[ $w ] ) || ctype_digit( $w ) ) {
			continue;
		}
		$s           = oryxseo_stem( $w );
		$count[ $s ] = ( $count[ $s ] ?? 0 ) + 1;
	}
	$count = array_filter( $count, static fn( $n ) => $n >= 2 );
	uksort( $count, static fn( $a, $b ) => $count[ $b ] <=> $count[ $a ] ?: strcmp( $a, $b ) );
	return array_slice( $count, 0, $limit, true );
}

/** Is this href a link to this site? */
function oryxseo_is_internal_href( $href ) {
	if ( '' === $href || preg_match( '#^(?:\#|mailto:|tel:|javascript:|data:)#i', $href ) ) {
		return null;
	}
	if ( preg_match( '#^/(?!/)#', $href ) ) {
		return true;
	}
	$host = wp_parse_url( $href, PHP_URL_HOST );
	if ( ! $host ) {
		return preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ? null : true;
	}
	$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	return preg_replace( '/^www\./', '', strtolower( $host ) ) === preg_replace( '/^www\./', '', $home );
}

/* ------------------------------------------------------------------ */
/* Link index                                                          */
/* ------------------------------------------------------------------ */

/** Where an inbound link comes from. "text" links are written in the text of an item; the others come from the page around it. */

/** Most pages of one paginated listing or archive that the index renders. */
const ORYXSEO_RENDER_PAGES = 50;

/** The published or draft SEO item that an internal URL points to (0: none). Cached for the request. */
function oryxseo_href_target( $href ) {
	static $cache = array();
	$href = html_entity_decode( trim( (string) $href ), ENT_QUOTES, 'UTF-8' );
	if ( true !== oryxseo_is_internal_href( $href ) ) {
		return 0;
	}
	$abs = str_starts_with( $href, '/' ) ? home_url( $href ) : $href;
	$key = (string) strtok( $abs, '#' );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	if ( count( $cache ) > 5000 ) {
		$cache = array();
	}
	$target = (int) url_to_postid( $key );
	if ( ! $target && in_array( untrailingslashit( (string) strtok( $abs, '?#' ) ), array( untrailingslashit( home_url() ), untrailingslashit( home_url( '/' ) ) ), true ) ) {
		$target = (int) get_option( 'page_on_front' );
	}
	$cache[ $key ] = $target;
	return $target;
}

/** The links in HTML: ids (items linked to, without $self), int (internal links), ext (outbound links). */
function oryxseo_html_links( $html, $self = 0 ) {
	$ids = array();
	$int = 0;
	$ext = 0;
	if ( preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', (string) $html, $m ) ) {
		foreach ( $m[2] as $href ) {
			$href     = html_entity_decode( trim( $href ), ENT_QUOTES, 'UTF-8' );
			$internal = oryxseo_is_internal_href( $href );
			if ( true === $internal ) {
				++$int;
				$target = oryxseo_href_target( $href );
				if ( $target && $target !== (int) $self ) {
					$ids[ $target ] = true;
				}
			} elseif ( false === $internal ) {
				++$ext;
			}
		}
	}
	return array( 'ids' => array_keys( $ids ), 'int' => $int, 'ext' => $ext );
}

/** wp_die() while the index renders a page: stop that page only. */
function oryxseo_render_die( $message = '' ) {
	throw new RuntimeException( esc_html( 'wp_die(): ' . ( is_wp_error( $message ) ? $message->get_error_message() : wp_strip_all_tags( is_scalar( $message ) ? (string) $message : '' ) ) ) );
}

/**
 * Run a render callback for the link index without side effects: its output is discarded, wp_die() and redirects
 * are stopped, the globals of the request ($post, the main query, $_GET, ...) are restored, and an error is logged
 * and gives null (the index continues with the next page). Only called by the index (Rebuild button, WP-CLI).
 */
function oryxseo_safe_render( callable $render, $label ) {
	$keys  = array( 'post', 'wp_query', 'wp_the_query', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages', 'oryxseo_crumbs' );
	$saved = array();
	foreach ( $keys as $k ) {
		$saved[ $k ] = array_key_exists( $k, $GLOBALS ) ? array( $GLOBALS[ $k ] ) : null;
	}
	$get     = $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- saved and restored, not read.
	$die     = static fn() => 'oryxseo_render_die';
	$filters = array( 'wp_die_handler', 'wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_jsonp_handler', 'wp_die_xml_handler', 'wp_die_xmlrpc_handler' );
	foreach ( $filters as $f ) {
		add_filter( $f, $die, PHP_INT_MAX );
	}
	$no_redirect = static fn() => false;
	add_filter( 'wp_redirect', $no_redirect, PHP_INT_MAX );
	$level = ob_get_level();
	ob_start();
	$html = null;
	try {
		$html = (string) $render();
	} catch ( Throwable $e ) {
		/**
		 * Fires when the link index cannot render a page. The rebuild continues with the next page.
		 *
		 * @param string    $label A description of the page, for example "item 12".
		 * @param Throwable $e     The error.
		 */
		do_action( 'oryxseo_link_index_error', $label, $e );
		$html = null;
	} finally {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		foreach ( $saved as $k => $v ) {
			if ( null === $v ) {
				unset( $GLOBALS[ $k ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- restores the globals of core saved above.
			} else {
				$GLOBALS[ $k ] = $v[0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- restores the globals of core saved above.
			}
		}
		$_GET = $get; // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $filters as $f ) {
			remove_filter( $f, $die, PHP_INT_MAX );
		}
		remove_filter( 'wp_redirect', $no_redirect, PHP_INT_MAX );
	}
	return $html;
}

/** Make $q the main query of the request (render callbacks read is_singular(), is_tax(), in_the_loop(), ...). */
function oryxseo_main_query( array $args ) {
	$q                       = new WP_Query();
	$GLOBALS['wp_the_query'] = $q; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- oryxseo_safe_render() restores it.
	$GLOBALS['wp_query']     = $q; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$q->query( $args );
	return $q;
}

/** The main content of a published item as a visitor sees it (the_content: dynamic blocks, query loops, frames). Null on error. */
function oryxseo_render_post_html( WP_Post $post, array $get = array() ) {
	return oryxseo_safe_render( static function () use ( $post, $get ) {
		$_GET = $get; // phpcs:ignore WordPress.Security.NonceVerification -- the page number of a query loop (query-N-page).
		$q    = oryxseo_main_query( 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array( 'p' => $post->ID, 'post_type' => $post->post_type ) );
		if ( ! $q->have_posts() ) {
			return '';
		}
		$q->the_post();
		return apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
	}, 'item ' . $post->ID );
}

/** Items linked from the rendered content of a post, all pages of its query loops included. Null when it did not render. */
function oryxseo_rendered_links( WP_Post $post ) {
	$first = oryxseo_render_post_html( $post );
	if ( null === $first ) {
		return null;
	}
	$ids = oryxseo_html_links( $first, $post->ID )['ids'];
	if ( preg_match_all( '/[?&;]query-(\d+)-page=(\d+)/', $first, $m, PREG_SET_ORDER ) ) {
		$last = array();
		foreach ( $m as $x ) {
			$last[ (int) $x[1] ] = max( $last[ (int) $x[1] ] ?? 1, (int) $x[2] );
		}
		foreach ( $last as $qid => $n ) {
			for ( $p = 2; $p <= min( $n, ORYXSEO_RENDER_PAGES ); $p++ ) {
				$more = oryxseo_render_post_html( $post, array( "query-{$qid}-page" => (string) $p ) );
				if ( null !== $more ) {
					$ids = array_merge( $ids, oryxseo_html_links( $more, $post->ID )['ids'] );
				}
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/** The block template of the first slug that exists, without its template parts (header and footer: the menus are indexed once). */
function oryxseo_template_content( array $slugs ) {
	foreach ( $slugs as $slug ) {
		$t = get_block_template( get_stylesheet() . '//' . $slug, 'wp_template' );
		if ( $t && '' !== trim( (string) $t->content ) ) {
			return serialize_blocks( array_values( array_filter( parse_blocks( $t->content ), static fn( $b ) => 'core/template-part' !== $b['blockName'] ) ) );
		}
	}
	return '';
}

/** Items linked from all pages of an archive (a category page or a post type archive). Null when page 1 did not render. */
function oryxseo_archive_links( array $args, array $slugs, $label ) {
	$template = oryxseo_template_content( $slugs );
	if ( '' === $template ) {
		return array();
	}
	$ids  = array();
	$page = 1;
	$max  = 1;
	do {
		$html = oryxseo_safe_render( static function () use ( $args, $page, $template, &$max ) {
			$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
			$q    = oryxseo_main_query( $args + array( 'paged' => $page ) );
			$max  = max( 1, (int) $q->max_num_pages );
			return do_shortcode( do_blocks( $template ) );
		}, $label . ' page ' . $page );
		if ( null === $html ) {
			if ( 1 === $page ) {
				return null;
			}
			break;
		}
		$ids = array_merge( $ids, oryxseo_html_links( $html )['ids'] );
	} while ( ++$page <= min( $max, ORYXSEO_RENDER_PAGES ) );
	return array_values( array_unique( $ids ) );
}

/**
 * Links that are not in one item: the category pages (all their pages) and the header and footer menus.
 * Returns [archive => [item id => [source keys "t<term id>" or "pt:<type>"]], menu => [item ids], err => [labels], time].
 */
function oryxseo_index_site() {
	$archive = array();
	$errors  = array();
	$add     = static function ( $ids, $key ) use ( &$archive ) {
		foreach ( (array) $ids as $id ) {
			$archive[ (int) $id ][ $key ] = true;
		}
	};
	$taxes = array();
	foreach ( oryxseo_post_types() as $type ) {
		foreach ( get_object_taxonomies( $type ) as $tax ) {
			if ( is_taxonomy_viewable( $tax ) ) {
				$taxes[ $tax ] = true;
			}
		}
		$obj = get_post_type_object( $type );
		if ( $obj && $obj->has_archive ) {
			$ids = oryxseo_archive_links( array( 'post_type' => $type ), array( "archive-{$type}", 'archive', 'index' ), "archive of {$type}" );
			if ( null === $ids ) {
				$errors[] = "archive of {$type}";
			} else {
				$add( $ids, 'pt:' . $type );
			}
		}
	}
	foreach ( array_keys( $taxes ) as $tax ) {
		$obj   = get_taxonomy( $tax );
		$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$args = $obj && $obj->query_var ? array( $obj->query_var => $term->slug ) : array( 'taxonomy' => $tax, 'term' => $term->slug );
			$ids  = oryxseo_archive_links( $args, array( "taxonomy-{$tax}-{$term->slug}", "taxonomy-{$tax}", 'taxonomy', 'archive', 'index' ), "archive {$tax}/{$term->slug}" );
			if ( null === $ids ) {
				$errors[] = "archive {$tax}/{$term->slug}";
			} else {
				$add( $ids, 't' . $term->term_id );
			}
		}
	}
	// The header and footer as the theme prints them.
	$menu = oryxseo_safe_render( static function () {
		$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
		oryxseo_main_query( array( 'page_id' => (int) get_option( 'page_on_front' ) ) );
		$out = '';
		foreach ( array( 'header', 'footer' ) as $slug ) {
			$out .= do_blocks( '<!-- wp:template-part ' . wp_json_encode( array( 'slug' => $slug, 'theme' => get_stylesheet() ) ) . ' /-->' );
		}
		return $out;
	}, 'header and footer' );
	$menu_ids = null !== $menu ? oryxseo_html_links( $menu )['ids'] : array();
	if ( null === $menu || ! $menu_ids ) {
		// Fallback: the menus in the theme locations.
		if ( null === $menu ) {
			$errors[] = 'header and footer';
		}
		foreach ( get_nav_menu_locations() as $menu_id ) {
			foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
				$menu_ids[] = 'post_type' === $item->type ? (int) $item->object_id : oryxseo_href_target( (string) $item->url );
			}
		}
	}
	return array(
		'archive' => array_map( 'array_keys', $archive ),
		'menu'    => array_values( array_unique( array_filter( array_map( 'intval', $menu_ids ) ) ) ),
		'err'     => $errors,
		'time'    => time(),
	);
}

/**
 * Build the link and word index of one post: _oryxseo_links {out: items linked in its text, dyn: items linked only
 * in its rendered page (listings, cards), int, ext, err: 1 when the page did not render}. $render: also render the
 * page (the full rebuild does this; a normal save keeps the last "dyn" list).
 */
function oryxseo_index_post( $post, $render = false ) {
	$post = get_post( $post );
	if ( ! $post || ! in_array( $post->post_type, oryxseo_post_types(), true ) || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
		return false;
	}
	$text = oryxseo_html_links( $post->post_content, $post->ID );
	$old  = json_decode( (string) get_post_meta( $post->ID, '_oryxseo_links', true ), true );
	$data = array( 'out' => $text['ids'], 'int' => $text['int'], 'ext' => $text['ext'] );
	if ( $render && 'publish' === $post->post_status ) {
		$dyn = oryxseo_rendered_links( $post );
		if ( null === $dyn ) {
			$data['dyn'] = is_array( $old ) ? (array) ( $old['dyn'] ?? array() ) : array();
			$data['err'] = 1;
		} else {
			$data['dyn'] = array_values( array_diff( $dyn, $text['ids'] ) );
		}
	} elseif ( is_array( $old ) && isset( $old['dyn'] ) ) {
		$data['dyn'] = $old['dyn'];
	}
	update_post_meta( $post->ID, '_oryxseo_links', wp_json_encode( $data ) );

	$plain = $post->post_title . ' ' . oryxseo_plain( excerpt_remove_blocks( strip_shortcodes( $post->post_content ) ) );
	$words = oryxseo_prominent_words( $plain, 20 );
	// The focus keyphrase counts as prominent too.
	foreach ( oryxseo_words( oryxseo_get( $post->ID, 'oryxseo_focuskw' ) ) as $w ) {
		if ( ! isset( oryxseo_function_words()[ $w ] ) ) {
			$s           = oryxseo_stem( $w );
			$words[ $s ] = ( $words[ $s ] ?? 0 ) + 3;
		}
	}
	update_post_meta( $post->ID, '_oryxseo_words', implode( ',', array_map( static fn( $s, $n ) => $s . ':' . $n, array_keys( $words ), $words ) ) );
	delete_transient( 'oryxseo_link_counts' );
	return empty( $data['err'] );
}

add_action( 'save_post', static function ( $id, $post ) {
	if ( $post instanceof WP_Post && ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) ) {
		oryxseo_index_post( $post );
	}
}, 30, 2 );
/* The block editor saves meta (the focus keyphrase) after save_post: index again then. */
add_action( 'init', static function () {
	foreach ( oryxseo_post_types() as $type ) {
		add_action( "rest_after_insert_{$type}", static fn( $post ) => oryxseo_index_post( $post ), 20 );
	}
}, 30 );

/*
 * Listings, category pages and menus change when an item is published or removed, its categories change or a menu
 * changes. A save only updates the in-text links of that item (cheap); these events mark the full index as out of
 * date, and the dashboard asks for a rebuild.
 */
function oryxseo_links_mark_stale() {
	if ( ! get_option( 'oryxseo_links_stale' ) ) {
		update_option( 'oryxseo_links_stale', time(), false );
	}
	delete_transient( 'oryxseo_link_counts' );
}
add_action( 'transition_post_status', static function ( $new, $old, $post ) {
	if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) && $post instanceof WP_Post && in_array( $post->post_type, oryxseo_post_types(), true ) ) {
		oryxseo_links_mark_stale();
	}
}, 10, 3 );
add_action( 'set_object_terms', static function ( $object_id ) {
	if ( 'publish' === get_post_status( $object_id ) && in_array( get_post_type( $object_id ), oryxseo_post_types(), true ) ) {
		oryxseo_links_mark_stale();
	}
} );
add_action( 'wp_update_nav_menu', 'oryxseo_links_mark_stale' );

/** Rebuild the index of all SEO content, the category pages and the menus. Returns the number of items. */
function oryxseo_reindex_all() {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- the full rebuild runs on request (button or WP-CLI) and renders each page; some hosts forbid the call.
	}
	wp_raise_memory_limit( 'admin' );
	$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
	$ids   = get_posts( array( 'post_type' => oryxseo_post_types(), 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) );
	$err   = array();
	foreach ( $ids as $id ) {
		if ( ! oryxseo_index_post( $id, true ) && 'publish' === get_post_status( $id ) ) {
			$err[] = 'item ' . $id;
		}
		if ( $limit > 0 && memory_get_usage() > 0.6 * $limit && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime(); // Keep the memory bounded on a big site.
		}
	}
	$site        = oryxseo_index_site();
	$site['err'] = array_merge( $err, $site['err'] );
	update_option( 'oryxseo_links_site', $site, false );
	update_option( 'oryxseo_links_built', time(), false );
	delete_option( 'oryxseo_links_stale' );
	delete_transient( 'oryxseo_link_counts' );
	return count( $ids );
}

/**
 * Inbound links of published content: id => [text, listing, archive, menu, total (number of sources, by type),
 * int, ext (links out in its text), indexed (bool)]. A source is another published item (text, listing), a
 * category page (archive) or the header and footer (menu). Cached until the next save or rebuild.
 */
function oryxseo_link_counts() {
	$cached = get_transient( 'oryxseo_link_counts' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$types = oryxseo_post_types();
	if ( ! $types ) {
		return array();
	}
	$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_oryxseo_links' WHERE p.post_type IN ($in) AND p.post_status = 'publish'", $types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the placeholders of $in are built above; the result is cached in a transient.
	$out   = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->ID ] = array( 'text' => 0, 'listing' => 0, 'archive' => 0, 'menu' => 0, 'total' => 0, 'int' => 0, 'ext' => 0, 'indexed' => null !== $row->meta_value );
	}
	foreach ( $rows as $row ) {
		$data = json_decode( (string) $row->meta_value, true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$src                         = (int) $row->ID;
		$out[ $src ]['int']          = (int) ( $data['int'] ?? 0 );
		$out[ $src ]['ext']          = (int) ( $data['ext'] ?? 0 );
		$text                        = array_unique( array_map( 'intval', (array) ( $data['out'] ?? array() ) ) );
		foreach ( $text as $target ) {
			if ( isset( $out[ $target ] ) && $target !== $src ) {
				++$out[ $target ]['text'];
			}
		}
		foreach ( array_diff( array_unique( array_map( 'intval', (array) ( $data['dyn'] ?? array() ) ) ), $text ) as $target ) {
			if ( isset( $out[ $target ] ) && $target !== $src ) {
				++$out[ $target ]['listing'];
			}
		}
	}
	$site = get_option( 'oryxseo_links_site' );
	if ( is_array( $site ) ) {
		foreach ( (array) ( $site['archive'] ?? array() ) as $target => $keys ) {
			if ( isset( $out[ (int) $target ] ) ) {
				$out[ (int) $target ]['archive'] = count( (array) $keys );
			}
		}
		foreach ( (array) ( $site['menu'] ?? array() ) as $target ) {
			if ( isset( $out[ (int) $target ] ) ) {
				$out[ (int) $target ]['menu'] = 1;
			}
		}
	}
	foreach ( $out as $id => $c ) {
		$out[ $id ]['total'] = $c['text'] + $c['listing'] + $c['archive'] + $c['menu'];
	}
	set_transient( 'oryxseo_link_counts', $out, DAY_IN_SECONDS );
	return $out;
}

/** Items that the orphan reports leave out: the front page and items that are not in search results. */
function oryxseo_link_report_skip( $id ) {
	return (int) get_option( 'page_on_front' ) === (int) $id || oryxseo_post_noindex( $id );
}

/** Orphaned content: published items with no inbound link of any type (text, listing, category page, menu). List of IDs. */
function oryxseo_orphans() {
	$out = array();
	foreach ( oryxseo_link_counts() as $id => $c ) {
		if ( $c['indexed'] && 0 === $c['total'] && ! oryxseo_link_report_skip( $id ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/** Items that visitors reach, but only from listings, category pages or menus: no other item links to them in its text. */
function oryxseo_listing_only() {
	$out = array();
	foreach ( oryxseo_link_counts() as $id => $c ) {
		if ( $c['indexed'] && $c['total'] > 0 && 0 === $c['text'] && ! oryxseo_link_report_skip( $id ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/** "3 in-text links, 2 listings and cards, header or footer menu" for one item's counts. */
function oryxseo_link_sources_text( array $c ) {
	$parts = array();
	if ( ! empty( $c['text'] ) ) {
		/* translators: %d: number of links. */
		$parts[] = sprintf( _n( '%d in-text link', '%d in-text links', (int) $c['text'], 'oryxseo' ), (int) $c['text'] );
	}
	if ( ! empty( $c['listing'] ) ) {
		/* translators: %d: number of listings. */
		$parts[] = sprintf( _n( '%d listing or card', '%d listings and cards', (int) $c['listing'], 'oryxseo' ), (int) $c['listing'] );
	}
	if ( ! empty( $c['archive'] ) ) {
		/* translators: %d: number of archive pages. */
		$parts[] = sprintf( _n( '%d archive page', '%d archive pages', (int) $c['archive'], 'oryxseo' ), (int) $c['archive'] );
	}
	if ( ! empty( $c['menu'] ) ) {
		$parts[] = __( 'header or footer menu', 'oryxseo' );
	}
	return $parts ? implode( ', ', $parts ) : __( 'no links', 'oryxseo' );
}

/** Parse "stem:count,…" into stem => count. */
function oryxseo_parse_words( $value ) {
	$out = array();
	foreach ( is_array( $value ) ? $value : explode( ',', (string) $value ) as $pair ) {
		$parts = explode( ':', (string) $pair );
		$stem  = mb_substr( preg_replace( "/[^\p{L}\p{N}']/u", '', mb_strtolower( $parts[0] ) ), 0, 40 );
		if ( '' !== $stem ) {
			$out[ $stem ] = max( 1, min( 1000, (int) ( $parts[1] ?? 1 ) ) );
		}
	}
	return array_slice( $out, 0, 40, true );
}

/**
 * Suggestions for a post: other published items that share its prominent words. A shared word scores the smaller of
 * the two counts; a candidate whose focus keyphrase is fully in the words gets a bonus, cornerstone content too.
 */
function oryxseo_link_suggestions( $post_id, array $words ) {
	global $wpdb;
	if ( ! $words ) {
		$words = oryxseo_parse_words( (string) get_post_meta( $post_id, '_oryxseo_words', true ) );
	}
	if ( ! $words ) {
		return array();
	}
	$types = oryxseo_post_types();
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_oryxseo_words' WHERE p.post_type IN ($in) AND p.post_status = 'publish' AND p.ID <> %d", array_merge( $types, array( (int) $post_id ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the placeholders of $in are built above; editor request on demand.
	$scored = array();
	foreach ( $rows as $row ) {
		$theirs = oryxseo_parse_words( $row->meta_value );
		$score  = 0;
		foreach ( $words as $stem => $n ) {
			if ( isset( $theirs[ $stem ] ) ) {
				$score += min( $n, $theirs[ $stem ] );
			}
		}
		if ( $score < 3 || oryxseo_post_noindex( (int) $row->ID ) ) {
			continue;
		}
		$kw = array_filter( array_map( 'oryxseo_stem', array_diff( oryxseo_words( oryxseo_get( (int) $row->ID, 'oryxseo_focuskw' ) ), array_keys( oryxseo_function_words() ) ) ) );
		if ( $kw && ! array_diff( $kw, array_keys( $words ) ) ) {
			$score += 10;
		}
		$corner = oryxseo_get( (int) $row->ID, 'oryxseo_cornerstone' );
		if ( $corner ) {
			$score += 5;
		}
		$scored[ (int) $row->ID ] = array( $score, $corner );
	}
	uasort( $scored, static fn( $a, $b ) => $b[0] <=> $a[0] );
	$out = array();
	foreach ( array_slice( $scored, 0, 10, true ) as $id => $s ) {
		$type  = get_post_type_object( get_post_type( $id ) );
		$out[] = array(
			'id'         => $id,
			'title'      => oryxseo_plain( get_the_title( $id ) ),
			'url'        => get_permalink( $id ),
			'type'       => $type ? $type->labels->singular_name : '',
			'cornerstone' => (bool) $s[1],
			'score'      => $s[0],
		);
	}
	return $out;
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'oryxseo/v1', '/suggestions', array(
		'methods'             => 'POST',
		'permission_callback' => 'oryxseo_rest_can_edit',
		'args'                => array(
			'id'    => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
			'words' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'maxLength' => 60 ), 'maxItems' => 40, 'default' => array() ),
		),
		'callback'            => static function ( WP_REST_Request $request ) {
			$items = oryxseo_link_suggestions( (int) $request['id'], oryxseo_parse_words( (array) $request['words'] ) );
			return rest_ensure_response( array( 'items' => $items ) );
		},
	) );
} );
