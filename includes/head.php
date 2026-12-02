<?php
/**
 * The page head: document title, meta description, robots, canonical, Open Graph, X (Twitter) card, verification
 * codes and the JSON-LD graph (schema.php). The values come from oryxseo_current() in data.php.
 *
 * The front end gets no OryxSEO JavaScript and no OryxSEO CSS.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the head output on? A site can turn it off (for example while another SEO plugin prints the head) with
 * add_filter( 'oryxseo_head_enabled', '__return_false' ).
 *
 * @return bool
 */
function oryxseo_head_enabled() {
	/**
	 * Filters whether OryxSEO prints the SEO tags of the page head.
	 *
	 * @param bool $enabled True to print them.
	 */
	return (bool) apply_filters( 'oryxseo_head_enabled', true );
}

add_filter(
	'pre_get_document_title',
	static function ( $title ) {
		if ( ! oryxseo_head_enabled() ) {
			return $title;
		}
		$ours = oryxseo_current()['title'];
		return '' !== $ours ? esc_html( $ours ) : $title;
	},
	20
);
add_filter(
	'document_title_separator',
	static function ( $sep ) {
		return oryxseo_head_enabled() ? oryxseo_setting( 'separator', '-' ) : $sep;
	}
);

/* Robots meta: core prints it (wp_robots); this sets the values. A site that blocks search engines keeps core's noindex. */
add_filter(
	'wp_robots',
	static function ( $robots ) {
		if ( ! oryxseo_head_enabled() || '1' !== (string) get_option( 'blog_public' ) ) {
			return $robots;
		}
		$c   = oryxseo_current();
		$out = $c['index'] ? array( 'index' => true ) : array( 'noindex' => true );
		$out = $out + ( $c['follow'] ? array( 'follow' => true ) : array( 'nofollow' => true ) );
		foreach ( $c['adv'] as $flag ) {
			$out[ $flag ] = true;
		}
		if ( $c['index'] && ! in_array( 'nosnippet', $c['adv'], true ) ) {
			$out['max-snippet']       = '-1';
			$out['max-image-preview'] = 'large';
			$out['max-video-preview'] = '-1';
		}
		return $out;
	},
	20
);

/* The OryxSEO canonical replaces the canonical of core (core prints one only for single items). */
add_action(
	'wp',
	static function () {
		if ( oryxseo_head_enabled() ) {
			remove_action( 'wp_head', 'rel_canonical' );
		}
	}
);

/* Attachment pages: send visitors to the file (or to the parent item). Setting: SEO → Settings → Advanced. */
add_action(
	'template_redirect',
	static function () {
		if ( ! is_attachment() ) {
			return;
		}
		$mode   = oryxseo_setting( 'attachments', 'file' );
		$id     = get_queried_object_id();
		$parent = (int) wp_get_post_parent_id( $id );
		if ( 'off' === $mode ) {
			return;
		}
		$target = 'parent' === $mode && $parent && 'publish' === get_post_status( $parent ) ? get_permalink( $parent ) : wp_get_attachment_url( $id );
		if ( $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	},
	1
);

/**
 * Reading time in minutes (200 words a minute), for the X card label.
 *
 * @param WP_Post $post Post.
 * @return int
 */
function oryxseo_reading_minutes( WP_Post $post ) {
	$words = count( (array) preg_split( '/\s+/u', trim( oryxseo_plain( strip_shortcodes( $post->post_content ) ) ), -1, PREG_SPLIT_NO_EMPTY ) );
	return (int) round( $words / 200 );
}

add_action( 'wp_head', 'oryxseo_head', 1 );
/** Print the SEO tags of the page head. */
function oryxseo_head() {
	if ( ! oryxseo_head_enabled() ) {
		return;
	}
	$c    = oryxseo_current();
	$tags = array();
	$meta = static function ( $attr, $name, $content ) use ( &$tags ) {
		if ( '' !== (string) $content ) {
			$tags[] = array( $attr, $name, (string) $content );
		}
	};
	if ( is_front_page() ) {
		$meta( 'name', 'google-site-verification', oryxseo_setting( 'verify.google' ) );
		$meta( 'name', 'msvalidate.01', oryxseo_setting( 'verify.bing' ) );
	}
	$meta( 'name', 'description', $c['description'] );
	if ( oryxseo_setting( 'social.opengraph', true ) && ! is_404() ) {
		$meta( 'property', 'og:locale', get_locale() );
		$meta( 'property', 'og:type', $c['og_type'] );
		$meta( 'property', 'og:title', $c['og_title'] );
		$meta( 'property', 'og:description', $c['og_desc'] );
		$meta( 'property', 'og:url', $c['canonical'] );
		$meta( 'property', 'og:site_name', oryxseo_plain( get_bloginfo( 'name' ) ) );
		if ( in_array( $c['kind'], array( 'singular', 'front' ), true ) && $c['object'] instanceof WP_Post ) {
			$meta( 'property', 'article:publisher', oryxseo_setting( 'social.facebook' ) );
			if ( 'singular' === $c['kind'] ) {
				$meta( 'property', 'article:published_time', get_post_time( 'c', true, $c['object'] ) );
			}
			$meta( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $c['object'] ) );
		}
		if ( $c['image'] ) {
			$meta( 'property', 'og:image', $c['image'][0] );
			if ( $c['image'][1] ) {
				$meta( 'property', 'og:image:width', $c['image'][1] );
				$meta( 'property', 'og:image:height', $c['image'][2] );
			}
			$meta( 'property', 'og:image:type', $c['image'][3] );
		}
	}
	if ( oryxseo_setting( 'social.twitter', true ) && ! is_404() ) {
		$meta( 'name', 'twitter:card', 'summary_large_image' );
		$meta( 'name', 'twitter:title', $c['tw_title'] );
		$meta( 'name', 'twitter:description', $c['tw_desc'] );
		if ( $c['tw_image'] ) {
			$meta( 'name', 'twitter:image', $c['tw_image'][0] );
		}
		$handle = oryxseo_setting( 'social.twitter_site' );
		$meta( 'name', 'twitter:site', $handle ? '@' . $handle : '' );
		if ( 'singular' === $c['kind'] && $c['object'] instanceof WP_Post ) {
			$minutes = oryxseo_reading_minutes( $c['object'] );
			if ( $minutes > 0 ) {
				$meta( 'name', 'twitter:label1', __( 'Est. reading time', 'oryxseo' ) );
				/* translators: %d: number of minutes. */
				$meta( 'name', 'twitter:data1', sprintf( _n( '%d minute', '%d minutes', $minutes, 'oryxseo' ), $minutes ) );
			}
		}
	}
	/**
	 * Filters the meta tags of the page head before OryxSEO prints them.
	 *
	 * @param array $tags List of [attribute (name or property), name, content].
	 * @param array $c    The values of the request (oryxseo_current()).
	 */
	$tags = (array) apply_filters( 'oryxseo_meta_tags', $tags, $c );

	if ( $c['index'] && '' !== $c['canonical'] ) {
		echo '<link rel="canonical" href="' . esc_url( $c['canonical'] ) . '" />' . "\n";
	}
	if ( ! is_singular() && ( is_archive() || is_home() ) ) {
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$max   = (int) ( $GLOBALS['wp_query']->max_num_pages ?? 0 );
		$base  = get_pagenum_link( 1, false );
		if ( $paged > 1 ) {
			echo '<link rel="prev" href="' . esc_url( oryxseo_paged_url( $base, $paged - 1 ) ) . '" />' . "\n";
		}
		if ( $paged < $max ) {
			echo '<link rel="next" href="' . esc_url( oryxseo_paged_url( $base, $paged + 1 ) ) . '" />' . "\n";
		}
	}
	foreach ( $tags as $tag ) {
		if ( is_array( $tag ) && 3 === count( $tag ) ) {
			printf( '<meta %s="%s" content="%s" />' . "\n", 'property' === $tag[0] ? 'property' : 'name', esc_attr( (string) $tag[1] ), esc_attr( (string) $tag[2] ) );
		}
	}
	$graph = oryxseo_schema_graph();
	if ( $graph ) {
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( (string) $json, array( 'type' => 'application/ld+json' ) );
		}
	}
}
