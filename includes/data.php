<?php
/**
 * Settings, the SEO fields of posts and terms, the title variables, and the values that the page head prints
 * (title, description, robots, canonical, social, breadcrumbs).
 *
 * Yoast SEO data: when an OryxSEO field of a post or term was never saved, the getters read the Yoast SEO field
 * ("lazy read"). Thus the values are correct before and after the import (Tools tab). OryxSEO never changes or
 * deletes Yoast SEO data.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

const ORYXSEO_OPTION     = 'oryxseo_settings';
const ORYXSEO_SEPARATORS = array( '|', '-', '–', '—', '·', '•', '»', '«', '~', ':', '*' );
const ORYXSEO_ROBOTS_ADV = array( 'noarchive', 'nosnippet', 'noimageindex' );

/*
 * Version of the scoring rules. Keep it the same as SCORE_VERSION in assets/js/analysis.js. Each saved score pair
 * stores the version in oryxseo_score_version. Scores without it, or with a lower number, are from older rules.
 */
const ORYXSEO_SCORE_VERSION = 2;

/** The schema types that an organisation can have (Settings → Social and schema). */
const ORYXSEO_ORG_TYPES = array( 'Organization', 'Corporation', 'NGO', 'EducationalOrganization', 'LocalBusiness', 'Store', 'Restaurant', 'ProfessionalService', 'HomeAndConstructionBusiness', 'MedicalBusiness', 'LodgingBusiness', 'AutomotiveBusiness', 'FinancialService', 'LegalService', 'RealEstateAgent', 'TravelAgency' );

/** The schema types for the main entity of a post type (Settings → General). */
const ORYXSEO_ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

/* ------------------------------------------------------------------ */
/* Content types                                                       */
/* ------------------------------------------------------------------ */

/** Public post types that can have SEO fields (all public types except attachments). Name => label. */
function oryxseo_available_post_types() {
	$out = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $obj ) {
		if ( 'attachment' !== $name ) {
			$out[ $name ] = $obj->labels->name;
		}
	}
	return $out;
}

/** Public taxonomies that can have SEO fields (all public taxonomies except post formats). Name => label. */
function oryxseo_available_taxonomies() {
	$out = array();
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $obj ) {
		if ( 'post_format' !== $name ) {
			$out[ $name ] = $obj->labels->name;
		}
	}
	return $out;
}

/**
 * Post types with SEO fields: the public types that the settings do not exclude. Call on or after `init`.
 *
 * @return string[]
 */
function oryxseo_post_types() {
	$exclude = (array) oryxseo_setting( 'content.exclude_types', array() );
	$types   = array_values( array_diff( array_keys( oryxseo_available_post_types() ), $exclude ) );
	/**
	 * Filters the post types that have SEO fields.
	 *
	 * @param string[] $types Post type names.
	 */
	$types = (array) apply_filters( 'oryxseo_post_types', $types );
	return array_values( array_filter( $types, 'post_type_exists' ) );
}

/**
 * Taxonomies with SEO fields: the public taxonomies that the settings do not exclude. Call on or after `init`.
 *
 * @return string[]
 */
function oryxseo_taxonomies() {
	$exclude = (array) oryxseo_setting( 'content.exclude_taxonomies', array() );
	$tax     = array_values( array_diff( array_keys( oryxseo_available_taxonomies() ), $exclude ) );
	/**
	 * Filters the taxonomies that have SEO fields.
	 *
	 * @param string[] $tax Taxonomy names.
	 */
	$tax = (array) apply_filters( 'oryxseo_taxonomies', $tax );
	return array_values( array_filter( $tax, 'taxonomy_exists' ) );
}

/* ------------------------------------------------------------------ */
/* Settings                                                            */
/* ------------------------------------------------------------------ */

/** The default settings. The title rows depend on the registered post types and taxonomies. */
function oryxseo_default_settings() {
	$titles = array();
	foreach ( array_keys( oryxseo_available_post_types() ) as $type ) {
		$titles[ $type ] = array(
			'title'   => '%%title%% %%page%% %%sep%% %%sitename%%',
			'desc'    => '',
			'noindex' => false,
			'sitemap' => true,
			'schema'  => 'post' === $type ? 'Article' : '',
		);
	}
	foreach ( array_keys( oryxseo_available_taxonomies() ) as $tax ) {
		$titles[ 'tax-' . $tax ] = array(
			'title'   => '%%term_title%% %%page%% %%sep%% %%sitename%%',
			'desc'    => '',
			'noindex' => false,
			'sitemap' => true,
			'schema'  => '',
		);
	}
	$special = array(
		'home'      => array( '%%sitename%% %%page%% %%sep%% %%sitedesc%%', false, true ),
		'author'    => array( '%%name%% %%page%% %%sep%% %%sitename%%', false, false ),
		'ptarchive' => array( '%%pt_plural%% %%page%% %%sep%% %%sitename%%', false, false ),
		'archive'   => array( '%%date%% %%page%% %%sep%% %%sitename%%', true, false ),
		'search'    => array( '%%searchphrase%% %%page%% %%sep%% %%sitename%%', true, false ),
		'404'       => array( '%%sitename%%', true, false ),
	);
	foreach ( $special as $key => $row ) {
		$titles[ $key ] = array(
			'title'   => $row[0],
			'desc'    => '',
			'noindex' => $row[1],
			'sitemap' => $row[2],
			'schema'  => '',
		);
	}

	return array(
		'version'     => 1,
		'separator'   => '-',
		'titles'      => $titles,
		'content'     => array(
			'exclude_types'      => array(),
			'exclude_taxonomies' => array(),
		),
		'social'      => array(
			'opengraph'    => true,
			'twitter'      => true,
			'image_id'     => 0,
			'image'        => '',
			'facebook'     => '',
			'twitter_site' => '',
			'profiles'     => array(),
		),
		'org'         => array(
			'type'              => '',
			'name'              => '',
			'alternate'         => '',
			'website_alternate' => '',
			'logo_id'           => 0,
			'logo'              => '',
			'description'       => '',
			'email'             => '',
			'phone'             => '',
			'street'            => '',
			'locality'          => '',
			'region'            => '',
			'postal'            => '',
			'country'           => '',
			'hours'             => array(),
			'price_range'       => '',
		),
		'verify'      => array(
			'google' => '',
			'bing'   => '',
		),
		'sitemap'     => array(
			'enabled' => true,
			'images'  => true,
		),
		'indexnow'    => array( 'enabled' => false ),
		'redirects'   => array(
			'auto_slug' => true,
			'trash_410' => true,
			'log_404'   => true,
			'hosts'     => array(),
		),
		'breadcrumbs' => array(
			'home' => __( 'Home', 'oryxseo' ),
			'sep'  => '»',
		),
		'attachments' => 'file',
		'uninstall'   => array( 'delete_meta' => false ),
	);
}

/** Saved settings on top of the defaults. Only keys that the defaults know are kept. */
function oryxseo_settings() {
	if ( isset( $GLOBALS['oryxseo_settings_cache'] ) ) {
		return $GLOBALS['oryxseo_settings_cache'];
	}
	$saved    = get_option( ORYXSEO_OPTION, array() );
	$settings = oryxseo_merge( oryxseo_default_settings(), is_array( $saved ) ? $saved : array() );
	if ( did_action( 'init' ) ) {
		$GLOBALS['oryxseo_settings_cache'] = $settings; // Before init the post types are not all registered yet.
	}
	return $settings;
}

/** Forget the cached settings. */
function oryxseo_settings_reset_cache() {
	unset( $GLOBALS['oryxseo_settings_cache'] );
}
add_action( 'update_option_' . ORYXSEO_OPTION, 'oryxseo_settings_reset_cache' );
add_action( 'add_option_' . ORYXSEO_OPTION, 'oryxseo_settings_reset_cache' );
add_action( 'registered_post_type', 'oryxseo_settings_reset_cache' );
add_action( 'registered_taxonomy', 'oryxseo_settings_reset_cache' );

/**
 * Defaults-driven merge: an associative default is merged key by key; a list or a scalar is replaced.
 *
 * @param array $defaults Default values.
 * @param array $saved    Saved values.
 * @return array
 */
function oryxseo_merge( array $defaults, array $saved ) {
	$out = $defaults;
	foreach ( $defaults as $key => $default ) {
		if ( ! array_key_exists( $key, $saved ) ) {
			continue;
		}
		$value = $saved[ $key ];
		if ( is_array( $default ) && $default && ! array_is_list( $default ) ) {
			$out[ $key ] = oryxseo_merge( $default, is_array( $value ) ? $value : array() );
		} elseif ( is_array( $default ) ) {
			$out[ $key ] = is_array( $value ) ? array_values( $value ) : array();
		} elseif ( is_bool( $default ) ) {
			$out[ $key ] = (bool) $value;
		} elseif ( is_int( $default ) ) {
			$out[ $key ] = (int) $value;
		} else {
			$out[ $key ] = is_scalar( $value ) ? (string) $value : $default;
		}
	}
	return $out;
}

/**
 * One setting by dot path, for example `social.opengraph`.
 *
 * @param string $path     Dot path.
 * @param mixed  $fallback Value when the path does not exist.
 * @return mixed
 */
function oryxseo_setting( $path, $fallback = null ) {
	$node = oryxseo_settings();
	foreach ( explode( '.', $path ) as $part ) {
		if ( ! is_array( $node ) || ! array_key_exists( $part, $node ) ) {
			return $fallback;
		}
		$node = $node[ $part ];
	}
	return $node;
}

/**
 * The title and description template for a context key: a post type, `tax-<taxonomy>`, home, author, ptarchive,
 * archive, search or 404.
 *
 * @param string $key   Context key.
 * @param string $field title, desc, noindex, sitemap or schema.
 * @return mixed
 */
function oryxseo_template( $key, $field = 'title' ) {
	$titles = oryxseo_setting( 'titles', array() );
	if ( isset( $titles[ $key ][ $field ] ) ) {
		return $titles[ $key ][ $field ];
	}
	if ( 'title' === $field ) {
		return str_starts_with( (string) $key, 'tax-' ) ? '%%term_title%% %%page%% %%sep%% %%sitename%%' : '%%title%% %%page%% %%sep%% %%sitename%%';
	}
	if ( 'noindex' === $field ) {
		return false;
	}
	return 'sitemap' === $field ? true : '';
}

/**
 * Validate a full settings array (from the settings form or a JSON import). Unknown keys are dropped. Each value is
 * checked against a type, an allowlist or a pattern.
 *
 * @param array $in Raw settings.
 * @return array Clean settings.
 */
function oryxseo_sanitize_settings( array $in ) {
	$d    = oryxseo_default_settings();
	$cur  = oryxseo_settings();
	$out  = $cur;
	$url  = 'oryxseo_clean_url';
	$bool = static function ( $v ) {
		return is_bool( $v ) ? $v : in_array( (string) $v, array( '1', 'true', 'on', 'yes' ), true );
	};

	if ( isset( $in['separator'] ) ) {
		$out['separator'] = in_array( $in['separator'], ORYXSEO_SEPARATORS, true ) ? $in['separator'] : $d['separator'];
	}
	if ( isset( $in['titles'] ) && is_array( $in['titles'] ) ) {
		foreach ( $d['titles'] as $key => $def ) {
			$key = (string) $key; // PHP turns the key '404' into an integer.
			if ( ! isset( $in['titles'][ $key ] ) || ! is_array( $in['titles'][ $key ] ) ) {
				continue;
			}
			$row                   = $in['titles'][ $key ];
			$schema                = (string) ( $row['schema'] ?? '' );
			$current               = $cur['titles'][ $key ] ?? $def;
			$out['titles'][ $key ] = array(
				'title'   => isset( $row['title'] ) ? oryxseo_text( $row['title'], 300 ) : $current['title'],
				'desc'    => isset( $row['desc'] ) ? oryxseo_text( $row['desc'], 500 ) : $current['desc'],
				'noindex' => $bool( $row['noindex'] ?? false ),
				'sitemap' => $bool( $row['sitemap'] ?? false ),
				'schema'  => in_array( $schema, ORYXSEO_ARTICLE_TYPES, true ) ? $schema : '',
			);
		}
	}
	if ( isset( $in['content'] ) && is_array( $in['content'] ) ) {
		$out['content'] = array(
			'exclude_types'      => array_values( array_intersect( array_map( 'strval', (array) ( $in['content']['exclude_types'] ?? array() ) ), array_keys( oryxseo_available_post_types() ) ) ),
			'exclude_taxonomies' => array_values( array_intersect( array_map( 'strval', (array) ( $in['content']['exclude_taxonomies'] ?? array() ) ), array_keys( oryxseo_available_taxonomies() ) ) ),
		);
	}
	if ( isset( $in['social'] ) && is_array( $in['social'] ) ) {
		$s             = $in['social'];
		$handle        = ltrim( oryxseo_text( $s['twitter_site'] ?? '', 30 ), '@' );
		$out['social'] = array(
			'opengraph'    => $bool( $s['opengraph'] ?? false ),
			'twitter'      => $bool( $s['twitter'] ?? false ),
			'image_id'     => absint( $s['image_id'] ?? 0 ),
			'image'        => $url( $s['image'] ?? '' ),
			'facebook'     => $url( $s['facebook'] ?? '' ),
			'twitter_site' => preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? $handle : '',
			'profiles'     => array_slice( array_values( array_filter( array_map( $url, oryxseo_lines( $s['profiles'] ?? array() ) ) ) ), 0, 20 ),
		);
	}
	if ( isset( $in['org'] ) && is_array( $in['org'] ) ) {
		$o          = $in['org'];
		$type       = (string) ( $o['type'] ?? '' );
		$hours      = array_filter( oryxseo_lines( $o['hours'] ?? array() ), static function ( $h ) {
			return (bool) preg_match( '/^(?:Mo|Tu|We|Th|Fr|Sa|Su)(?:[-,](?:Mo|Tu|We|Th|Fr|Sa|Su))*(?:\s+\d{2}:\d{2}-\d{2}:\d{2})?$/', $h );
		} );
		$country    = strtoupper( oryxseo_text( $o['country'] ?? '', 2 ) );
		$out['org'] = array(
			'type'              => in_array( $type, ORYXSEO_ORG_TYPES, true ) ? $type : '',
			'name'              => oryxseo_text( $o['name'] ?? '', 200 ),
			'alternate'         => oryxseo_text( $o['alternate'] ?? '', 200 ),
			'website_alternate' => oryxseo_text( $o['website_alternate'] ?? '', 200 ),
			'logo_id'           => absint( $o['logo_id'] ?? 0 ),
			'logo'              => $url( $o['logo'] ?? '' ),
			'description'       => oryxseo_text( $o['description'] ?? '', 500 ),
			'email'             => (string) sanitize_email( (string) ( $o['email'] ?? '' ) ),
			'phone'             => (string) preg_replace( '/[^0-9+()\-. ]/', '', oryxseo_text( $o['phone'] ?? '', 40 ) ),
			'street'            => oryxseo_text( $o['street'] ?? '', 200 ),
			'locality'          => oryxseo_text( $o['locality'] ?? '', 100 ),
			'region'            => oryxseo_text( $o['region'] ?? '', 100 ),
			'postal'            => oryxseo_text( $o['postal'] ?? '', 20 ),
			'country'           => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
			'hours'             => array_slice( array_values( $hours ), 0, 14 ),
			'price_range'       => oryxseo_text( $o['price_range'] ?? '', 20 ),
		);
	}
	if ( isset( $in['verify'] ) && is_array( $in['verify'] ) ) {
		foreach ( array( 'google', 'bing' ) as $k ) {
			$out['verify'][ $k ] = oryxseo_clean_verification( $in['verify'][ $k ] ?? '' );
		}
	}
	if ( isset( $in['sitemap'] ) && is_array( $in['sitemap'] ) ) {
		$out['sitemap'] = array(
			'enabled' => $bool( $in['sitemap']['enabled'] ?? false ),
			'images'  => $bool( $in['sitemap']['images'] ?? false ),
		);
	}
	if ( isset( $in['indexnow'] ) && is_array( $in['indexnow'] ) ) {
		$out['indexnow'] = array( 'enabled' => $bool( $in['indexnow']['enabled'] ?? false ) );
	}
	if ( isset( $in['redirects'] ) && is_array( $in['redirects'] ) ) {
		$r                = $in['redirects'];
		$hosts            = array_map(
			static function ( $h ) {
				return strtolower( trim( (string) $h ) );
			},
			oryxseo_lines( $r['hosts'] ?? array() )
		);
		$hosts            = array_filter( $hosts, 'oryxseo_valid_host' );
		$out['redirects'] = array(
			'auto_slug' => $bool( $r['auto_slug'] ?? false ),
			'trash_410' => $bool( $r['trash_410'] ?? false ),
			'log_404'   => $bool( $r['log_404'] ?? false ),
			'hosts'     => array_slice( array_values( array_unique( $hosts ) ), 0, 20 ),
		);
	}
	if ( isset( $in['breadcrumbs'] ) && is_array( $in['breadcrumbs'] ) ) {
		$sep                = (string) ( $in['breadcrumbs']['sep'] ?? '' );
		$home               = oryxseo_text( $in['breadcrumbs']['home'] ?? '', 50 );
		$out['breadcrumbs'] = array(
			'home' => '' !== $home ? $home : $d['breadcrumbs']['home'],
			'sep'  => in_array( $sep, ORYXSEO_SEPARATORS, true ) ? $sep : '»',
		);
	}
	if ( isset( $in['attachments'] ) ) {
		$out['attachments'] = in_array( $in['attachments'], array( 'file', 'parent', 'off' ), true ) ? $in['attachments'] : 'file';
	}
	if ( isset( $in['uninstall'] ) && is_array( $in['uninstall'] ) ) {
		$out['uninstall'] = array( 'delete_meta' => $bool( $in['uninstall']['delete_meta'] ?? false ) );
	}
	$out['version'] = 1;
	return oryxseo_merge( $d, $out );
}

/**
 * A host name such as shop.example.com.
 *
 * @param string $host Host name.
 * @return bool
 */
function oryxseo_valid_host( $host ) {
	return (bool) preg_match( '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', (string) $host );
}

/**
 * An http or https URL, or ''.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function oryxseo_clean_url( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	return '' === $value ? '' : (string) esc_url_raw( $value, array( 'http', 'https' ) );
}

/**
 * A list from an array or from text with one item on each line.
 *
 * @param mixed $value Array or text.
 * @return string[]
 */
function oryxseo_lines( $value ) {
	if ( is_string( $value ) ) {
		$value = preg_split( '/[\r\n]+/', $value );
	}
	$out = array();
	foreach ( (array) $value as $v ) {
		$v = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' !== $v ) {
			$out[] = $v;
		}
	}
	return $out;
}

/**
 * A verification code. People often paste the full meta tag, so the content attribute is taken from it.
 *
 * @param mixed $value Code or meta tag.
 * @return string
 */
function oryxseo_clean_verification( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m ) ) {
		$value = $m[1];
	}
	return preg_match( '/^[A-Za-z0-9_\-=.:]{1,120}$/', $value ) ? $value : '';
}

/**
 * Validate and save the settings.
 *
 * @param array $settings Raw settings.
 * @return array The saved settings.
 */
function oryxseo_save_settings( array $settings ) {
	$clean = oryxseo_sanitize_settings( $settings );
	update_option( ORYXSEO_OPTION, $clean, true ); // The head reads it on each page view.
	oryxseo_settings_reset_cache();
	/**
	 * Fires after the OryxSEO settings were saved.
	 *
	 * @param array $clean The saved settings.
	 */
	do_action( 'oryxseo_settings_saved', $clean );
	return $clean;
}

/* ------------------------------------------------------------------ */
/* Per-post and per-term fields                                        */
/* ------------------------------------------------------------------ */

/**
 * The SEO fields. kind: text | url | bool | int | score | robots | adv | related.
 * `advanced` fields (robots and canonical) need the capability oryxseo_advanced. `term` fields also exist for terms.
 *
 * @return array
 */
function oryxseo_fields() {
	return array(
		'oryxseo_title'          => array( 'kind' => 'text', 'max' => 300, 'term' => true ),
		'oryxseo_description'    => array( 'kind' => 'text', 'max' => 500, 'term' => true ),
		'oryxseo_focuskw'        => array( 'kind' => 'text', 'max' => 100, 'term' => true ),
		'oryxseo_synonyms'       => array( 'kind' => 'text', 'max' => 300 ),
		'oryxseo_related'        => array( 'kind' => 'related' ),
		'oryxseo_cornerstone'    => array( 'kind' => 'bool' ),
		'oryxseo_canonical'      => array( 'kind' => 'url', 'advanced' => true, 'term' => true ),
		'oryxseo_noindex'        => array( 'kind' => 'robots', 'advanced' => true, 'term' => true ),
		'oryxseo_nofollow'       => array( 'kind' => 'bool', 'advanced' => true ),
		'oryxseo_robots_adv'     => array( 'kind' => 'adv', 'advanced' => true ),
		'oryxseo_bctitle'        => array( 'kind' => 'text', 'max' => 200, 'term' => true ),
		'oryxseo_og_title'       => array( 'kind' => 'text', 'max' => 300, 'term' => true ),
		'oryxseo_og_description' => array( 'kind' => 'text', 'max' => 500, 'term' => true ),
		'oryxseo_og_image'       => array( 'kind' => 'url', 'term' => true ),
		'oryxseo_og_image_id'    => array( 'kind' => 'int', 'term' => true ),
		'oryxseo_tw_title'       => array( 'kind' => 'text', 'max' => 300, 'term' => true ),
		'oryxseo_tw_description' => array( 'kind' => 'text', 'max' => 500, 'term' => true ),
		'oryxseo_tw_image'       => array( 'kind' => 'url', 'term' => true ),
		'oryxseo_tw_image_id'    => array( 'kind' => 'int', 'term' => true ),
		'oryxseo_score'          => array( 'kind' => 'score' ),
		'oryxseo_readability'    => array( 'kind' => 'score' ),
	);
}

/**
 * The REST type of a field kind.
 *
 * @param string $kind Field kind.
 * @return string
 */
function oryxseo_field_type( $kind ) {
	$types = array(
		'bool'  => 'boolean',
		'int'   => 'integer',
		'score' => 'integer',
	);
	return $types[ $kind ] ?? 'string';
}

/**
 * Sanitize the value of one field.
 *
 * @param string $key   Meta key.
 * @param mixed  $value Raw value.
 * @return mixed
 */
function oryxseo_sanitize_field( $key, $value ) {
	$fields = oryxseo_fields();
	$f      = $fields[ $key ] ?? array(
		'kind' => 'text',
		'max'  => 300,
	);
	switch ( $f['kind'] ) {
		case 'bool':
			return (bool) rest_sanitize_boolean( $value );
		case 'int':
			return absint( $value );
		case 'score':
			return max( 0, min( 100, (int) $value ) );
		case 'url':
			return oryxseo_clean_url( $value );
		case 'robots':
			return in_array( $value, array( 'noindex', 'index' ), true ) ? $value : '';
		case 'adv':
			$list = array_intersect( ORYXSEO_ROBOTS_ADV, array_map( 'trim', explode( ',', is_scalar( $value ) ? (string) $value : '' ) ) );
			return implode( ',', $list );
		case 'related':
			return oryxseo_clean_related( $value );
		default:
			return oryxseo_text( $value, $f['max'] ?? 300 );
	}
}

/**
 * One line of plain text, at most $max characters. Like sanitize_text_field(), but the %%variables%% stay:
 * sanitize_text_field() removes "%da" and "%ca" (it reads them as URL octets), which breaks %%date%% and %%category%%.
 *
 * @param mixed $value Raw value.
 * @param int   $max   Maximum length.
 * @return string
 */
function oryxseo_text( $value, $max = 300 ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	$value = str_replace( '%%', '{ORYXSEOPCT}', $value );
	$value = str_replace( '{ORYXSEOPCT}', '%%', sanitize_text_field( $value ) );
	return mb_substr( $value, 0, $max );
}

/**
 * Related keyphrases: JSON list of up to 4 {keyphrase, synonyms}. Invalid input gives an empty string.
 *
 * @param mixed $value Array or JSON.
 * @return string
 */
function oryxseo_clean_related( $value ) {
	$list = is_array( $value ) ? $value : json_decode( is_string( $value ) ? $value : '', true );
	if ( ! is_array( $list ) ) {
		return '';
	}
	$out = array();
	foreach ( array_slice( array_values( $list ), 0, 20 ) as $row ) {
		if ( count( $out ) >= 4 ) {
			break;
		}
		if ( ! is_array( $row ) ) {
			continue;
		}
		$kw = oryxseo_text( $row['keyphrase'] ?? '', 100 );
		$sy = oryxseo_text( $row['synonyms'] ?? '', 300 );
		if ( '' !== $kw || '' !== $sy ) {
			$out[] = array(
				'keyphrase' => $kw,
				'synonyms'  => $sy,
			);
		}
	}
	return $out ? (string) wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
}

/**
 * Can the current user change this field of this post?
 *
 * @param string $key     Meta key.
 * @param int    $post_id Post ID.
 * @return bool
 */
function oryxseo_user_can_field( $key, $post_id ) {
	$fields = oryxseo_fields();
	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! oryxseo_can( 'edit' ) ) {
		return false;
	}
	return empty( $fields[ $key ]['advanced'] ) || oryxseo_can( 'advanced' );
}

add_action( 'init', 'oryxseo_register_meta', 20 );
/** Register the SEO fields as post meta and term meta (show_in_rest, with sanitize and auth callbacks). */
function oryxseo_register_meta() {
	foreach ( oryxseo_fields() as $key => $f ) {
		$type     = oryxseo_field_type( $f['kind'] );
		$defaults = array(
			'boolean' => false,
			'integer' => 0,
		);
		$common   = array(
			'type'              => $type,
			'single'            => true,
			'default'           => $defaults[ $type ] ?? '',
			'show_in_rest'      => true,
			'sanitize_callback' => static function ( $value ) use ( $key ) {
				return oryxseo_sanitize_field( $key, $value );
			},
		);
		foreach ( oryxseo_post_types() as $post_type ) {
			register_post_meta(
				$post_type,
				$key,
				$common + array(
					'auth_callback' => static function ( $allowed, $meta_key, $object_id ) use ( $key ) {
						return oryxseo_user_can_field( $key, (int) $object_id );
					},
				)
			);
		}
		if ( ! empty( $f['term'] ) ) {
			foreach ( oryxseo_taxonomies() as $tax ) {
				register_term_meta(
					$tax,
					$key,
					$common + array(
						'auth_callback' => static function ( $allowed, $meta_key, $object_id ) use ( $f ) {
							return current_user_can( 'edit_term', (int) $object_id ) && oryxseo_can( 'edit' )
								&& ( empty( $f['advanced'] ) || oryxseo_can( 'advanced' ) );
						},
					)
				);
			}
		}
	}
}

/* Hide the raw fields from the "Custom fields" box: the SEO panel edits them. */
add_filter(
	'is_protected_meta',
	static function ( $protected, $key ) {
		return str_starts_with( (string) $key, 'oryxseo_' ) ? true : $protected;
	},
	10,
	2
);

/* ------------------------------------------------------------------ */
/* Getters with the Yoast SEO lazy read                                */
/* ------------------------------------------------------------------ */

/** Yoast SEO post meta key for each field (lazy read and import). */
function oryxseo_yoast_post_keys() {
	return array(
		'oryxseo_title'          => '_yoast_wpseo_title',
		'oryxseo_description'    => '_yoast_wpseo_metadesc',
		'oryxseo_focuskw'        => '_yoast_wpseo_focuskw',
		'oryxseo_canonical'      => '_yoast_wpseo_canonical',
		'oryxseo_noindex'        => '_yoast_wpseo_meta-robots-noindex',
		'oryxseo_nofollow'       => '_yoast_wpseo_meta-robots-nofollow',
		'oryxseo_robots_adv'     => '_yoast_wpseo_meta-robots-adv',
		'oryxseo_bctitle'        => '_yoast_wpseo_bctitle',
		'oryxseo_og_title'       => '_yoast_wpseo_opengraph-title',
		'oryxseo_og_description' => '_yoast_wpseo_opengraph-description',
		'oryxseo_og_image'       => '_yoast_wpseo_opengraph-image',
		'oryxseo_og_image_id'    => '_yoast_wpseo_opengraph-image-id',
		'oryxseo_tw_title'       => '_yoast_wpseo_twitter-title',
		'oryxseo_tw_description' => '_yoast_wpseo_twitter-description',
		'oryxseo_tw_image'       => '_yoast_wpseo_twitter-image',
		'oryxseo_tw_image_id'    => '_yoast_wpseo_twitter-image-id',
		'oryxseo_cornerstone'    => '_yoast_wpseo_is_cornerstone',
		'oryxseo_score'          => '_yoast_wpseo_linkdex',
		'oryxseo_readability'    => '_yoast_wpseo_content_score',
		'oryxseo_synonyms'       => '_yoast_wpseo_keywordsynonyms',
		'oryxseo_related'        => '_yoast_wpseo_focuskeywords',
	);
}

/**
 * Convert one stored Yoast SEO value to the OryxSEO format.
 *
 * @param string $key          OryxSEO meta key.
 * @param mixed  $raw          Yoast SEO value.
 * @param string $synonyms_raw Yoast SEO synonyms (only for the related keyphrases).
 * @return mixed Null when Yoast SEO has no usable value.
 */
function oryxseo_from_yoast( $key, $raw, $synonyms_raw = '' ) {
	$raw = is_scalar( $raw ) ? (string) $raw : '';
	if ( '' === $raw ) {
		return null;
	}
	switch ( $key ) {
		case 'oryxseo_noindex':
			if ( '1' === $raw ) {
				return 'noindex';
			}
			return '2' === $raw ? 'index' : null;
		case 'oryxseo_nofollow':
		case 'oryxseo_cornerstone':
			return '1' === $raw ? true : null;
		case 'oryxseo_robots_adv':
			$v = oryxseo_sanitize_field( $key, $raw );
			return '' === $v ? null : $v;
		case 'oryxseo_score':
		case 'oryxseo_readability':
			return is_numeric( $raw ) ? max( 0, min( 100, (int) $raw ) ) : null;
		case 'oryxseo_og_image_id':
		case 'oryxseo_tw_image_id':
			$id = absint( $raw );
			return $id ? $id : null;
		case 'oryxseo_synonyms':
			$list = json_decode( $raw, true );
			$v    = is_array( $list ) && isset( $list[0] ) && is_string( $list[0] ) ? trim( $list[0] ) : '';
			return '' === $v ? null : oryxseo_sanitize_field( $key, $v );
		case 'oryxseo_related':
			$list = json_decode( $raw, true );
			$syn  = json_decode( (string) $synonyms_raw, true );
			if ( ! is_array( $list ) ) {
				return null;
			}
			$rows = array();
			foreach ( array_values( $list ) as $i => $row ) {
				$rows[] = array(
					'keyphrase' => is_array( $row ) && isset( $row['keyword'] ) ? (string) $row['keyword'] : '',
					'synonyms'  => is_array( $syn ) && isset( $syn[ $i + 1 ] ) && is_string( $syn[ $i + 1 ] ) ? $syn[ $i + 1 ] : '',
				);
			}
			$v = oryxseo_clean_related( $rows );
			return '' === $v ? null : $v;
		default:
			$v = oryxseo_sanitize_field( $key, $raw );
			return '' === $v ? null : $v;
	}
}

/**
 * One SEO field of a post. The OryxSEO key wins when it was ever saved; else the Yoast SEO value; else the default.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @return mixed
 */
function oryxseo_get( $post_id, $key ) {
	$post_id = (int) $post_id;
	$fields  = oryxseo_fields();
	$f       = $fields[ $key ] ?? null;
	if ( ! $post_id || ! $f ) {
		return '';
	}
	if ( metadata_exists( 'post', $post_id, $key ) ) {
		$value = get_post_meta( $post_id, $key, true );
	} else {
		$keys  = oryxseo_yoast_post_keys();
		$yoast = $keys[ $key ] ?? '';
		$value = null;
		if ( $yoast ) {
			$extra = 'oryxseo_related' === $key ? get_post_meta( $post_id, '_yoast_wpseo_keywordsynonyms', true ) : '';
			$value = oryxseo_from_yoast( $key, get_post_meta( $post_id, $yoast, true ), $extra );
		}
	}
	$type = oryxseo_field_type( $f['kind'] );
	if ( 'boolean' === $type ) {
		return (bool) $value;
	}
	if ( 'integer' === $type ) {
		return (int) $value;
	}
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Has the post a stored score? (The editor computes the scores; a post never opened there has none.)
 *
 * @param int    $post_id Post ID.
 * @param string $key     oryxseo_score or oryxseo_readability.
 * @return bool
 */
function oryxseo_has_score( $post_id, $key = 'oryxseo_score' ) {
	$keys = oryxseo_yoast_post_keys();
	return metadata_exists( 'post', (int) $post_id, $key ) || '' !== (string) get_post_meta( (int) $post_id, $keys[ $key ] ?? '_oryxseo_none', true );
}

/**
 * Were the stored scores of the post computed with older rules? False when the post has no stored scores.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function oryxseo_score_stale( $post_id ) {
	$post_id = (int) $post_id;
	if ( ! metadata_exists( 'post', $post_id, 'oryxseo_readability' ) && ! metadata_exists( 'post', $post_id, 'oryxseo_score' ) ) {
		return false;
	}
	return (int) get_post_meta( $post_id, 'oryxseo_score_version', true ) < ORYXSEO_SCORE_VERSION;
}

/** Yoast SEO term meta: option wpseo_taxonomy_meta[taxonomy][term_id][wpseo_*]. */
function oryxseo_yoast_term_keys() {
	return array(
		'oryxseo_title'          => 'wpseo_title',
		'oryxseo_description'    => 'wpseo_desc',
		'oryxseo_focuskw'        => 'wpseo_focuskw',
		'oryxseo_canonical'      => 'wpseo_canonical',
		'oryxseo_noindex'        => 'wpseo_noindex',
		'oryxseo_bctitle'        => 'wpseo_bctitle',
		'oryxseo_og_title'       => 'wpseo_opengraph-title',
		'oryxseo_og_description' => 'wpseo_opengraph-description',
		'oryxseo_og_image'       => 'wpseo_opengraph-image',
		'oryxseo_og_image_id'    => 'wpseo_opengraph-image-id',
		'oryxseo_tw_title'       => 'wpseo_twitter-title',
		'oryxseo_tw_description' => 'wpseo_twitter-description',
		'oryxseo_tw_image'       => 'wpseo_twitter-image',
		'oryxseo_tw_image_id'    => 'wpseo_twitter-image-id',
	);
}

/**
 * The Yoast SEO value of one term field.
 *
 * @param WP_Term $term Term.
 * @param string  $key  OryxSEO meta key.
 * @return mixed Null when there is none.
 */
function oryxseo_yoast_term_value( $term, $key ) {
	$all  = get_option( 'wpseo_taxonomy_meta', array() );
	$all  = is_array( $all ) ? $all : array();
	$keys = oryxseo_yoast_term_keys();
	$ykey = $keys[ $key ] ?? '';
	$raw  = $ykey ? ( $all[ $term->taxonomy ][ $term->term_id ][ $ykey ] ?? '' ) : '';
	if ( 'oryxseo_noindex' === $key ) {
		return in_array( $raw, array( 'noindex', 'index' ), true ) ? $raw : null;
	}
	return oryxseo_from_yoast( $key, $raw );
}

/**
 * One SEO field of a term, with the same lazy read.
 *
 * @param WP_Term|int $term Term or term ID.
 * @param string      $key  Meta key.
 * @return mixed
 */
function oryxseo_get_term( $term, $key ) {
	$term   = $term instanceof WP_Term ? $term : get_term( (int) $term );
	$fields = oryxseo_fields();
	$f      = $fields[ $key ] ?? null;
	if ( ! $term instanceof WP_Term || ! $f || empty( $f['term'] ) ) {
		return '';
	}
	$value = metadata_exists( 'term', $term->term_id, $key ) ? get_term_meta( $term->term_id, $key, true ) : oryxseo_yoast_term_value( $term, $key );
	if ( 'int' === $f['kind'] ) {
		return (int) $value;
	}
	return is_scalar( $value ) ? (string) $value : '';
}

/* ------------------------------------------------------------------ */
/* Title variables                                                     */
/* ------------------------------------------------------------------ */

/** The variables that titles and descriptions can use, with a short help text. */
function oryxseo_variables() {
	return array(
		'%%title%%'            => __( 'The title of the item', 'oryxseo' ),
		'%%parent_title%%'     => __( 'The title of the parent item', 'oryxseo' ),
		'%%sitename%%'         => __( 'The site name', 'oryxseo' ),
		'%%sitedesc%%'         => __( 'The tagline of the site', 'oryxseo' ),
		'%%sep%%'              => __( 'The separator', 'oryxseo' ),
		'%%page%%'             => __( 'The page number on page 2 and after, for example "- Page 2 of 4"', 'oryxseo' ),
		'%%excerpt%%'          => __( 'The excerpt, or the start of the text', 'oryxseo' ),
		'%%term_title%%'       => __( 'The name of the term', 'oryxseo' ),
		'%%term_description%%' => __( 'The description of the term', 'oryxseo' ),
		'%%category%%'         => __( 'The terms of the item', 'oryxseo' ),
		'%%name%%'             => __( 'The name of the author', 'oryxseo' ),
		'%%searchphrase%%'     => __( 'The search words', 'oryxseo' ),
		'%%pt_single%%'        => __( 'The content type, singular', 'oryxseo' ),
		'%%pt_plural%%'        => __( 'The content type, plural', 'oryxseo' ),
		'%%date%%'             => __( 'The publication date, or the date of a date archive', 'oryxseo' ),
		'%%modified%%'         => __( 'The date of the last change', 'oryxseo' ),
		'%%currentyear%%'      => __( 'The current year', 'oryxseo' ),
		'%%currentmonth%%'     => __( 'The current month', 'oryxseo' ),
	);
}

/**
 * Replace the %%variables%% in a template. Unknown variables are removed. Separators at the ends and doubled
 * separators are removed.
 *
 * @param string $text Template.
 * @param array  $ctx  post (WP_Post), term (WP_Term), user (WP_User), request (bool: use the paging of the request).
 * @return string Plain text.
 */
function oryxseo_replace_vars( $text, array $ctx = array() ) {
	$text = (string) $text;
	if ( ! str_contains( $text, '%%' ) ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
	$post = ( $ctx['post'] ?? null ) instanceof WP_Post ? $ctx['post'] : null;
	$term = ( $ctx['term'] ?? null ) instanceof WP_Term ? $ctx['term'] : null;
	$user = ( $ctx['user'] ?? null ) instanceof WP_User ? $ctx['user'] : null;
	$sep  = oryxseo_setting( 'separator', '-' );
	$vars = array(
		'sep'          => $sep,
		'sitename'     => oryxseo_plain( get_bloginfo( 'name' ) ),
		'sitedesc'     => oryxseo_plain( get_bloginfo( 'description' ) ),
		'currentyear'  => wp_date( 'Y' ),
		'currentmonth' => wp_date( 'F' ),
		'searchphrase' => ! empty( $ctx['request'] ) ? get_search_query( false ) : '',
		'page'         => '',
	);
	if ( ! empty( $ctx['request'] ) ) {
		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		if ( $paged > 1 ) {
			$max = (int) ( $GLOBALS['wp_query']->max_num_pages ?? 0 );
			/* translators: 1: page number, 2: number of pages. */
			$label        = $max > 1 ? sprintf( __( 'Page %1$d of %2$d', 'oryxseo' ), $paged, $max ) : sprintf( /* translators: %d: page number. */ __( 'Page %d', 'oryxseo' ), $paged );
			$vars['page'] = $sep . ' ' . $label;
		}
		if ( is_date() ) {
			$vars['date'] = oryxseo_plain( get_the_archive_title() );
		}
		if ( is_post_type_archive() ) {
			$obj = get_queried_object();
			if ( $obj instanceof WP_Post_Type ) {
				$vars['pt_single'] = $obj->labels->singular_name;
				$vars['pt_plural'] = $obj->labels->name;
			}
		}
	}
	if ( $post ) {
		$type                 = get_post_type_object( $post->post_type );
		$vars['title']        = oryxseo_plain( $post->post_title );
		$vars['parent_title'] = $post->post_parent ? oryxseo_plain( get_post_field( 'post_title', $post->post_parent ) ) : '';
		$vars['excerpt']      = oryxseo_excerpt( $post );
		$vars['pt_single']    = $type ? $type->labels->singular_name : '';
		$vars['pt_plural']    = $type ? $type->labels->name : '';
		$vars['date']         = get_the_date( '', $post );
		$vars['modified']     = get_the_modified_date( '', $post );
		$author               = get_userdata( (int) $post->post_author );
		$vars['name']         = $author ? oryxseo_plain( $author->display_name ) : '';
		$names                = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			if ( is_taxonomy_viewable( $tax ) ) {
				foreach ( (array) get_the_terms( $post, $tax ) as $t ) {
					if ( $t instanceof WP_Term ) {
						$names[] = oryxseo_plain( $t->name );
					}
				}
			}
		}
		$vars['category'] = implode( ', ', array_unique( $names ) );
	}
	if ( $term ) {
		$tax                      = get_taxonomy( $term->taxonomy );
		$vars['term_title']       = oryxseo_plain( $term->name );
		$vars['term_description'] = oryxseo_plain( term_description( $term ) );
		$vars['category']         = oryxseo_plain( $term->name );
		$vars['pt_single']        = $tax ? $tax->labels->singular_name : '';
		$vars['pt_plural']        = $tax ? $tax->labels->name : '';
	}
	if ( $user ) {
		$vars['name'] = oryxseo_plain( $user->display_name );
	}
	/**
	 * Filters the values of the title variables. Add a key to add a variable: 'foo' => 'bar' makes %%foo%% work.
	 *
	 * @param array $vars Variable name (without %%) => value.
	 * @param array $ctx  The context: post, term, user, request.
	 */
	$vars = (array) apply_filters( 'oryxseo_variables', $vars, $ctx );
	$out  = preg_replace_callback(
		'/%%([a-z_]+)%%/',
		static function ( $m ) use ( $vars ) {
			return isset( $vars[ $m[1] ] ) && is_scalar( $vars[ $m[1] ] ) ? (string) $vars[ $m[1] ] : '';
		},
		$text
	);
	return oryxseo_tidy( (string) $out, $sep );
}

/**
 * Plain text: no tags, entities decoded (the output functions escape it again).
 *
 * @param string $text Text or HTML.
 * @return string
 */
function oryxseo_plain( $text ) {
	return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/**
 * Collapse spaces, remove a separator at the start or end, and remove doubled separators.
 *
 * @param string $text Text.
 * @param string $sep  Separator.
 * @return string
 */
function oryxseo_tidy( $text, $sep ) {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	if ( '' === $sep ) {
		return $text;
	}
	$q    = preg_quote( $sep, '/' );
	$text = (string) preg_replace( '/(?:' . $q . '\s*){2,}/u', $sep . ' ', $text );
	$text = (string) preg_replace( '/^(?:' . $q . '\s*)+|(?:\s*' . $q . ')+$/u', '', $text );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * URL of page $n of a listing, without the query string of the request.
 *
 * @param string $base URL of page 1.
 * @param int    $n    Page number.
 * @return string
 */
function oryxseo_paged_url( $base, $n ) {
	$base = (string) strtok( (string) $base, '?' );
	return $n > 1 ? user_trailingslashit( trailingslashit( $base ) . 'page/' . (int) $n, 'paged' ) : $base;
}

/**
 * The excerpt, or the first 156 characters of the text.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function oryxseo_excerpt( WP_Post $post ) {
	$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
	$text = oryxseo_plain( excerpt_remove_blocks( $text ) );
	return mb_strlen( $text ) > 156 ? rtrim( mb_substr( $text, 0, 155 ) ) . '…' : $text;
}

/* ------------------------------------------------------------------ */
/* Resolved values for one post or term                                */
/* ------------------------------------------------------------------ */

/**
 * The SEO title of a post (plain text, not escaped).
 *
 * @param WP_Post|int $post    Post.
 * @param bool        $request Use the paging of the current request.
 * @return string
 */
function oryxseo_post_title( $post, $request = false ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$custom = trim( oryxseo_get( $post->ID, 'oryxseo_title' ) );
	$tpl    = '' !== $custom ? $custom : oryxseo_template( $post->post_type, 'title' );
	return oryxseo_replace_vars(
		$tpl,
		array(
			'post'    => $post,
			'request' => $request,
		)
	);
}

/**
 * The SEO title for the "SEO title width" check: the template without %%sitename%% and %%sep%%. A title typed as
 * plain text is used as it is.
 *
 * @param WP_Post|int $post Post.
 * @return string
 */
function oryxseo_post_title_for_width( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$custom = trim( oryxseo_get( $post->ID, 'oryxseo_title' ) );
	$tpl    = '' !== $custom ? $custom : oryxseo_template( $post->post_type, 'title' );
	return oryxseo_replace_vars( str_replace( array( '%%sitename%%', '%%sep%%' ), ' ', $tpl ), array( 'post' => $post ) );
}

/**
 * The meta description of a post: the field, else the template of the type. Can be ''.
 *
 * @param WP_Post|int $post Post.
 * @return string
 */
function oryxseo_post_description( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$custom = trim( oryxseo_get( $post->ID, 'oryxseo_description' ) );
	$tpl    = '' !== $custom ? $custom : oryxseo_template( $post->post_type, 'desc' );
	return oryxseo_replace_vars( $tpl, array( 'post' => $post ) );
}

/**
 * The SEO title of a term.
 *
 * @param WP_Term $term    Term.
 * @param bool    $request Use the paging of the current request.
 * @return string
 */
function oryxseo_term_title( $term, $request = false ) {
	$custom = trim( oryxseo_get_term( $term, 'oryxseo_title' ) );
	$tpl    = '' !== $custom ? $custom : oryxseo_template( 'tax-' . $term->taxonomy, 'title' );
	return oryxseo_replace_vars(
		$tpl,
		array(
			'term'    => $term,
			'request' => $request,
		)
	);
}

/**
 * The meta description of a term.
 *
 * @param WP_Term $term Term.
 * @return string
 */
function oryxseo_term_description( $term ) {
	$custom = trim( oryxseo_get_term( $term, 'oryxseo_description' ) );
	$tpl    = '' !== $custom ? $custom : oryxseo_template( 'tax-' . $term->taxonomy, 'desc' );
	return oryxseo_replace_vars( $tpl, array( 'term' => $term ) );
}

/**
 * Is the post kept out of search results? The field, else the setting of the type.
 *
 * @param WP_Post|int $post Post.
 * @return bool
 */
function oryxseo_post_noindex( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return true;
	}
	$field = oryxseo_get( $post->ID, 'oryxseo_noindex' );
	if ( '' !== $field ) {
		$noindex = 'noindex' === $field;
	} else {
		$noindex = (bool) oryxseo_template( $post->post_type, 'noindex' );
	}
	/**
	 * Filters whether a post is kept out of search results (noindex).
	 *
	 * @param bool    $noindex True for noindex.
	 * @param WP_Post $post    The post.
	 */
	return (bool) apply_filters( 'oryxseo_post_noindex', $noindex, $post );
}

/**
 * Why a noindex item is kept out of search results on purpose, or '' when OryxSEO does not know (a person must
 * check it). Built in: items of a type that is set to noindex in the settings.
 *
 * @param WP_Post|int $post Post.
 * @return string
 */
function oryxseo_noindex_reason( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$reason = '';
	if ( '' === oryxseo_get( $post->ID, 'oryxseo_noindex' ) && oryxseo_template( $post->post_type, 'noindex' ) ) {
		$type   = get_post_type_object( $post->post_type );
		$reason = sprintf(
			/* translators: %s: name of a content type, for example "Pages". */
			__( 'The setting for all items of the type "%s" (SEO → Settings).', 'oryxseo' ),
			$type ? $type->labels->name : $post->post_type
		);
	}
	/**
	 * Filters the reason why a noindex item is hidden on purpose. Return '' when a person must check the item.
	 *
	 * @param string  $reason The reason, or ''.
	 * @param WP_Post $post   The post.
	 */
	return (string) apply_filters( 'oryxseo_noindex_reason', $reason, $post );
}

/**
 * A person confirmed that the noindex of this item is correct.
 *
 * @param int $post_id Post ID.
 * @return array|null [user id, time] or null.
 */
function oryxseo_noindex_confirmed( $post_id ) {
	$v = get_post_meta( (int) $post_id, '_oryxseo_noindex_ok', true );
	return is_array( $v ) && isset( $v[0], $v[1] ) ? array( (int) $v[0], (int) $v[1] ) : null;
}

/**
 * A new noindex value must be checked again: a change of the field removes the confirmation.
 *
 * @param int    $meta_id Meta ID.
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 */
function oryxseo_noindex_changed( $meta_id, $post_id, $key ) {
	if ( 'oryxseo_noindex' === $key ) {
		delete_post_meta( (int) $post_id, '_oryxseo_noindex_ok' );
	}
}
add_action( 'added_post_meta', 'oryxseo_noindex_changed', 10, 3 );
add_action( 'updated_post_meta', 'oryxseo_noindex_changed', 10, 3 );
add_action( 'deleted_post_meta', 'oryxseo_noindex_changed', 10, 3 );

/**
 * Is the term kept out of search results?
 *
 * @param WP_Term $term Term.
 * @return bool
 */
function oryxseo_term_noindex( $term ) {
	$field = oryxseo_get_term( $term, 'oryxseo_noindex' );
	if ( '' !== $field ) {
		return 'noindex' === $field;
	}
	return (bool) oryxseo_template( 'tax-' . $term->taxonomy, 'noindex' );
}

/**
 * The image for social shares of a post.
 *
 * @param WP_Post|int $post    Post.
 * @param string      $network og or tw.
 * @return array|null [url, width, height, mime, alt, id] or null.
 */
function oryxseo_post_image( $post, $network = 'og' ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return null;
	}
	$id  = oryxseo_get( $post->ID, "oryxseo_{$network}_image_id" );
	$url = oryxseo_get( $post->ID, "oryxseo_{$network}_image" );
	if ( $id && wp_attachment_is_image( $id ) ) {
		return oryxseo_image_data( $id );
	}
	if ( '' !== $url ) {
		return array( $url, 0, 0, '', '', 0 );
	}
	if ( 'tw' === $network ) {
		return null; // X uses the Open Graph image.
	}
	if ( has_post_thumbnail( $post ) ) {
		return oryxseo_image_data( get_post_thumbnail_id( $post ) );
	}
	$first = oryxseo_first_content_image( $post );
	return $first ? $first : oryxseo_default_image();
}

/** The default share image (Settings → Social and schema), or null. */
function oryxseo_default_image() {
	$id = (int) oryxseo_setting( 'social.image_id', 0 );
	if ( $id && wp_attachment_is_image( $id ) ) {
		return oryxseo_image_data( $id );
	}
	$url = (string) oryxseo_setting( 'social.image', '' );
	return '' !== $url ? array( $url, 0, 0, '', '', 0 ) : null;
}

/**
 * The full-size image of an attachment.
 *
 * @param int $id Attachment ID.
 * @return array|null [url, width, height, mime, alt, id].
 */
function oryxseo_image_data( $id ) {
	$src = wp_get_attachment_image_src( (int) $id, 'full' );
	if ( ! $src ) {
		return null;
	}
	return array( $src[0], (int) $src[1], (int) $src[2], (string) get_post_mime_type( $id ), trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ), (int) $id );
}

/**
 * The first image in the content that is in the media library.
 *
 * @param WP_Post $post Post.
 * @return array|null
 */
function oryxseo_first_content_image( WP_Post $post ) {
	if ( preg_match( '/wp-image-(\d+)/', $post->post_content, $m ) && wp_attachment_is_image( (int) $m[1] ) ) {
		return oryxseo_image_data( (int) $m[1] );
	}
	if ( preg_match( '/"id":(\d+)/', $post->post_content, $m ) && wp_attachment_is_image( (int) $m[1] ) ) {
		return oryxseo_image_data( (int) $m[1] );
	}
	return null;
}

/* ------------------------------------------------------------------ */
/* Breadcrumbs                                                          */
/* ------------------------------------------------------------------ */

/**
 * The crumb of the listing of a post type: the posts page for posts, the archive for a type with an archive.
 *
 * @param string $type Post type.
 * @return array|null [name, url].
 */
function oryxseo_type_crumb( $type ) {
	if ( 'post' === $type ) {
		$page = (int) get_option( 'page_for_posts' );
		if ( $page && 'page' === get_option( 'show_on_front' ) && 'publish' === get_post_status( $page ) ) {
			return array( oryxseo_crumb_title( get_post( $page ) ), get_permalink( $page ) );
		}
		return null;
	}
	$obj  = get_post_type_object( $type );
	$link = $obj && $obj->has_archive ? get_post_type_archive_link( $type ) : false;
	return $link ? array( $obj->labels->name, $link ) : null;
}

/**
 * Crumbs for a term and its parents.
 *
 * @param WP_Term $term Term.
 * @return array
 */
function oryxseo_term_crumbs( WP_Term $term ) {
	$out = array();
	foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc ) {
		$a = get_term( $anc, $term->taxonomy );
		if ( $a instanceof WP_Term ) {
			$link  = get_term_link( $a );
			$bc    = oryxseo_get_term( $a, 'oryxseo_bctitle' );
			$out[] = array( '' !== $bc ? $bc : $a->name, is_wp_error( $link ) ? '' : $link );
		}
	}
	$link  = get_term_link( $term );
	$bc    = oryxseo_get_term( $term, 'oryxseo_bctitle' );
	$out[] = array( '' !== $bc ? $bc : $term->name, is_wp_error( $link ) ? '' : $link );
	return $out;
}

/**
 * The first term of a post in its first hierarchical public taxonomy (for the breadcrumbs of a post).
 *
 * @param WP_Post $post Post.
 * @return WP_Term|null
 */
function oryxseo_main_term( WP_Post $post ) {
	foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
		if ( $tax->hierarchical && $tax->public && in_array( $tax->name, oryxseo_taxonomies(), true ) ) {
			$terms = get_the_terms( $post, $tax->name );
			if ( is_array( $terms ) && $terms ) {
				return $terms[0];
			}
		}
	}
	return null;
}

/**
 * Breadcrumbs for the current request: list of [name, url]. The last item is the current page.
 *
 * @return array
 */
function oryxseo_breadcrumbs() {
	if ( isset( $GLOBALS['oryxseo_crumbs'] ) ) {
		return $GLOBALS['oryxseo_crumbs'];
	}
	$home   = array( oryxseo_setting( 'breadcrumbs.home', __( 'Home', 'oryxseo' ) ), home_url( '/' ) );
	$crumbs = array( $home );
	if ( is_front_page() ) {
		$crumbs = array( $home );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$type = oryxseo_type_crumb( $post->post_type );
			if ( $type ) {
				$crumbs[] = $type;
			}
			if ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc ) {
					$crumbs[] = array( oryxseo_crumb_title( get_post( $anc ) ), get_permalink( $anc ) );
				}
			} else {
				$term = oryxseo_main_term( $post );
				if ( $term ) {
					$crumbs = array_merge( $crumbs, oryxseo_term_crumbs( $term ) );
				}
			}
			$crumbs[] = array( oryxseo_crumb_title( $post ), get_permalink( $post ) );
		}
	} elseif ( is_tax() || is_category() || is_tag() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$crumbs = array_merge( $crumbs, oryxseo_term_crumbs( $term ) );
		}
	} elseif ( is_post_type_archive() ) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Post_Type ) {
			$crumbs[] = array( $obj->labels->name, (string) get_post_type_archive_link( $obj->name ) );
		}
	} elseif ( is_search() ) {
		/* translators: %s: the search words. */
		$crumbs[] = array( sprintf( __( 'Search results for "%s"', 'oryxseo' ), get_search_query( false ) ), get_search_link() );
	} elseif ( is_404() ) {
		$crumbs[] = array( __( 'Page not found', 'oryxseo' ), '' );
	} elseif ( is_home() ) {
		$page = (int) get_option( 'page_for_posts' );
		if ( $page ) {
			$crumbs[] = array( oryxseo_crumb_title( get_post( $page ) ), get_permalink( $page ) );
		}
	} elseif ( is_author() ) {
		$user = get_queried_object();
		if ( $user instanceof WP_User ) {
			$crumbs[] = array( $user->display_name, get_author_posts_url( $user->ID ) );
		}
	} elseif ( is_archive() ) {
		$crumbs[] = array( oryxseo_plain( get_the_archive_title() ), '' );
	}
	/**
	 * Filters the breadcrumbs of the current request.
	 *
	 * @param array $crumbs List of [name, url]. The last item is the current page.
	 */
	$crumbs = (array) apply_filters( 'oryxseo_breadcrumbs', $crumbs );
	$crumbs = array_values(
		array_filter(
			$crumbs,
			static function ( $c ) {
				return is_array( $c ) && '' !== trim( (string) ( $c[0] ?? '' ) );
			}
		)
	);
	$GLOBALS['oryxseo_crumbs'] = $crumbs;
	return $crumbs;
}

/**
 * The breadcrumbs title of a post, else its title.
 *
 * @param WP_Post|null $post Post.
 * @return string
 */
function oryxseo_crumb_title( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return '';
	}
	$bc = trim( oryxseo_get( $post->ID, 'oryxseo_bctitle' ) );
	return '' !== $bc ? $bc : oryxseo_plain( get_the_title( $post ) );
}

/* ------------------------------------------------------------------ */
/* The values of the current request                                    */
/* ------------------------------------------------------------------ */

/**
 * Everything the head prints for this request, computed once: kind, object, title, description, index, follow, adv,
 * canonical, og_type, og_title, og_desc, image, tw_title, tw_desc, tw_image.
 *
 * @return array
 */
function oryxseo_current() {
	if ( isset( $GLOBALS['oryxseo_current'] ) ) {
		return $GLOBALS['oryxseo_current'];
	}
	$c     = array(
		'kind'        => 'other',
		'object'      => null,
		'title'       => '',
		'description' => '',
		'index'       => true,
		'follow'      => true,
		'adv'         => array(),
		'canonical'   => '',
		'og_type'     => 'article',
		'og_title'    => '',
		'og_desc'     => '',
		'image'       => null,
		'tw_title'    => '',
		'tw_desc'     => '',
		'tw_image'    => null,
	);
	$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	$obj   = get_queried_object();

	if ( ( is_singular() || is_front_page() || is_home() ) && $obj instanceof WP_Post ) {
		$posts_page       = is_home() && ! is_front_page();
		$c['kind']        = is_front_page() ? 'front' : ( $posts_page ? 'posts_page' : 'singular' );
		$c['object']      = $obj;
		$c['title']       = oryxseo_post_title( $obj, true );
		$c['description'] = oryxseo_post_description( $obj );
		$c['index']       = ! oryxseo_post_noindex( $obj );
		$c['follow']      = ! oryxseo_get( $obj->ID, 'oryxseo_nofollow' );
		$c['adv']         = array_values( array_filter( explode( ',', oryxseo_get( $obj->ID, 'oryxseo_robots_adv' ) ) ) );
		$canon            = oryxseo_get( $obj->ID, 'oryxseo_canonical' );
		$link             = is_front_page() ? home_url( '/' ) : get_permalink( $obj );
		$c['canonical']   = '' !== $canon ? $canon : $link;
		if ( '' === $canon && $paged > 1 ) {
			$c['canonical'] = ( is_front_page() || $posts_page ) ? oryxseo_paged_url( $link, $paged ) : trailingslashit( $link ) . user_trailingslashit( (string) $paged, 'single_paged' );
		}
		$c['og_type']  = ( is_front_page() || $posts_page ) ? 'website' : 'article';
		$c['og_title'] = oryxseo_replace_vars( oryxseo_get( $obj->ID, 'oryxseo_og_title' ), array( 'post' => $obj ) );
		$c['og_desc']  = oryxseo_replace_vars( oryxseo_get( $obj->ID, 'oryxseo_og_description' ), array( 'post' => $obj ) );
		$c['image']    = oryxseo_post_image( $obj, 'og' );
		$c['tw_title'] = oryxseo_replace_vars( oryxseo_get( $obj->ID, 'oryxseo_tw_title' ), array( 'post' => $obj ) );
		$c['tw_desc']  = oryxseo_replace_vars( oryxseo_get( $obj->ID, 'oryxseo_tw_description' ), array( 'post' => $obj ) );
		$c['tw_image'] = oryxseo_post_image( $obj, 'tw' );
	} elseif ( $obj instanceof WP_Term && ( is_tax() || is_category() || is_tag() ) ) {
		$c['kind']        = 'term';
		$c['object']      = $obj;
		$c['title']       = oryxseo_term_title( $obj, true );
		$c['description'] = oryxseo_term_description( $obj );
		$c['index']       = ! oryxseo_term_noindex( $obj );
		$canon            = oryxseo_get_term( $obj, 'oryxseo_canonical' );
		$link             = get_term_link( $obj );
		$link             = is_wp_error( $link ) ? '' : $link;
		$c['canonical']   = '' !== $canon ? $canon : oryxseo_paged_url( $link, $paged );
		$c['og_title']    = oryxseo_replace_vars( oryxseo_get_term( $obj, 'oryxseo_og_title' ), array( 'term' => $obj ) );
		$c['og_desc']     = oryxseo_replace_vars( oryxseo_get_term( $obj, 'oryxseo_og_description' ), array( 'term' => $obj ) );
		$img_id           = oryxseo_get_term( $obj, 'oryxseo_og_image_id' );
		$img_url          = oryxseo_get_term( $obj, 'oryxseo_og_image' );
		if ( $img_id ) {
			$c['image'] = oryxseo_image_data( $img_id );
		} else {
			$c['image'] = '' !== $img_url ? array( $img_url, 0, 0, '', '', 0 ) : oryxseo_default_image();
		}
		$c['tw_title'] = oryxseo_replace_vars( oryxseo_get_term( $obj, 'oryxseo_tw_title' ), array( 'term' => $obj ) );
		$c['tw_desc']  = oryxseo_replace_vars( oryxseo_get_term( $obj, 'oryxseo_tw_description' ), array( 'term' => $obj ) );
		$tw_id         = oryxseo_get_term( $obj, 'oryxseo_tw_image_id' );
		$tw_url        = oryxseo_get_term( $obj, 'oryxseo_tw_image' );
		if ( $tw_id ) {
			$c['tw_image'] = oryxseo_image_data( $tw_id );
		} elseif ( '' !== $tw_url ) {
			$c['tw_image'] = array( $tw_url, 0, 0, '', '', 0 );
		}
	} elseif ( is_search() ) {
		$c['kind']  = 'search';
		$c['title'] = oryxseo_replace_vars( oryxseo_template( 'search' ), array( 'request' => true ) );
		$c['index'] = false;
		$c['image'] = oryxseo_default_image();
	} elseif ( is_404() ) {
		$c['kind']  = '404';
		$c['title'] = oryxseo_replace_vars( oryxseo_template( '404' ), array( 'request' => true ) );
		$c['index'] = false;
	} elseif ( is_home() ) {
		$c['kind']        = 'home';
		$c['title']       = oryxseo_replace_vars( oryxseo_template( 'home' ), array( 'request' => true ) );
		$c['description'] = oryxseo_replace_vars( oryxseo_template( 'home', 'desc' ) );
		$c['index']       = ! oryxseo_template( 'home', 'noindex' );
		$c['canonical']   = oryxseo_paged_url( home_url( '/' ), $paged );
		$c['og_type']     = 'website';
		$c['image']       = oryxseo_default_image();
	} elseif ( is_author() ) {
		$user             = $obj instanceof WP_User ? $obj : null;
		$c['kind']        = 'author';
		$c['object']      = $user;
		$ctx              = array(
			'user'    => $user,
			'request' => true,
		);
		$c['title']       = oryxseo_replace_vars( oryxseo_template( 'author' ), $ctx );
		$c['description'] = oryxseo_replace_vars( oryxseo_template( 'author', 'desc' ), $ctx );
		$c['index']       = ! oryxseo_template( 'author', 'noindex' );
		$c['canonical']   = $user ? oryxseo_paged_url( get_author_posts_url( $user->ID ), $paged ) : '';
		$c['og_type']     = 'profile';
		$c['image']       = oryxseo_default_image();
	} elseif ( is_post_type_archive() ) {
		$c['kind']        = 'ptarchive';
		$c['title']       = oryxseo_replace_vars( oryxseo_template( 'ptarchive' ), array( 'request' => true ) );
		$c['description'] = oryxseo_replace_vars( oryxseo_template( 'ptarchive', 'desc' ), array( 'request' => true ) );
		$c['index']       = ! oryxseo_template( 'ptarchive', 'noindex' );
		$type             = $obj instanceof WP_Post_Type ? $obj->name : (string) get_query_var( 'post_type' );
		$c['canonical']   = oryxseo_paged_url( (string) get_post_type_archive_link( $type ), $paged );
		$c['og_type']     = 'website';
		$c['image']       = oryxseo_default_image();
	} elseif ( is_archive() ) {
		$c['kind']      = 'archive';
		$c['title']     = oryxseo_replace_vars( oryxseo_template( 'archive' ), array( 'request' => true ) );
		$c['index']     = ! oryxseo_template( 'archive', 'noindex' );
		$c['canonical'] = oryxseo_paged_url( get_pagenum_link( 1, false ), $paged );
		$c['image']     = oryxseo_default_image();
	}
	if ( '' === $c['og_title'] ) {
		$c['og_title'] = $c['title'];
	}
	if ( '' === $c['og_desc'] ) {
		$c['og_desc'] = $c['description'];
	}
	/**
	 * Filters the values that the page head prints for the current request.
	 *
	 * @param array $c kind, object, title, description, index, follow, adv, canonical, og_type, og_title, og_desc,
	 *                 image, tw_title, tw_desc, tw_image.
	 */
	$GLOBALS['oryxseo_current'] = (array) apply_filters( 'oryxseo_current', $c );
	return $GLOBALS['oryxseo_current'];
}
