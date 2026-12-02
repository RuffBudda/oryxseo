<?php
/**
 * SEO → Settings (area settings). Tabs:
 *   General           separator, content types, title and description templates, search results, sitemap, schema
 *   Social and schema Open Graph and X, default share image, social profiles, the organisation or local business
 *   Site connections  verification codes for Google Search Console and Bing Webmaster Tools
 *   Advanced          sitemap, IndexNow, redirects and 404 log, breadcrumbs, attachment pages, uninstall
 *   Tools             import from Yoast SEO, import from the oryx-core module, export and import of the settings
 *   Bulk editor       SEO titles and meta descriptions of many items in one table
 * Each change: capability check, nonce, POST, then a redirect back to the tab.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/** The tabs of the settings page. */
function oryxseo_settings_tabs() {
	return array(
		'general'     => __( 'General', 'oryxseo' ),
		'social'      => __( 'Social and schema', 'oryxseo' ),
		'connections' => __( 'Site connections', 'oryxseo' ),
		'advanced'    => __( 'Advanced', 'oryxseo' ),
		'tools'       => __( 'Tools', 'oryxseo' ),
		'bulk'        => __( 'Bulk editor', 'oryxseo' ),
	);
}

/**
 * URL of a settings tab.
 *
 * @param string $tab  Tab.
 * @param array  $args More query arguments.
 * @return string
 */
function oryxseo_settings_url( $tab = 'general', array $args = array() ) {
	return add_query_arg(
		array_merge(
			array(
				'page' => 'oryxseo-settings',
				'tab'  => $tab,
			),
			$args
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Label of a settings row key (post type, taxonomy, special page).
 *
 * @param string $key Row key.
 * @return string
 */
function oryxseo_title_row_label( $key ) {
	$key     = (string) $key;
	$special = array(
		'home'      => __( 'Blog home (when the front page shows the latest posts)', 'oryxseo' ),
		'author'    => __( 'Author archives', 'oryxseo' ),
		'ptarchive' => __( 'Content type archives', 'oryxseo' ),
		'archive'   => __( 'Date archives', 'oryxseo' ),
		'search'    => __( 'Search results', 'oryxseo' ),
		'404'       => __( 'Page not found (404)', 'oryxseo' ),
	);
	if ( isset( $special[ $key ] ) ) {
		return $special[ $key ];
	}
	if ( str_starts_with( $key, 'tax-' ) ) {
		$tax = get_taxonomy( substr( $key, 4 ) );
		return $tax ? $tax->labels->name : $key;
	}
	$type = get_post_type_object( $key );
	return $type ? $type->labels->name : $key;
}

/**
 * A text field of the request (POST), unslashed. Each caller validates the value.
 *
 * @param string $key Field name.
 * @return string
 */
function oryxseo_post_text( $key ) {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers verify the nonce first.
}

/* ---- Save ---- */
add_action(
	'admin_post_oryxseo_settings',
	static function () {
		if ( ! oryxseo_can( 'settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_settings' );
		$tabs = oryxseo_settings_tabs();
		$tab  = sanitize_key( oryxseo_post_text( 'tab' ) );
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';
		$in   = isset( $_POST['oryxseo'] ) && is_array( $_POST['oryxseo'] ) ? map_deep( wp_unslash( $_POST['oryxseo'] ), 'strval' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value goes through oryxseo_sanitize_settings().
		$what = sanitize_key( oryxseo_post_text( 'what' ) );
		$cur  = oryxseo_settings();
		$msg  = array();
		$back = array();

		if ( 'save' === $what && in_array( $tab, array( 'general', 'social', 'connections', 'advanced' ), true ) ) {
			$next = $cur;
			if ( 'general' === $tab ) {
				$next['separator'] = (string) ( $in['separator'] ?? $cur['separator'] );
				$types             = array_map( 'strval', (array) ( $in['content']['types'] ?? array() ) );
				$taxes             = array_map( 'strval', (array) ( $in['content']['taxonomies'] ?? array() ) );
				$next['content']   = array(
					'exclude_types'      => array_values( array_diff( array_keys( oryxseo_available_post_types() ), $types ) ),
					'exclude_taxonomies' => array_values( array_diff( array_keys( oryxseo_available_taxonomies() ), $taxes ) ),
				);
				foreach ( array_keys( $cur['titles'] ) as $key ) {
					$key                    = (string) $key;
					$row                    = is_array( $in['titles'][ $key ] ?? null ) ? $in['titles'][ $key ] : array();
					$next['titles'][ $key ] = array(
						'title'   => $row['title'] ?? $cur['titles'][ $key ]['title'],
						'desc'    => $row['desc'] ?? $cur['titles'][ $key ]['desc'],
						'noindex' => ! empty( $row['noindex'] ),
						'sitemap' => ! empty( $row['sitemap'] ),
						'schema'  => $row['schema'] ?? $cur['titles'][ $key ]['schema'],
					);
				}
			} elseif ( 'social' === $tab ) {
				$next['social'] = is_array( $in['social'] ?? null ) ? $in['social'] + array(
					'opengraph' => false,
					'twitter'   => false,
				) : $cur['social'];
				$next['org']    = is_array( $in['org'] ?? null ) ? $in['org'] : $cur['org'];
			} elseif ( 'connections' === $tab ) {
				$next['verify'] = is_array( $in['verify'] ?? null ) ? $in['verify'] : $cur['verify'];
			} else {
				$next['sitemap']     = array(
					'enabled' => ! empty( $in['sitemap']['enabled'] ),
					'images'  => ! empty( $in['sitemap']['images'] ),
				);
				$next['indexnow']    = array( 'enabled' => ! empty( $in['indexnow']['enabled'] ) );
				$next['redirects']   = array(
					'auto_slug' => ! empty( $in['redirects']['auto_slug'] ),
					'trash_410' => ! empty( $in['redirects']['trash_410'] ),
					'log_404'   => ! empty( $in['redirects']['log_404'] ),
					'hosts'     => (string) ( $in['redirects']['hosts'] ?? '' ),
				);
				$next['breadcrumbs'] = is_array( $in['breadcrumbs'] ?? null ) ? $in['breadcrumbs'] : $cur['breadcrumbs'];
				$next['attachments'] = (string) ( $in['attachments'] ?? $cur['attachments'] );
				$next['uninstall']   = array( 'delete_meta' => ! empty( $in['uninstall']['delete_meta'] ) );
			}
			oryxseo_save_settings( $next );
			$msg[] = array( 'success', __( 'Settings saved.', 'oryxseo' ) );
			if ( 'advanced' === $tab && '' !== trim( (string) ( $in['redirects']['hosts'] ?? '' ) ) && count( oryxseo_setting( 'redirects.hosts', array() ) ) < count( oryxseo_lines( (string) $in['redirects']['hosts'] ) ) ) {
				$msg[] = array( 'warning', __( 'Some host names were not valid and were not saved. Write one host name on each line, for example shop.example.com.', 'oryxseo' ) );
			}
			if ( 'social' === $tab && '' !== trim( (string) ( $in['org']['name'] ?? '' ) ) && '' === oryxseo_setting( 'org.type', '' ) ) {
				$msg[] = array( 'warning', __( 'Select a type of organisation. Without a type, no organisation schema is printed.', 'oryxseo' ) );
			}
		} elseif ( 'yoast' === $what ) {
			$dry    = ! empty( $_POST['dry_run'] );
			$report = oryxseo_import_yoast(
				array(
					'overwrite' => ! empty( $_POST['overwrite'] ),
					'dry_run'   => $dry,
				)
			);
			oryxseo_import_report_messages( $report, $msg );
			$msg[] = array( 'success', $dry ? __( 'Test run: nothing was saved.', 'oryxseo' ) : __( 'Import from Yoast SEO done. The Yoast SEO data was not changed.', 'oryxseo' ) );
		} elseif ( 'legacy' === $what ) {
			$dry    = ! empty( $_POST['dry_run'] );
			$report = oryxseo_migrate_legacy( array( 'dry_run' => $dry ) );
			/* translators: 1: number of values, 2: number of options. */
			$msg[] = array( 'info', sprintf( __( 'Post and term values: %1$d copied. Options: %2$d copied.', 'oryxseo' ), $report['meta'], $report['options'] ) );
			$msg[] = array( 'success', $dry ? __( 'Test run: nothing was saved.', 'oryxseo' ) : __( 'Import from the oryx-core module done. The old data was not changed.', 'oryxseo' ) );
		} elseif ( 'import_json' === $what ) {
			$raw  = isset( $_POST['json'] ) && is_string( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded as JSON, then each value is validated.
			$data = strlen( $raw ) <= 200000 ? json_decode( $raw, true ) : null;
			if ( ! is_array( $data ) || ! isset( $data['oryxseo_settings'] ) || ! is_array( $data['oryxseo_settings'] ) ) {
				$msg[] = array( 'error', __( 'The text is not an export of these settings. Nothing changed.', 'oryxseo' ) );
			} else {
				oryxseo_save_settings( $data['oryxseo_settings'] );
				$msg[] = array( 'success', __( 'Settings imported. Unknown or invalid values were ignored.', 'oryxseo' ) );
			}
		} elseif ( 'bulk' === $what ) {
			$rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? map_deep( wp_unslash( $_POST['rows'] ), 'strval' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized by oryxseo_sanitize_field().
			list( $saved, $skipped ) = oryxseo_bulk_save( $rows, absint( oryxseo_post_text( 'row' ) ) );
			/* translators: %d: number of items. */
			$text = sprintf( _n( '%d item saved.', '%d items saved.', $saved, 'oryxseo' ), $saved );
			if ( $skipped ) {
				/* translators: %d: number of items. */
				$text .= ' ' . sprintf( _n( '%d item skipped (no permission).', '%d items skipped (no permission).', $skipped, 'oryxseo' ), $skipped );
			}
			$msg[] = array( 'success', $text );
			$back  = array_filter(
				array(
					'type'  => sanitize_key( oryxseo_post_text( 'type' ) ),
					'paged' => absint( oryxseo_post_text( 'paged' ) ),
				)
			);
		}
		/**
		 * Fires after an action on the settings page (for an activity log, for example).
		 *
		 * @param string $what The action: save, yoast, legacy, import_json or bulk.
		 * @param string $tab  The tab.
		 */
		do_action( 'oryxseo_settings_action', $what, $tab );
		oryxseo_flash( $msg );
		wp_safe_redirect( oryxseo_settings_url( $tab, $back ), 303 );
		exit;
	}
);

/* ---- Settings export (GET with a nonce, read only) ---- */
add_action(
	'admin_post_oryxseo_settings_export',
	static function () {
		if ( ! oryxseo_can( 'settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_settings_export' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="oryxseo-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode(
			array(
				'exported'         => gmdate( 'c' ),
				'plugin'           => 'OryxSEO ' . ORYXSEO_VERSION,
				'oryxseo_settings' => oryxseo_settings(),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		exit;
	}
);

/**
 * Bulk editor save. A value that is the same as the current one is not written.
 *
 * @param array $rows ID => [title, description].
 * @param int   $only Save only this row (the row button); 0 = all rows.
 * @return array [saved, skipped].
 */
function oryxseo_bulk_save( array $rows, $only = 0 ) {
	$saved   = 0;
	$skipped = 0;
	foreach ( array_slice( $rows, 0, 100, true ) as $id => $row ) {
		$id = absint( $id );
		if ( ! $id || ! is_array( $row ) || ( $only && $only !== $id ) ) {
			continue;
		}
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, oryxseo_post_types(), true ) || ! current_user_can( 'edit_post', $id ) ) {
			++$skipped;
			continue;
		}
		$changed = false;
		foreach ( array(
			'title'       => 'oryxseo_title',
			'description' => 'oryxseo_description',
		) as $field => $key ) {
			if ( ! isset( $row[ $field ] ) || ! is_string( $row[ $field ] ) ) {
				continue;
			}
			$value = oryxseo_sanitize_field( $key, $row[ $field ] );
			if ( oryxseo_get( $id, $key ) !== $value ) {
				update_post_meta( $id, $key, $value );
				$changed = true;
			}
		}
		$saved += $changed ? 1 : 0;
	}
	if ( $saved ) {
		oryxseo_flush_caches();
	}
	return array( $saved, $skipped );
}

/* ---- Page ---- */

/**
 * Open a form that posts to the settings handler.
 *
 * @param string $tab       Tab.
 * @param string $what      Action.
 * @param bool   $multipart Multipart form.
 */
function oryxseo_settings_form_open( $tab, $what = 'save', $multipart = false ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
	wp_nonce_field( 'oryxseo_settings' );
	echo '<input type="hidden" name="action" value="oryxseo_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '"><input type="hidden" name="what" value="' . esc_attr( $what ) . '">';
}

/**
 * A checkbox with its label.
 *
 * @param string $name    Field name.
 * @param bool   $checked Checked.
 * @param string $label   Label.
 * @param string $value   Value.
 */
function oryxseo_checkbox( $name, $checked, $label, $value = '1' ) {
	echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( (bool) $checked, true, false ) . '> ' . esc_html( $label ) . '</label>';
}

/**
 * A row of a form table with a text field.
 *
 * @param string $id    Field ID.
 * @param string $name  Field name.
 * @param string $label Label.
 * @param string $value Value.
 * @param string $help  Help text.
 * @param string $type  Input type.
 */
function oryxseo_text_row( $id, $name, $label, $value, $help = '', $type = 'text' ) {
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . '>';
	if ( $help ) {
		echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
	}
	echo '</td></tr>';
}

/** The settings page. */
function oryxseo_settings_page() {
	if ( ! oryxseo_can( 'settings' ) ) {
		wp_die( esc_html__( 'You do not have permission to see this page.', 'oryxseo' ), '', array( 'response' => 403 ) );
	}
	$tabs = oryxseo_settings_tabs();
	$tab  = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';
	$s    = oryxseo_settings();
	echo '<div class="wrap oryxseo-admin"><h1>' . esc_html__( 'SEO settings', 'oryxseo' ) . '</h1>';
	oryxseo_flash_show();
	echo '<nav class="nav-tab-wrapper oryxseo-tabsnav" aria-label="' . esc_attr__( 'Settings sections', 'oryxseo' ) . '">';
	foreach ( $tabs as $key => $label ) {
		printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( oryxseo_settings_url( $key ) ), $tab === $key ? ' nav-tab-active' : '', $tab === $key ? ' aria-current="page"' : '', esc_html( $label ) );
	}
	echo '</nav>';
	$fn = 'oryxseo_settings_tab_' . $tab;
	$fn( $s );
	echo '</div>';
}

/**
 * Tab General.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_general( array $s ) {
	oryxseo_settings_form_open( 'general' );
	echo '<h2>' . esc_html__( 'Title separator', 'oryxseo' ) . '</h2><fieldset><legend class="screen-reader-text">' . esc_html__( 'Title separator', 'oryxseo' ) . '</legend><p class="oryxseo-seps">';
	foreach ( ORYXSEO_SEPARATORS as $sep ) {
		echo '<label><input type="radio" name="oryxseo[separator]" value="' . esc_attr( $sep ) . '"' . checked( $s['separator'], $sep, false ) . '> ' . esc_html( $sep ) . '</label>';
	}
	echo '</p></fieldset><p class="description">' . esc_html__( 'The variable %%sep%% in the templates below.', 'oryxseo' ) . '</p>';

	echo '<h2>' . esc_html__( 'Content with SEO fields', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'OryxSEO adds the SEO panel, the score columns and the head tags to the content types and taxonomies that you select here. A content type that is not selected gets the default head tags of WordPress only.', 'oryxseo' ) . '</p>';
	echo '<fieldset class="oryxseo-checklist"><legend>' . esc_html__( 'Content types', 'oryxseo' ) . '</legend>';
	foreach ( oryxseo_available_post_types() as $name => $label ) {
		oryxseo_checkbox( 'oryxseo[content][types][]', ! in_array( $name, $s['content']['exclude_types'], true ), $label . ' (' . $name . ')', $name );
		echo '<br>';
	}
	echo '</fieldset><fieldset class="oryxseo-checklist"><legend>' . esc_html__( 'Taxonomies', 'oryxseo' ) . '</legend>';
	foreach ( oryxseo_available_taxonomies() as $name => $label ) {
		oryxseo_checkbox( 'oryxseo[content][taxonomies][]', ! in_array( $name, $s['content']['exclude_taxonomies'], true ), $label . ' (' . $name . ')', $name );
		echo '<br>';
	}
	echo '</fieldset>';

	echo '<h2>' . esc_html__( 'Titles and descriptions', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'These templates apply when an item has no SEO title or meta description of its own. Variables:', 'oryxseo' ) . '</p><p class="oryxseo-narrow">';
	foreach ( oryxseo_variables() as $var => $help ) {
		echo '<code class="oryxseo-var" title="' . esc_attr( $help ) . '">' . esc_html( $var ) . '</code> ';
	}
	echo '</p><div class="oryxseo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Title templates', 'oryxseo' ) . '"><table class="widefat striped oryxseo-titles"><thead><tr><th scope="col">' . esc_html__( 'Content', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'SEO title template', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Meta description template', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Search results', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Sitemap', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Article schema', 'oryxseo' ) . '</th></tr></thead><tbody>';
	foreach ( $s['titles'] as $key => $row ) {
		$key     = (string) $key; // PHP turns the key '404' into an integer.
		$special = in_array( $key, array( 'search', '404' ), true );
		$is_type = post_type_exists( $key );
		$id      = 'oryxseo-t-' . $key;
		$label   = oryxseo_title_row_label( $key );
		$base    = 'oryxseo[titles][' . $key . ']';
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><input type="text" id="' . esc_attr( $id ) . '" class="large-text code" name="' . esc_attr( $base . '[title]' ) . '" value="' . esc_attr( $row['title'] ) . '"></td>';
		/* translators: %s: name of a content type. */
		echo '<td><input type="text" aria-label="' . esc_attr( sprintf( __( 'Meta description template: %s', 'oryxseo' ), $label ) ) . '" class="large-text code" name="' . esc_attr( $base . '[desc]' ) . '" value="' . esc_attr( $row['desc'] ) . '"></td>';
		if ( $special ) {
			echo '<td>' . esc_html__( 'Hidden (always)', 'oryxseo' ) . '<input type="hidden" name="' . esc_attr( $base . '[noindex]' ) . '" value="1"></td><td>–</td>';
		} else {
			/* translators: %s: name of a content type. */
			echo '<td><label><input type="checkbox" name="' . esc_attr( $base . '[noindex]' ) . '" value="1"' . checked( $row['noindex'], true, false ) . '> ' . esc_html__( 'Hide (noindex)', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html( $label ) . '</span></label></td>';
			if ( $is_type || str_starts_with( $key, 'tax-' ) ) {
				echo '<td><label><input type="checkbox" name="' . esc_attr( $base . '[sitemap]' ) . '" value="1"' . checked( $row['sitemap'], true, false ) . '> ' . esc_html__( 'Include', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html( $label ) . '</span></label></td>';
			} else {
				echo '<td>–</td>';
			}
		}
		if ( $is_type ) {
			/* translators: %s: name of a content type. */
			echo '<td><select name="' . esc_attr( $base . '[schema]' ) . '" aria-label="' . esc_attr( sprintf( __( 'Article schema: %s', 'oryxseo' ), $label ) ) . '"><option value="">' . esc_html__( 'None', 'oryxseo' ) . '</option>';
			foreach ( ORYXSEO_ARTICLE_TYPES as $t ) {
				echo '<option value="' . esc_attr( $t ) . '"' . selected( $row['schema'], $t, false ) . '>' . esc_html( $t ) . '</option>';
			}
			echo '</select></td>';
		} else {
			echo '<td>–</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div><p class="description">' . esc_html__( 'An item can change "Show in search results" in the Advanced part of its SEO panel. Hidden content types are never in the sitemap.', 'oryxseo' ) . '</p>';
	submit_button( __( 'Save the settings', 'oryxseo' ) );
	echo '</form>';
}

/**
 * Tab Social and schema.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_social( array $s ) {
	oryxseo_settings_form_open( 'social' );
	$o = $s['org'];
	echo '<h2>' . esc_html__( 'Social media', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">' . esc_html__( 'Open Graph (Facebook, LinkedIn)', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[social][opengraph]', $s['social']['opengraph'], __( 'Add the Open Graph tags', 'oryxseo' ) );
	echo '</td></tr><tr><th scope="row">' . esc_html__( 'X (Twitter) card', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[social][twitter]', $s['social']['twitter'], __( 'Add the X card tags', 'oryxseo' ) );
	echo '</td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-img-id">' . esc_html__( 'Default share image', 'oryxseo' ) . '</label></th><td><input type="number" min="0" id="oryxseo-img-id" name="oryxseo[social][image_id]" value="' . esc_attr( (string) $s['social']['image_id'] ) . '" class="small-text" aria-describedby="oryxseo-img-help"> <button type="button" class="button" data-oryxseo-media="oryxseo-img-id">' . esc_html__( 'Select image', 'oryxseo' ) . '</button><p class="description" id="oryxseo-img-help">' . esc_html__( 'The media ID of an image of 1200 × 630 pixels or larger. For items without their own image.', 'oryxseo' ) . '</p>';
	if ( $s['social']['image_id'] ) {
		echo wp_get_attachment_image( $s['social']['image_id'], 'medium', false, array( 'class' => 'oryxseo-preview-img' ) );
	}
	echo '<input type="hidden" name="oryxseo[social][image]" value="' . esc_attr( $s['social']['image'] ) . '"></td></tr>';
	oryxseo_text_row( 'oryxseo-fb', 'oryxseo[social][facebook]', __( 'Facebook page URL', 'oryxseo' ), $s['social']['facebook'], '', 'url' );
	oryxseo_text_row( 'oryxseo-x', 'oryxseo[social][twitter_site]', __( 'X user name', 'oryxseo' ), $s['social']['twitter_site'], __( 'Without @. Empty: no twitter:site tag.', 'oryxseo' ) );
	echo '<tr><th scope="row"><label for="oryxseo-profiles">' . esc_html__( 'Other profiles', 'oryxseo' ) . '</label></th><td><textarea id="oryxseo-profiles" rows="5" class="large-text code" name="oryxseo[social][profiles]" aria-describedby="oryxseo-profiles-help">' . esc_textarea( implode( "\n", $s['social']['profiles'] ) ) . '</textarea><p class="description" id="oryxseo-profiles-help">' . esc_html__( 'One URL on each line (Instagram, LinkedIn, YouTube and others). The schema lists them as "sameAs".', 'oryxseo' ) . '</p></td></tr>';
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'Organisation or local business (schema)', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'Search engines use these data for the knowledge panel and for local results. Leave the type empty when the site is not for an organisation: then OryxSEO prints no organisation schema.', 'oryxseo' ) . '</p><table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="oryxseo-org-type">' . esc_html__( 'Type', 'oryxseo' ) . '</label></th><td><select id="oryxseo-org-type" name="oryxseo[org][type]"><option value="">' . esc_html__( 'None (no organisation schema)', 'oryxseo' ) . '</option>';
	foreach ( ORYXSEO_ORG_TYPES as $t ) {
		echo '<option value="' . esc_attr( $t ) . '"' . selected( $o['type'], $t, false ) . '>' . esc_html( $t ) . '</option>';
	}
	echo '</select></td></tr>';
	oryxseo_text_row( 'oryxseo-org', 'oryxseo[org][name]', __( 'Name', 'oryxseo' ), $o['name'] );
	oryxseo_text_row( 'oryxseo-org-alt', 'oryxseo[org][alternate]', __( 'Other name', 'oryxseo' ), $o['alternate'] );
	oryxseo_text_row( 'oryxseo-org-desc', 'oryxseo[org][description]', __( 'Short description', 'oryxseo' ), $o['description'] );
	echo '<tr><th scope="row"><label for="oryxseo-logo">' . esc_html__( 'Logo', 'oryxseo' ) . '</label></th><td><input type="number" min="0" id="oryxseo-logo" class="small-text" name="oryxseo[org][logo_id]" value="' . esc_attr( (string) $o['logo_id'] ) . '" aria-describedby="oryxseo-logo-help"> <button type="button" class="button" data-oryxseo-media="oryxseo-logo">' . esc_html__( 'Select image', 'oryxseo' ) . '</button><p class="description" id="oryxseo-logo-help">' . esc_html__( 'The media ID of a square image, 112 pixels or larger. Empty: the site icon.', 'oryxseo' ) . '</p>';
	if ( $o['logo_id'] ) {
		echo wp_get_attachment_image( $o['logo_id'], 'thumbnail', false, array( 'class' => 'oryxseo-preview-img' ) );
	}
	echo '<input type="hidden" name="oryxseo[org][logo]" value="' . esc_attr( $o['logo'] ) . '"></td></tr>';
	oryxseo_text_row( 'oryxseo-org-email', 'oryxseo[org][email]', __( 'Email address', 'oryxseo' ), $o['email'], '', 'email' );
	oryxseo_text_row( 'oryxseo-org-phone', 'oryxseo[org][phone]', __( 'Telephone', 'oryxseo' ), $o['phone'], __( 'With the country code, for example +44 20 7946 0000.', 'oryxseo' ), 'tel' );
	oryxseo_text_row( 'oryxseo-org-street', 'oryxseo[org][street]', __( 'Street address', 'oryxseo' ), $o['street'] );
	oryxseo_text_row( 'oryxseo-org-city', 'oryxseo[org][locality]', __( 'City', 'oryxseo' ), $o['locality'] );
	oryxseo_text_row( 'oryxseo-org-region', 'oryxseo[org][region]', __( 'Region or state', 'oryxseo' ), $o['region'] );
	oryxseo_text_row( 'oryxseo-org-postal', 'oryxseo[org][postal]', __( 'Postal code', 'oryxseo' ), $o['postal'] );
	oryxseo_text_row( 'oryxseo-org-country', 'oryxseo[org][country]', __( 'Country code', 'oryxseo' ), $o['country'], __( 'Two letters (ISO 3166-1), for example GB, US or AE.', 'oryxseo' ) );
	echo '<tr><th scope="row"><label for="oryxseo-org-hours">' . esc_html__( 'Opening hours', 'oryxseo' ) . '</label></th><td><textarea id="oryxseo-org-hours" rows="4" class="regular-text code" name="oryxseo[org][hours]" aria-describedby="oryxseo-org-hours-help">' . esc_textarea( implode( "\n", $o['hours'] ) ) . '</textarea><p class="description" id="oryxseo-org-hours-help">' . esc_html__( 'Local businesses only. One line for each group of days, for example "Mo-Fr 09:00-17:00" or "Sa 10:00-14:00". Day codes: Mo Tu We Th Fr Sa Su.', 'oryxseo' ) . '</p></td></tr>';
	oryxseo_text_row( 'oryxseo-org-price', 'oryxseo[org][price_range]', __( 'Price range', 'oryxseo' ), $o['price_range'], __( 'Local businesses only, for example "$$".', 'oryxseo' ) );
	oryxseo_text_row( 'oryxseo-web-alt', 'oryxseo[org][website_alternate]', __( 'Other name of the website', 'oryxseo' ), $o['website_alternate'] );
	echo '</tbody></table>';
	submit_button( __( 'Save the settings', 'oryxseo' ) );
	echo '</form>';
}

/**
 * Tab Site connections.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_connections( array $s ) {
	oryxseo_settings_form_open( 'connections' );
	echo '<p class="oryxseo-narrow">' . esc_html__( 'Paste the verification code, or the full meta tag: OryxSEO takes the code from it. The tags show on the home page only.', 'oryxseo' ) . '</p><table class="form-table" role="presentation"><tbody>';
	oryxseo_text_row( 'oryxseo-g', 'oryxseo[verify][google]', __( 'Google Search Console', 'oryxseo' ), $s['verify']['google'], 'google-site-verification' );
	oryxseo_text_row( 'oryxseo-b', 'oryxseo[verify][bing]', __( 'Bing Webmaster Tools', 'oryxseo' ), $s['verify']['bing'], 'msvalidate.01' );
	echo '</tbody></table>';
	submit_button( __( 'Save the settings', 'oryxseo' ) );
	echo '</form>';
}

/**
 * Tab Advanced.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_advanced( array $s ) {
	oryxseo_settings_form_open( 'advanced' );
	echo '<h2>' . esc_html__( 'Sitemap', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'XML sitemap', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[sitemap][enabled]', $s['sitemap']['enabled'], __( 'Serve /sitemap.xml (the sitemap of WordPress is then off)', 'oryxseo' ) );
	echo '<br>';
	oryxseo_checkbox( 'oryxseo[sitemap][images]', $s['sitemap']['images'], __( 'Add the images of each item', 'oryxseo' ) );
	echo '<p class="description">' . esc_html__( 'Address:', 'oryxseo' ) . ' <a href="' . esc_url( oryxseo_sitemap_url() ) . '">' . esc_html( oryxseo_sitemap_url() ) . '</a>. ' . esc_html__( 'robots.txt lists it.', 'oryxseo' ) . '</p></td></tr></tbody></table>';

	echo '<h2>' . esc_html__( 'IndexNow', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	$skip = oryxseo_indexnow_skip_reason();
	echo '<tr><th scope="row">' . esc_html__( 'IndexNow', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[indexnow][enabled]', $s['indexnow']['enabled'], __( 'Tell IndexNow search engines (Bing, Yandex, Seznam, Naver and others) about new, changed and removed items', 'oryxseo' ) );
	echo '<p class="description">' . esc_html__( 'Off by default. When it is on, OryxSEO sends the URLs of published, changed and removed items, the host name of the site and a key to api.indexnow.org, 30 seconds after the change. It sends nothing else. The key file shows at the address below.', 'oryxseo' ) . '</p>';
	if ( $s['indexnow']['enabled'] ) {
		echo '<p class="description">' . esc_html__( 'Key file:', 'oryxseo' ) . ' <code>' . esc_html( '/' . oryxseo_indexnow_key() . '.txt' ) . '</code>. ' . ( '' !== $skip ? '<strong>' . esc_html( sprintf( /* translators: %s: the reason. */ __( 'This site does not send: %s.', 'oryxseo' ), $skip ) ) . '</strong>' : esc_html__( 'This site sends.', 'oryxseo' ) ) . '</p>';
	}
	echo '</td></tr>';
	$log = get_option( 'oryxseo_indexnow_log', array() );
	echo '<tr><th scope="row">' . esc_html__( 'Last events', 'oryxseo' ) . '</th><td>';
	if ( ! is_array( $log ) || ! $log ) {
		echo '<p class="oryxseo-muted">' . esc_html__( 'None yet.', 'oryxseo' ) . '</p>';
	} else {
		echo '<table class="widefat striped oryxseo-narrow"><thead><tr><th scope="col">' . esc_html__( 'Time', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'URLs', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'First URL', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Result', 'oryxseo' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( array_reverse( $log ), 0, 50 ) as $e ) {
			$path = (string) wp_parse_url( $e[2], PHP_URL_PATH );
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $e[0] ) ) . '</td><td>' . (int) $e[1] . '</td><td><code>' . esc_html( '' !== $path ? $path : $e[2] ) . '</code></td><td>' . esc_html( $e[3] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</td></tr></tbody></table>';

	echo '<h2>' . esc_html__( 'Redirects', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Automatic', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[redirects][auto_slug]', $s['redirects']['auto_slug'], __( 'Add a 301 redirect when the URL of a published item changes', 'oryxseo' ) );
	echo '<br>';
	oryxseo_checkbox( 'oryxseo[redirects][trash_410]', $s['redirects']['trash_410'], __( 'Suggest a 410 when a published item goes to the trash', 'oryxseo' ) );
	echo '<br>';
	oryxseo_checkbox( 'oryxseo[redirects][log_404]', $s['redirects']['log_404'], __( 'Keep a log of 404 errors (paths only)', 'oryxseo' ) );
	echo '</td></tr><tr><th scope="row"><label for="oryxseo-hosts">' . esc_html__( 'Other hosts allowed as destination', 'oryxseo' ) . '</label></th><td><textarea id="oryxseo-hosts" rows="3" class="regular-text code" name="oryxseo[redirects][hosts]" aria-describedby="oryxseo-hosts-help">' . esc_textarea( implode( "\n", $s['redirects']['hosts'] ) ) . '</textarea><p class="description" id="oryxseo-hosts-help">' . esc_html__( 'One host name on each line, for example shop.example.com. Without a host here, redirects can only go to paths on this site.', 'oryxseo' ) . '</p></td></tr></tbody></table>';

	echo '<h2>' . esc_html__( 'Breadcrumbs and attachment pages', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	oryxseo_text_row( 'oryxseo-bc-home', 'oryxseo[breadcrumbs][home]', __( 'Breadcrumbs text for the home page', 'oryxseo' ), $s['breadcrumbs']['home'] );
	echo '<tr><th scope="row"><label for="oryxseo-bc-sep">' . esc_html__( 'Breadcrumbs separator', 'oryxseo' ) . '</label></th><td><select id="oryxseo-bc-sep" name="oryxseo[breadcrumbs][sep]">';
	foreach ( ORYXSEO_SEPARATORS as $sep ) {
		echo '<option value="' . esc_attr( $sep ) . '"' . selected( $s['breadcrumbs']['sep'], $sep, false ) . '>' . esc_html( $sep ) . '</option>';
	}
	echo '</select><p class="description">' . esc_html__( 'Show the breadcrumbs with the block "Breadcrumbs (OryxSEO)", the shortcode [oryxseo_breadcrumbs] or the PHP function oryxseo_breadcrumbs_html().', 'oryxseo' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-att">' . esc_html__( 'Attachment pages', 'oryxseo' ) . '</label></th><td><select id="oryxseo-att" name="oryxseo[attachments]">';
	$att = array(
		'file'   => __( 'Redirect to the file', 'oryxseo' ),
		'parent' => __( 'Redirect to the item that uses it (else the file)', 'oryxseo' ),
		'off'    => __( 'Show the attachment page', 'oryxseo' ),
	);
	foreach ( $att as $v => $label ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['attachments'], $v, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></td></tr></tbody></table>';

	echo '<h2>' . esc_html__( 'Uninstall', 'oryxseo' ) . '</h2><table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Data', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'oryxseo[uninstall][delete_meta]', $s['uninstall']['delete_meta'], __( 'Delete all data on uninstall', 'oryxseo' ) );
	echo '<p class="description">' . esc_html__( 'Off: when you delete the plugin, OryxSEO deletes its settings, redirects, logs and capabilities, but keeps the SEO fields of your content (titles, descriptions, keyphrases). On: it also deletes these SEO fields. Deactivation never deletes data.', 'oryxseo' ) . '</p></td></tr></tbody></table>';
	submit_button( __( 'Save the settings', 'oryxseo' ) );
	echo '</form>';
}

/**
 * Tab Tools.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_tools( array $s ) {
	$m = get_option( 'oryxseo_yoast_imported' );
	echo '<h2>' . esc_html__( 'Import from Yoast SEO', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'Copies the Yoast SEO titles, descriptions, focus keyphrases, social texts and images, robots settings, canonical URLs, breadcrumbs titles, cornerstone marks, scores, term SEO and the Yoast SEO settings (title templates, separator, social profiles, organisation, verification codes) into OryxSEO. The Yoast SEO data stays as it is. You can run it again: values that are already the same are not copied again.', 'oryxseo' );
	if ( is_array( $m ) ) {
		/* translators: %s: date and time. */
		echo ' ' . esc_html( sprintf( __( 'Last run: %s.', 'oryxseo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $m['time'] ) ) );
	}
	echo '</p>';
	oryxseo_settings_form_open( 'tools', 'yoast' );
	echo '<p>';
	oryxseo_checkbox( 'dry_run', true, __( 'Test run (count only, save nothing)', 'oryxseo' ) );
	echo '<br>';
	oryxseo_checkbox( 'overwrite', false, __( 'Yoast SEO values replace values that are already different in OryxSEO (and the settings are copied again)', 'oryxseo' ) );
	echo '</p>';
	submit_button( __( 'Import from Yoast SEO', 'oryxseo' ), 'primary', 'submit', false );
	echo '</form>';

	if ( oryxseo_legacy_data_exists() ) {
		echo '<h2 class="oryxseo-gap">' . esc_html__( 'Import from the oryx-core module', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'This site has SEO data from the oryx-core module, the SEO module that OryxSEO was made from. The import copies it to the OryxSEO fields and settings. Values that OryxSEO already has stay. The old data stays as it is.', 'oryxseo' ) . '</p>';
		oryxseo_settings_form_open( 'tools', 'legacy' );
		echo '<p>';
		oryxseo_checkbox( 'dry_run', true, __( 'Test run (count only, save nothing)', 'oryxseo' ) );
		echo '</p>';
		submit_button( __( 'Import from the oryx-core module', 'oryxseo' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	echo '<h2 class="oryxseo-gap">' . esc_html__( 'Export the settings', 'oryxseo' ) . '</h2><p>' . esc_html__( 'A JSON file with all OryxSEO settings. The redirects are not in it: use SEO → Redirects → Import and export.', 'oryxseo' ) . '</p>';
	echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oryxseo_settings_export' ), 'oryxseo_settings_export' ) ) . '">' . esc_html__( 'Download the settings', 'oryxseo' ) . '</a></p>';
	echo '<h2>' . esc_html__( 'Import the settings', 'oryxseo' ) . '</h2>';
	oryxseo_settings_form_open( 'tools', 'import_json' );
	echo '<p><label for="oryxseo-json">' . esc_html__( 'Paste the content of an exported file', 'oryxseo' ) . '</label><br><textarea id="oryxseo-json" name="json" rows="8" class="large-text code"></textarea></p>';
	submit_button( __( 'Import the settings', 'oryxseo' ), 'secondary', 'submit', false );
	echo '</form>';
}

/**
 * Tab Bulk editor.
 *
 * @param array $s Settings.
 */
function oryxseo_settings_tab_bulk( array $s ) {
	$types = oryxseo_post_types();
	if ( ! $types ) {
		echo '<p>' . esc_html__( 'No content type has SEO fields.', 'oryxseo' ) . '</p>';
		return;
	}
	$type  = isset( $_GET['type'] ) && is_string( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : $types[0]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	$type  = in_array( $type, $types, true ) ? $type : $types[0];
	$paged = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	$q     = new WP_Query(
		array(
			'post_type'      => $type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => 20,
			'paged'          => $paged,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	echo '<p class="oryxseo-narrow">' . esc_html__( 'Edit the SEO titles and meta descriptions of many items. An empty SEO title uses the template of the content type. Select "Save" in a row to save only that row, or "Save all rows" at the end.', 'oryxseo' ) . '</p>';
	echo '<nav aria-label="' . esc_attr__( 'Content types', 'oryxseo' ) . '"><p>';
	foreach ( $types as $t ) {
		$obj = get_post_type_object( $t );
		if ( $t === $type ) {
			echo '<strong aria-current="page">' . esc_html( $obj->labels->name ) . '</strong> ';
		} else {
			echo '<a href="' . esc_url( oryxseo_settings_url( 'bulk', array( 'type' => $t ) ) ) . '">' . esc_html( $obj->labels->name ) . '</a> ';
		}
	}
	echo '</p></nav>';
	oryxseo_settings_form_open( 'bulk', 'bulk' );
	echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="paged" value="' . (int) $paged . '">';
	// The first submit button is the one that Enter uses: make it "save all", not the "Save" of row 1.
	echo '<button type="submit" tabindex="-1" aria-hidden="true" class="oryxseo-offscreen">' . esc_html__( 'Save all rows', 'oryxseo' ) . '</button>';
	echo '<table class="widefat striped"><thead><tr><th scope="col" class="oryxseo-col-item">' . esc_html__( 'Item', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'SEO title', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Meta description', 'oryxseo' ) . '</th><th scope="col" class="oryxseo-col-save">' . esc_html__( 'Save', 'oryxseo' ) . '</th></tr></thead><tbody>';
	foreach ( $q->posts as $p ) {
		$title = oryxseo_get( $p->ID, 'oryxseo_title' );
		$desc  = oryxseo_get( $p->ID, 'oryxseo_description' );
		$len   = mb_strlen( oryxseo_post_description( $p ) );
		$name  = oryxseo_plain( $p->post_title );
		$name  = '' !== $name ? $name : '#' . $p->ID;
		echo '<tr><th scope="row"><a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( $name ) . '</a>' . ( 'publish' !== $p->post_status ? ' <span class="oryxseo-muted">(' . esc_html( $p->post_status ) . ')</span>' : '' ) . '</th>';
		/* translators: %s: title of an item. */
		echo '<td><input type="text" class="large-text" aria-label="' . esc_attr( sprintf( __( 'SEO title: %s', 'oryxseo' ), $name ) ) . '" name="rows[' . (int) $p->ID . '][title]" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr( oryxseo_template( $p->post_type ) ) . '"></td>';
		/* translators: %s: title of an item. */
		echo '<td><textarea class="large-text" rows="2" aria-label="' . esc_attr( sprintf( __( 'Meta description: %s', 'oryxseo' ), $name ) ) . '" name="rows[' . (int) $p->ID . '][description]">' . esc_textarea( $desc ) . '</textarea>';
		/* translators: %d: number of characters. */
		echo '<span class="' . ( $len >= 120 && $len <= 156 ? 'oryxseo-muted' : 'oryxseo-warn' ) . '">' . esc_html( sprintf( _n( '%d character', '%d characters', $len, 'oryxseo' ), $len ) ) . '</span></td>';
		/* translators: %s: title of an item. */
		echo '<td><button class="button" name="row" value="' . (int) $p->ID . '">' . esc_html__( 'Save', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></button></td></tr>';
	}
	if ( ! $q->posts ) {
		echo '<tr><td colspan="4">' . esc_html__( 'No items.', 'oryxseo' ) . '</td></tr>';
	}
	echo '</tbody></table><p>';
	submit_button( __( 'Save all rows', 'oryxseo' ), 'primary', 'submit', false );
	echo '</p></form>';
	if ( $q->max_num_pages > 1 ) {
		/* translators: 1: page number, 2: number of pages. */
		echo '<nav aria-label="' . esc_attr__( 'Pages', 'oryxseo' ) . '"><p>' . esc_html( sprintf( __( 'Page %1$d of %2$d:', 'oryxseo' ), $paged, $q->max_num_pages ) ) . ' ';
		for ( $i = 1; $i <= $q->max_num_pages; $i++ ) {
			echo $i === $paged ? '<strong aria-current="page">' . (int) $i . '</strong> ' : '<a href="' . esc_url(
				oryxseo_settings_url(
					'bulk',
					array(
						'type'  => $type,
						'paged' => $i,
					)
				)
			) . '">' . (int) $i . '</a> ';
		}
		echo '</p></nav>';
	}
}
