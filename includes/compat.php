<?php
/**
 * Other SEO plugins. When Yoast SEO, Rank Math, All in One SEO or SEOPress is active, the OryxSEO screens show one
 * notice that can be dismissed: two SEO plugins print duplicate tags. Nothing stops: OryxSEO still works.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The active SEO plugins that print head tags.
 *
 * @return string[] Plugin names.
 */
function oryxseo_other_seo_plugins() {
	$found = array();
	if ( defined( 'WPSEO_VERSION' ) ) {
		$found[] = 'Yoast SEO';
	}
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false ) ) {
		$found[] = 'Rank Math';
	}
	if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
		$found[] = 'All in One SEO';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		$found[] = 'SEOPress';
	}
	if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
		$found[] = 'The SEO Framework';
	}
	/**
	 * Filters the list of active SEO plugins that OryxSEO warns about.
	 *
	 * @param string[] $found Plugin names.
	 */
	return (array) apply_filters( 'oryxseo_other_seo_plugins', $found );
}

add_action(
	'admin_notices',
	static function () {
		if ( ! oryxseo_is_own_screen() || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		$found = oryxseo_other_seo_plugins();
		if ( ! $found ) {
			return;
		}
		$key       = md5( implode( ',', $found ) );
		$dismissed = get_user_meta( get_current_user_id(), 'oryxseo_notice_dismissed', true );
		if ( $dismissed === $key ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=oryxseo_dismiss_notice&key=' . $key ), 'oryxseo_dismiss_notice' );
		echo '<div class="notice notice-warning oryxseo-notice"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: names of SEO plugins. */
				__( 'Another SEO plugin is active: %s. Two SEO plugins print duplicate title, description, social and schema tags. Use one SEO plugin: import the data (SEO → Settings → Tools), then deactivate the other plugin.', 'oryxseo' ),
				implode( ', ', $found )
			)
		);
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Dismiss this notice', 'oryxseo' ) . '</a></p></div>';
	}
);

add_action(
	'admin_post_oryxseo_dismiss_notice',
	static function () {
		if ( ! oryxseo_can( 'edit' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_dismiss_notice' );
		$key = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';
		update_user_meta( get_current_user_id(), 'oryxseo_notice_dismissed', $key );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=oryxseo' ) );
		exit;
	}
);
