<?php
/**
 * Activation, upgrade and deactivation.
 *
 * - Activation gives the capabilities to the roles and records the data version.
 * - Multisite: a network activation runs the activation on each site, and on each new site.
 * - An upgrade routine runs once when the stored data version is lower than ORYXSEO_DB_VERSION.
 * - Deactivation removes the scheduled events only. It deletes no data (uninstall.php does that).
 *
 * OryxSEO keeps its data in options and in post and term meta. It has no custom database tables.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_DB_VERSION = 2;

/**
 * Activation hook.
 *
 * @param bool $network_wide True for a network activation.
 */
function oryxseo_activate( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			oryxseo_activate_site();
			restore_current_blog();
		}
		return;
	}
	oryxseo_activate_site();
}

/** Activation for the current site. */
function oryxseo_activate_site() {
	oryxseo_add_caps();
	oryxseo_upgrade();
	if ( false === get_option( 'oryxseo_activated' ) ) {
		add_option( 'oryxseo_activated', time(), '', false );
	}
}

/**
 * A new site in a network where OryxSEO is network-active.
 *
 * @param WP_Site $site The new site.
 */
function oryxseo_new_site( $site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active_for_network( plugin_basename( ORYXSEO_FILE ) ) ) {
		switch_to_blog( (int) $site->blog_id );
		oryxseo_activate_site();
		restore_current_blog();
	}
}
add_action( 'wp_initialize_site', 'oryxseo_new_site', 20 );

/** Deactivation hook: remove the scheduled events. Keep all data. */
function oryxseo_deactivate() {
	wp_clear_scheduled_hook( 'oryxseo_indexnow_send' );
}

/**
 * The upgrade routine. It runs on activation and once on `admin_init` after an update of the plugin files.
 * Each step must be idempotent.
 */
function oryxseo_upgrade() {
	$from = (int) get_option( 'oryxseo_db_version', 0 );
	if ( $from >= ORYXSEO_DB_VERSION ) {
		return;
	}
	// Version 1: the first version. The capabilities are given on activation; an update without activation gives them here.
	if ( $from < 1 ) {
		oryxseo_add_caps();
	}
	// Version 2 (1.1.0): each redirect gets a change time ("modified"), for the data API. Older records: the creation time.
	if ( $from < 2 ) {
		$records = get_option( 'oryxseo_redirects', array() );
		if ( is_array( $records ) && $records ) {
			foreach ( $records as $id => $r ) {
				if ( is_array( $r ) && ! isset( $r['modified'] ) ) {
					$records[ $id ]['modified'] = (int) ( $r['created'] ?? time() );
				}
			}
			update_option( 'oryxseo_redirects', $records, false );
		}
	}
	update_option( 'oryxseo_db_version', ORYXSEO_DB_VERSION, false );
}
add_action(
	'admin_init',
	static function () {
		if ( (int) get_option( 'oryxseo_db_version', 0 ) < ORYXSEO_DB_VERSION ) {
			oryxseo_upgrade();
		}
	}
);

/**
 * The options of OryxSEO (uninstall and the WP-CLI cleanup use this list).
 *
 * @return string[]
 */
function oryxseo_option_names() {
	return array(
		'oryxseo_settings',
		'oryxseo_db_version',
		'oryxseo_activated',
		'oryxseo_yoast_imported',
		'oryxseo_legacy_migrated',
		'oryxseo_redirects',
		'oryxseo_redirects_map',
		'oryxseo_redirects_regex',
		'oryxseo_redirect_hits',
		'oryxseo_404_log',
		'oryxseo_indexnow_key',
		'oryxseo_indexnow_log',
		'oryxseo_indexnow_queue',
		'oryxseo_sitemap_version',
		'oryxseo_links_built',
		'oryxseo_links_site',
		'oryxseo_links_stale',
		'oryxseo_api_enabled',
		'oryxseo_api_secret',
		'oryxseo_api_keys',
		'oryxseo_api_events',
	);
}

/** Computed post meta. It is safe to delete: the editor and the link index make it again. */
const ORYXSEO_COMPUTED_META = array( 'oryxseo_score', 'oryxseo_readability', 'oryxseo_score_version', '_oryxseo_words', '_oryxseo_links', '_oryxseo_noindex_ok', '_oryxseo_modified' );
