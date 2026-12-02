<?php
/**
 * Uninstall OryxSEO (the user deleted the plugin in wp-admin).
 *
 * Always deleted: the options (also the API keys, the site key of the data API and its events), the transients, the
 * scheduled events, the capabilities, the computed post and term meta and the user meta of OryxSEO. Deleted only when
 * "Delete all data on uninstall" is on (SEO → Settings → Advanced): the SEO fields of posts and terms (titles,
 * descriptions, keyphrases and the others).
 * OryxSEO has no custom database tables. Multisite: each site of the network.
 *
 * @package OryxSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Delete the data of OryxSEO on the current site. */
function oryxseo_uninstall_site() {
	global $wpdb;
	$settings    = get_option( 'oryxseo_settings', array() );
	$delete_meta = is_array( $settings ) && ! empty( $settings['uninstall']['delete_meta'] );

	$options = array( 'oryxseo_settings', 'oryxseo_db_version', 'oryxseo_activated', 'oryxseo_yoast_imported', 'oryxseo_legacy_migrated', 'oryxseo_redirects', 'oryxseo_redirects_map', 'oryxseo_redirects_regex', 'oryxseo_redirect_hits', 'oryxseo_404_log', 'oryxseo_indexnow_key', 'oryxseo_indexnow_log', 'oryxseo_indexnow_queue', 'oryxseo_sitemap_version', 'oryxseo_links_built', 'oryxseo_links_site', 'oryxseo_links_stale', 'oryxseo_api_enabled', 'oryxseo_api_secret', 'oryxseo_api_keys', 'oryxseo_api_events' );
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	// Transients: the sitemap cache, the link counts, the messages after a form, the 404 rate limit, the counters of the
	// data API (rate limits, failed logins, form tokens).
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall; no API deletes transients by prefix.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_oryxseo_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_oryxseo_' ) . '%'
		)
	);
	wp_clear_scheduled_hook( 'oryxseo_indexnow_send' );

	foreach ( array_keys( wp_roles()->roles ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			foreach ( array( 'oryxseo_edit', 'oryxseo_advanced', 'oryxseo_redirects', 'oryxseo_settings' ) as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	foreach ( array( 'oryxseo_score', 'oryxseo_readability', 'oryxseo_score_version', '_oryxseo_words', '_oryxseo_links', '_oryxseo_noindex_ok', '_oryxseo_modified' ) as $key ) {
		delete_metadata( 'post', 0, $key, '', true );
	}
	delete_metadata( 'term', 0, '_oryxseo_modified', '', true );

	if ( $delete_meta ) {
		$like = $wpdb->esc_like( 'oryxseo_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, the user asked to delete all data.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, the user asked to delete all data.
		wp_cache_flush();
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $oryxseo_site_id ) {
		switch_to_blog( (int) $oryxseo_site_id );
		oryxseo_uninstall_site();
		restore_current_blog();
	}
	unset( $oryxseo_site_id );
} else {
	oryxseo_uninstall_site();
}

// User meta is shared by the network: delete it once.
delete_metadata( 'user', 0, 'oryxseo_notice_dismissed', '', true );
