<?php
/**
 * Breadcrumbs on the page: the template function oryxseo_breadcrumbs_html(), the shortcode [oryxseo_breadcrumbs]
 * and the dynamic block "oryxseo/breadcrumbs". The crumbs come from oryxseo_breadcrumbs() in data.php. The
 * BreadcrumbList schema is in schema.php.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumb HTML for the current page: <nav aria-label="Breadcrumbs"> with links, the current page last
 * (aria-current="page"). Inline text, so it needs no CSS. '' on the front page.
 *
 * @param array $args class (extra CSS class).
 * @return string
 */
function oryxseo_breadcrumbs_html( array $args = array() ) {
	if ( is_front_page() ) {
		return '';
	}
	$crumbs = oryxseo_breadcrumbs();
	if ( count( $crumbs ) < 2 ) {
		return '';
	}
	$sep   = '<span class="oryxseo-breadcrumbs__sep" aria-hidden="true"> ' . esc_html( oryxseo_setting( 'breadcrumbs.sep', '»' ) ) . ' </span>';
	$parts = array();
	$last  = count( $crumbs ) - 1;
	foreach ( $crumbs as $i => $c ) {
		if ( $i === $last || '' === (string) $c[1] ) {
			$parts[] = '<span class="oryxseo-breadcrumbs__current"' . ( $i === $last ? ' aria-current="page"' : '' ) . '>' . esc_html( $c[0] ) . '</span>';
		} else {
			$parts[] = '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>';
		}
	}
	$class = trim( 'oryxseo-breadcrumbs ' . sanitize_html_class( $args['class'] ?? '' ) );
	return '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Breadcrumbs', 'oryxseo' ) . '">' . implode( $sep, $parts ) . '</nav>';
}

add_shortcode(
	'oryxseo_breadcrumbs',
	static function () {
		return oryxseo_breadcrumbs_html();
	}
);

add_action(
	'init',
	static function () {
		wp_register_script( 'oryxseo-breadcrumbs-block', ORYXSEO_URL . 'assets/js/breadcrumbs-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), ORYXSEO_VERSION, true );
		wp_set_script_translations( 'oryxseo-breadcrumbs-block', 'oryxseo', ORYXSEO_DIR . 'languages' );
		register_block_type(
			'oryxseo/breadcrumbs',
			array(
				'api_version'     => 3,
				'title'           => __( 'Breadcrumbs (OryxSEO)', 'oryxseo' ),
				'category'        => 'theme',
				'description'     => __( 'The path from the home page to this page. Uses the breadcrumbs titles from the SEO panel.', 'oryxseo' ),
				'supports'        => array(
					'html'      => false,
					'className' => true,
				),
				'editor_script'   => 'oryxseo-breadcrumbs-block',
				'render_callback' => static function ( $attrs ) {
					return oryxseo_breadcrumbs_html( array( 'class' => isset( $attrs['className'] ) ? (string) $attrs['className'] : '' ) );
				},
			)
		);
	},
	20
);
