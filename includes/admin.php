<?php
/**
 * wp-admin parts that are not a full screen:
 *  - "SEO" and "Readability" columns (sortable) and an SEO filter in the lists of the post types with SEO fields.
 *  - SEO fields on the edit screen of the terms of the taxonomies with SEO fields.
 *  - Shared helpers: score icons, messages after a form (flash), the credit line in the footer.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rating of a stored score.
 *
 * @param int|null $score 0-100 or null.
 * @return string good, ok, bad or na.
 */
function oryxseo_rating( $score ) {
	if ( null === $score || '' === $score ) {
		return 'na';
	}
	$score = (int) $score;
	if ( $score > 70 ) {
		return 'good';
	}
	return $score > 40 ? 'ok' : 'bad';
}

/**
 * Text label of a rating.
 *
 * @param string $rating good, ok, bad or na.
 * @return string
 */
function oryxseo_rating_label( $rating ) {
	$labels = array(
		'good' => __( 'Good', 'oryxseo' ),
		'ok'   => __( 'OK', 'oryxseo' ),
		'bad'  => __( 'Needs improvement', 'oryxseo' ),
		'na'   => __( 'Not analysed', 'oryxseo' ),
	);
	return $labels[ $rating ] ?? $labels['na'];
}

/** The SVG elements that oryxseo_dot_html() may print. */
function oryxseo_svg_kses() {
	$common = array(
		'fill'         => true,
		'stroke'       => true,
		'stroke-width' => true,
	);
	return array(
		'svg'    => array(
			'class'       => true,
			'viewbox'     => true,
			'width'       => true,
			'height'      => true,
			'aria-hidden' => true,
			'focusable'   => true,
		),
		'circle' => $common + array(
			'cx' => true,
			'cy' => true,
			'r'  => true,
		),
		'path'   => $common + array( 'd' => true ),
		'rect'   => $common + array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
		),
	);
}

/**
 * The score icon (colour and shape) as inline SVG. Decorative: the text label is always next to it.
 *
 * @param string $rating good, ok, bad, na or info.
 * @return string Safe HTML.
 */
function oryxseo_dot_html( $rating ) {
	$shapes = array(
		'good' => '<circle cx="8" cy="8" r="7"/><path d="M4.5 8.2l2.3 2.3 4.7-4.9" fill="none" stroke="#fff" stroke-width="1.8"/>',
		'ok'   => '<path d="M8 1l7 13H1z"/><path d="M8 5.5v4M8 11.2v1.2" stroke="#fff" stroke-width="1.6"/>',
		'bad'  => '<rect x="1.5" y="1.5" width="13" height="13" rx="1"/><path d="M5 5l6 6M11 5l-6 6" stroke="#fff" stroke-width="1.8"/>',
		'na'   => '<circle cx="8" cy="8" r="6.2" fill="none" stroke-width="1.6"/>',
		'info' => '<circle cx="8" cy="8" r="7"/><path d="M8 7.2v4.6M8 4.2v1.6" stroke="#fff" stroke-width="1.8"/>',
	);
	$rating = isset( $shapes[ $rating ] ) ? $rating : 'na';
	return '<svg class="oryxseo-dot is-' . esc_attr( $rating ) . '" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">' . $shapes[ $rating ] . '</svg>';
}

/**
 * Allowed HTML for the admin output that the helpers build (escaped parts, SVG icons, forms, details).
 *
 * @return array
 */
function oryxseo_admin_kses() {
	$attrs = array(
		'class'            => true,
		'id'               => true,
		'href'             => true,
		'target'           => true,
		'rel'              => true,
		'style'            => true,
		'type'             => true,
		'name'             => true,
		'value'            => true,
		'method'           => true,
		'action'           => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-hidden'      => true,
		'aria-current'     => true,
		'aria-describedby' => true,
		'aria-live'        => true,
		'role'             => true,
		'tabindex'         => true,
		'hidden'           => true,
		'open'             => true,
		'for'              => true,
		'scope'            => true,
		'max'              => true,
		'data-start'       => true,
		'data-cancel'      => true,
		'data-all'         => true,
		'data-status'      => true,
		'data-summary'     => true,
		'data-home'        => true,
		'data-pending'     => true,
		'data-oryxseo-analyse' => true,
	);
	$tags  = array();
	foreach ( array( 'a', 'p', 'span', 'strong', 'em', 'code', 'ul', 'ol', 'li', 'div', 'section', 'nav', 'h2', 'h3', 'details', 'summary', 'form', 'input', 'button', 'label', 'br', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'caption', 'progress', 'noscript' ) as $tag ) {
		$tags[ $tag ] = $attrs;
	}
	return $tags + oryxseo_svg_kses();
}

/**
 * Print HTML that the helpers built from escaped parts.
 *
 * @param string $html HTML.
 */
function oryxseo_echo( $html ) {
	echo wp_kses( $html, oryxseo_admin_kses() );
}

/**
 * Icon, label and score of a post.
 *
 * @param int    $post_id Post ID.
 * @param string $key     oryxseo_score or oryxseo_readability.
 * @return string Safe HTML.
 */
function oryxseo_score_html( $post_id, $key ) {
	$stored = metadata_exists( 'post', $post_id, $key ) ? (int) get_post_meta( $post_id, $key, true ) : null;
	$rating = oryxseo_rating( $stored );
	$label  = oryxseo_rating_label( $rating );
	if ( 'na' === $rating && 'oryxseo_score' === $key && '' === trim( oryxseo_get( $post_id, 'oryxseo_focuskw' ) ) ) {
		$label = __( 'No focus keyphrase', 'oryxseo' );
	}
	return oryxseo_dot_html( $rating ) . esc_html( $label ) . ( null !== $stored ? ' <span class="oryxseo-muted">(' . (int) $stored . ')</span>' : '' );
}

/**
 * Store messages for the next page view of this user.
 *
 * @param array $messages List of [type, text]. Type: success, error, warning or info.
 */
function oryxseo_flash( array $messages ) {
	set_transient( 'oryxseo_flash_' . get_current_user_id(), $messages, 300 );
}

/** Print the stored messages of this user, and delete them. */
function oryxseo_flash_show() {
	$key = 'oryxseo_flash_' . get_current_user_id();
	$msg = get_transient( $key );
	delete_transient( $key );
	foreach ( (array) $msg as $m ) {
		if ( is_array( $m ) && 2 === count( $m ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( in_array( $m[0], array( 'success', 'error', 'warning', 'info' ), true ) ? $m[0] : 'info' ), esc_html( $m[1] ) );
		}
	}
}

/**
 * Is this an OryxSEO screen (the SEO menu)?
 *
 * @return bool
 */
function oryxseo_is_own_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && str_contains( (string) $screen->id, 'oryxseo' );
}

/* One quiet credit line in the footer of the OryxSEO screens. */
add_filter(
	'admin_footer_text',
	static function ( $text ) {
		if ( ! oryxseo_is_own_screen() ) {
			return $text;
		}
		return esc_html__( 'OryxSEO by Oryx Doors & Windows', 'oryxseo' );
	}
);

/* ---- List tables ---- */

add_action(
	'admin_init',
	static function () {
		if ( ! oryxseo_can( 'edit' ) ) {
			return;
		}
		foreach ( oryxseo_post_types() as $type ) {
			add_filter(
				"manage_{$type}_posts_columns",
				static function ( $cols ) {
					$cols['oryxseo_seo']         = __( 'SEO', 'oryxseo' );
					$cols['oryxseo_readability'] = __( 'Readability', 'oryxseo' );
					return $cols;
				}
			);
			add_action(
				"manage_{$type}_posts_custom_column",
				static function ( $col, $post_id ) {
					if ( 'oryxseo_seo' === $col ) {
						oryxseo_echo( oryxseo_score_html( $post_id, 'oryxseo_score' ) );
						if ( oryxseo_get( $post_id, 'oryxseo_cornerstone' ) ) {
							echo '<br><span class="oryxseo-badge">' . esc_html__( 'Cornerstone', 'oryxseo' ) . '</span>';
						}
						if ( oryxseo_post_noindex( $post_id ) ) {
							echo '<br><span class="oryxseo-warn">' . esc_html__( 'Not in search results', 'oryxseo' ) . '</span>';
						}
					} elseif ( 'oryxseo_readability' === $col ) {
						oryxseo_echo( oryxseo_score_html( $post_id, 'oryxseo_readability' ) );
					}
				},
				10,
				2
			);
			add_filter(
				"manage_edit-{$type}_sortable_columns",
				static function ( $cols ) {
					$cols['oryxseo_seo']         = 'oryxseo_seo';
					$cols['oryxseo_readability'] = 'oryxseo_readability';
					return $cols;
				}
			);
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( ( 'edit.php' === $hook && $screen && in_array( $screen->post_type, oryxseo_post_types(), true ) ) || ( $screen && in_array( $screen->base, array( 'term', 'edit-tags' ), true ) ) ) {
			oryxseo_admin_css();
		}
	}
);

/** The values of the SEO filter in the lists. */
function oryxseo_list_filters() {
	return array(
		''            => __( 'All SEO scores', 'oryxseo' ),
		'seo-bad'     => __( 'SEO: Needs improvement', 'oryxseo' ),
		'seo-ok'      => __( 'SEO: OK', 'oryxseo' ),
		'seo-good'    => __( 'SEO: Good', 'oryxseo' ),
		'seo-na'      => __( 'SEO: Not analysed', 'oryxseo' ),
		'read-bad'    => __( 'Readability: Needs improvement', 'oryxseo' ),
		'read-ok'     => __( 'Readability: OK', 'oryxseo' ),
		'read-good'   => __( 'Readability: Good', 'oryxseo' ),
		'read-na'     => __( 'Readability: Not analysed', 'oryxseo' ),
		'nokw'        => __( 'No focus keyphrase', 'oryxseo' ),
		'noindex'     => __( 'Not in search results', 'oryxseo' ),
		'cornerstone' => __( 'Cornerstone content', 'oryxseo' ),
	);
}

/** The value of the SEO filter of the list (read only). */
function oryxseo_current_list_filter() {
	return isset( $_GET['oryxseo_filter'] ) ? sanitize_key( wp_unslash( $_GET['oryxseo_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, read only.
}

add_action(
	'restrict_manage_posts',
	static function ( $post_type ) {
		if ( ! in_array( $post_type, oryxseo_post_types(), true ) || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		$current = oryxseo_current_list_filter();
		echo '<label class="screen-reader-text" for="oryxseo-filter">' . esc_html__( 'Filter by SEO', 'oryxseo' ) . '</label><select name="oryxseo_filter" id="oryxseo-filter">';
		foreach ( oryxseo_list_filters() as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}
);

add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}
		$type = $q->get( 'post_type' );
		if ( ! is_string( $type ) || ! in_array( $type, oryxseo_post_types(), true ) ) {
			return;
		}
		$meta    = (array) $q->get( 'meta_query' );
		$orderby = $q->get( 'orderby' );
		if ( in_array( $orderby, array( 'oryxseo_seo', 'oryxseo_readability' ), true ) ) {
			$key    = 'oryxseo_seo' === $orderby ? 'oryxseo_score' : 'oryxseo_readability';
			$meta[] = array(
				'relation'       => 'OR',
				'oryxseo_sort'   => array(
					'key'  => $key,
					'type' => 'NUMERIC',
				),
				'oryxseo_nosort' => array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
			);
			$q->set(
				'orderby',
				array(
					'oryxseo_sort' => 'asc' === strtolower( (string) $q->get( 'order' ) ) ? 'ASC' : 'DESC',
					'title'        => 'ASC',
				)
			);
		}
		$filter = oryxseo_current_list_filter();
		if ( preg_match( '/^(seo|read)-(good|ok|bad|na)$/', $filter, $m ) ) {
			$key   = 'seo' === $m[1] ? 'oryxseo_score' : 'oryxseo_readability';
			$range = array(
				'good' => array( 71, 100 ),
				'ok'   => array( 41, 70 ),
				'bad'  => array( 0, 40 ),
			);
			if ( 'na' === $m[2] ) {
				$meta[] = array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				);
			} else {
				$meta[] = array(
					'key'     => $key,
					'value'   => $range[ $m[2] ],
					'compare' => 'BETWEEN',
					'type'    => 'NUMERIC',
				);
			}
		} elseif ( 'nokw' === $filter ) {
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'   => 'oryxseo_focuskw',
					'value' => '',
				),
				array(
					'relation' => 'AND',
					array(
						'key'     => 'oryxseo_focuskw',
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_yoast_wpseo_focuskw',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'   => '_yoast_wpseo_focuskw',
							'value' => '',
						),
					),
				),
			);
		} elseif ( 'noindex' === $filter ) {
			$meta[] = array(
				'key'   => 'oryxseo_noindex',
				'value' => 'noindex',
			);
		} elseif ( 'cornerstone' === $filter ) {
			$meta[] = array(
				'key'   => 'oryxseo_cornerstone',
				'value' => '1',
			);
		}
		if ( $meta ) {
			$q->set( 'meta_query', $meta );
		}
	}
);

/* ---- Term SEO fields ---- */

/** Fields on the term edit screen: field => [label, type, help]. */
function oryxseo_term_form_fields() {
	return array(
		'oryxseo_title'          => array( __( 'SEO title', 'oryxseo' ), 'text', __( 'Empty: the template from SEO → Settings.', 'oryxseo' ) ),
		'oryxseo_description'    => array( __( 'Meta description', 'oryxseo' ), 'textarea', __( 'Write 120 to 156 characters.', 'oryxseo' ) ),
		'oryxseo_focuskw'        => array( __( 'Focus keyphrase', 'oryxseo' ), 'text', '' ),
		'oryxseo_bctitle'        => array( __( 'Breadcrumbs title', 'oryxseo' ), 'text', '' ),
		'oryxseo_noindex'        => array( __( 'Show in search results?', 'oryxseo' ), 'robots', '' ),
		'oryxseo_canonical'      => array( __( 'Canonical URL', 'oryxseo' ), 'url', __( 'Empty: the URL of this term.', 'oryxseo' ) ),
		'oryxseo_og_title'       => array( __( 'Social title', 'oryxseo' ), 'text', __( 'Facebook and other networks. Empty: the SEO title.', 'oryxseo' ) ),
		'oryxseo_og_description' => array( __( 'Social description', 'oryxseo' ), 'textarea', __( 'Empty: the meta description.', 'oryxseo' ) ),
		'oryxseo_og_image'       => array( __( 'Social image URL', 'oryxseo' ), 'url', __( 'Empty: the default image (SEO → Settings).', 'oryxseo' ) ),
		'oryxseo_tw_title'       => array( __( 'X title', 'oryxseo' ), 'text', __( 'Empty: the social title.', 'oryxseo' ) ),
		'oryxseo_tw_description' => array( __( 'X description', 'oryxseo' ), 'textarea', __( 'Empty: the social description.', 'oryxseo' ) ),
		'oryxseo_tw_image'       => array( __( 'X image URL', 'oryxseo' ), 'url', __( 'Empty: the social image.', 'oryxseo' ) ),
	);
}

add_action(
	'init',
	static function () {
		foreach ( oryxseo_taxonomies() as $tax ) {
			add_action( "{$tax}_edit_form_fields", 'oryxseo_term_fields_html', 20 );
			add_action( "edited_{$tax}", 'oryxseo_term_fields_save', 10, 1 );
		}
	},
	30
);

/**
 * The SEO fields on the term edit screen.
 *
 * @param WP_Term $term The term.
 */
function oryxseo_term_fields_html( WP_Term $term ) {
	if ( ! current_user_can( 'edit_term', $term->term_id ) || ! oryxseo_can( 'edit' ) ) {
		return;
	}
	wp_nonce_field( 'oryxseo_term_' . $term->term_id, 'oryxseo_term_nonce' );
	echo '<tr class="form-field"><th colspan="2"><h2 style="margin:1rem 0 0">' . esc_html__( 'SEO', 'oryxseo' ) . '</h2></th></tr>';
	foreach ( oryxseo_term_form_fields() as $key => $f ) {
		if ( in_array( $key, array( 'oryxseo_noindex', 'oryxseo_canonical' ), true ) && ! oryxseo_can( 'advanced' ) ) {
			continue;
		}
		$value = oryxseo_get_term( $term, $key );
		$id    = str_replace( '_', '-', $key );
		echo '<tr class="form-field"><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
		if ( 'textarea' === $f[1] ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="oryxseo[' . esc_attr( $key ) . ']" rows="3" class="large-text">' . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'robots' === $f[1] ) {
			$default = oryxseo_template( 'tax-' . $term->taxonomy, 'noindex' ) ? __( 'No', 'oryxseo' ) : __( 'Yes', 'oryxseo' );
			echo '<select id="' . esc_attr( $id ) . '" name="oryxseo[' . esc_attr( $key ) . ']">';
			$options = array(
				/* translators: %s: Yes or No. */
				''        => sprintf( __( 'Default for this taxonomy (%s)', 'oryxseo' ), $default ),
				'index'   => __( 'Yes', 'oryxseo' ),
				'noindex' => __( 'No', 'oryxseo' ),
			);
			foreach ( $options as $v => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $value, $v, false ), esc_html( $label ) );
			}
			echo '</select>';
		} else {
			echo '<input id="' . esc_attr( $id ) . '" type="' . ( 'url' === $f[1] ? 'url' : 'text' ) . '" name="oryxseo[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" class="large-text">';
		}
		if ( '' !== $f[2] ) {
			echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
		}
		echo '</td></tr>';
	}
}

/**
 * Save the SEO fields of a term.
 *
 * @param int $term_id Term ID.
 */
function oryxseo_term_fields_save( $term_id ) {
	if ( ! isset( $_POST['oryxseo_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['oryxseo_term_nonce'] ) ), 'oryxseo_term_' . $term_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_term', $term_id ) || ! oryxseo_can( 'edit' ) || ! isset( $_POST['oryxseo'] ) || ! is_array( $_POST['oryxseo'] ) ) {
		return;
	}
	$in   = map_deep( wp_unslash( $_POST['oryxseo'] ), 'strval' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized by oryxseo_sanitize_field() below.
	$term = get_term( $term_id );
	foreach ( array_keys( oryxseo_term_form_fields() ) as $key ) {
		if ( ! array_key_exists( $key, $in ) || ( in_array( $key, array( 'oryxseo_noindex', 'oryxseo_canonical' ), true ) && ! oryxseo_can( 'advanced' ) ) ) {
			continue;
		}
		$value = oryxseo_sanitize_field( $key, $in[ $key ] );
		if ( '' === $value ) {
			delete_term_meta( $term_id, $key );
			// Keep "empty" as a decision when Yoast SEO had a value, so the lazy read does not bring it back.
			if ( $term instanceof WP_Term && null !== oryxseo_yoast_term_value( $term, $key ) ) {
				update_term_meta( $term_id, $key, '' );
			}
		} else {
			update_term_meta( $term_id, $key, $value );
		}
	}
	// The social image IDs follow the URLs (a URL typed here has no media ID).
	delete_term_meta( $term_id, 'oryxseo_og_image_id' );
	delete_term_meta( $term_id, 'oryxseo_tw_image_id' );
	oryxseo_flush_caches();
}
