<?php
/**
 * WP-CLI commands: `wp oryxseo <command>`.
 *   status                               The settings that matter, the counts and the sitemap address.
 *   import-yoast [--overwrite] [--dry-run] Copy the Yoast SEO values into the OryxSEO fields and settings.
 *   migrate-legacy [--dry-run]           Copy the data of the oryx-core module to the OryxSEO keys.
 *   reindex                              Rebuild the link index and the prominent words.
 *   analyse                              Count the items without scores. The analysis runs in the browser.
 *   cleanup --yes                        Delete the options and the computed meta. The SEO fields stay.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

WP_CLI::add_command(
	'oryxseo status',
	static function () {
		$imported = get_option( 'oryxseo_yoast_imported' );
		WP_CLI::log( 'OryxSEO ' . ORYXSEO_VERSION . ', data version ' . (int) get_option( 'oryxseo_db_version', 0 ) );
		WP_CLI::log( 'Content types with SEO fields: ' . implode( ', ', oryxseo_post_types() ) );
		WP_CLI::log( 'Taxonomies with SEO fields: ' . implode( ', ', oryxseo_taxonomies() ) );
		WP_CLI::log( 'Other SEO plugins: ' . ( oryxseo_other_seo_plugins() ? implode( ', ', oryxseo_other_seo_plugins() ) : 'none' ) );
		WP_CLI::log( 'Yoast SEO import: ' . ( is_array( $imported ) ? 'done ' . wp_date( 'Y-m-d H:i', (int) $imported['time'] ) : 'not done' ) );
		WP_CLI::log( 'Redirects: ' . count( oryxseo_redirects() ) );
		WP_CLI::log( 'Sitemap: ' . oryxseo_sitemap_url() );
		$skip = oryxseo_indexnow_skip_reason();
		WP_CLI::log( 'IndexNow: ' . ( '' === $skip ? 'sends' : 'does not send (' . $skip . ')' ) );
	},
	array( 'shortdesc' => 'Show the state of OryxSEO.' )
);

WP_CLI::add_command(
	'oryxseo import-yoast',
	static function ( $args, $assoc ) {
		$report = oryxseo_import_yoast(
			array(
				'overwrite' => ! empty( $assoc['overwrite'] ),
				'dry_run'   => ! empty( $assoc['dry-run'] ),
			)
		);
		foreach ( array( 'posts', 'terms' ) as $k ) {
			$r = $report[ $k ];
			WP_CLI::log( sprintf( '%s: %d copied, %d already the same, %d replaced, %d conflicts (kept the OryxSEO value)', ucfirst( $k ), $r['copied'], $r['same'], $r['replaced'], $r['conflicts'] ) );
		}
		WP_CLI::log( 'Settings: ' . $report['settings'] );
		foreach ( array_slice( $report['conflicts'], 0, 20 ) as $c ) {
			WP_CLI::log( '  conflict: ' . $c );
		}
		WP_CLI::success( ! empty( $assoc['dry-run'] ) ? 'Dry run: nothing was saved.' : 'Import done. The Yoast SEO values were not changed.' );
	},
	array(
		'shortdesc' => 'Copy the Yoast SEO values into the OryxSEO fields and settings (idempotent).',
		'synopsis'  => array(
			array(
				'type'        => 'flag',
				'name'        => 'overwrite',
				'optional'    => true,
				'description' => 'Yoast SEO values replace different OryxSEO values.',
			),
			array(
				'type'        => 'flag',
				'name'        => 'dry-run',
				'optional'    => true,
				'description' => 'Count only. Save nothing.',
			),
		),
	)
);

WP_CLI::add_command(
	'oryxseo migrate-legacy',
	static function ( $args, $assoc ) {
		$report = oryxseo_migrate_legacy( array( 'dry_run' => ! empty( $assoc['dry-run'] ) ) );
		WP_CLI::log( sprintf( 'Post and term values: %d. Options: %d. Settings: %s.', $report['meta'], $report['options'], $report['settings'] ? 'copied' : 'not copied (none, or OryxSEO has settings)' ) );
		WP_CLI::success( ! empty( $assoc['dry-run'] ) ? 'Dry run: nothing was saved.' : 'Migration done. The old data was not changed.' );
	},
	array(
		'shortdesc' => 'Copy the SEO data of the oryx-core module to the OryxSEO keys (idempotent).',
		'synopsis'  => array(
			array(
				'type'        => 'flag',
				'name'        => 'dry-run',
				'optional'    => true,
				'description' => 'Count only. Save nothing.',
			),
		),
	)
);

WP_CLI::add_command(
	'oryxseo reindex',
	static function () {
		$n    = oryxseo_reindex_all();
		$site = get_option( 'oryxseo_links_site' );
		foreach ( (array) ( $site['err'] ?? array() ) as $e ) {
			WP_CLI::warning( "Not rendered: {$e}." );
		}
		$orphans = oryxseo_orphans();
		WP_CLI::log(
			'Orphaned content: ' . count( $orphans ) . ( $orphans ? ' (' . implode(
				', ',
				array_map(
					static function ( $id ) {
						return $id . ' ' . get_post_field( 'post_name', $id );
					},
					$orphans
				)
			) . ')' : '' )
		);
		WP_CLI::log( 'Linked only from listings, archive pages or menus: ' . count( oryxseo_listing_only() ) );
		WP_CLI::success( "Link index and prominent words rebuilt for {$n} items, the archive pages and the menus." );
	},
	array( 'shortdesc' => 'Rebuild the link index (in-text links, listings, archive pages, menus) and the prominent words.' )
);

WP_CLI::add_command(
	'oryxseo analyse',
	static function () {
		$ids = oryxseo_bulk_ids();
		WP_CLI::log( count( $ids ) . ' published items have no scores, or scores from older rules.' );
		WP_CLI::log( 'The analysis is JavaScript (assets/js/analysis.js, the same as in the editor), so it runs in the browser:' );
		WP_CLI::log( '  SEO → Dashboard → "Analyse all content": ' . admin_url( 'admin.php?page=oryxseo' ) );
		if ( $ids ) {
			WP_CLI::halt( 2 ); // Exit code 2: items wait for the analysis.
		}
		WP_CLI::success( 'All published items have scores.' );
	},
	array( 'shortdesc' => 'Count the items without scores and show where to run the analysis.' )
);

WP_CLI::add_command(
	'oryxseo cleanup',
	static function ( $args, $assoc ) {
		WP_CLI::confirm( 'Delete the OryxSEO options (settings, redirects, 404 log, IndexNow, API keys) and the computed meta? The titles, descriptions and other SEO fields stay.', $assoc );
		foreach ( oryxseo_option_names() as $name ) {
			delete_option( $name );
		}
		foreach ( ORYXSEO_COMPUTED_META as $key ) {
			delete_metadata( 'post', 0, $key, '', true );
		}
		delete_metadata( 'term', 0, '_oryxseo_modified', '', true );
		delete_transient( 'oryxseo_link_counts' );
		wp_clear_scheduled_hook( 'oryxseo_indexnow_send' );
		WP_CLI::success( 'OryxSEO options and computed meta deleted.' );
	},
	array(
		'shortdesc' => 'Delete the options and the computed meta of OryxSEO (for tests).',
		'synopsis'  => array(
			array(
				'type'        => 'flag',
				'name'        => 'yes',
				'optional'    => true,
				'description' => 'Do not ask for confirmation.',
			),
		),
	)
);
