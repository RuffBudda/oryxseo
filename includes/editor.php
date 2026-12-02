<?php
/**
 * The scripts and styles, the block editor panel ("SEO" sidebar) and the REST routes of the editor.
 *
 * Scripts: assets/js/analysis.js (pure analysis functions) and assets/js/editor.js (the panel). They load only in the
 * editor of the post types with SEO fields. The front end gets no OryxSEO JavaScript or CSS.
 *
 * REST (namespace oryxseo/v1, logged-in users only, each route checks the capability for the post):
 *   POST render        {id, content}                    Render the blocks for the analysis (dynamic blocks included).
 *   POST scores        {id, seo, readability, version}  Save the two scores (0-100) and the rules version.
 *   GET  keyphrase     ?keyphrase=&exclude_id=          Other content that uses the same focus keyphrase.
 *   GET  bulk          ?all=                            Items for "Analyse all content": no scores yet, or old rules.
 *   GET  bulk/<id>                                      The analysis input of one item.
 *   POST suggestions   {id, words}                      Internal linking suggestions (links.php).
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_RENDER_MAX = 1048576; // 1 MB of block markup.

/** Register the scripts and the style of the admin screens. */
function oryxseo_register_assets() {
	if ( wp_script_is( 'oryxseo-analysis', 'registered' ) ) {
		return;
	}
	$js = ORYXSEO_URL . 'assets/js/';
	wp_register_script( 'oryxseo-analysis', $js . 'analysis.js', array( 'wp-i18n' ), ORYXSEO_VERSION, true );
	wp_register_script( 'oryxseo-editor', $js . 'editor.js', array( 'oryxseo-analysis', 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-components', 'wp-data', 'wp-element', 'wp-api-fetch', 'wp-block-editor', 'wp-url', 'wp-core-data', 'wp-i18n' ), ORYXSEO_VERSION, true );
	wp_register_script( 'oryxseo-classic', $js . 'classic.js', array( 'oryxseo-analysis', 'wp-api-fetch', 'wp-url', 'wp-i18n' ), ORYXSEO_VERSION, true );
	wp_register_script( 'oryxseo-dashboard', $js . 'dashboard.js', array( 'oryxseo-analysis', 'wp-api-fetch', 'wp-i18n' ), ORYXSEO_VERSION, true );
	wp_register_script( 'oryxseo-admin', $js . 'admin.js', array(), ORYXSEO_VERSION, true );
	foreach ( array( 'oryxseo-analysis', 'oryxseo-editor', 'oryxseo-classic', 'oryxseo-dashboard' ) as $handle ) {
		wp_set_script_translations( $handle, 'oryxseo', ORYXSEO_DIR . 'languages' );
	}
	wp_register_style( 'oryxseo-admin', ORYXSEO_URL . 'assets/css/admin.css', array(), ORYXSEO_VERSION );
}
add_action( 'admin_enqueue_scripts', 'oryxseo_register_assets', 1 );
add_action( 'enqueue_block_editor_assets', 'oryxseo_register_assets', 1 );

/** Enqueue the admin style of OryxSEO. */
function oryxseo_admin_css() {
	oryxseo_register_assets();
	wp_enqueue_style( 'oryxseo-admin' );
}

add_action(
	'enqueue_block_editor_assets',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $post || ! $screen || 'post' !== $screen->base || ! in_array( $post->post_type, oryxseo_post_types(), true ) || ! current_user_can( 'edit_post', $post->ID ) || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		oryxseo_register_assets();
		wp_enqueue_script( 'oryxseo-editor' );
		wp_enqueue_style( 'oryxseo-admin' );
		wp_add_inline_script( 'oryxseo-editor', 'window.oryxseoConfig = ' . wp_json_encode( oryxseo_editor_config( $post ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ';', 'before' );
	}
);

/**
 * The configuration of the editor scripts.
 *
 * @param WP_Post $post The post.
 * @return array
 */
function oryxseo_editor_config( WP_Post $post ) {
	$type  = get_post_type_object( $post->post_type );
	$image = oryxseo_default_image();
	$cats  = array();
	foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
		if ( is_taxonomy_viewable( $tax ) ) {
			foreach ( (array) get_the_terms( $post, $tax ) as $t ) {
				if ( $t instanceof WP_Term ) {
					$cats[] = oryxseo_plain( $t->name );
				}
			}
		}
	}
	$counts = oryxseo_link_counts();
	return array(
		'postId'       => $post->ID,
		'postType'     => $post->post_type,
		'typeSingular' => $type ? $type->labels->singular_name : __( 'Page', 'oryxseo' ),
		'typePlural'   => $type ? $type->labels->name : __( 'Pages', 'oryxseo' ),
		'typeNoindex'  => (bool) oryxseo_template( $post->post_type, 'noindex' ),
		'template'     => oryxseo_template( $post->post_type, 'title' ),
		'descTemplate' => oryxseo_template( $post->post_type, 'desc' ),
		'sep'          => oryxseo_setting( 'separator', '-' ),
		'siteName'     => oryxseo_plain( get_bloginfo( 'name' ) ),
		'siteDesc'     => oryxseo_plain( get_bloginfo( 'description' ) ),
		'homeUrl'      => home_url( '/' ),
		'host'         => strtoupper( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
		'parentTitle'  => $post->post_parent ? oryxseo_plain( get_the_title( $post->post_parent ) ) : '',
		'authorName'   => oryxseo_plain( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ),
		'categories'   => implode( ', ', array_unique( $cats ) ),
		'showDate'     => 'post' === $post->post_type,
		'defaultImage' => $image ? $image[0] : '',
		'canAdvanced'  => oryxseo_can( 'advanced' ),
		'hasScore'     => oryxseo_has_score( $post->ID ) && metadata_exists( 'post', $post->ID, 'oryxseo_score' ) && ! oryxseo_score_stale( $post->ID ),
		'scoreVersion' => ORYXSEO_SCORE_VERSION,
		'isFrontPage'  => (int) get_option( 'page_on_front' ) === $post->ID,
		'suggestions'  => true,
		'links'        => $counts[ $post->ID ] ?? null,
		'linksBuilt'   => (bool) get_option( 'oryxseo_links_site' ),
		'locale'       => str_replace( '_', '-', get_user_locale() ),
	);
}

/**
 * Permission for a route that acts on one post: the user can edit that post and use the SEO panel.
 *
 * @param WP_REST_Request $request The request.
 * @return bool
 */
function oryxseo_rest_can_edit( WP_REST_Request $request ) {
	$id   = (int) $request->get_param( 'id' );
	$post = $id > 0 ? get_post( $id ) : null;
	return $post && in_array( $post->post_type, oryxseo_post_types(), true ) && oryxseo_can( 'edit' ) && current_user_can( 'edit_post', $id );
}

/**
 * Save the two scores of a post and the rules version.
 *
 * @param int      $id          Post ID.
 * @param int|null $seo         SEO score, or null (no keyphrase).
 * @param int|null $readability Readability score, or null.
 * @param int|null $version     Rules version, or null (an old client: the scores count as older rules).
 */
function oryxseo_save_scores( $id, $seo, $readability, $version ) {
	if ( null === $version ) {
		delete_post_meta( $id, 'oryxseo_score_version' );
	} else {
		update_post_meta( $id, 'oryxseo_score_version', (int) $version );
	}
	foreach ( array(
		'oryxseo_score'       => $seo,
		'oryxseo_readability' => $readability,
	) as $key => $value ) {
		if ( null === $value || '' === $value ) {
			delete_post_meta( $id, $key ); // No keyphrase: the SEO score is "not available".
		} else {
			update_post_meta( $id, $key, max( 0, min( 100, (int) $value ) ) );
		}
	}
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'oryxseo/v1',
			'/render',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'oryxseo_rest_can_edit',
				'args'                => array(
					'id'      => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'content' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => ORYXSEO_RENDER_MAX,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					return rest_ensure_response( array( 'html' => oryxseo_render_for_analysis( (int) $request['id'], (string) $request['content'] ) ) );
				},
			)
		);

		register_rest_route(
			'oryxseo/v1',
			'/scores',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'oryxseo_rest_can_edit',
				'args'                => array(
					'id'          => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'seo'         => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 0,
						'maximum' => 100,
					),
					'readability' => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 0,
						'maximum' => 100,
					),
					'version'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 1000,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					oryxseo_save_scores( (int) $request['id'], $request->get_param( 'seo' ), $request->get_param( 'readability' ), $request->get_param( 'version' ) );
					return rest_ensure_response( array( 'saved' => true ) );
				},
			)
		);

		register_rest_route(
			'oryxseo/v1',
			'/bulk',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return oryxseo_can( 'settings' );
				},
				'args'                => array(
					'all' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					$ids = oryxseo_bulk_ids( (bool) $request['all'] );
					return rest_ensure_response(
						array(
							'ids'   => $ids,
							'count' => count( $ids ),
						)
					);
				},
			)
		);

		register_rest_route(
			'oryxseo/v1',
			'/bulk/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return oryxseo_can( 'settings' ) && oryxseo_rest_can_edit( $request );
				},
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					$post = get_post( (int) $request['id'] );
					$kw   = trim( oryxseo_get( $post->ID, 'oryxseo_focuskw' ) );
					$used = '' !== $kw ? count( oryxseo_keyphrase_uses( $kw, $post->ID ) ) : 0;
					return rest_ensure_response(
						array(
							'id'             => $post->ID,
							'title'          => oryxseo_post_title( $post ),
							'titleForWidth'  => oryxseo_post_title_for_width( $post ),
							'permalink'      => (string) get_permalink( $post ),
							'isFrontPage'    => (int) get_option( 'page_on_front' ) === $post->ID,
							'description'    => oryxseo_post_description( $post ),
							'slug'           => $post->post_name,
							'keyphrase'      => $kw,
							'synonyms'       => oryxseo_get( $post->ID, 'oryxseo_synonyms' ),
							'cornerstone'    => (bool) oryxseo_get( $post->ID, 'oryxseo_cornerstone' ),
							'previouslyUsed' => '' !== $kw ? array( 'count' => $used ) : null,
							'html'           => oryxseo_render_for_analysis( $post->ID, $post->post_content ),
						)
					);
				},
			)
		);

		register_rest_route(
			'oryxseo/v1',
			'/keyphrase',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return oryxseo_can( 'edit' ) && current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'keyphrase' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => 100,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'exclude_id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					$items = oryxseo_keyphrase_uses( (string) $request['keyphrase'], (int) $request['exclude_id'] );
					return rest_ensure_response(
						array(
							'count' => count( $items ),
							'items' => array_slice( $items, 0, 10 ),
						)
					);
				},
			)
		);
	}
);

/**
 * Content (not trashed) that uses this focus keyphrase: the OryxSEO field or the old Yoast SEO field. Not case
 * sensitive.
 *
 * @param string $keyphrase The keyphrase.
 * @param int    $exclude   A post ID to leave out.
 * @return array List of [id, title, edit].
 */
function oryxseo_keyphrase_uses( $keyphrase, $exclude = 0 ) {
	global $wpdb;
	$keyphrase = trim( mb_strtolower( (string) $keyphrase ) );
	$types     = oryxseo_post_types();
	if ( '' === $keyphrase || ! $types ) {
		return array();
	}
	$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$args = array_merge( $types, array( (int) $exclude, $keyphrase ) );
	// One row per post: the OryxSEO field when it exists, else the Yoast SEO field.
	$sql  = "SELECT p.ID, COALESCE(o.meta_value, y.meta_value) AS kw FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} o ON o.post_id = p.ID AND o.meta_key = 'oryxseo_focuskw'
		LEFT JOIN {$wpdb->postmeta} y ON y.post_id = p.ID AND y.meta_key = '_yoast_wpseo_focuskw'
		WHERE p.post_type IN ($in) AND p.post_status IN ('publish','draft','pending','future','private') AND p.ID <> %d
		HAVING LOWER(TRIM(kw)) = %s LIMIT 50";
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $sql has only placeholders and $wpdb table names; a join that the meta API cannot do; editor request on demand.
	$out = array();
	foreach ( (array) $rows as $row ) {
		if ( current_user_can( 'edit_post', (int) $row->ID ) || 'publish' === get_post_status( (int) $row->ID ) ) {
			$out[] = array(
				'id'    => (int) $row->ID,
				'title' => oryxseo_plain( get_the_title( (int) $row->ID ) ),
				'edit'  => (string) get_edit_post_link( (int) $row->ID, 'raw' ),
			);
		}
	}
	return $out;
}

/**
 * Render block markup for the analysis, in the context of the post (dynamic blocks included).
 *
 * @param int    $post_id Post ID.
 * @param string $content Block markup.
 * @return string HTML.
 */
function oryxseo_render_for_analysis( $post_id, $content ) {
	global $post;
	$saved = $post;
	$post  = get_post( (int) $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- dynamic blocks read the post context; restored below.
	setup_postdata( $post );
	/**
	 * Filters the markup that the analysis reads. Default: the content. A post type that shows its text through its
	 * template can give that markup here, so the analysis reads the same text as visitors.
	 *
	 * @param string  $content Block markup.
	 * @param WP_Post $post    The post.
	 */
	$content = (string) apply_filters( 'oryxseo_analysis_content', (string) $content, $post );
	$html    = has_blocks( $content ) ? do_blocks( $content ) : wpautop( $content );
	$html    = do_shortcode( $html );
	$post    = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the global.
	wp_reset_postdata();
	return $html;
}

/**
 * Published SEO items for the bulk analysis: without a readability score or with scores from older rules, or all.
 *
 * @param bool $all All items.
 * @return int[]
 */
function oryxseo_bulk_ids( $all = false ) {
	$types = oryxseo_post_types();
	if ( ! $types ) {
		return array();
	}
	$args = array(
		'post_type'      => $types,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	);
	if ( ! $all ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin only, on request.
			'relation' => 'OR',
			array(
				'key'     => 'oryxseo_readability',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'oryxseo_score_version',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'oryxseo_score_version',
				'value'   => ORYXSEO_SCORE_VERSION,
				'compare' => '<',
				'type'    => 'NUMERIC',
			),
		);
	}
	return array_map( 'intval', get_posts( $args ) );
}
