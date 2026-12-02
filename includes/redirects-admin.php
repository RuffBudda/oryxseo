<?php
/**
 * SEO → Redirects: the screen of the redirect manager and the 404 log (the logic is in redirects.php).
 * Area redirects. Each change is a POST with a nonce, then a redirect back (POST/redirect/GET).
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/** Labels of the redirect types. */
function oryxseo_code_labels() {
	return array(
		301 => __( '301 Moved permanently', 'oryxseo' ),
		302 => __( '302 Found (temporary)', 'oryxseo' ),
		307 => __( '307 Temporary redirect', 'oryxseo' ),
		410 => __( '410 Content deleted', 'oryxseo' ),
		451 => __( '451 Unavailable for legal reasons', 'oryxseo' ),
	);
}

/**
 * URL of the redirects screen.
 *
 * @param array $args Query arguments.
 * @return string
 */
function oryxseo_redirects_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'oryxseo-redirects' ), $args ), admin_url( 'admin.php' ) );
}

/* ---- Export (GET with a nonce, read only) ---- */
add_action(
	'admin_post_oryxseo_redirects_export',
	static function () {
		if ( ! oryxseo_can( 'redirects' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_redirects_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo oryxseo_redirects_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download, not HTML; formula cells are neutralised.
		exit;
	}
);

/* ---- Changes (POST) ---- */
add_action(
	'admin_post_oryxseo_redirects',
	static function () {
		if ( ! oryxseo_can( 'redirects' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_redirects' );
		// Raw text: sanitize_text_field() removes %XX octets that a path can need. The redirect functions validate each value.
		$str  = static function ( $k ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? trim( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; validated by the redirect functions.
		};
		$what = sanitize_key( $str( 'what' ) );
		$tab  = sanitize_key( $str( 'tab' ) );
		$tab  = '' !== $tab ? $tab : 'redirects';
		$msg  = array();
		$back = array( 'tab' => $tab );

		switch ( $what ) {
			case 'save':
				$result = oryxseo_redirect_save(
					array(
						'id'     => absint( $str( 'id' ) ),
						'source' => $str( 'source' ),
						'dest'   => $str( 'dest' ),
						'code'   => absint( $str( 'code' ) ),
						'regex'  => '1' === $str( 'regex' ),
						'query'  => sanitize_key( $str( 'query' ) ),
						'note'   => sanitize_text_field( $str( 'note' ) ),
						'status' => 'off' === $str( 'status' ) ? 'off' : 'active',
					)
				);
				if ( is_wp_error( $result ) ) {
					/* translators: %s: error message. */
					$msg[] = array( 'error', sprintf( __( 'Not saved: %s', 'oryxseo' ), $result->get_error_message() ) );
					$back += array( 'source' => rawurlencode( mb_substr( $str( 'source' ), 0, 300 ) ) );
					if ( absint( $str( 'id' ) ) ) {
						$back['edit'] = absint( $str( 'id' ) );
					}
				} else {
					$r     = $result[0];
					$route = '' !== $r['dest'] ? $r['source'] . ' → ' . $r['dest'] : $r['source'] . ' (' . $r['code'] . ')';
					/* translators: %s: the redirect, for example "/old/ → /new/". */
					$msg[] = array( 'success', sprintf( __( 'Redirect saved: %s.', 'oryxseo' ), $route ) );
					foreach ( $result[1] as $w ) {
						$msg[] = array( 'warning', $w );
					}
				}
				break;
			case 'delete':
				$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
				if ( absint( $str( 'id' ) ) ) {
					$ids[] = absint( $str( 'id' ) );
				}
				$n = oryxseo_redirect_delete( array_filter( $ids ) );
				if ( is_wp_error( $n ) ) {
					$msg[] = array( 'error', $n->get_error_message() );
				} else {
					/* translators: %d: number of redirects. */
					$msg[] = array( 'success', sprintf( _n( '%d redirect deleted.', '%d redirects deleted.', (int) $n, 'oryxseo' ), (int) $n ) );
				}
				break;
			case 'confirm':
			case 'redirect':
				$id      = absint( $str( 'id' ) );
				$records = oryxseo_redirects();
				if ( ! isset( $records[ $id ] ) ) {
					$msg[] = array( 'error', __( 'This suggestion does not exist any more.', 'oryxseo' ) );
					break;
				}
				$r      = $records[ $id ];
				$change = 'confirm' === $what ? array(
					'status' => 'active',
					'code'   => 410,
					'dest'   => '',
				) : array(
					'status' => 'active',
					'code'   => 301,
					'dest'   => $str( 'dest' ),
				);
				$result = oryxseo_redirect_save( array_merge( $r, $change ) );
				if ( is_wp_error( $result ) ) {
					/* translators: %s: error message. */
					$msg[] = array( 'error', sprintf( __( 'Not saved: %s', 'oryxseo' ), $result->get_error_message() ) );
				} else {
					$route = 'confirm' === $what ? $r['source'] . ' (410)' : $r['source'] . ' → ' . $result[0]['dest'];
					/* translators: %s: the redirect. */
					$msg[] = array( 'success', sprintf( __( 'Redirect active: %s.', 'oryxseo' ), $route ) );
				}
				break;
			case 'dismiss':
				oryxseo_redirect_delete( array( absint( $str( 'id' ) ) ) );
				$msg[] = array( 'success', __( 'Suggestion dismissed.', 'oryxseo' ) );
				break;
			case 'clear404':
				delete_option( 'oryxseo_404_log' );
				$msg[] = array( 'success', __( 'The 404 log is empty.', 'oryxseo' ) );
				break;
			case 'delete404':
				$log  = get_option( 'oryxseo_404_log', array() );
				$path = $str( 'path' );
				if ( is_array( $log ) && isset( $log[ $path ] ) ) {
					unset( $log[ $path ] );
					update_option( 'oryxseo_404_log', $log, false );
				}
				$msg[] = array( 'success', __( 'Removed from the 404 log.', 'oryxseo' ) );
				break;
			case 'import':
				$text = $str( 'csv' );
				if ( isset( $_FILES['file']['tmp_name'], $_FILES['file']['size'] ) && is_string( $_FILES['file']['tmp_name'] ) && '' !== $_FILES['file']['tmp_name'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary path from PHP; checked with is_uploaded_file().
					$tmp = $_FILES['file']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked with is_uploaded_file() below.
					if ( is_uploaded_file( $tmp ) ) {
						$text = (int) $_FILES['file']['size'] <= 1048576 ? (string) file_get_contents( $tmp ) : str_repeat( ' ', 1048577 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local uploaded file, read once.
					}
				}
				list( $added, $updated, $errors ) = oryxseo_redirects_import_csv( $text );
				/* translators: 1: number added, 2: number updated, 3: number with errors. */
				$msg[] = array( $errors ? 'warning' : 'success', sprintf( __( 'Import: %1$d added, %2$d updated, %3$d with errors.', 'oryxseo' ), $added, $updated, count( $errors ) ) );
				foreach ( array_slice( $errors, 0, 20 ) as $e ) {
					$msg[] = array( 'error', $e );
				}
				break;
			default:
				$msg[] = array( 'error', __( 'Unknown action.', 'oryxseo' ) );
		}
		oryxseo_flash( $msg );
		wp_safe_redirect( oryxseo_redirects_url( $back ), 303 );
		exit;
	}
);

/**
 * Open a form that posts to the redirects handler.
 *
 * @param string $what   Action.
 * @param string $tab    Tab.
 * @param string $class  CSS class of the form.
 * @param bool   $upload Multipart form.
 */
function oryxseo_redirects_form_open( $what, $tab, $class = '', $upload = false ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ( $upload ? ' enctype="multipart/form-data"' : '' ) . '>';
	wp_nonce_field( 'oryxseo_redirects' );
	echo '<input type="hidden" name="action" value="oryxseo_redirects"><input type="hidden" name="what" value="' . esc_attr( $what ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
}

/**
 * A date for the tables.
 *
 * @param int $ts Unix time.
 * @return string
 */
function oryxseo_date( $ts ) {
	return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts ) : '–';
}

/**
 * A text value of the request (GET, read only).
 *
 * @param string $k Key.
 * @return string
 */
function oryxseo_get_text( $k ) {
	return isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
}

/** The redirects page. */
function oryxseo_redirects_page() {
	if ( ! oryxseo_can( 'redirects' ) ) {
		wp_die( esc_html__( 'You do not have permission to see this page.', 'oryxseo' ), '', array( 'response' => 403 ) );
	}
	$tab     = in_array( oryxseo_get_text( 'tab' ), array( 'redirects', 'suggestions', '404', 'csv' ), true ) ? oryxseo_get_text( 'tab' ) : 'redirects';
	$records = oryxseo_redirects();
	$active  = array_filter(
		$records,
		static function ( $r ) {
			return 'suggested' !== $r['status'];
		}
	);
	$suggest = array_filter(
		$records,
		static function ( $r ) {
			return 'suggested' === $r['status'];
		}
	);
	$log     = get_option( 'oryxseo_404_log', array() );
	$log     = is_array( $log ) ? $log : array();
	$tabs    = array(
		/* translators: %d: number of redirects. */
		'redirects'   => sprintf( __( 'Redirects (%d)', 'oryxseo' ), count( $active ) ),
		/* translators: %d: number of suggestions. */
		'suggestions' => sprintf( __( 'Suggestions (%d)', 'oryxseo' ), count( $suggest ) ),
		/* translators: %d: number of addresses. */
		'404'         => sprintf( __( '404 log (%d)', 'oryxseo' ), count( $log ) ),
		'csv'         => __( 'Import and export', 'oryxseo' ),
	);
	echo '<div class="wrap oryxseo-admin"><h1>' . esc_html__( 'Redirects', 'oryxseo' ) . '</h1>';
	oryxseo_flash_show();
	echo '<nav class="nav-tab-wrapper oryxseo-tabsnav" aria-label="' . esc_attr__( 'Redirect sections', 'oryxseo' ) . '">';
	foreach ( $tabs as $key => $label ) {
		$key = (string) $key; // PHP turns the key '404' into an integer.
		printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( oryxseo_redirects_url( array( 'tab' => $key ) ) ), $tab === $key ? ' nav-tab-active' : '', $tab === $key ? ' aria-current="page"' : '', esc_html( $label ) );
	}
	echo '</nav>';

	if ( 'redirects' === $tab ) {
		oryxseo_redirects_tab_list( $active );
	} elseif ( 'suggestions' === $tab ) {
		oryxseo_redirects_tab_suggestions( $suggest );
	} elseif ( '404' === $tab ) {
		oryxseo_redirects_tab_404( $log );
	} else {
		echo '<h2>' . esc_html__( 'Export', 'oryxseo' ) . '</h2><p>' . esc_html__( 'A CSV file with the columns: source, destination, code, type (plain or regex), query (ignore, pass or exact), note, status.', 'oryxseo' ) . '</p>';
		printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oryxseo_redirects_export' ), 'oryxseo_redirects_export' ) ), esc_html__( 'Download redirects.csv', 'oryxseo' ) );
		echo '<h2>' . esc_html__( 'Import', 'oryxseo' ) . '</h2><p class="oryxseo-narrow">' . esc_html__( 'Use the same columns. Only source and destination are necessary; the code is 301 when it is empty. A row with the source of an existing redirect updates it. Each row gets the same checks as the form (paths on this site, loops, regex safety).', 'oryxseo' ) . '</p>';
		oryxseo_redirects_form_open( 'import', 'csv', '', true );
		echo '<p><label for="oryxseo-csv-file">' . esc_html__( 'CSV file (1 MB or less)', 'oryxseo' ) . '</label><br><input type="file" id="oryxseo-csv-file" name="file" accept=".csv,text/csv"></p>';
		echo '<p><label for="oryxseo-csv-text">' . esc_html__( 'Or paste the CSV text', 'oryxseo' ) . '</label><br><textarea id="oryxseo-csv-text" name="csv" rows="8" class="large-text code"></textarea></p>';
		submit_button( __( 'Import', 'oryxseo' ), 'primary', 'submit', false );
		echo '</form>';
	}
	echo '</div>';
}

/**
 * Tab Redirects: the form and the list.
 *
 * @param array $records The redirects that are not suggestions.
 */
function oryxseo_redirects_tab_list( array $records ) {
	$hits    = get_option( 'oryxseo_redirect_hits', array() );
	$edit_id = absint( oryxseo_get_text( 'edit' ) );
	$edit    = $edit_id && isset( $records[ $edit_id ] ) ? $records[ $edit_id ] : null;
	// The source from the 404 log or a failed save: raw (sanitize_text_field() removes %XX octets of the path); printed escaped only.
	$source  = isset( $_GET['source'] ) && is_string( $_GET['source'] ) ? mb_substr( (string) preg_replace( '/[\x00-\x1f\x7f]/', '', wp_unslash( $_GET['source'] ) ), 0, ORYXSEO_PATH_MAX ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only, escaped on output.
	$prefill = $edit ? $edit : array(
		'id'     => 0,
		'source' => $source,
		'dest'   => '',
		'code'   => 301,
		'regex'  => false,
		'query'  => 'ignore',
		'note'   => '',
		'status' => 'active',
	);

	echo '<h2>' . esc_html( $edit ? __( 'Edit redirect', 'oryxseo' ) : __( 'Add a redirect', 'oryxseo' ) ) . '</h2>';
	oryxseo_redirects_form_open( 'save', 'redirects' );
	echo '<input type="hidden" name="id" value="' . esc_attr( (string) (int) $prefill['id'] ) . '"><table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="oryxseo-source">' . esc_html__( 'Old URL (source)', 'oryxseo' ) . '</label></th><td><input type="text" id="oryxseo-source" name="source" class="regular-text code" required value="' . esc_attr( $prefill['source'] ) . '" aria-describedby="oryxseo-source-help">';
	echo '<p><label><input type="checkbox" name="regex" value="1"' . checked( ! empty( $prefill['regex'] ), true, false ) . '> ' . esc_html__( 'Regex (regular expression)', 'oryxseo' ) . '</label></p>';
	/* translators: %d: maximum number of characters. */
	echo '<p class="description" id="oryxseo-source-help">' . esc_html__( 'A path on this site, for example /old-page/. Upper and lower case and the last "/" do not matter. To match a query string exactly, add it: /page/?id=4.', 'oryxseo' ) . '<br>' . esc_html( sprintf( __( 'Regex: the pattern must match the full path, for example /blog/(\d+)/.*. At most %d characters, no "~". A regex redirect runs only for URLs that do not exist.', 'oryxseo' ), ORYXSEO_REGEX_MAX ) ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-code">' . esc_html__( 'Type', 'oryxseo' ) . '</label></th><td><select id="oryxseo-code" name="code" aria-describedby="oryxseo-code-help">';
	foreach ( oryxseo_code_labels() as $code => $label ) {
		printf( '<option value="%d"%s>%s</option>', (int) $code, selected( (int) $prefill['code'], $code, false ), esc_html( $label ) );
	}
	echo '</select><p class="description" id="oryxseo-code-help">' . esc_html__( '301 for a page that moved. 410 for a page that was deleted on purpose (no destination).', 'oryxseo' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-dest">' . esc_html__( 'New URL (destination)', 'oryxseo' ) . '</label></th><td><input type="text" id="oryxseo-dest" name="dest" class="regular-text code" value="' . esc_attr( $prefill['dest'] ) . '" aria-describedby="oryxseo-dest-help">';
	echo '<p class="description" id="oryxseo-dest-help">' . esc_html__( 'A path on this site, for example /new-page/. With a regex, $1 to $9 insert the groups. A full URL on another site works only for a host on the allowlist (SEO → Settings → Advanced).', 'oryxseo' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-query">' . esc_html__( 'Query string', 'oryxseo' ) . '</label></th><td><select id="oryxseo-query" name="query">';
	foreach ( array(
		'ignore' => __( 'Ignore it (do not send it on)', 'oryxseo' ),
		'pass'   => __( 'Send it on to the destination', 'oryxseo' ),
	) as $v => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $prefill['query'], $v, false ), esc_html( $label ) );
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row"><label for="oryxseo-note">' . esc_html__( 'Note', 'oryxseo' ) . '</label></th><td><input type="text" id="oryxseo-note" name="note" class="regular-text" maxlength="200" value="' . esc_attr( $prefill['note'] ) . '"></td></tr>';
	if ( $edit ) {
		echo '<tr><th scope="row">' . esc_html__( 'Status', 'oryxseo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Status', 'oryxseo' ) . '</legend><label><input type="radio" name="status" value="active"' . checked( 'off' !== $edit['status'], true, false ) . '> ' . esc_html__( 'Active', 'oryxseo' ) . '</label> &nbsp; <label><input type="radio" name="status" value="off"' . checked( 'off', $edit['status'], false ) . '> ' . esc_html__( 'Off', 'oryxseo' ) . '</label></fieldset></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( $edit ? __( 'Save redirect', 'oryxseo' ) : __( 'Add redirect', 'oryxseo' ), 'primary', 'submit', false );
	if ( $edit ) {
		echo ' <a class="button" href="' . esc_url( oryxseo_redirects_url() ) . '">' . esc_html__( 'Cancel', 'oryxseo' ) . '</a>';
	}
	echo '</form>';

	$search = mb_strtolower( oryxseo_get_text( 's' ) );
	if ( '' !== $search ) {
		$records = array_filter(
			$records,
			static function ( $r ) use ( $search ) {
				return str_contains( mb_strtolower( $r['source'] . ' ' . $r['dest'] . ' ' . $r['note'] ), $search );
			}
		);
	}
	uasort(
		$records,
		static function ( $a, $b ) {
			return $b['created'] <=> $a['created'];
		}
	);
	$per   = 50;
	$pages = max( 1, (int) ceil( count( $records ) / $per ) );
	$paged = min( $pages, max( 1, absint( oryxseo_get_text( 'paged' ) ) ) );
	$rows  = array_slice( $records, ( $paged - 1 ) * $per, $per, true );

	echo '<h2 class="oryxseo-gap">' . esc_html__( 'All redirects', 'oryxseo' ) . '</h2>';
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="oryxseo-redirects"><p class="oryxseo-search"><label for="oryxseo-search">' . esc_html__( 'Search redirects', 'oryxseo' ) . '</label> <input type="search" id="oryxseo-search" name="s" value="' . esc_attr( oryxseo_get_text( 's' ) ) . '"> <button class="button">' . esc_html__( 'Search', 'oryxseo' ) . '</button></p></form>';
	if ( ! $rows ) {
		echo '<p>' . esc_html( '' !== $search ? __( 'No redirect matches the search.', 'oryxseo' ) : __( 'No redirects yet.', 'oryxseo' ) ) . '</p>';
		return;
	}
	oryxseo_redirects_form_open( 'delete', 'redirects' );
	echo '<div class="oryxseo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'All redirects', 'oryxseo' ) . '"><table class="widefat striped"><thead><tr><td class="check-column"><span class="screen-reader-text">' . esc_html__( 'Select', 'oryxseo' ) . '</span></td><th scope="col">' . esc_html__( 'Old URL', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'New URL', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Type', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Hits', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Last hit', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Note', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'oryxseo' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$h = is_array( $hits ) && isset( $hits[ $r['id'] ] ) ? $hits[ $r['id'] ] : array( 0, 0 );
		/* translators: %s: source URL of a redirect. */
		echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $r['id'] . '" aria-label="' . esc_attr( sprintf( __( 'Select %s', 'oryxseo' ), $r['source'] ) ) . '"></th>';
		echo '<td><code>' . esc_html( $r['source'] ) . '</code>' . ( $r['regex'] ? ' <span class="oryxseo-badge">' . esc_html__( 'Regex', 'oryxseo' ) . '</span>' : '' ) . ( 'off' === $r['status'] ? ' <span class="oryxseo-warn">' . esc_html__( 'Off', 'oryxseo' ) . '</span>' : '' ) . '</td>';
		echo '<td>' . ( '' !== $r['dest'] ? '<code>' . esc_html( $r['dest'] ) . '</code>' : '–' ) . '</td><td>' . (int) $r['code'] . '</td><td>' . (int) $h[0] . '</td><td>' . esc_html( oryxseo_date( $h[1] ) ) . '</td><td>' . esc_html( $r['note'] ) . '</td>';
		/* translators: %s: source URL of a redirect. */
		echo '<td><a href="' . esc_url( oryxseo_redirects_url( array( 'edit' => (int) $r['id'] ) ) ) . '">' . esc_html__( 'Edit', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html( $r['source'] ) . '</span></a></td></tr>';
	}
	echo '</tbody></table></div><p>';
	submit_button( __( 'Delete the selected redirects', 'oryxseo' ), 'secondary', 'submit', false );
	echo '</p></form>';
	if ( $pages > 1 ) {
		/* translators: 1: page number, 2: number of pages. */
		echo '<nav aria-label="' . esc_attr__( 'Pages', 'oryxseo' ) . '"><p>' . esc_html( sprintf( __( 'Page %1$d of %2$d:', 'oryxseo' ), $paged, $pages ) ) . ' ';
		for ( $i = 1; $i <= $pages; $i++ ) {
			echo $i === $paged ? '<strong aria-current="page">' . (int) $i . '</strong> ' : '<a href="' . esc_url(
				oryxseo_redirects_url(
					array(
						'paged' => $i,
						's'     => oryxseo_get_text( 's' ),
					)
				)
			) . '">' . (int) $i . '</a> ';
		}
		echo '</p></nav>';
	}
}

/**
 * Tab Suggestions.
 *
 * @param array $suggest The suggested redirects.
 */
function oryxseo_redirects_tab_suggestions( array $suggest ) {
	echo '<p class="oryxseo-narrow">' . esc_html__( 'When a published item goes to the trash, its URL gets a suggestion here. Confirm a 410 (the item is gone on purpose), redirect it to a similar item, or dismiss the suggestion (the URL then shows "not found", 404). When you restore the item, its suggestion goes away.', 'oryxseo' ) . '</p>';
	if ( ! $suggest ) {
		echo '<p>' . esc_html__( 'No suggestions.', 'oryxseo' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'URL', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Date', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'oryxseo' ) . '</th></tr></thead><tbody>';
	foreach ( $suggest as $r ) {
		echo '<tr><td><code>' . esc_html( $r['source'] ) . '</code></td><td>' . esc_html( $r['note'] ) . '</td><td>' . esc_html( oryxseo_date( $r['created'] ) ) . '</td><td>';
		oryxseo_redirects_form_open( 'confirm', 'suggestions', 'oryxseo-inline-form' );
		echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="button">' . esc_html__( 'Confirm 410', 'oryxseo' ) . '</button></form> ';
		oryxseo_redirects_form_open( 'redirect', 'suggestions', 'oryxseo-inline-form' );
		echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><label class="screen-reader-text" for="oryxseo-sdest-' . (int) $r['id'] . '">' . esc_html__( 'Redirect to', 'oryxseo' ) . '</label><input type="text" id="oryxseo-sdest-' . (int) $r['id'] . '" name="dest" placeholder="/new-page/" class="code" size="22"> <button class="button">' . esc_html__( 'Redirect (301)', 'oryxseo' ) . '</button></form> ';
		oryxseo_redirects_form_open( 'dismiss', 'suggestions', 'oryxseo-inline-form' );
		echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="button-link">' . esc_html__( 'Dismiss', 'oryxseo' ) . '</button></form>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * Tab 404 log.
 *
 * @param array $log Path => [hits, first, last].
 */
function oryxseo_redirects_tab_404( array $log ) {
	/* translators: 1: maximum number of paths, 2: maximum number of new entries in one minute. */
	echo '<p class="oryxseo-narrow">' . esc_html( sprintf( __( 'URLs that visitors or crawlers asked for and that do not exist (the last %1$d). The log keeps only the path: no query string, no IP address and no browser data. It records at most %2$d new entries in one minute.', 'oryxseo' ), ORYXSEO_404_MAX, ORYXSEO_404_PER_MINUTE ) );
	if ( ! oryxseo_setting( 'redirects.log_404', true ) ) {
		echo ' <strong>' . esc_html__( 'The log is off (SEO → Settings → Advanced).', 'oryxseo' ) . '</strong>';
	}
	echo '</p>';
	if ( ! $log ) {
		echo '<p>' . esc_html__( 'The log is empty.', 'oryxseo' ) . '</p>';
		return;
	}
	uasort(
		$log,
		static function ( $a, $b ) {
			return ( $b[0] <=> $a[0] ) ? ( $b[0] <=> $a[0] ) : ( $b[2] <=> $a[2] );
		}
	);
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Path', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Hits', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'First', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Last', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'oryxseo' ) . '</th></tr></thead><tbody>';
	foreach ( $log as $path => $row ) {
		echo '<tr><td><code>' . esc_html( (string) $path ) . '</code></td><td>' . (int) $row[0] . '</td><td>' . esc_html( oryxseo_date( $row[1] ) ) . '</td><td>' . esc_html( oryxseo_date( $row[2] ) ) . '</td><td>';
		echo '<a class="button" href="' . esc_url(
			oryxseo_redirects_url(
				array(
					'tab'    => 'redirects',
					'source' => rawurlencode( (string) $path ),
				)
			)
		) . '">' . esc_html__( 'Create redirect', 'oryxseo' ) . '</a> ';
		oryxseo_redirects_form_open( 'delete404', '404', 'oryxseo-inline-form' );
		echo '<input type="hidden" name="path" value="' . esc_attr( (string) $path ) . '"><button class="button-link">' . esc_html__( 'Remove', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html( (string) $path ) . '</span></button></form></td></tr>';
	}
	echo '</tbody></table><div class="oryxseo-gap-small">';
	oryxseo_redirects_form_open( 'clear404', '404', 'oryxseo-inline-form' );
	submit_button( __( 'Clear the log', 'oryxseo' ), 'secondary', 'submit', false );
	echo '</form></div>';
}
