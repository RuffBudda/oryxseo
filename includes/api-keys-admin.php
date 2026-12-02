<?php
/**
 * SEO → API keys (area settings): turn the data API on or off, make, change, roll, revoke and delete API keys, and
 * read the last events. The key store is in api-keys.php, the routes in api-data.php.
 *
 * A new key (or a rolled key) shows one time, in the answer to the form that made it. It is not stored anywhere,
 * also not for the next page view. A form token stops a second key when the browser sends the same form again.
 * The other changes post to admin-post.php and redirect back (POST/redirect/GET), as the other OryxSEO screens do.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'oryxseo', __( 'API keys', 'oryxseo' ), __( 'API keys', 'oryxseo' ), oryxseo_cap( 'settings' ), 'oryxseo-api-keys', 'oryxseo_api_keys_page' );
	},
	20
);

/**
 * URL of the screen.
 *
 * @param array $args Query arguments.
 * @return string
 */
function oryxseo_api_keys_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'oryxseo-api-keys' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The fields of the key form from the POST data.
 *
 * @return array name, scopes, expires, ips.
 */
function oryxseo_api_keys_form_input() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the callers check the nonce first.
	return array(
		'name'    => isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
		'scopes'  => isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['scopes'] ) ) : array(),
		'expires' => isset( $_POST['expires'] ) && is_string( $_POST['expires'] ) ? sanitize_text_field( wp_unslash( $_POST['expires'] ) ) : '',
		'ips'     => isset( $_POST['ips'] ) && is_string( $_POST['ips'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ips'] ) ) : '',
	);
	// phpcs:enable
}

/**
 * The key id from the POST data.
 *
 * @return string
 */
function oryxseo_api_keys_post_id() {
	$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers check the nonce first.
	return preg_match( '/^[0-9a-f]{8}$/', $id ) ? $id : '';
}

/* ---- Changes that redirect back: on/off, edit, revoke, delete ---- */
add_action(
	'admin_post_oryxseo_api_keys',
	static function () {
		if ( ! oryxseo_can( 'settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'oryxseo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'oryxseo_api_keys' );
		$what = isset( $_POST['what'] ) && is_string( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		$id   = oryxseo_api_keys_post_id();
		$user = get_current_user_id();
		$msg  = array();
		$back = array();
		switch ( $what ) {
			case 'enable':
				$on = ! empty( $_POST['enabled'] );
				oryxseo_api_set_enabled( $on );
				$msg[] = array( 'success', $on ? __( 'The data API is on.', 'oryxseo' ) : __( 'The data API is off. Its addresses do not exist now.', 'oryxseo' ) );
				break;
			case 'update':
				$result = oryxseo_api_key_update( $id, oryxseo_api_keys_form_input(), $user );
				if ( is_wp_error( $result ) ) {
					/* translators: %s: error message. */
					$msg[] = array( 'error', sprintf( __( 'Not saved: %s', 'oryxseo' ), $result->get_error_message() ) );
					$back  = array( 'edit' => $id );
				} else {
					/* translators: %s: name of a key. */
					$msg[] = array( 'success', sprintf( __( 'Key "%s" saved. Its secret did not change.', 'oryxseo' ), $result['name'] ) );
				}
				break;
			case 'revoke':
				$result = oryxseo_api_key_revoke( $id, $user );
				/* translators: %s: name of a key. */
				$msg[] = is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', sprintf( __( 'Key "%s" revoked. It stops at once.', 'oryxseo' ), $result['name'] ) );
				break;
			case 'delete':
				$result = oryxseo_api_key_delete( $id, $user );
				$msg[]  = is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', __( 'Key deleted.', 'oryxseo' ) );
				break;
			default:
				$msg[] = array( 'error', __( 'Unknown action.', 'oryxseo' ) );
		}
		oryxseo_flash( $msg );
		wp_safe_redirect( oryxseo_api_keys_url( $back ), 303 );
		exit;
	}
);

/**
 * Make or roll a key from the POST data of the screen itself, so the new key shows in this answer only.
 *
 * @return array|null [type, message, key or ''] or null when there was no such POST.
 */
function oryxseo_api_keys_handle_post() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
	if ( 'POST' !== $method || ! isset( $_POST['oryxseo_api_what'] ) || ! is_string( $_POST['oryxseo_api_what'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked on the next line.
		return null;
	}
	check_admin_referer( 'oryxseo_api_keys_secret' );
	$what  = sanitize_key( wp_unslash( $_POST['oryxseo_api_what'] ) );
	$token = isset( $_POST['form_token'] ) && is_string( $_POST['form_token'] ) ? sanitize_key( wp_unslash( $_POST['form_token'] ) ) : '';
	if ( '' === $token || get_transient( 'oryxseo_api_form_' . $token ) ) {
		return array( 'warning', __( 'This form was already sent. No key was made. Use the list below.', 'oryxseo' ), '' );
	}
	set_transient( 'oryxseo_api_form_' . $token, 1, DAY_IN_SECONDS );
	if ( 'create' === $what ) {
		$result = oryxseo_api_key_create( oryxseo_api_keys_form_input(), get_current_user_id() );
	} elseif ( 'roll' === $what ) {
		$result = oryxseo_api_key_roll( oryxseo_api_keys_post_id(), get_current_user_id() );
	} else {
		return array( 'error', __( 'Unknown action.', 'oryxseo' ), '' );
	}
	if ( is_wp_error( $result ) ) {
		/* translators: %s: error message. */
		return array( 'error', sprintf( __( 'Not saved: %s', 'oryxseo' ), $result->get_error_message() ), '' );
	}
	return array(
		'success',
		'create' === $what
			/* translators: %s: name of a key. */
			? sprintf( __( 'Key "%s" made.', 'oryxseo' ), $result[0]['name'] )
			/* translators: %s: name of a key. */
			: sprintf( __( 'Key "%s" has a new secret. The old secret stopped.', 'oryxseo' ), $result[0]['name'] ),
		$result[1],
	);
}

/**
 * Open a form of the screen.
 *
 * @param string $what   Action.
 * @param bool   $secret True: a form that shows a key (posts to the screen itself).
 * @param string $id     Key id.
 * @param string $confirm Text of a confirmation question, or ''.
 */
function oryxseo_api_keys_form_open( $what, $secret = false, $id = '', $confirm = '' ) {
	$action = $secret ? oryxseo_api_keys_url() : admin_url( 'admin-post.php' );
	echo '<form method="post" action="' . esc_url( $action ) . '"' . ( $confirm ? ' data-oryxseo-confirm="' . esc_attr( $confirm ) . '"' : '' ) . ( in_array( $what, array( 'revoke', 'delete', 'roll' ), true ) ? ' class="oryxseo-inline-form"' : '' ) . '>';
	if ( $secret ) {
		wp_nonce_field( 'oryxseo_api_keys_secret' );
		echo '<input type="hidden" name="oryxseo_api_what" value="' . esc_attr( $what ) . '"><input type="hidden" name="form_token" value="' . esc_attr( strtolower( wp_generate_password( 24, false ) ) ) . '">';
	} else {
		wp_nonce_field( 'oryxseo_api_keys' );
		echo '<input type="hidden" name="action" value="oryxseo_api_keys"><input type="hidden" name="what" value="' . esc_attr( $what ) . '">';
	}
	if ( '' !== $id ) {
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
	}
}

/**
 * Label of an event.
 *
 * @param string $type Event type.
 * @return string
 */
function oryxseo_api_event_label( $type ) {
	$labels = array(
		'created'           => __( 'Key made', 'oryxseo' ),
		'changed'           => __( 'Key changed', 'oryxseo' ),
		'rolled'            => __( 'New secret (rolled)', 'oryxseo' ),
		'revoked'           => __( 'Key revoked', 'oryxseo' ),
		'deleted'           => __( 'Key deleted', 'oryxseo' ),
		'new_address'       => __( 'First use from a new address', 'oryxseo' ),
		'auth_failed_burst' => __( 'Many failed logins: address blocked for 10 minutes', 'oryxseo' ),
	);
	return $labels[ $type ] ?? $type;
}

/**
 * Status label and icon of a key.
 *
 * @param string $status active, expired or revoked.
 * @return array [icon, label].
 */
function oryxseo_api_status_label( $status ) {
	$map = array(
		'active'  => array( 'good', __( 'Active', 'oryxseo' ) ),
		'expired' => array( 'ok', __( 'Expired', 'oryxseo' ) ),
		'revoked' => array( 'bad', __( 'Revoked', 'oryxseo' ) ),
	);
	return $map[ $status ] ?? $map['active'];
}

/** The screen. */
function oryxseo_api_keys_page() {
	if ( ! oryxseo_can( 'settings' ) ) {
		wp_die( esc_html__( 'You do not have permission to see this page.', 'oryxseo' ), '', array( 'response' => 403 ) );
	}
	$result  = oryxseo_api_keys_handle_post();
	$keys    = oryxseo_api_keys();
	$on      = oryxseo_api_enabled();
	$edit_id = isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	$edit    = isset( $keys[ $edit_id ] ) && 'revoked' !== oryxseo_api_key_status( $keys[ $edit_id ] ) ? $keys[ $edit_id ] : null;
	$scopes  = oryxseo_api_scopes();
	$fmt     = get_option( 'date_format' );
	$fmt_dt  = $fmt . ' ' . get_option( 'time_format' );

	echo '<div class="wrap oryxseo-admin oryxseo-api"><h1>' . esc_html__( 'API keys', 'oryxseo' ) . '</h1>';
	oryxseo_flash_show();
	if ( $result && '' === $result[2] ) {
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $result[0] ), esc_html( $result[1] ) );
	}
	echo '<p class="oryxseo-intro oryxseo-narrow">' . esc_html__( 'The data API lets another service (for example a dashboard or a reporting tool) read the SEO data of this site. It can only read: it cannot change anything. Each service needs its own key.', 'oryxseo' ) . ' <a href="' . esc_url( ORYXSEO_API_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Read the API documentation', 'oryxseo' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'oryxseo' ) . '</span> <span aria-hidden="true">↗</span></a></p>';

	/* ---- The new key, one time ---- */
	if ( $result && '' !== $result[2] ) {
		echo '<section class="oryxseo-newkey notice notice-success" aria-labelledby="oryxseo-newkey-h"><h2 id="oryxseo-newkey-h">' . esc_html( $result[1] ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'Copy the key now. OryxSEO shows it only one time and does not store it.', 'oryxseo' ) . '</strong> ' . esc_html__( 'Put it in the secret store of the service that uses it.', 'oryxseo' ) . '</p>';
		echo '<p class="oryxseo-row"><label class="screen-reader-text" for="oryxseo-newkey">' . esc_html__( 'The new API key', 'oryxseo' ) . '</label><input type="text" id="oryxseo-newkey" class="large-text code" readonly value="' . esc_attr( $result[2] ) . '" autocomplete="off" spellcheck="false">';
		echo '<button type="button" class="button button-primary oryxseo-action" data-oryxseo-copy="oryxseo-newkey" data-done="' . esc_attr__( 'Copied.', 'oryxseo' ) . '" data-fail="' . esc_attr__( 'Select the key and copy it with the keyboard.', 'oryxseo' ) . '" hidden>' . esc_html__( 'Copy the key', 'oryxseo' ) . '</button></p>';
		echo '<p class="oryxseo-status" role="status" aria-live="polite" id="oryxseo-newkey-status"></p></section>';
	}

	/* ---- On / off ---- */
	echo '<h2>' . esc_html__( 'Data API', 'oryxseo' ) . '</h2>';
	oryxseo_api_keys_form_open( 'enable' );
	echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Data API', 'oryxseo' ) . '</th><td>';
	oryxseo_checkbox( 'enabled', $on, __( 'Turn on the read-only data API', 'oryxseo' ) );
	echo '<p class="description">' . esc_html__( 'Off by default. While it is off, the addresses of the API do not exist and no key works.', 'oryxseo' ) . '</p>';
	if ( $on ) {
		echo '<p class="description">' . esc_html__( 'Address:', 'oryxseo' ) . ' <code>' . esc_html( rest_url( ORYXSEO_API_NS . '/' ) ) . '</code></p>';
		if ( ! is_ssl() && ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) && ! str_starts_with( (string) rest_url(), 'https://' ) ) {
			oryxseo_echo( '<p class="oryxseo-note">' . oryxseo_dot_html( 'ok' ) . '<span>' . esc_html__( 'This site does not use HTTPS. The API answers only requests over HTTPS (and requests from this server itself).', 'oryxseo' ) . '</span></p>' );
		}
	}
	echo '</td></tr></tbody></table>';
	submit_button( __( 'Save', 'oryxseo' ), 'secondary', 'submit', false );
	echo '</form>';

	/* ---- Keys ---- */
	echo '<h2>' . esc_html__( 'Keys', 'oryxseo' ) . '</h2>';
	if ( ! $on && $keys ) {
		oryxseo_echo( '<p class="oryxseo-note">' . oryxseo_dot_html( 'na' ) . '<span>' . esc_html__( 'The data API is off. The keys do not work until you turn it on.', 'oryxseo' ) . '</span></p>' );
	}
	if ( ! $keys ) {
		echo '<p class="oryxseo-muted">' . esc_html__( 'No keys yet.', 'oryxseo' ) . '</p>';
	} else {
		$pending = static function ( $id ) {
			$s = get_transient( 'oryxseo_api_rl_' . $id );
			return is_array( $s ) ? (int) ( $s['pending'] ?? 0 ) : 0;
		};
		echo '<div class="oryxseo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'API keys', 'oryxseo' ) . '"><table class="widefat striped oryxseo-keys"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Name', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Key', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Scopes', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Allowed addresses', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Expires', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Last used', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Requests', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Status', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'oryxseo' ) . '</th></tr></thead><tbody>';
		uasort(
			$keys,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		foreach ( $keys as $id => $r ) {
			$id     = (string) $id;
			$status = oryxseo_api_key_status( $r );
			$label  = oryxseo_api_status_label( $status );
			$who    = get_userdata( (int) $r['created_by'] );
			echo '<tr><td><strong>' . esc_html( $r['name'] ) . '</strong><br><span class="oryxseo-muted">'
				/* translators: 1: date, 2: user name. */
				. esc_html( sprintf( __( 'Made %1$s by %2$s', 'oryxseo' ), wp_date( $fmt, (int) $r['created'] ), $who ? $who->display_name : __( 'a deleted user', 'oryxseo' ) ) ) . '</span></td>';
			echo '<td><code>' . esc_html( ORYXSEO_API_KEY_PREFIX . '_' . $id . '_…' ) . '</code></td>';
			echo '<td>' . esc_html( implode( ', ', (array) $r['scopes'] ) ) . '</td>';
			echo '<td>' . ( $r['ips'] ? '<code>' . esc_html( implode( ', ', (array) $r['ips'] ) ) . '</code>' : esc_html__( 'All', 'oryxseo' ) ) . '</td>';
			echo '<td>' . esc_html( $r['expires'] ? wp_date( $fmt, (int) $r['expires'] ) : __( 'Never', 'oryxseo' ) ) . '</td>';
			echo '<td>' . esc_html( $r['last_used'] ? wp_date( $fmt_dt, (int) $r['last_used'] ) : __( 'Never', 'oryxseo' ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $r['requests'] + $pending( $id ) ) ) . '</td>';
			echo '<td>';
			oryxseo_echo( oryxseo_dot_html( $label[0] ) . '<span>' . esc_html( $label[1] ) . '</span>' );
			if ( 'revoked' === $status ) {
				echo '<br><span class="oryxseo-muted">' . esc_html( wp_date( $fmt, (int) $r['revoked'] ) ) . '</span>';
			}
			echo '</td><td class="oryxseo-key-actions">';
			$sr = '<span class="screen-reader-text">: ' . esc_html( $r['name'] ) . '</span>';
			if ( 'revoked' !== $status ) {
				echo '<a class="button oryxseo-action oryxseo-action--small" href="' . esc_url( oryxseo_api_keys_url( array( 'edit' => $id ) ) . '#oryxseo-keyform' ) . '">' . esc_html__( 'Edit', 'oryxseo' ) . $sr . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sr is built from escaped parts above.
				/* translators: %s: name of a key. */
				oryxseo_api_keys_form_open( 'roll', true, $id, sprintf( __( 'Make a new secret for "%s"? The old secret stops at once.', 'oryxseo' ), $r['name'] ) );
				echo '<button class="button oryxseo-action oryxseo-action--small">' . esc_html__( 'Roll', 'oryxseo' ) . $sr . '</button></form> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sr is built from escaped parts above.
				/* translators: %s: name of a key. */
				oryxseo_api_keys_form_open( 'revoke', false, $id, sprintf( __( 'Revoke "%s"? It stops at once and cannot be used again.', 'oryxseo' ), $r['name'] ) );
				echo '<button class="button oryxseo-action oryxseo-action--small">' . esc_html__( 'Revoke', 'oryxseo' ) . $sr . '</button></form> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sr is built from escaped parts above.
			}
			/* translators: %s: name of a key. */
			oryxseo_api_keys_form_open( 'delete', false, $id, sprintf( __( 'Delete "%s"? It stops at once and leaves the list.', 'oryxseo' ), $r['name'] ) );
			echo '<button class="button-link button-link-delete">' . esc_html__( 'Delete', 'oryxseo' ) . $sr . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sr is built from escaped parts above.
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ---- Add or edit ---- */
	$v = $edit ? array(
		'name'    => $edit['name'],
		'scopes'  => (array) $edit['scopes'],
		'expires' => $edit['expires'] ? wp_date( 'Y-m-d', (int) $edit['expires'] ) : '',
		'ips'     => implode( "\n", (array) $edit['ips'] ),
	) : array(
		'name'    => '',
		'scopes'  => array( 'seo:read' ),
		'expires' => '',
		'ips'     => '',
	);
	echo '<h2 id="oryxseo-keyform">' . esc_html( $edit ? __( 'Edit the key', 'oryxseo' ) : __( 'Add a key', 'oryxseo' ) ) . '</h2>';
	if ( $edit ) {
		oryxseo_api_keys_form_open( 'update', false, (string) $edit['id'] );
		echo '<p class="oryxseo-narrow">' . esc_html__( 'The secret does not change. To get a new secret, select "Roll" in the list.', 'oryxseo' ) . '</p>';
	} else {
		oryxseo_api_keys_form_open( 'create', true );
	}
	echo '<table class="form-table" role="presentation"><tbody>';
	oryxseo_text_row( 'oryxseo-key-name', 'name', __( 'Name', 'oryxseo' ), $v['name'], __( 'What uses the key, for example "Reporting dashboard".', 'oryxseo' ) );
	echo '<tr><th scope="row">' . esc_html__( 'Scopes', 'oryxseo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Scopes', 'oryxseo' ) . '</legend>';
	foreach ( $scopes as $scope => $info ) {
		echo '<p><label><input type="checkbox" name="scopes[]" value="' . esc_attr( $scope ) . '"' . checked( in_array( $scope, $v['scopes'], true ), true, false ) . '> <strong>' . esc_html( $info[0] ) . '</strong> <code>' . esc_html( $scope ) . '</code></label><br><span class="description">' . esc_html( $info[1] ) . '</span></p>';
	}
	echo '<p class="description">' . esc_html__( 'Give each key only the scopes that its service needs.', 'oryxseo' ) . '</p></fieldset></td></tr>';
	oryxseo_text_row( 'oryxseo-key-expires', 'expires', __( 'Expiry date (optional)', 'oryxseo' ), $v['expires'], __( 'The key stops at the end of this day (time zone of the site). Empty: no expiry date.', 'oryxseo' ), 'date' );
	echo '<tr><th scope="row"><label for="oryxseo-key-ips">' . esc_html__( 'Allowed addresses (optional)', 'oryxseo' ) . '</label></th><td><textarea id="oryxseo-key-ips" name="ips" rows="3" class="regular-text code" aria-describedby="oryxseo-key-ips-help">' . esc_textarea( $v['ips'] ) . '</textarea><p class="description" id="oryxseo-key-ips-help">' . esc_html__( 'One IP address or CIDR range on each line, for example 203.0.113.10 or 2001:db8::/32. Empty: each address can use the key.', 'oryxseo' ) . '</p></td></tr>';
	echo '</tbody></table><p class="submit">';
	submit_button( $edit ? __( 'Save the changes', 'oryxseo' ) : __( 'Make the key', 'oryxseo' ), 'primary', 'submit', false );
	if ( $edit ) {
		echo ' <a class="button" href="' . esc_url( oryxseo_api_keys_url() ) . '">' . esc_html__( 'Cancel', 'oryxseo' ) . '</a>';
	}
	echo '</p></form>';

	/* ---- Last events ---- */
	$events = get_option( 'oryxseo_api_events', array() );
	$events = is_array( $events ) ? array_reverse( $events ) : array();
	echo '<h2>' . esc_html__( 'Last events', 'oryxseo' ) . '</h2><p class="oryxseo-muted oryxseo-narrow">' . esc_html__( 'The last 50 events. The list has no addresses and no secrets. A developer can send the events to an activity log with the actions of OryxSEO.', 'oryxseo' ) . '</p>';
	if ( ! $events ) {
		echo '<p class="oryxseo-muted">' . esc_html__( 'None yet.', 'oryxseo' ) . '</p>';
	} else {
		echo '<div class="oryxseo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Last events', 'oryxseo' ) . '"><table class="widefat striped oryxseo-narrow"><thead><tr><th scope="col">' . esc_html__( 'Time', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Event', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Key', 'oryxseo' ) . '</th><th scope="col">' . esc_html__( 'Details', 'oryxseo' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $events, 0, ORYXSEO_API_MAX_EVENTS ) as $e ) {
			echo '<tr><td>' . esc_html( wp_date( $fmt_dt, (int) $e[0] ) ) . '</td><td>' . esc_html( oryxseo_api_event_label( (string) $e[1] ) ) . '</td><td>' . ( '' !== (string) $e[2] ? esc_html( (string) $e[3] ) . ' <code>' . esc_html( (string) $e[2] ) . '</code>' : '–' ) . '</td><td>' . esc_html( '' !== (string) $e[4] ? (string) $e[4] : '–' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '</div>';
}
