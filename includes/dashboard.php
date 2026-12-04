<?php
/**
 * The "SEO" menu in wp-admin and the SEO dashboard.
 *   SEO → Dashboard   (area edit)       scores, problems, suggestions, link index, quick links
 *   SEO → Redirects   (area redirects)  redirects-admin.php
 *   SEO → Settings    (area settings)   settings.php, with the tools and the bulk editor
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/*
 * The menu icon: an oryx head, as a 20 x 20 SVG. WordPress paints a base64 SVG in the colours of the admin colour
 * scheme. To change it, decode the base64 part: one black path in a viewBox of 0 0 20 20.
 */
const ORYXSEO_MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik00LjEuMkw4LjUgOC4zaDNMMTUuOS4ybC40LjItMy42IDguNWMuMy4yLjUuNS43LjggMS0uNSAyLjMtLjkgMy4zLS45LjIgMCAuMy4zLjEuNC0uOC44LTIgMS42LTMuMiAyLjFsLTEuMiA2LjZjLS4yIDEuMi0xLjQgMS45LTIuNCAxLjlzLTIuMi0uNy0yLjQtMS45TDYuNCAxMS4zQzUuMiAxMC44IDQgMTAgMy4yIDkuMmMtLjItLjEtLjEtLjQuMS0uNCAxIDAgMi4zLjQgMy4zLjkuMi0uMy40LS42LjctLjhMMy43LjRsLjQtLjJ6Ii8+PC9zdmc+Cg==';

add_action(
	'admin_menu',
	static function () {
		add_menu_page( __( 'SEO', 'oryxseo' ), __( 'SEO', 'oryxseo' ), oryxseo_cap( 'edit' ), 'oryxseo', 'oryxseo_dashboard_page', ORYXSEO_MENU_ICON, 79 );
		add_submenu_page( 'oryxseo', __( 'SEO dashboard', 'oryxseo' ), __( 'Dashboard', 'oryxseo' ), oryxseo_cap( 'edit' ), 'oryxseo', 'oryxseo_dashboard_page' );
		add_submenu_page( 'oryxseo', __( 'Redirects', 'oryxseo' ), __( 'Redirects', 'oryxseo' ), oryxseo_cap( 'redirects' ), 'oryxseo-redirects', 'oryxseo_redirects_page' );
		add_submenu_page( 'oryxseo', __( 'SEO settings', 'oryxseo' ), __( 'Settings', 'oryxseo' ), oryxseo_cap( 'settings' ), 'oryxseo-settings', 'oryxseo_settings_page' );
	}
);

/* Styles for the SEO screens; the bulk analysis script on the dashboard. Nothing on the front end. */
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( ! oryxseo_is_own_screen() ) {
			return;
		}
		oryxseo_admin_css();
		if ( 'oryxseo_page_oryxseo-settings' === $hook || str_ends_with( (string) $hook, '_page_oryxseo-settings' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'oryxseo-admin' );
		if ( 'toplevel_page_oryxseo' === $hook && oryxseo_can( 'settings' ) ) {
			wp_enqueue_script( 'oryxseo-dashboard' );
		}
	}
);

/** The SEO dashboard page. */
function oryxseo_dashboard_page() {
	if ( ! oryxseo_can( 'edit' ) ) {
		wp_die( esc_html__( 'You do not have permission to see this page.', 'oryxseo' ), '', array( 'response' => 403 ) );
	}
	echo '<div class="wrap oryxseo-admin oryxseo-dash"><h1>' . esc_html__( 'SEO dashboard', 'oryxseo' ) . '</h1>';
	oryxseo_dashboard_body();
	echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Dashboard actions                                                   */
/* ------------------------------------------------------------------ */

/* "Rebuild the link index". */
add_action(
	'admin_post_oryxseo_reindex',
	static function () {
		if ( ! oryxseo_can( 'edit' ) || ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_reindex' );
		$n    = oryxseo_reindex_all();
		$site = get_option( 'oryxseo_links_site' );
		$err  = is_array( $site ) ? count( (array) ( $site['err'] ?? array() ) ) : 0;
		/* translators: %d: number of items. */
		$text = sprintf( _n( 'The link index was rebuilt for %d item, the archive pages and the menus.', 'The link index was rebuilt for %d items, the archive pages and the menus.', $n, 'oryxseo' ), $n );
		if ( $err ) {
			/* translators: %d: number of pages. */
			$text .= ' ' . sprintf( _n( '%d page could not be read.', '%d pages could not be read.', $err, 'oryxseo' ), $err );
		}
		oryxseo_flash( array( array( $err ? 'warning' : 'success', $text ) ) );
		wp_safe_redirect( admin_url( 'admin.php?page=oryxseo' ), 303 );
		exit;
	}
);

/**
 * "This is correct" (confirm) and "Undo" for an item that is not in search results.
 *
 * @param int    $id    Post ID.
 * @param string $what  confirm or undo.
 * @param string $nonce The nonce of the item.
 * @return string|WP_Error The message, or an error (status 403 or 400).
 */
function oryxseo_noindex_ok_apply( $id, $what, $nonce ) {
	$id = absint( $id );
	if ( ! wp_verify_nonce( (string) $nonce, 'oryxseo_noindex_ok_' . $id ) ) {
		return new WP_Error( 'oryxseo_nonce', __( 'The link has expired. Reload the dashboard and try again.', 'oryxseo' ), array( 'status' => 403 ) );
	}
	if ( ! $id || ! oryxseo_can( 'edit' ) || ! current_user_can( 'edit_others_posts' ) || ! current_user_can( 'edit_post', $id ) ) {
		return new WP_Error( 'oryxseo_forbidden', __( 'You do not have permission to do this.', 'oryxseo' ), array( 'status' => 403 ) );
	}
	$title = oryxseo_plain( get_the_title( $id ) );
	if ( 'undo' === $what ) {
		delete_post_meta( $id, '_oryxseo_noindex_ok' );
		/* translators: %s: title of an item. */
		return sprintf( __( '"%s" is back in the list of items to check.', 'oryxseo' ), $title );
	}
	if ( ! oryxseo_post_noindex( $id ) ) {
		return new WP_Error( 'oryxseo_indexed', __( 'This item is in search results. There is nothing to confirm.', 'oryxseo' ), array( 'status' => 400 ) );
	}
	update_post_meta( $id, '_oryxseo_noindex_ok', array( get_current_user_id(), time() ) );
	/* translators: %s: title of an item. */
	return sprintf( __( '"%s" is now in the list "Hidden from search on purpose".', 'oryxseo' ), $title );
}

/**
 * Published items that are not in search results, with no known reason and not confirmed: a person must check them.
 *
 * @return int[]
 */
function oryxseo_noindex_to_check() {
	$out   = array();
	$types = oryxseo_post_types();
	if ( ! $types ) {
		return $out;
	}
	$ids = get_posts(
		array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( $ids as $id ) {
		if ( oryxseo_post_noindex( $id ) && '' === oryxseo_noindex_reason( $id ) && ! oryxseo_noindex_confirmed( $id ) ) {
			$out[] = (int) $id;
		}
	}
	return $out;
}

add_action(
	'admin_post_oryxseo_noindex_ok',
	static function () {
		$nonce  = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce; oryxseo_noindex_ok_apply() verifies it.
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in oryxseo_noindex_ok_apply().
		$what   = isset( $_POST['what'] ) && 'undo' === sanitize_key( wp_unslash( $_POST['what'] ) ) ? 'undo' : 'confirm'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in oryxseo_noindex_ok_apply().
		$result = oryxseo_noindex_ok_apply( $id, $what, $nonce );
		if ( is_wp_error( $result ) && 403 === ( $result->get_error_data()['status'] ?? 0 ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		oryxseo_flash( array( is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', $result ) ) );
		wp_safe_redirect( admin_url( 'admin.php?page=oryxseo#oryxseo-hidden' ), 303 );
		exit;
	}
);

/* ------------------------------------------------------------------ */
/* Dashboard data and parts                                            */
/* ------------------------------------------------------------------ */

/**
 * Published SEO content with the values that the dashboard needs.
 *
 * @return array Post ID => values.
 */
function oryxseo_dashboard_data() {
	$types = oryxseo_post_types();
	if ( ! $types ) {
		return array();
	}
	$posts   = get_posts(
		array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	$default = oryxseo_default_image();
	update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
	$rows = array();
	foreach ( $posts as $p ) {
		$image          = oryxseo_post_image( $p );
		$stale          = oryxseo_score_stale( $p->ID );
		$rows[ $p->ID ] = array(
			'post'        => $p,
			'title'       => oryxseo_post_title( $p ),
			'desc'        => oryxseo_post_description( $p ),
			'kw'          => mb_strtolower( trim( oryxseo_get( $p->ID, 'oryxseo_focuskw' ) ) ),
			'noindex'     => oryxseo_post_noindex( $p ),
			'cornerstone' => oryxseo_get( $p->ID, 'oryxseo_cornerstone' ),
			'image'       => $image && ( ! $default || $image[0] !== $default[0] ),
			// Scores from older rules are not mixed with current ones: they count as "older rules" until analysed again.
			'seo'         => ! $stale && metadata_exists( 'post', $p->ID, 'oryxseo_score' ) ? (int) get_post_meta( $p->ID, 'oryxseo_score', true ) : null,
			'read'        => ! $stale && metadata_exists( 'post', $p->ID, 'oryxseo_readability' ) ? (int) get_post_meta( $p->ID, 'oryxseo_readability', true ) : null,
			'stale'       => $stale,
		);
	}
	return $rows;
}

/**
 * Groups of IDs that share the same value (only groups of 2 or more).
 *
 * @param array  $rows  Dashboard rows.
 * @param string $field title, desc or kw.
 * @return array Value => IDs.
 */
function oryxseo_duplicates( array $rows, $field ) {
	$groups = array();
	foreach ( $rows as $id => $r ) {
		$v = mb_strtolower( trim( (string) $r[ $field ] ) );
		if ( '' !== $v && ! $r['noindex'] ) {
			$groups[ $v ][] = $id;
		}
	}
	return array_filter(
		$groups,
		static function ( $g ) {
			return count( $g ) > 1;
		}
	);
}

/**
 * Link to the editor of an item, with its content type.
 *
 * @param int $id Post ID.
 * @return string Safe HTML.
 */
function oryxseo_item_html( $id ) {
	$type  = get_post_type_object( (string) get_post_type( $id ) );
	$title = oryxseo_plain( get_the_title( $id ) );
	return '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( '' !== $title ? $title : '#' . $id ) . '</a>'
		. ( $type ? ' <span class="oryxseo-muted">' . esc_html( $type->labels->singular_name ) . '</span>' : '' );
}

/**
 * A list of items: the first $first, then "Show all (n)" (native <details>) for the others.
 *
 * @param int[]         $ids   Post IDs.
 * @param callable|null $extra Safe HTML after each item.
 * @param int           $first Number of items before "Show all".
 * @return string Safe HTML.
 */
function oryxseo_item_list( array $ids, $extra = null, $first = 5 ) {
	$li   = static function ( $id ) use ( $extra ) {
		return '<li>' . oryxseo_item_html( $id ) . ( $extra ? ' ' . $extra( $id ) : '' ) . '</li>';
	};
	$ids  = array_values( $ids );
	$html = '<ul class="oryxseo-items">' . implode( '', array_map( $li, array_slice( $ids, 0, $first ) ) ) . '</ul>';
	if ( count( $ids ) > $first ) {
		/* translators: %d: number of items. */
		$html .= '<details class="oryxseo-more"><summary>' . esc_html( sprintf( __( 'Show all (%d)', 'oryxseo' ), count( $ids ) ) ) . '</summary>'
			. '<ul class="oryxseo-items oryxseo-items--more">' . implode( '', array_map( $li, array_slice( $ids, $first ) ) ) . '</ul></details>';
	}
	return $html;
}

/**
 * Text label of a row type, next to its icon (the status never relies on colour).
 *
 * @param string $kind bad, ok, info or good.
 * @return string
 */
function oryxseo_kind_label( $kind ) {
	$labels = array(
		'bad'  => __( 'Problem', 'oryxseo' ),
		'ok'   => __( 'Check', 'oryxseo' ),
		'info' => __( 'Suggestion', 'oryxseo' ),
		'good' => __( 'Good', 'oryxseo' ),
	);
	return $labels[ $kind ] ?? '';
}

/**
 * One row of "Needs attention".
 *
 * @param array $c kind, title, count, text, body (safe HTML).
 * @return string Safe HTML.
 */
function oryxseo_attention_row( array $c ) {
	return '<li class="oryxseo-check is-' . esc_attr( $c['kind'] ) . '"><div class="oryxseo-check__head">' . oryxseo_dot_html( $c['kind'] )
		. '<span class="oryxseo-tag">' . esc_html( oryxseo_kind_label( $c['kind'] ) ) . '</span>'
		. '<h3>' . esc_html( $c['title'] ) . ' <span class="oryxseo-count">' . (int) $c['count'] . '</span></h3></div>'
		. '<p class="oryxseo-check__text">' . esc_html( $c['text'] ) . '</p>' . $c['body'] . '</li>';
}

/**
 * One suggestion: closed (native <details>).
 *
 * @param array $c title, count, text, body (safe HTML).
 * @return string Safe HTML.
 */
function oryxseo_suggestion_row( array $c ) {
	return '<li class="oryxseo-check is-info"><details><summary><span class="oryxseo-check__head">' . oryxseo_dot_html( 'info' )
		. '<span class="oryxseo-tag">' . esc_html__( 'Suggestion', 'oryxseo' ) . '</span><span class="oryxseo-check__title">' . esc_html( $c['title'] )
		. ( null !== $c['count'] ? ' <span class="oryxseo-count">' . (int) $c['count'] . '</span>' : '' ) . '</span></span>'
		. '<span class="oryxseo-check__text">' . esc_html( $c['text'] ) . '</span></summary>'
		. '<div class="oryxseo-check__body">' . $c['body'] . '</div></details></li>';
}

/**
 * Score distribution: a bar (decorative) and a legend with icon, label and number for each group.
 *
 * @param string $id     HTML id.
 * @param string $title  Title.
 * @param array  $groups List of [label, count, rating].
 * @param int    $total  Number of items.
 * @return string Safe HTML.
 */
function oryxseo_distribution_html( $id, $title, array $groups, $total ) {
	$bar    = '';
	$legend = '';
	foreach ( $groups as $g ) {
		$pct = $total ? round( $g[1] / $total * 100, 1 ) : 0;
		if ( $g[1] ) {
			$bar .= '<span class="is-' . esc_attr( $g[2] ) . '" style="width:' . esc_attr( (string) $pct ) . '%"></span>';
		}
		$legend .= '<li>' . oryxseo_dot_html( $g[2] ) . '<span>' . esc_html( $g[0] ) . '</span><strong>' . (int) $g[1] . '</strong></li>';
	}
	return '<section class="oryxseo-tile" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2>'
		. '<div class="oryxseo-dist" aria-hidden="true">' . $bar . '</div><ul class="oryxseo-legend">' . $legend . '</ul></section>';
}

/**
 * A status chip: icon shape and text.
 *
 * @param string $rating Icon.
 * @param string $label  Label.
 * @param string $value  Value.
 * @param string $url    Link of the value, or ''.
 * @return string Safe HTML.
 */
function oryxseo_chip( $rating, $label, $value, $url = '' ) {
	$value = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $value ) . '</a>' : esc_html( $value );
	return '<li class="oryxseo-chip">' . oryxseo_dot_html( $rating ) . '<span>' . esc_html( $label ) . ': ' . $value . '</span></li>';
}

/**
 * The form of "This is correct" or "Undo".
 *
 * @param int    $id   Post ID.
 * @param string $what confirm or undo.
 * @return string Safe HTML.
 */
function oryxseo_noindex_form( $id, $what ) {
	if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_others_posts' ) ) {
		return '';
	}
	return '<form class="oryxseo-inline-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'oryxseo_noindex_ok_' . $id, '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="oryxseo_noindex_ok"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="what" value="' . esc_attr( $what ) . '">'
		. '<button class="button oryxseo-action oryxseo-action--small">' . esc_html( 'undo' === $what ? __( 'Undo', 'oryxseo' ) : __( 'This is correct', 'oryxseo' ) ) . '<span class="screen-reader-text">: ' . esc_html( oryxseo_plain( get_the_title( $id ) ) ) . '</span></button></form>';
}

/** The body of the dashboard. */
function oryxseo_dashboard_body() {
	$admin   = oryxseo_can( 'settings' );
	$redir   = oryxseo_can( 'redirects' );
	$rows    = oryxseo_dashboard_data();
	$total   = count( $rows );
	$front   = (int) get_option( 'page_on_front' );
	$indexed = array_filter(
		$rows,
		static function ( $r ) {
			return ! $r['noindex'];
		}
	);

	echo '<p class="oryxseo-intro">' . esc_html__( 'The state of the SEO of the published content. The scores come from the analysis in the editor: red, orange and green, as in the SEO panel.', 'oryxseo' ) . '</p>';
	oryxseo_flash_show();

	/* ---- Summary ---- */
	$seo  = array_fill_keys( array( 'good', 'ok', 'bad', 'nokw', 'na', 'old' ), 0 );
	$read = array_fill_keys( array( 'good', 'ok', 'bad', 'na', 'old' ), 0 );
	foreach ( $rows as $r ) {
		if ( $r['stale'] ) {
			++$seo['old'];
			++$read['old'];
			continue;
		}
		$rs = oryxseo_rating( $r['seo'] );
		++$seo[ 'na' === $rs && '' === $r['kw'] ? 'nokw' : $rs ];
		++$read[ oryxseo_rating( $r['read'] ) ];
	}
	echo '<div class="oryxseo-summary">';
	oryxseo_echo(
		oryxseo_distribution_html(
			'oryxseo-t-seo',
			__( 'SEO scores', 'oryxseo' ),
			array(
				array( __( 'Good', 'oryxseo' ), $seo['good'], 'good' ),
				array( __( 'OK', 'oryxseo' ), $seo['ok'], 'ok' ),
				array( __( 'Needs work', 'oryxseo' ), $seo['bad'], 'bad' ),
				array( __( 'No focus keyphrase', 'oryxseo' ), $seo['nokw'], 'na' ),
				array( __( 'Not analysed', 'oryxseo' ), $seo['na'], 'na' ),
				array( __( 'Older rules: analyse again', 'oryxseo' ), $seo['old'], 'na' ),
			),
			$total
		)
	);
	oryxseo_echo(
		oryxseo_distribution_html(
			'oryxseo-t-read',
			__( 'Readability', 'oryxseo' ),
			array(
				array( __( 'Good', 'oryxseo' ), $read['good'], 'good' ),
				array( __( 'OK', 'oryxseo' ), $read['ok'], 'ok' ),
				array( __( 'Needs work', 'oryxseo' ), $read['bad'], 'bad' ),
				array( __( 'Not analysed', 'oryxseo' ), $read['na'], 'na' ),
				array( __( 'Older rules: analyse again', 'oryxseo' ), $read['old'], 'na' ),
			),
			$total
		)
	);

	// Content and the bulk analysis.
	$by_type = array();
	foreach ( $rows as $r ) {
		$by_type[ $r['post']->post_type ] = ( $by_type[ $r['post']->post_type ] ?? 0 ) + 1;
	}
	echo '<section class="oryxseo-tile" aria-labelledby="oryxseo-t-content"><h2 id="oryxseo-t-content">' . esc_html__( 'Published content', 'oryxseo' ) . '</h2>';
	/* translators: %d: number of items. */
	echo '<p class="oryxseo-big">' . esc_html( sprintf( _n( '%d item', '%d items', $total, 'oryxseo' ), $total ) ) . '</p><ul class="oryxseo-types">';
	foreach ( $by_type as $type => $n ) {
		$obj = get_post_type_object( $type );
		echo '<li><a href="' . esc_url( admin_url( 'edit.php?post_type=' . $type ) ) . '">' . esc_html( $obj ? $obj->labels->name : $type ) . '</a> <strong>' . (int) $n . '</strong></li>';
	}
	echo '</ul>';
	if ( $admin ) {
		$pending = count( oryxseo_bulk_ids() );
		$old     = count(
			array_filter(
				$rows,
				static function ( $r ) {
					return $r['stale'];
				}
			)
		);
		$missing = max( 0, $pending - $old );
		$summary = array();
		if ( $missing ) {
			/* translators: %d: number of items. */
			$summary[] = sprintf( _n( '%d item has no scores yet.', '%d items have no scores yet.', $missing, 'oryxseo' ), $missing );
		}
		if ( $old ) {
			/* translators: %d: number of items. */
			$summary[] = sprintf( _n( 'Scores were computed with older rules: analyse again (%d item).', 'Scores were computed with older rules: analyse again (%d items).', $old, 'oryxseo' ), $old );
		}
		echo '<div class="oryxseo-analyse" data-oryxseo-analyse data-home="' . esc_url( home_url( '/' ) ) . '" data-pending="' . (int) $pending . '">'
			. '<p class="oryxseo-muted" data-summary>' . esc_html( $summary ? implode( ' ', $summary ) : __( 'All items have scores from the current rules.', 'oryxseo' ) ) . '</p>'
			. '<p class="oryxseo-buttons"><button type="button" class="button button-primary oryxseo-action" data-start>' . esc_html__( 'Analyse all content', 'oryxseo' ) . '</button>'
			. '<button type="button" class="button oryxseo-action" data-cancel hidden>' . esc_html__( 'Cancel', 'oryxseo' ) . '</button></p>'
			. '<p><label><input type="checkbox" data-all> ' . esc_html__( 'Also analyse items that have scores', 'oryxseo' ) . '</label></p>'
			. '<progress max="1" value="0" hidden></progress><p class="oryxseo-status" role="status" aria-live="polite" data-status></p>'
			. '<noscript><p>' . esc_html__( 'The analysis needs JavaScript.', 'oryxseo' ) . '</p></noscript></div>';
	}
	echo '</section>';

	// Link index.
	$site  = get_option( 'oryxseo_links_site' );
	$built = get_option( 'oryxseo_links_built' );
	$stale = get_option( 'oryxseo_links_stale' );
	echo '<section class="oryxseo-tile" aria-labelledby="oryxseo-t-links"><h2 id="oryxseo-t-links">' . esc_html__( 'Link index', 'oryxseo' ) . '</h2>';
	/* translators: %s: date and time, or "never". */
	echo '<p>' . esc_html( sprintf( __( 'Last full rebuild: %s', 'oryxseo' ), $built ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $built ) : __( 'never', 'oryxseo' ) ) ) . '</p>';
	if ( ! is_array( $site ) ) {
		oryxseo_echo( '<p class="oryxseo-note">' . oryxseo_dot_html( 'ok' ) . '<span>' . esc_html__( 'Rebuild once to count the links from listings, archive pages and menus.', 'oryxseo' ) . '</span></p>' );
	} elseif ( $stale ) {
		/* translators: %s: date and time. */
		oryxseo_echo( '<p class="oryxseo-note">' . oryxseo_dot_html( 'ok' ) . '<span>' . esc_html( sprintf( __( 'Content, terms or menus changed on %s. Rebuild for exact numbers.', 'oryxseo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $stale ) ) ) . '</span></p>' );
	}
	if ( current_user_can( 'edit_others_posts' ) ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'oryxseo_reindex' );
		echo '<input type="hidden" name="action" value="oryxseo_reindex"><p><button class="button oryxseo-action">' . esc_html__( 'Rebuild the link index', 'oryxseo' ) . '</button></p></form>';
	}
	echo '<p class="oryxseo-muted">' . esc_html__( 'Each save updates the links in the text of its item. The rebuild also reads listings, archive pages and menus.', 'oryxseo' ) . '</p></section>';
	echo '</div>';

	// Status chips.
	$in_log  = get_option( 'oryxseo_indexnow_log', array() );
	$in_last = is_array( $in_log ) && $in_log ? end( $in_log ) : null;
	$in_skip = oryxseo_indexnow_skip_reason();
	$active  = count(
		array_filter(
			oryxseo_redirects(),
			static function ( $r ) {
				return 'active' === ( $r['status'] ?? '' );
			}
		)
	);
	$import  = get_option( 'oryxseo_yoast_imported' );
	echo '<ul class="oryxseo-chips" aria-label="' . esc_attr__( 'Status', 'oryxseo' ) . '">';
	$sitemap_on = oryxseo_sitemap_on();
	oryxseo_echo( oryxseo_chip( $sitemap_on ? 'good' : 'ok', __( 'Sitemap', 'oryxseo' ), $sitemap_on ? (string) wp_parse_url( oryxseo_sitemap_url(), PHP_URL_PATH ) : __( 'off', 'oryxseo' ), $sitemap_on ? oryxseo_sitemap_url() : '' ) );
	if ( '' === $in_skip ) {
		/* translators: 1: date, 2: result. */
		$in_text = $in_last ? sprintf( __( 'on, last ping %1$s: %2$s', 'oryxseo' ), wp_date( get_option( 'date_format' ), (int) $in_last[0] ), $in_last[3] ) : __( 'on, no pings yet', 'oryxseo' );
	} else {
		/* translators: %s: the reason. */
		$in_text = sprintf( __( 'not sending (%s)', 'oryxseo' ), $in_skip );
	}
	oryxseo_echo( oryxseo_chip( '' === $in_skip ? 'good' : 'na', __( 'IndexNow', 'oryxseo' ), $in_text ) );
	/* translators: %d: number of redirects. */
	oryxseo_echo( oryxseo_chip( $active ? 'good' : 'na', __( 'Redirects', 'oryxseo' ), sprintf( _n( '%d active', '%d active', $active, 'oryxseo' ), $active ), $redir ? admin_url( 'admin.php?page=oryxseo-redirects' ) : '' ) );
	if ( is_array( $import ) ) {
		oryxseo_echo( oryxseo_chip( 'good', __( 'Yoast SEO import', 'oryxseo' ), wp_date( get_option( 'date_format' ), (int) $import['time'] ) ) );
	}
	echo '</ul>';

	/**
	 * Fires after the summary of the SEO dashboard. Use it to add a section, for example search performance data.
	 */
	do_action( 'oryxseo_dashboard_after_summary' );

	/* ---- Checks ---- */
	$counts      = oryxseo_link_counts();
	$attn        = array();
	$sugg        = array();
	$good        = array();
	$check       = static function ( $kind, $title, array $ids, $text, $ok_text, $extra = null, $body = null ) use ( &$attn, &$good ) {
		if ( $ids ) {
			$attn[] = array(
				'kind'  => $kind,
				'title' => $title,
				'count' => count( $ids ),
				'text'  => $text,
				'body'  => $body ?? oryxseo_item_list( $ids, $extra ),
			);
		} else {
			$good[] = $ok_text;
		}
	};
	$source_note = static function ( $id ) use ( $counts ) {
		return '<span class="oryxseo-muted">· ' . esc_html( oryxseo_link_sources_text( $counts[ $id ] ?? array() ) ) . '</span>';
	};
	$score_note  = static function ( $field ) use ( $rows ) {
		return static function ( $id ) use ( $rows, $field ) {
			return '<span class="oryxseo-muted">· ' . (int) $rows[ $id ][ $field ] . '/100</span>';
		};
	};

	// 1. Orphaned content.
	if ( $counts && get_option( 'oryxseo_links_built' ) ) {
		$check( 'bad', __( 'Orphaned content', 'oryxseo' ), oryxseo_orphans(), __( 'No item, listing, archive page or menu links to these items. Visitors and search engines cannot find them. Add a link from a related item or a menu.', 'oryxseo' ), __( 'No orphaned content: each published item has a link to it.', 'oryxseo' ) );
	}
	// 2. Not in search results, not confirmed.
	$to_check = oryxseo_noindex_to_check();
	$hidden   = array();
	foreach ( $rows as $id => $r ) {
		if ( $r['noindex'] && ! in_array( $id, $to_check, true ) ) {
			$hidden[ $id ] = oryxseo_noindex_reason( $r['post'] );
		}
	}
	$check(
		'bad',
		__( 'Not in search results: check these', 'oryxseo' ),
		$to_check,
		__( 'These items have "noindex", so search engines do not show them. If that is wrong, open the item and change "Show in search results" in the Advanced part of the SEO panel. If it is correct, select "This is correct".', 'oryxseo' ),
		__( 'Each item that is hidden from search results is hidden on purpose.', 'oryxseo' ),
		static function ( $id ) {
			return oryxseo_noindex_form( $id, 'confirm' );
		}
	);
	// 3. No meta description.
	$no_desc = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return '' === trim( $r['desc'] );
			}
		)
	);
	$check( 'bad', __( 'No meta description', 'oryxseo' ), $no_desc, __( 'Search engines then write their own snippet from the text. Write a description of 120 to 156 characters in the SEO panel.', 'oryxseo' ), __( 'Each item has a meta description.', 'oryxseo' ) );
	// 4 and 5. Low scores.
	$low_seo  = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return 'bad' === oryxseo_rating( $r['seo'] );
			}
		)
	);
	$low_read = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return 'bad' === oryxseo_rating( $r['read'] );
			}
		)
	);
	$check( 'bad', __( 'SEO score: needs work', 'oryxseo' ), $low_seo, __( 'The SEO analysis found many problems. Open the item and read the "Problems" in the SEO tab.', 'oryxseo' ), __( 'No item has a low SEO score.', 'oryxseo' ), $score_note( 'seo' ) );
	$check( 'bad', __( 'Readability: needs work', 'oryxseo' ), $low_read, __( 'The text is hard to read. Open the item and read the "Problems" in the Readability tab.', 'oryxseo' ), __( 'No item has a low readability score.', 'oryxseo' ), $score_note( 'read' ) );
	// 6 to 8. Duplicates.
	$dup_info = array(
		'title' => array( __( 'Same SEO title', 'oryxseo' ), __( 'Two or more items have the same title in search results. Give each item its own title.', 'oryxseo' ), __( 'Each SEO title is different.', 'oryxseo' ) ),
		'desc'  => array( __( 'Same meta description', 'oryxseo' ), __( 'Two or more items have the same description in search results. Give each item its own description.', 'oryxseo' ), __( 'Each meta description is different.', 'oryxseo' ) ),
		'kw'    => array( __( 'Same focus keyphrase', 'oryxseo' ), __( 'Items with the same keyphrase compete with each other in search results. Give each item its own keyphrase.', 'oryxseo' ), __( 'Each focus keyphrase is different.', 'oryxseo' ) ),
	);
	foreach ( $dup_info as $field => $info ) {
		$dups = oryxseo_duplicates( $rows, $field );
		$body = '<ul class="oryxseo-groups">';
		foreach ( array_slice( $dups, 0, 5, true ) as $value => $ids ) {
			$body .= '<li><code>' . esc_html( mb_strimwidth( (string) $value, 0, 80, '…' ) ) . '</code>' . oryxseo_item_list( $ids, null, 3 ) . '</li>';
		}
		$body .= '</ul>';
		if ( count( $dups ) > 5 ) {
			/* translators: %d: number of groups. */
			$body .= '<p class="oryxseo-muted">' . esc_html( sprintf( __( 'And %d more groups.', 'oryxseo' ), count( $dups ) - 5 ) ) . '</p>';
		}
		$all_ids = array();
		foreach ( $dups as $ids ) {
			$all_ids = array_merge( $all_ids, $ids );
		}
		/* translators: %d: number of groups. */
		$check( 'ok', $info[0], $all_ids, $info[1] . ' ' . sprintf( __( 'Groups: %d.', 'oryxseo' ), count( $dups ) ), $info[2], null, $body );
	}
	// 9. No focus keyphrase.
	$no_kw = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return '' === $r['kw'];
			}
		)
	);
	$check( 'ok', __( 'No focus keyphrase', 'oryxseo' ), $no_kw, __( 'Without a keyphrase there is no SEO score. Enter the search phrase that the item must rank for.', 'oryxseo' ), __( 'Each item has a focus keyphrase.', 'oryxseo' ) );
	// 10. Pages that the link index could not read.
	$errs = is_array( $site ) ? array_values( (array) ( $site['err'] ?? array() ) ) : array();
	if ( $errs ) {
		$attn[] = array(
			'kind'  => 'ok',
			'title' => __( 'Pages the link index could not read', 'oryxseo' ),
			'count' => count( $errs ),
			'text'  => __( 'Their links are not counted.', 'oryxseo' ),
			'body'  => '<ul class="oryxseo-items">' . implode(
				'',
				array_map(
					static function ( $e ) {
						return '<li>' . esc_html( $e ) . '</li>';
					},
					array_slice( $errs, 0, 20 )
				)
			) . '</ul>',
		);
	}

	// Suggestions.
	$listing_only = $counts && get_option( 'oryxseo_links_built' ) ? oryxseo_listing_only() : array();
	if ( $listing_only ) {
		$sugg[] = array(
			'title' => __( 'Linked only from listings or menus', 'oryxseo' ),
			'count' => count( $listing_only ),
			'text'  => __( 'Visitors find these items, but no other item links to them in its text. A link in a related text helps search engines see what the item is about.', 'oryxseo' ),
			'body'  => oryxseo_item_list( $listing_only, $source_note ),
		);
	}
	$corner       = array_keys(
		array_filter(
			$rows,
			static function ( $r ) {
				return $r['cornerstone'];
			}
		)
	);
	$stale_corner = array_values(
		array_filter(
			$corner,
			static function ( $id ) use ( $rows ) {
				return strtotime( $rows[ $id ]['post']->post_modified_gmt . ' UTC' ) < time() - 182 * DAY_IN_SECONDS;
			}
		)
	);
	if ( ! $corner ) {
		$sugg[] = array(
			'title' => __( 'No cornerstone content', 'oryxseo' ),
			'count' => null,
			'text'  => __( 'Mark your most important items (for example 3 to 10 pages) as cornerstone content in the SEO panel. The analysis is then stricter for them.', 'oryxseo' ),
			'body'  => '<p>' . esc_html__( 'Cornerstone items show here when nobody changed them in 6 months.', 'oryxseo' ) . '</p>',
		);
	} elseif ( $stale_corner ) {
		$sugg[] = array(
			'title' => __( 'Cornerstone content not updated in 6 months', 'oryxseo' ),
			'count' => count( $stale_corner ),
			'text'  => __( 'Cornerstone content must stay current. Read it again, update it and save it.', 'oryxseo' ),
			'body'  => oryxseo_item_list(
				$stale_corner,
				static function ( $id ) {
					/* translators: %s: date. */
					return '<span class="oryxseo-muted">· ' . esc_html( sprintf( __( 'changed %s', 'oryxseo' ), get_the_modified_date( '', $id ) ) ) . '</span>';
				}
			),
		);
	}
	$no_image = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return ! $r['image'];
			}
		)
	);
	if ( $no_image ) {
		$sugg[] = array(
			'title' => __( 'No own social image', 'oryxseo' ),
			'count' => count( $no_image ),
			'text'  => __( 'Facebook, LinkedIn and messaging apps show the default image of the site (or no image) for these items. Set a featured image or a social image (SEO panel, tab Social).', 'oryxseo' ),
			'body'  => oryxseo_item_list( $no_image ),
		);
	}
	$desc_len = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return '' !== trim( $r['desc'] ) && ( mb_strlen( $r['desc'] ) < 120 || mb_strlen( $r['desc'] ) > 156 );
			}
		)
	);
	if ( $desc_len ) {
		$sugg[] = array(
			'title' => __( 'Meta description too short or too long', 'oryxseo' ),
			'count' => count( $desc_len ),
			'text'  => __( 'Search results show about 120 to 156 characters. A shorter text wastes space; a longer text is cut.', 'oryxseo' ),
			'body'  => oryxseo_item_list(
				$desc_len,
				static function ( $id ) use ( $rows ) {
					$n = mb_strlen( $rows[ $id ]['desc'] );
					/* translators: %d: number of characters. */
					return '<span class="oryxseo-muted">· ' . esc_html( sprintf( _n( '%d character', '%d characters', $n, 'oryxseo' ), $n ) ) . '</span>';
				}
			),
		);
	}
	$ok_seo = array_keys(
		array_filter(
			$indexed,
			static function ( $r ) {
				return 'ok' === oryxseo_rating( $r['seo'] );
			}
		)
	);
	if ( $ok_seo ) {
		$sugg[] = array(
			'title' => __( 'SEO score: OK, can be good', 'oryxseo' ),
			'count' => count( $ok_seo ),
			'text'  => __( 'Small changes can make the score good. Open the item and read the "Improvements" in the SEO tab.', 'oryxseo' ),
			'body'  => oryxseo_item_list( $ok_seo, $score_note( 'seo' ) ),
		);
	}
	if ( $redir ) {
		$log = get_option( 'oryxseo_404_log', array() );
		$log = is_array( $log ) ? $log : array();
		uasort(
			$log,
			static function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		if ( $log ) {
			$body = '<ul class="oryxseo-items">';
			foreach ( array_slice( $log, 0, 5, true ) as $path => $row ) {
				/* translators: %d: number of hits. */
				$body .= '<li><code>' . esc_html( (string) $path ) . '</code> <span class="oryxseo-muted">· ' . esc_html( sprintf( _n( '%d hit', '%d hits', (int) $row[0], 'oryxseo' ), (int) $row[0] ) ) . '</span></li>';
			}
			/* translators: %d: number of addresses. */
			$body  .= '</ul><p><a href="' . esc_url( admin_url( 'admin.php?page=oryxseo-redirects&tab=404' ) ) . '">' . esc_html( sprintf( __( 'Open the 404 log (%d addresses)', 'oryxseo' ), count( $log ) ) ) . '</a></p>';
			$sugg[] = array(
				'title' => __( 'Pages not found (404)', 'oryxseo' ),
				'count' => count( $log ),
				'text'  => __( 'Visitors or search engines asked for these addresses. Add a redirect when a page moved.', 'oryxseo' ),
				'body'  => $body,
			);
		}
	}

	echo '<section class="oryxseo-section" aria-labelledby="oryxseo-attn"><h2 id="oryxseo-attn">' . esc_html__( 'Needs attention', 'oryxseo' ) . '</h2>';
	if ( $attn ) {
		oryxseo_echo( '<ul class="oryxseo-checks">' . implode( '', array_map( 'oryxseo_attention_row', $attn ) ) . '</ul>' );
	} else {
		oryxseo_echo( '<p class="oryxseo-note">' . oryxseo_dot_html( 'good' ) . '<span>' . esc_html__( 'Nothing needs attention.', 'oryxseo' ) . '</span></p>' );
	}
	echo '</section>';

	if ( $sugg ) {
		echo '<section class="oryxseo-section" aria-labelledby="oryxseo-sugg"><h2 id="oryxseo-sugg">' . esc_html__( 'Suggestions', 'oryxseo' ) . '</h2><p class="oryxseo-muted">' . esc_html__( 'Not errors. Each one can make the site a little better. Open a suggestion to see the items.', 'oryxseo' ) . '</p>';
		oryxseo_echo( '<ul class="oryxseo-checks">' . implode( '', array_map( 'oryxseo_suggestion_row', $sugg ) ) . '</ul>' );
		echo '</section>';
	}

	/* ---- Quiet lists: hidden on purpose, all good, links per item ---- */
	echo '<div class="oryxseo-quiet">';
	echo '<section class="oryxseo-tile" id="oryxseo-hidden" aria-labelledby="oryxseo-t-hidden"><h2 id="oryxseo-t-hidden">' . esc_html__( 'Hidden from search on purpose', 'oryxseo' ) . '</h2><ul class="oryxseo-items">';
	foreach ( $hidden as $id => $reason ) {
		$ok  = oryxseo_noindex_confirmed( $id );
		$who = $ok ? get_userdata( $ok[0] ) : null;
		if ( '' !== $reason ) {
			$note = $reason;
		} else {
			/* translators: 1: user name, 2: date. */
			$note = sprintf( __( 'Confirmed by %1$s on %2$s.', 'oryxseo' ), $who ? $who->display_name : __( 'a user', 'oryxseo' ), $ok ? wp_date( get_option( 'date_format' ), $ok[1] ) : '' );
		}
		oryxseo_echo( '<li>' . oryxseo_dot_html( 'na' ) . oryxseo_item_html( $id ) . '<span class="oryxseo-reason">' . esc_html( $note ) . '</span>' . ( '' === $reason && $ok ? oryxseo_noindex_form( $id, 'undo' ) : '' ) . '</li>' );
	}
	oryxseo_echo( '<li>' . oryxseo_dot_html( 'na' ) . '<span>' . esc_html__( 'Search results and the "page not found" page', 'oryxseo' ) . '</span><span class="oryxseo-reason">' . esc_html__( 'Always hidden. They are not content items.', 'oryxseo' ) . '</span></li></ul></section>' );

	echo '<section class="oryxseo-tile" aria-labelledby="oryxseo-t-good"><h2 id="oryxseo-t-good">' . esc_html__( 'All good', 'oryxseo' ) . '</h2>';
	if ( $good ) {
		$html = '';
		foreach ( $good as $t ) {
			$html .= '<li>' . oryxseo_dot_html( 'good' ) . '<span>' . esc_html( $t ) . '</span></li>';
		}
		oryxseo_echo( '<ul class="oryxseo-items oryxseo-goodlist">' . $html . '</ul>' );
	} else {
		echo '<p class="oryxseo-muted">' . esc_html__( 'No check is fully good yet.', 'oryxseo' ) . '</p>';
	}
	echo '</section></div>';

	if ( $counts && get_option( 'oryxseo_links_built' ) ) {
		uasort(
			$counts,
			static function ( $a, $b ) {
				return $a['total'] <=> $b['total'];
			}
		);
		/* translators: %d: number of items. */
		echo '<details class="oryxseo-section oryxseo-table"><summary>' . esc_html( sprintf( __( 'Links per item (%d items)', 'oryxseo' ), count( $counts ) ) ) . '</summary><div class="oryxseo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Links per item', 'oryxseo' ) . '"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Item', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'In-text links to it', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'All links to it', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'From', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Internal links out', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Outbound links', 'oryxseo' ) . '</th></tr></thead><tbody>';
		foreach ( $counts as $id => $c ) {
			oryxseo_echo( '<tr><td>' . oryxseo_item_html( $id ) . ( $id === $front ? ' <span class="oryxseo-muted">(' . esc_html__( 'front page', 'oryxseo' ) . ')</span>' : '' ) . '</td><td>' . (int) $c['text'] . '</td><td>' . (int) $c['total'] . '</td><td>' . esc_html( oryxseo_link_sources_text( $c ) ) . '</td><td>' . (int) $c['int'] . '</td><td>' . (int) $c['ext'] . '</td></tr>' );
		}
		echo '</tbody></table></div></details>';
	}

	/* ---- Quick links ---- */
	$quick = array();
	if ( $redir ) {
		$quick[ __( 'Redirects', 'oryxseo' ) ] = admin_url( 'admin.php?page=oryxseo-redirects' );
	}
	if ( $admin ) {
		$quick[ __( 'Settings', 'oryxseo' ) ]    = admin_url( 'admin.php?page=oryxseo-settings' );
		$quick[ __( 'Tools', 'oryxseo' ) ]       = admin_url( 'admin.php?page=oryxseo-settings&tab=tools' );
		$quick[ __( 'Bulk editor', 'oryxseo' ) ] = admin_url( 'admin.php?page=oryxseo-settings&tab=bulk' );
	}
	$external = array(
		__( 'Google Search Console', 'oryxseo' ) => 'https://search.google.com/search-console',
		__( 'Bing Webmaster Tools', 'oryxseo' )  => 'https://www.bing.com/webmasters',
		__( 'Rich results test', 'oryxseo' )     => 'https://search.google.com/test/rich-results',
	);
	echo '<nav class="oryxseo-section oryxseo-quick" aria-labelledby="oryxseo-quick"><h2 id="oryxseo-quick">' . esc_html__( 'Quick links', 'oryxseo' ) . '</h2><ul>';
	foreach ( $quick as $label => $url ) {
		echo '<li><a class="button oryxseo-action" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}
	foreach ( $external as $label => $url ) {
		echo '<li><a class="button oryxseo-action" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'oryxseo' ) . '</span> <span aria-hidden="true">↗</span></a></li>';
	}
	echo '</ul></nav>';
}
