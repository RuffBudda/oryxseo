<?php
/**
 * Capabilities of OryxSEO.
 *
 * Each area of the plugin has its own capability. Activation gives them to roles (see oryxseo_default_role_caps()).
 * A site can map an area to another capability with the filter `oryxseo_capability`, for example:
 *
 *     add_filter( 'oryxseo_capability', function ( $cap, $area ) {
 *         return 'redirects' === $area ? 'manage_options' : $cap;
 *     }, 10, 2 );
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The capability of each area.
 *
 * @return array Area => capability.
 */
function oryxseo_capabilities() {
	return array(
		'edit'      => 'oryxseo_edit',      // The SEO panel in the editor and the SEO dashboard.
		'advanced'  => 'oryxseo_advanced',  // Robots and canonical fields (noindex, nofollow, canonical URL).
		'redirects' => 'oryxseo_redirects', // SEO → Redirects and the 404 log.
		'settings'  => 'oryxseo_settings',  // SEO → Settings, tools, bulk editor, "Analyse all content".
	);
}

/**
 * The capabilities that activation gives to each role.
 *
 * @return array Role => list of areas.
 */
function oryxseo_default_role_caps() {
	/**
	 * Filters the areas that activation gives to each role.
	 *
	 * @param array $roles Role name => list of areas (edit, advanced, redirects, settings).
	 */
	return (array) apply_filters(
		'oryxseo_default_role_caps',
		array(
			'administrator' => array( 'edit', 'advanced', 'redirects', 'settings' ),
			'editor'        => array( 'edit', 'advanced', 'redirects' ),
			'author'        => array( 'edit' ),
		)
	);
}

/**
 * The capability that an area needs.
 *
 * @param string $area edit, advanced, redirects or settings.
 * @return string
 */
function oryxseo_cap( $area ) {
	$caps = oryxseo_capabilities();
	$cap  = $caps[ $area ] ?? 'manage_options';
	/**
	 * Filters the capability of an OryxSEO area.
	 *
	 * @param string $cap  The capability.
	 * @param string $area The area: edit, advanced, redirects or settings.
	 */
	return (string) apply_filters( 'oryxseo_capability', $cap, $area );
}

/**
 * Can the current user use an area?
 *
 * @param string $area edit, advanced, redirects or settings.
 * @return bool
 */
function oryxseo_can( $area ) {
	return current_user_can( oryxseo_cap( $area ) );
}

/** Give the capabilities to the roles of the current site. */
function oryxseo_add_caps() {
	$caps = oryxseo_capabilities();
	foreach ( oryxseo_default_role_caps() as $role_name => $areas ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( (array) $areas as $area ) {
			if ( isset( $caps[ $area ] ) ) {
				$role->add_cap( $caps[ $area ] );
			}
		}
	}
}

/** Remove the capabilities from all roles of the current site. */
function oryxseo_remove_caps() {
	$roles = wp_roles();
	foreach ( array_keys( $roles->roles ) as $role_name ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( oryxseo_capabilities() as $cap ) {
			$role->remove_cap( $cap );
		}
	}
}

/*
 * A user who can manage the site (manage_options) always has all OryxSEO capabilities. Thus an administrator is
 * never locked out, also when a role editor removed a capability by mistake.
 */
add_filter(
	'user_has_cap',
	static function ( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( oryxseo_capabilities() as $cap ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}
);
