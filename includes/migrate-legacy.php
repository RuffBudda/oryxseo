<?php
/**
 * Import from the oryx-core module: the SEO module that OryxSEO was made from. That module kept
 * its data under the prefix in ORYXSEO_LEGACY_PREFIX (post meta, term meta, options). This one-time, idempotent
 * migration copies the data to the OryxSEO keys:
 *
 *   post meta and term meta   <legacy prefix>title …  → oryxseo_title …   (only the known fields)
 *   computed post meta        _<legacy prefix>links … → _oryxseo_links …
 *   options                   <legacy prefix>settings, redirects, redirect_hits, 404_log, indexnow_key,
 *                             indexnow_log, links_built, links_site → oryxseo_*
 *
 * A value that already exists under the OryxSEO key stays. The old data stays as it is: delete it yourself after a
 * check. Runs from SEO → Settings → Tools (only when old data exists) and with `wp oryxseo migrate-legacy`.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/** The prefix of the keys of the oryx-core module. This is the only place in OryxSEO that names it. */
const ORYXSEO_LEGACY_PREFIX = 'oryx_seo_';

/**
 * The meta keys to copy: old key => new key.
 *
 * @return array
 */
function oryxseo_legacy_meta_map() {
	$map = array();
	foreach ( array_keys( oryxseo_fields() ) as $key ) {
		$suffix                                  = substr( $key, strlen( 'oryxseo_' ) );
		$map[ ORYXSEO_LEGACY_PREFIX . $suffix ]  = $key;
	}
	$map[ ORYXSEO_LEGACY_PREFIX . 'score_version' ] = 'oryxseo_score_version';
	foreach ( array( 'links', 'words', 'noindex_ok' ) as $suffix ) {
		$map[ '_' . ORYXSEO_LEGACY_PREFIX . $suffix ] = '_oryxseo_' . $suffix;
	}
	return $map;
}

/**
 * The options to copy: old name => new name.
 *
 * @return array
 */
function oryxseo_legacy_option_map() {
	$map = array();
	foreach ( array( 'redirects', 'redirect_hits', '404_log', 'indexnow_key', 'indexnow_log', 'links_built', 'links_site' ) as $suffix ) {
		$map[ ORYXSEO_LEGACY_PREFIX . $suffix ] = 'oryxseo_' . $suffix;
	}
	return $map;
}

/**
 * Count or copy the rows of an old meta key whose object has no row of the new key yet.
 *
 * @param string $type  post or term.
 * @param string $old   Old meta key.
 * @param string $new   New meta key.
 * @param bool   $count Count only.
 * @return int The number of rows (count) or of copied rows.
 */
function oryxseo_legacy_copy_meta( $type, $old, $new, $count ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time migration on request; the caches are cleared after it.
	if ( 'term' === $type ) {
		if ( $count ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} o LEFT JOIN {$wpdb->termmeta} n ON n.term_id = o.term_id AND n.meta_key = %s WHERE o.meta_key = %s AND n.meta_key IS NULL", $new, $old ) );
		}
		return (int) $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value) SELECT o.term_id, %s, o.meta_value FROM {$wpdb->termmeta} o LEFT JOIN {$wpdb->termmeta} n ON n.term_id = o.term_id AND n.meta_key = %s WHERE o.meta_key = %s AND n.meta_key IS NULL", $new, $new, $old ) );
	}
	if ( $count ) {
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} o LEFT JOIN {$wpdb->postmeta} n ON n.post_id = o.post_id AND n.meta_key = %s WHERE o.meta_key = %s AND n.meta_key IS NULL", $new, $old ) );
	}
	return (int) $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) SELECT o.post_id, %s, o.meta_value FROM {$wpdb->postmeta} o LEFT JOIN {$wpdb->postmeta} n ON n.post_id = o.post_id AND n.meta_key = %s WHERE o.meta_key = %s AND n.meta_key IS NULL", $new, $new, $old ) );
	// phpcs:enable
}

/** Does this site have data of the oryx-core module? */
function oryxseo_legacy_data_exists() {
	global $wpdb;
	if ( false !== get_option( ORYXSEO_LEGACY_PREFIX . 'settings' ) ) {
		return true;
	}
	return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one small query on the Tools tab.
		$wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT 1", $wpdb->esc_like( ORYXSEO_LEGACY_PREFIX ) . '%' )
	);
}

/**
 * Copy the data of the oryx-core module to the OryxSEO keys.
 *
 * @param array $args dry_run (bool).
 * @return array Report: meta (number of post and term values), options (number of options), settings (bool).
 */
function oryxseo_migrate_legacy( array $args = array() ) {
	$dry    = ! empty( $args['dry_run'] );
	$report = array(
		'meta'     => 0,
		'options'  => 0,
		'settings' => false,
	);

	foreach ( oryxseo_legacy_meta_map() as $old => $new ) {
		$count = oryxseo_legacy_copy_meta( 'post', $old, $new, true ) + oryxseo_legacy_copy_meta( 'term', $old, $new, true );
		if ( $count && ! $dry ) {
			oryxseo_legacy_copy_meta( 'post', $old, $new, false );
			oryxseo_legacy_copy_meta( 'term', $old, $new, false );
		}
		$report['meta'] += $count;
	}

	foreach ( oryxseo_legacy_option_map() as $old => $new ) {
		$value = get_option( $old, null );
		if ( null === $value || false !== get_option( $new ) ) {
			continue;
		}
		++$report['options'];
		if ( ! $dry ) {
			update_option( $new, $value, in_array( $new, array( 'oryxseo_indexnow_key' ), true ) );
		}
	}

	// The settings: the old structure is the same; unknown keys and content types are dropped.
	$old_settings = get_option( ORYXSEO_LEGACY_PREFIX . 'settings', null );
	if ( is_array( $old_settings ) && false === get_option( ORYXSEO_OPTION ) ) {
		$report['settings'] = true;
		++$report['options'];
		if ( ! $dry ) {
			oryxseo_save_settings( $old_settings );
		}
	}

	if ( ! $dry && ( $report['meta'] || $report['options'] ) ) {
		$records = oryxseo_redirects();
		if ( $records ) {
			oryxseo_redirects_rebuild( $records ); // The lookup tables of the redirects.
		}
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'post_meta' );
			wp_cache_flush_group( 'term_meta' );
		} else {
			wp_cache_flush();
		}
		oryxseo_flush_caches();
		update_option( 'oryxseo_legacy_migrated', array( 'time' => time() ) + $report, false );
		/**
		 * Fires after the import from the oryx-core module (not after a test run).
		 *
		 * @param array $report The report.
		 */
		do_action( 'oryxseo_legacy_migrated', $report );
	}
	return $report;
}
