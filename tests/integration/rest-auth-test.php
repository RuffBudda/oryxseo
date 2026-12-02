<?php
/**
 * Integration test: meta registration, REST permissions, capabilities and the permission checks of the admin forms.
 * Makes a temporary subscriber, author and editor and a temporary post, and deletes them at the end.
 * Run: tests/integration/run.sh (or: wp eval-file tests/integration/rest-auth-test.php).
 *
 * @package OryxSEO
 */

$fail  = 0;
$pass  = 0;
$check = static function ( $ok, $name ) use ( &$fail, &$pass ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
	$ok ? ++$pass : ++$fail;
};
$users = array();
foreach ( array( 'subscriber', 'author', 'editor' ) as $role ) {
	$users[ $role ] = wp_insert_user(
		array(
			'user_login' => 'oryxseo_test_' . $role . '_' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => $role,
		)
	);
}
wp_set_current_user( 1 );
$pid = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_title'   => 'REST auth test',
		'post_content' => '<!-- wp:paragraph --><p>Test.</p><!-- /wp:paragraph -->',
	)
);

$keys = get_registered_meta_keys( 'post', 'post' );
foreach ( array_keys( oryxseo_fields() ) as $k ) {
	$check( isset( $keys[ $k ] ) && ! empty( $keys[ $k ]['show_in_rest'] ), "meta {$k} registered with show_in_rest" );
}
$term_keys = get_registered_meta_keys( 'term', 'category' );
$check( isset( $term_keys['oryxseo_title'] ), 'term meta registered' );

// Capabilities given on activation.
$check( get_role( 'administrator' )->has_cap( 'oryxseo_settings' ), 'administrator has oryxseo_settings' );
$check( get_role( 'editor' )->has_cap( 'oryxseo_edit' ) && get_role( 'editor' )->has_cap( 'oryxseo_redirects' ) && ! get_role( 'editor' )->has_cap( 'oryxseo_settings' ), 'editor has edit and redirects, not settings' );
$check( get_role( 'author' )->has_cap( 'oryxseo_edit' ) && ! get_role( 'author' )->has_cap( 'oryxseo_advanced' ), 'author has edit, not advanced' );
$check( ! get_role( 'subscriber' )->has_cap( 'oryxseo_edit' ), 'subscriber has no OryxSEO capability' );

// Capability mapping filter.
wp_set_current_user( $users['editor'] );
$check( ! oryxseo_can( 'settings' ), 'editor cannot use the settings' );
$map = static function ( $cap, $area ) {
	return 'settings' === $area ? 'edit_others_posts' : $cap;
};
add_filter( 'oryxseo_capability', $map, 10, 2 );
$check( oryxseo_can( 'settings' ), 'filter oryxseo_capability maps the settings area to edit_others_posts' );
remove_filter( 'oryxseo_capability', $map, 10 );

$rest = static function ( $method, $route, $params = array() ) {
	$r = new WP_REST_Request( $method, $route );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	return rest_do_request( $r );
};

// Subscriber.
wp_set_current_user( $users['subscriber'] );
$res = $rest( 'POST', '/wp/v2/posts/' . $pid, array( 'meta' => array( 'oryxseo_title' => 'hacked' ) ) );
$check( $res->get_status() >= 400 && 'hacked' !== get_post_meta( $pid, 'oryxseo_title', true ), 'subscriber cannot write SEO meta (HTTP ' . $res->get_status() . ')' );
$check( in_array( $rest( 'POST', '/oryxseo/v1/scores', array( 'id' => $pid, 'seo' => 90, 'readability' => 90 ) )->get_status(), array( 401, 403 ), true ), 'subscriber cannot save scores' );
$check( in_array( $rest( 'POST', '/oryxseo/v1/render', array( 'id' => $pid, 'content' => 'x' ) )->get_status(), array( 401, 403 ), true ), 'subscriber cannot render' );
$check( in_array( $rest( 'GET', '/oryxseo/v1/keyphrase', array( 'keyphrase' => 'garden' ) )->get_status(), array( 401, 403 ), true ), 'subscriber cannot look up keyphrases' );
$check( in_array( $rest( 'POST', '/oryxseo/v1/suggestions', array( 'id' => $pid ) )->get_status(), array( 401, 403 ), true ), 'subscriber cannot get suggestions' );
$check( in_array( $rest( 'GET', '/oryxseo/v1/bulk' )->get_status(), array( 401, 403 ), true ), 'subscriber cannot list the bulk items' );

// Logged out.
wp_set_current_user( 0 );
$check( in_array( $rest( 'POST', '/oryxseo/v1/scores', array( 'id' => $pid, 'seo' => 1 ) )->get_status(), array( 401, 403 ), true ), 'visitor cannot save scores' );

// Author: cannot edit the post of another user; can edit the own post, but not the advanced fields.
wp_set_current_user( $users['author'] );
$check( ! oryxseo_user_can_field( 'oryxseo_title', $pid ), 'author cannot edit the SEO of an item of another user' );
$own = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'Author post',
		'post_author' => $users['author'],
	)
);
$check( oryxseo_user_can_field( 'oryxseo_title', $own ) && ! oryxseo_user_can_field( 'oryxseo_noindex', $own ), 'author edits the own SEO title, not the robots field' );
$res = $rest( 'POST', '/wp/v2/posts/' . $own, array( 'meta' => array( 'oryxseo_noindex' => 'noindex' ) ) );
$check( 'noindex' !== get_post_meta( $own, 'oryxseo_noindex', true ), 'author cannot set noindex through REST (HTTP ' . $res->get_status() . ')' );

// Editor.
wp_set_current_user( $users['editor'] );
$res = $rest(
	'POST',
	'/wp/v2/posts/' . $pid,
	array(
		'meta' => array(
			'oryxseo_title'     => '<b>Editor title</b> %%sep%% %%date%%',
			'oryxseo_noindex'   => 'bogus',
			'oryxseo_related'   => '[{"keyphrase":"a","synonyms":"b"},{"x":1},5,{"keyphrase":"c"},{"keyphrase":"d"},{"keyphrase":"e"}]',
			'oryxseo_canonical' => 'javascript:alert(1)',
		),
	)
);
$check( 200 === $res->get_status(), 'editor can write SEO meta (HTTP ' . $res->get_status() . ')' );
$check( 'Editor title %%sep%% %%date%%' === get_post_meta( $pid, 'oryxseo_title', true ), 'title sanitised, variables kept: ' . get_post_meta( $pid, 'oryxseo_title', true ) );
$check( '' === get_post_meta( $pid, 'oryxseo_noindex', true ), 'robots value outside the allowlist dropped' );
$check( '' === get_post_meta( $pid, 'oryxseo_canonical', true ), 'javascript: canonical dropped' );
$rel = json_decode( (string) get_post_meta( $pid, 'oryxseo_related', true ), true );
$check( is_array( $rel ) && 4 === count( $rel ) && 'a' === $rel[0]['keyphrase'], 'related keyphrases: max. 4, invalid rows dropped' );
$check(
	200 === $rest(
		'POST',
		'/oryxseo/v1/scores',
		array(
			'id'          => $pid,
			'seo'         => 77,
			'readability' => 55,
			'version'     => ORYXSEO_SCORE_VERSION,
		)
	)->get_status() && 77 === (int) get_post_meta( $pid, 'oryxseo_score', true ),
	'editor saves scores'
);
$check( 400 === $rest( 'POST', '/oryxseo/v1/scores', array( 'id' => $pid, 'seo' => 101 ) )->get_status(), 'score above 100 rejected' );
$check( 200 === $rest( 'GET', '/oryxseo/v1/keyphrase', array( 'keyphrase' => 'garden lighting' ) )->get_status(), 'editor looks up keyphrases' );
$check( in_array( $rest( 'GET', '/oryxseo/v1/bulk' )->get_status(), array( 401, 403 ), true ), 'editor cannot run the bulk analysis (settings area)' );
$r = $rest( 'POST', '/oryxseo/v1/render', array( 'id' => $pid, 'content' => '<!-- wp:paragraph --><p>Rendered [oryxseo_breadcrumbs]</p><!-- /wp:paragraph -->' ) );
$check( 200 === $r->get_status() && str_contains( (string) $r->get_data()['html'], 'Rendered' ) && str_contains( (string) $r->get_data()['html'], '<p' ), 'render returns the HTML of the blocks' );

// The admin forms refuse the editor (settings) and need a nonce.
add_filter(
	'wp_die_handler',
	static function () {
		return static function ( $message ) {
			throw new RuntimeException( is_string( $message ) ? $message : 'die' );
		};
	}
);
foreach ( array( 'admin_post_oryxseo_settings', 'admin_post_oryxseo_settings_export' ) as $hook ) {
	$before = get_option( ORYXSEO_OPTION );
	try {
		$_POST = array(
			'tab'     => 'connections',
			'oryxseo' => array( 'verify' => array( 'google' => 'hacked' ) ),
			'what'    => 'save',
		);
		do_action( $hook );
		$check( false, "{$hook} refused the editor" );
	} catch ( RuntimeException $e ) {
		$check( get_option( ORYXSEO_OPTION ) === $before, "{$hook} refused the editor" );
	}
}
try {
	do_action( 'admin_post_oryxseo_redirects' );
	$check( false, 'redirects form without a nonce refused for the editor' );
} catch ( RuntimeException $e ) {
	$check( true, 'redirects form without a nonce refused for the editor' );
}
wp_set_current_user( 1 );
try {
	do_action( 'admin_post_oryxseo_settings' );
	$check( false, 'settings save without a nonce refused' );
} catch ( RuntimeException $e ) {
	$check( true, 'settings save without a nonce refused' );
}
$_POST = array();

// Clean up.
wp_delete_post( $pid, true );
wp_delete_post( $own, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $users as $u ) {
	wp_delete_user( $u );
}
WP_CLI::log( "rest-auth-test: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
