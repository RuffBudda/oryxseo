<?php
/**
 * The JSON-LD graph of the page head:
 *   Organization or LocalBusiness  only when Settings → Social and schema has a type and a name (empty by default)
 *   WebSite                        with a SearchAction
 *   WebPage                        or CollectionPage, SearchResultsPage, ProfilePage; with its primary image
 *   BreadcrumbList                 the breadcrumbs of the page
 *   Article                        for the post types that have an article type (Settings → General; posts: Article)
 *   Person                         the author of an article, and the person of an author archive
 * Filter `oryxseo_schema_graph` to change the graph.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The organisation logo: the setting, else the site icon.
 *
 * @return array|null [url, width, height].
 */
function oryxseo_logo() {
	$id = (int) oryxseo_setting( 'org.logo_id', 0 );
	if ( ! $id ) {
		$id = (int) get_option( 'site_icon' );
	}
	$img = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
	if ( $img ) {
		return array( $img[0], (int) $img[1], (int) $img[2] );
	}
	$url = (string) oryxseo_setting( 'org.logo', '' );
	return '' !== $url ? array( $url, 0, 0 ) : null;
}

/**
 * The Organization (or LocalBusiness) node, or null when the settings have no type or no name.
 *
 * @return array|null
 */
function oryxseo_org_node() {
	$o = (array) oryxseo_setting( 'org', array() );
	if ( empty( $o['type'] ) || '' === trim( (string) ( $o['name'] ?? '' ) ) ) {
		return null;
	}
	$home   = home_url( '/' );
	$lang   = get_bloginfo( 'language' );
	$social = array_values( array_filter( array_merge( array( (string) oryxseo_setting( 'social.facebook', '' ) ), (array) oryxseo_setting( 'social.profiles', array() ) ) ) );
	$node   = array(
		'@type'         => $o['type'],
		'@id'           => $home . '#organization',
		'name'          => $o['name'],
		'alternateName' => $o['alternate'],
		'url'           => $home,
		'description'   => $o['description'],
		'email'         => $o['email'],
		'telephone'     => $o['phone'],
		'sameAs'        => $social,
	);
	$logo   = oryxseo_logo();
	if ( $logo ) {
		$node['logo']  = array_filter(
			array(
				'@type'      => 'ImageObject',
				'@id'        => $home . '#/schema/logo/image/',
				'inLanguage' => $lang,
				'url'        => $logo[0],
				'contentUrl' => $logo[0],
				'width'      => $logo[1] ? $logo[1] : null,
				'height'     => $logo[2] ? $logo[2] : null,
				'caption'    => $o['name'],
			)
		);
		$node['image'] = array( '@id' => $home . '#/schema/logo/image/' );
	}
	$address = array_filter(
		array(
			'streetAddress'   => $o['street'],
			'addressLocality' => $o['locality'],
			'addressRegion'   => $o['region'],
			'postalCode'      => $o['postal'],
			'addressCountry'  => $o['country'],
		)
	);
	if ( $address ) {
		$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
	}
	$business = ! in_array( $o['type'], array( 'Organization', 'Corporation', 'NGO', 'EducationalOrganization' ), true );
	if ( $business ) {
		$node['openingHours'] = array_values( (array) $o['hours'] );
		$node['priceRange']   = $o['price_range'];
		if ( empty( $node['image'] ) && $logo ) {
			$node['image'] = $logo[0];
		}
	}
	return array_filter(
		$node,
		static function ( $v ) {
			return null !== $v && '' !== $v && array() !== $v;
		}
	);
}

/**
 * A Person node for a user.
 *
 * @param int $user_id User ID.
 * @return array|null
 */
function oryxseo_person_node( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return null;
	}
	$home = home_url( '/' );
	return array_filter(
		array(
			'@type' => 'Person',
			'@id'   => $home . '#/schema/person/' . md5( (string) $user->ID . $home ),
			'name'  => $user->display_name,
			'url'   => get_author_posts_url( $user->ID ),
		)
	);
}

/**
 * The JSON-LD graph of the current request.
 *
 * @return array
 */
function oryxseo_schema_graph() {
	$home   = home_url( '/' );
	$lang   = get_bloginfo( 'language' );
	$cur    = oryxseo_current();
	$graph  = array();
	$org    = oryxseo_org_node();
	$org_id = $org ? $org['@id'] : '';
	$people = array();

	$graph[] = array_filter(
		array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => oryxseo_plain( get_bloginfo( 'name' ) ),
			'description'     => oryxseo_plain( get_bloginfo( 'description' ) ),
			'alternateName'   => (string) oryxseo_setting( 'org.website_alternate', '' ),
			'publisher'       => $org_id ? array( '@id' => $org_id ) : null,
			'inLanguage'      => $lang,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $home . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
		)
	);
	if ( $org ) {
		$graph[] = $org;
	}

	$img  = $cur['image'];
	$page = null;
	$url  = '';
	$post = $cur['object'] instanceof WP_Post ? $cur['object'] : null;
	if ( $post && in_array( $cur['kind'], array( 'singular', 'front', 'posts_page' ), true ) ) {
		$url  = 'front' === $cur['kind'] ? $home : (string) get_permalink( $post );
		$page = array(
			'@type'           => 'posts_page' === $cur['kind'] ? 'CollectionPage' : 'WebPage',
			'@id'             => $url . '#webpage',
			'url'             => $url,
			'name'            => $cur['title'],
			'description'     => $cur['description'],
			'isPartOf'        => array( '@id' => $home . '#website' ),
			'inLanguage'      => $lang,
			'datePublished'   => get_post_time( 'c', true, $post ),
			'dateModified'    => get_post_modified_time( 'c', true, $post ),
			'potentialAction' => array(
				array(
					'@type'  => 'ReadAction',
					'target' => array( $url ),
				),
			),
		);
		if ( 'front' === $cur['kind'] && $org_id ) {
			$page['about'] = array( '@id' => $org_id );
		}
	} elseif ( in_array( $cur['kind'], array( 'term', 'search', 'home', 'archive', 'ptarchive', 'author' ), true ) && '' !== $cur['canonical'] ) {
		$url   = $cur['canonical'];
		$types = array(
			'search' => 'SearchResultsPage',
			'author' => 'ProfilePage',
		);
		$page  = array(
			'@type'       => $types[ $cur['kind'] ] ?? 'CollectionPage',
			'@id'         => $url . '#webpage',
			'url'         => $url,
			'name'        => $cur['title'],
			'description' => $cur['description'],
			'isPartOf'    => array( '@id' => $home . '#website' ),
			'inLanguage'  => $lang,
		);
		if ( 'author' === $cur['kind'] && $cur['object'] instanceof WP_User ) {
			$person = oryxseo_person_node( $cur['object']->ID );
			if ( $person ) {
				$people[ $person['@id'] ] = $person;
				$page['mainEntity']       = array( '@id' => $person['@id'] );
			}
		}
	}
	if ( $page ) {
		if ( $img ) {
			$graph[]                    = array_filter(
				array(
					'@type'      => 'ImageObject',
					'@id'        => $url . '#primaryimage',
					'inLanguage' => $lang,
					'url'        => $img[0],
					'contentUrl' => $img[0],
					'width'      => $img[1] ? $img[1] : null,
					'height'     => $img[2] ? $img[2] : null,
					'caption'    => $img[4] ?? '',
				)
			);
			$page['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
			$page['image']              = array( '@id' => $url . '#primaryimage' );
			$page['thumbnailUrl']       = $img[0];
		}
		$crumbs = oryxseo_breadcrumbs();
		if ( count( $crumbs ) > 1 || 'front' === $cur['kind'] ) {
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
			$last               = count( $crumbs ) - 1;
			$items              = array();
			foreach ( $crumbs as $i => $crumb ) {
				$items[] = array_filter(
					array(
						'@type'    => 'ListItem',
						'position' => $i + 1,
						'name'     => wp_strip_all_tags( (string) $crumb[0] ),
						'item'     => $i < $last && '' !== (string) $crumb[1] ? $crumb[1] : null,
					)
				);
			}
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $items,
			);
		}
		array_unshift( $graph, array_filter( $page ) );
	}

	if ( $post && 'singular' === $cur['kind'] ) {
		$type = (string) oryxseo_template( $post->post_type, 'schema' );
		if ( in_array( $type, ORYXSEO_ARTICLE_TYPES, true ) ) {
			$author  = oryxseo_person_node( (int) $post->post_author );
			$article = array(
				'@type'            => $type,
				'@id'              => $url . '#article',
				'headline'         => mb_substr( oryxseo_plain( get_the_title( $post ) ), 0, 110 ),
				'description'      => $cur['description'],
				'datePublished'    => get_post_time( 'c', true, $post ),
				'dateModified'     => get_post_modified_time( 'c', true, $post ),
				'author'           => $author ? array( '@id' => $author['@id'] ) : null,
				'publisher'        => $org_id ? array( '@id' => $org_id ) : null,
				'isPartOf'         => array( '@id' => $url . '#webpage' ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'inLanguage'       => $lang,
				'wordCount'        => count( (array) preg_split( '/\s+/u', oryxseo_plain( strip_shortcodes( $post->post_content ) ), -1, PREG_SPLIT_NO_EMPTY ) ),
				'image'            => $img ? array( '@id' => $url . '#primaryimage' ) : null,
			);
			$terms   = get_the_terms( $post, 'post_tag' );
			if ( is_array( $terms ) && $terms ) {
				$article['keywords'] = wp_list_pluck( $terms, 'name' );
			}
			if ( $author ) {
				$people[ $author['@id'] ] = $author;
			}
			$graph[] = array_filter(
				$article,
				static function ( $v ) {
					return null !== $v && '' !== $v;
				}
			);
		}
	}
	foreach ( $people as $person ) {
		$graph[] = $person;
	}
	/**
	 * Filters the JSON-LD graph of the page head.
	 *
	 * @param array $graph The nodes.
	 * @param array $cur   The values of the request (oryxseo_current()).
	 */
	return (array) apply_filters( 'oryxseo_schema_graph', $graph, $cur );
}
