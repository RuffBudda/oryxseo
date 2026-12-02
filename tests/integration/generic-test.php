<?php
/**
 * Integration test of the generic behaviour: settings-driven schema, content type settings, title variables, the
 * link index (orphans), the noindex confirmation, the import from Yoast SEO and the migration from the oryx-core
 * module. Each part restores the data that it changes.
 * Run: tests/integration/run.sh (or: wp eval-file tests/integration/generic-test.php).
 *
 * @package OryxSEO
 */

$fail  = 0;
$pass  = 0;
$check = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
	$ok ? ++$pass : ++$fail;
};
wp_set_current_user( 1 );
$settings_before = get_option( ORYXSEO_OPTION, null );
$restore         = static function () use ( $settings_before ) {
	if ( null === $settings_before ) {
		delete_option( ORYXSEO_OPTION );
	} else {
		update_option( ORYXSEO_OPTION, $settings_before, true );
	}
	oryxseo_settings_reset_cache();
};
$types_of = static function ( array $graph ) {
	return array_map(
		static function ( $n ) {
			return is_array( $n['@type'] ) ? implode( '+', $n['@type'] ) : $n['@type'];
		},
		$graph
	);
};

/* ---- 1. Schema from the settings ---- */
delete_option( ORYXSEO_OPTION );
oryxseo_settings_reset_cache();
$check( null === oryxseo_org_node(), 'no organisation schema by default' );
$check( ! in_array( 'Organization', $types_of( oryxseo_schema_graph() ), true ), 'the graph has no Organization node by default' );
$check( false === oryxseo_setting( 'indexnow.enabled' ), 'IndexNow is off by default' );
oryxseo_save_settings(
	array(
		'org' => array(
			'type'     => 'LocalBusiness',
			'name'     => 'Test Bakery',
			'phone'    => '+44 20 7946 0000 <script>',
			'street'   => '1 Test Street',
			'locality' => 'Testville',
			'country'  => 'gb',
			'hours'    => "Mo-Fr 08:00-17:00\nnot a line\nSa 09:00-12:00",
		),
	)
);
$org = oryxseo_org_node();
$check( is_array( $org ) && 'LocalBusiness' === $org['@type'] && 'Test Bakery' === $org['name'], 'LocalBusiness node from the settings' );
$check( isset( $org['address']['addressCountry'] ) && 'GB' === $org['address']['addressCountry'] && 'Testville' === $org['address']['addressLocality'], 'postal address with an upper-case country code' );
$check( array( 'Mo-Fr 08:00-17:00', 'Sa 09:00-12:00' ) === $org['openingHours'], 'opening hours: invalid lines dropped' );
$check( ! str_contains( (string) $org['telephone'], '<' ), 'telephone sanitised: ' . $org['telephone'] );
oryxseo_save_settings( array( 'org' => array( 'type' => 'Spaceship', 'name' => 'X' ) ) );
$check( null === oryxseo_org_node(), 'unknown type dropped, so no node' );
$restore();

/* ---- 2. Content types ---- */
$check( in_array( 'page', oryxseo_post_types(), true ) && in_array( 'post', oryxseo_post_types(), true ), 'posts and pages have SEO fields by default' );
$check( ! in_array( 'attachment', oryxseo_post_types(), true ), 'attachments never have SEO fields' );
$s                                     = oryxseo_settings();
$s['content']['exclude_types']         = array( 'page', 'not_a_type' );
$s['content']['exclude_taxonomies']    = array( 'post_tag' );
oryxseo_save_settings( $s );
$check( ! in_array( 'page', oryxseo_post_types(), true ) && in_array( 'post', oryxseo_post_types(), true ), 'an excluded type has no SEO fields' );
$check( array( 'page' ) === oryxseo_setting( 'content.exclude_types' ), 'unknown type names are dropped from the setting' );
$check( ! isset( oryxseo_sitemap_sources()['page'] ) && ! isset( oryxseo_sitemap_sources()['post_tag'] ), 'excluded types are not in the sitemap' );
$restore();
$s = oryxseo_settings();
$s['titles']['post']['schema'] = 'Bogus';
$s['titles']['page']['schema'] = 'TechArticle';
oryxseo_save_settings( $s );
$check( '' === oryxseo_template( 'post', 'schema' ) && 'TechArticle' === oryxseo_template( 'page', 'schema' ), 'article schema type: allowlist' );
$restore();

/* ---- 3. Title variables ---- */
$author = wp_insert_user(
	array(
		'user_login'   => 'oryxseo_vars_' . wp_generate_password( 6, false ),
		'user_pass'    => wp_generate_password( 24 ),
		'display_name' => 'Ada Writer',
		'role'         => 'author',
	)
);
$pid    = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Variables test',
		'post_author'  => $author,
		'post_content' => '<!-- wp:paragraph --><p>Hello.</p><!-- /wp:paragraph -->',
	)
);
$post   = get_post( $pid );
$check( 'Variables test - by Ada Writer' === oryxseo_replace_vars( '%%title%% %%sep%% by %%name%% %%unknown%%', array( 'post' => $post ) ), 'variables replaced, unknown removed' );
$check( 'Variables test' === oryxseo_replace_vars( '%%sep%% %%title%% %%sep%%', array( 'post' => $post ) ), 'separators at the ends removed' );
add_filter(
	'oryxseo_variables',
	static function ( $vars ) {
		$vars['brand'] = 'Brand';
		return $vars;
	}
);
$check( 'Brand' === oryxseo_replace_vars( '%%brand%%', array() ), 'filter oryxseo_variables adds a variable' );

/* ---- 4. Link index and orphans ---- */
$lone = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Orphan test',
		'post_content' => '<!-- wp:paragraph --><p>Nobody links here.</p><!-- /wp:paragraph -->',
	)
);
$from = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Link source test',
		'post_content' => '<!-- wp:paragraph --><p>See <a href="' . esc_url( get_permalink( $pid ) ) . '">the test post</a>.</p><!-- /wp:paragraph -->',
	)
);
// The navigation block of the theme lists all pages; leave it out, so the test page has no menu link.
$no_nav = static function ( $html, $block ) {
	return in_array( $block['blockName'], array( 'core/navigation', 'core/page-list' ), true ) ? '' : $html;
};
add_filter( 'render_block', $no_nav, 10, 2 );
oryxseo_reindex_all();
remove_filter( 'render_block', $no_nav, 10 );
$counts = oryxseo_link_counts();
$check( isset( $counts[ $pid ] ) && $counts[ $pid ]['text'] >= 1, 'an in-text link is counted' );
$check( in_array( $lone, oryxseo_orphans(), true ), 'an item without links is an orphan' );
$check( ! in_array( $pid, oryxseo_orphans(), true ), 'a linked item is not an orphan' );
$check( (int) get_option( 'oryxseo_links_built' ) > 0, 'the rebuild records its time' );
$words = (string) get_post_meta( $from, '_oryxseo_words', true );
$check( oryxseo_stem( 'lamps' ) === 'lamp' && oryxseo_stem( 'sliding' ) === oryxseo_stem( 'slide' ), 'PHP stemmer agrees with the JavaScript stemmer' );

/* ---- 5. Noindex confirmation (nonce and permissions) ---- */
update_post_meta( $lone, 'oryxseo_noindex', 'noindex' );
$check( in_array( $lone, oryxseo_noindex_to_check(), true ), 'a noindex item without a reason must be checked' );
$bad = oryxseo_noindex_ok_apply( $lone, 'confirm', 'wrong-nonce' );
$check( is_wp_error( $bad ) && 403 === $bad->get_error_data()['status'], 'confirm without a valid nonce refused' );
$ok = oryxseo_noindex_ok_apply( $lone, 'confirm', wp_create_nonce( 'oryxseo_noindex_ok_' . $lone ) );
$check( is_string( $ok ) && oryxseo_noindex_confirmed( $lone ), 'confirm with a nonce works' );
update_post_meta( $lone, 'oryxseo_noindex', 'index' );
$check( null === oryxseo_noindex_confirmed( $lone ), 'a change of the noindex field removes the confirmation' );

/* ---- 6. Import from Yoast SEO ---- */
$y = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_title'  => 'Yoast import test',
	)
);
update_post_meta( $y, '_yoast_wpseo_title', 'Yoast title %%sep%% %%sitename%%' );
update_post_meta( $y, '_yoast_wpseo_metadesc', 'Yoast description.' );
update_post_meta( $y, '_yoast_wpseo_focuskw', 'yoast keyphrase' );
update_post_meta( $y, '_yoast_wpseo_meta-robots-noindex', '1' );
update_post_meta( $y, '_yoast_wpseo_is_cornerstone', '1' );
$cat = (int) get_option( 'default_category' );
update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $cat => array( 'wpseo_title' => 'Yoast category title', 'wpseo_desc' => 'Yoast category description.' ) ) ) );
update_option(
	'wpseo_titles',
	array(
		'separator'         => 'sc-pipe',
		'title-post'        => '%%title%% %%sep%% Yoast %%sitename%%',
		'company_or_person' => 'company',
		'company_name'      => 'Yoast Import Company',
	)
);
update_option( 'wpseo_social', array( 'facebook_site' => 'https://www.facebook.com/example' ) );
$check( 'Yoast description.' === oryxseo_get( $y, 'oryxseo_description' ) && oryxseo_post_noindex( $y ), 'lazy read of the Yoast SEO values before the import' );
$dry = oryxseo_import_yoast( array( 'dry_run' => true ) );
$check( $dry['posts']['copied'] >= 5 && ! metadata_exists( 'post', $y, 'oryxseo_title' ), 'test run counts and saves nothing: ' . wp_json_encode( $dry['posts'] ) );
$r1 = oryxseo_import_yoast();
$check( 'Yoast title %%sep%% %%sitename%%' === get_post_meta( $y, 'oryxseo_title', true ) && 'noindex' === get_post_meta( $y, 'oryxseo_noindex', true ), 'post values copied' );
$check( 'Yoast category title' === get_term_meta( $cat, 'oryxseo_title', true ), 'term values copied' );
$check( '|' === oryxseo_setting( 'separator' ) && 'Organization' === oryxseo_setting( 'org.type' ) && 'Yoast Import Company' === oryxseo_setting( 'org.name' ), 'settings copied (separator, organisation)' );
$check( '%%title%% %%sep%% Yoast %%sitename%%' === oryxseo_template( 'post' ), 'title template copied' );
$r2 = oryxseo_import_yoast();
$check( 0 === $r2['posts']['copied'] && 0 === $r2['terms']['copied'] && 'same' === $r2['settings'], 'second import copies nothing (idempotent)' );
update_post_meta( $y, 'oryxseo_description', 'My own description.' );
$r3 = oryxseo_import_yoast();
$check( 1 === $r3['posts']['conflicts'] && 'My own description.' === get_post_meta( $y, 'oryxseo_description', true ), 'a different OryxSEO value is kept (conflict)' );
$r4 = oryxseo_import_yoast( array( 'overwrite' => true ) );
$check( 'Yoast description.' === get_post_meta( $y, 'oryxseo_description', true ), 'overwrite replaces it' );
$check( 'Yoast description.' === get_post_meta( $y, '_yoast_wpseo_metadesc', true ), 'the Yoast SEO data is not changed' );
delete_option( 'wpseo_taxonomy_meta' );
delete_option( 'wpseo_titles' );
delete_option( 'wpseo_social' );
delete_option( 'oryxseo_yoast_imported' );
foreach ( array_keys( oryxseo_fields() ) as $k ) {
	delete_term_meta( $cat, $k );
}
$restore();

/* ---- 7. Migration from the oryx-core module ---- */
$lp = ORYXSEO_LEGACY_PREFIX;
$m  = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_title'  => 'Legacy test',
	)
);
update_post_meta( $m, $lp . 'title', 'Legacy title' );
update_post_meta( $m, $lp . 'focuskw', 'legacy keyphrase' );
update_post_meta( $m, '_' . $lp . 'links', '{"out":[],"int":0,"ext":0}' );
update_post_meta( $m, 'oryxseo_description', 'Already here.' );
update_post_meta( $m, $lp . 'description', 'Old description.' );
update_term_meta( $cat, $lp . 'title', 'Legacy term title' );
$old_options = array( $lp . 'settings', $lp . 'redirects', $lp . '404_log' );
update_option( $lp . 'settings', array( 'separator' => '•', 'titles' => array( 'post' => array( 'title' => '%%title%% legacy', 'desc' => '', 'noindex' => false, 'sitemap' => true ) ) ) );
update_option(
	$lp . 'redirects',
	array(
		7 => array(
			'id'      => 7,
			'source'  => '/legacy-old/',
			'regex'   => false,
			'dest'    => '/legacy-new/',
			'code'    => 301,
			'query'   => 'ignore',
			'note'    => '',
			'status'  => 'active',
			'auto'    => '',
			'post'    => 0,
			'created' => time(),
		),
	)
);
$redirects_before = get_option( 'oryxseo_redirects', null );
delete_option( 'oryxseo_redirects' );
delete_option( ORYXSEO_OPTION );
oryxseo_settings_reset_cache();
$check( oryxseo_legacy_data_exists(), 'old data is found' );
$dry = oryxseo_migrate_legacy( array( 'dry_run' => true ) );
$check( $dry['meta'] >= 3 && '' === get_post_meta( $m, 'oryxseo_title', true ), 'legacy test run counts and saves nothing: ' . wp_json_encode( $dry ) );
$r = oryxseo_migrate_legacy();
$check( 'Legacy title' === get_post_meta( $m, 'oryxseo_title', true ) && 'legacy keyphrase' === get_post_meta( $m, 'oryxseo_focuskw', true ), 'post meta copied' );
$check( '' !== (string) get_post_meta( $m, '_oryxseo_links', true ), 'computed meta present (copied, or made again by the save)' );
$check( 'Already here.' === get_post_meta( $m, 'oryxseo_description', true ), 'an existing OryxSEO value stays' );
$check( 'Legacy term title' === get_term_meta( $cat, 'oryxseo_title', true ), 'term meta copied' );
$check( '•' === oryxseo_setting( 'separator' ) && '%%title%% legacy' === oryxseo_template( 'post' ), 'settings copied' );
$hit = oryxseo_redirect_match( '/legacy-old/', '', false );
$check( $hit && '/legacy-new/' === $hit[0], 'redirects copied and active' );
$r2 = oryxseo_migrate_legacy();
$check( 0 === $r2['meta'] && 0 === $r2['options'], 'second run copies nothing (idempotent)' );
$check( 'Legacy title' === get_post_meta( $m, $lp . 'title', true ), 'the old data stays' );
foreach ( $old_options as $o ) {
	delete_option( $o );
}
delete_term_meta( $cat, $lp . 'title' );
delete_term_meta( $cat, 'oryxseo_title' );
delete_option( 'oryxseo_legacy_migrated' );
delete_option( 'oryxseo_redirects' );
if ( null !== $redirects_before ) {
	update_option( 'oryxseo_redirects', $redirects_before, false );
}
oryxseo_redirects_rebuild( oryxseo_redirects() );
$restore();

/* ---- Clean up ---- */
foreach ( array( $pid, $lone, $from, $y, $m ) as $id ) {
	wp_delete_post( $id, true );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $author );
oryxseo_redirect_delete(
	array_keys(
		array_filter(
			oryxseo_redirects(),
			static function ( $r ) {
				return 'trash' === $r['auto'] && str_contains( $r['source'], 'test' );
			}
		)
	)
);
WP_CLI::log( "generic-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
