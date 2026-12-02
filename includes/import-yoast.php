<?php
/**
 * Import from Yoast SEO: copy the Yoast SEO values of posts, terms and settings into OryxSEO.
 *
 * - Never deletes or changes a Yoast SEO value.
 * - Idempotent: a second run copies nothing new.
 * - A field that already has a different OryxSEO value is kept and counted as a conflict, unless `overwrite` is set
 *   (then the Yoast SEO value replaces it).
 * - A setting is copied only while it still has its default value, or with `overwrite`.
 * Runs from SEO → Settings → Tools and with `wp oryxseo import-yoast`.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

/** Yoast SEO separator names → OryxSEO separators. */
const ORYXSEO_YOAST_SEPARATORS = array(
	'sc-dash'   => '-',
	'sc-ndash'  => '–',
	'sc-mdash'  => '—',
	'sc-colon'  => ':',
	'sc-middot' => '·',
	'sc-bull'   => '•',
	'sc-star'   => '*',
	'sc-smstar' => '*',
	'sc-pipe'   => '|',
	'sc-tilde'  => '~',
	'sc-laquo'  => '«',
	'sc-raquo'  => '»',
	'sc-lt'     => '«',
	'sc-gt'     => '»',
);

/**
 * Import the Yoast SEO data.
 *
 * @param array $args overwrite (bool), dry_run (bool).
 * @return array Report: posts, terms (copied, same, conflicts, replaced), settings (copied, same or would be copied),
 *               conflicts (list of "post 12: field").
 */
function oryxseo_import_yoast( array $args = array() ) {
	$overwrite = ! empty( $args['overwrite'] );
	$dry       = ! empty( $args['dry_run'] );
	$zero      = array(
		'copied'    => 0,
		'same'      => 0,
		'conflicts' => 0,
		'replaced'  => 0,
	);
	$report    = array(
		'posts'     => $zero,
		'terms'     => $zero,
		'settings'  => '',
		'conflicts' => array(),
	);

	// Posts: the IDs of the content types, then each field.
	$types = oryxseo_post_types();
	$keys  = oryxseo_yoast_post_keys();
	if ( $types ) {
		$ids = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( array_chunk( array_map( 'intval', $ids ), 200 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );
			foreach ( $chunk as $id ) {
				foreach ( $keys as $ours => $yoast_key ) {
					$extra = 'oryxseo_related' === $ours ? get_post_meta( $id, '_yoast_wpseo_keywordsynonyms', true ) : '';
					$value = oryxseo_from_yoast( $ours, get_post_meta( $id, $yoast_key, true ), $extra );
					if ( null !== $value ) {
						oryxseo_import_value( 'post', $id, $ours, $value, $overwrite, $dry, $report['posts'], $report['conflicts'] );
					}
				}
			}
		}
	}

	// Terms: option wpseo_taxonomy_meta[taxonomy][term_id].
	$tax_meta = get_option( 'wpseo_taxonomy_meta', array() );
	foreach ( is_array( $tax_meta ) ? $tax_meta : array() as $taxonomy => $terms ) {
		if ( ! in_array( $taxonomy, oryxseo_taxonomies(), true ) || ! is_array( $terms ) ) {
			continue;
		}
		foreach ( $terms as $term_id => $values ) {
			$term = get_term( (int) $term_id, $taxonomy );
			if ( ! $term instanceof WP_Term || ! is_array( $values ) ) {
				continue;
			}
			foreach ( array_keys( oryxseo_yoast_term_keys() ) as $ours ) {
				$value = oryxseo_yoast_term_value( $term, $ours );
				if ( null !== $value ) {
					oryxseo_import_value( 'term', $term->term_id, $ours, $value, $overwrite, $dry, $report['terms'], $report['conflicts'] );
				}
			}
		}
	}

	// Settings: a Yoast SEO value fills a setting that still has its default value (or each setting with overwrite).
	$current  = oryxseo_settings();
	$defaults = oryxseo_default_settings();
	$yoast    = oryxseo_sanitize_settings( oryxseo_settings_from_yoast( $current ) );
	$merged   = $overwrite ? $yoast : oryxseo_fill_defaults( $current, $defaults, $yoast );
	if ( $merged == $current ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- compare the values, not the key order.
		$report['settings'] = 'same';
	} else {
		if ( ! $dry ) {
			oryxseo_save_settings( $merged );
		}
		$report['settings'] = $dry ? 'would' : 'copied';
	}

	if ( ! $dry ) {
		update_option(
			'oryxseo_yoast_imported',
			array(
				'time'   => time(),
				'report' => array_diff_key( $report, array( 'conflicts' => 1 ) ),
			),
			false
		);
		oryxseo_flush_caches();
		/**
		 * Fires after an import from Yoast SEO (not after a test run).
		 *
		 * @param array $report The report.
		 */
		do_action( 'oryxseo_yoast_imported', $report );
	}
	$report['conflicts'] = array_slice( $report['conflicts'], 0, 200 );
	return $report;
}

/**
 * Messages of an import report for the settings screen.
 *
 * @param array $report The report.
 * @param array $msg    The messages; this function adds to them.
 */
function oryxseo_import_report_messages( array $report, array &$msg ) {
	foreach ( array(
		'posts' => __( 'Content', 'oryxseo' ),
		'terms' => __( 'Terms', 'oryxseo' ),
	) as $k => $label ) {
		$r     = $report[ $k ];
		/* translators: 1: Content or Terms, 2: number copied, 3: number already the same, 4: number replaced, 5: number of conflicts. */
		$msg[] = array( 'info', sprintf( __( '%1$s: %2$d copied, %3$d already the same, %4$d replaced, %5$d conflicts (the OryxSEO value was kept).', 'oryxseo' ), $label, $r['copied'], $r['same'], $r['replaced'], $r['conflicts'] ) );
	}
	$texts = array(
		'same'   => __( 'Settings: already the same.', 'oryxseo' ),
		'would'  => __( 'Settings: would be copied.', 'oryxseo' ),
		'copied' => __( 'Settings: copied.', 'oryxseo' ),
	);
	$msg[] = array( 'info', $texts[ $report['settings'] ] ?? '' );
}

/**
 * Copy one value. The existing OryxSEO value wins (conflict) unless $overwrite.
 *
 * @param string $type      post or term.
 * @param int    $id        Object ID.
 * @param string $key       Meta key.
 * @param mixed  $value     Value.
 * @param bool   $overwrite Replace different values.
 * @param bool   $dry       Count only.
 * @param array  $count     Counters (changed by reference).
 * @param array  $conflicts Conflicts (changed by reference).
 */
function oryxseo_import_value( $type, $id, $key, $value, $overwrite, $dry, array &$count, array &$conflicts ) {
	if ( metadata_exists( $type, $id, $key ) ) {
		$current = get_metadata( $type, $id, $key, true );
		if ( (string) $current === (string) $value || ( is_bool( $value ) && (bool) $current === $value ) ) {
			++$count['same'];
			return;
		}
		if ( ! $overwrite ) {
			++$count['conflicts'];
			$conflicts[] = "{$type} {$id}: {$key}";
			return;
		}
		++$count['replaced'];
	} else {
		++$count['copied'];
	}
	if ( ! $dry ) {
		update_metadata( $type, $id, $key, is_bool( $value ) ? (int) $value : $value );
	}
}

/**
 * $current with each value that still has its default value replaced by the Yoast SEO value.
 *
 * @param array $current  Current settings.
 * @param array $defaults Default settings.
 * @param array $yoast    Settings from Yoast SEO.
 * @return array
 */
function oryxseo_fill_defaults( array $current, array $defaults, array $yoast ) {
	foreach ( $defaults as $key => $default ) {
		if ( is_array( $default ) && $default && ! array_is_list( $default ) ) {
			$current[ $key ] = oryxseo_fill_defaults( (array) ( $current[ $key ] ?? array() ), $default, (array) ( $yoast[ $key ] ?? array() ) );
		} elseif ( ( $current[ $key ] ?? null ) === $default && array_key_exists( $key, $yoast ) ) {
			$current[ $key ] = $yoast[ $key ];
		}
	}
	return $current;
}

/**
 * Settings filled from the Yoast SEO options (wpseo, wpseo_titles, wpseo_social), on top of $base.
 *
 * @param array|null $base The settings to start from (default: the current settings).
 * @return array
 */
function oryxseo_settings_from_yoast( $base = null ) {
	$t   = (array) get_option( 'wpseo_titles', array() );
	$soc = (array) get_option( 'wpseo_social', array() );
	$m   = (array) get_option( 'wpseo', array() );
	$s   = is_array( $base ) ? $base : oryxseo_settings();

	$s['separator'] = ORYXSEO_YOAST_SEPARATORS[ $t['separator'] ?? '' ] ?? $s['separator'];
	$special        = array(
		'home'    => 'home-wpseo',
		'search'  => 'search-wpseo',
		'404'     => '404-wpseo',
		'archive' => 'archive-wpseo',
		'author'  => 'author-wpseo',
	);
	foreach ( array_keys( $s['titles'] ) as $key ) {
		$key  = (string) $key; // PHP turns the key '404' into an integer.
		$ykey = $special[ $key ] ?? $key;
		if ( 'ptarchive' === $key ) {
			$ykey = 'ptarchive-post';
		}
		if ( isset( $t[ 'title-' . $ykey ] ) && '' !== trim( (string) $t[ 'title-' . $ykey ] ) ) {
			$s['titles'][ $key ]['title'] = (string) $t[ 'title-' . $ykey ];
		}
		if ( isset( $t[ 'metadesc-' . $ykey ] ) ) {
			$s['titles'][ $key ]['desc'] = (string) $t[ 'metadesc-' . $ykey ];
		}
		if ( isset( $t[ 'noindex-' . $ykey ] ) && ! in_array( $key, array( 'search', '404' ), true ) ) {
			$s['titles'][ $key ]['noindex'] = (bool) $t[ 'noindex-' . $ykey ];
		}
		if ( post_type_exists( $key ) && isset( $t[ 'schema-article-type-' . $key ] ) ) {
			$article                       = (string) $t[ 'schema-article-type-' . $key ];
			$s['titles'][ $key ]['schema'] = in_array( $article, ORYXSEO_ARTICLE_TYPES, true ) ? $article : '';
		}
	}
	if ( ! empty( $t['breadcrumbs-home'] ) ) {
		$s['breadcrumbs']['home'] = (string) $t['breadcrumbs-home'];
	}
	if ( ! empty( $t['breadcrumbs-sep'] ) ) {
		$s['breadcrumbs']['sep'] = html_entity_decode( (string) $t['breadcrumbs-sep'], ENT_QUOTES, 'UTF-8' );
	}
	if ( 'company' === ( $t['company_or_person'] ?? '' ) && '' !== trim( (string) ( $t['company_name'] ?? '' ) ) ) {
		$s['org']['type'] = 'Organization';
	}
	$s['org']['name']              = (string) ( $t['company_name'] ?? '' );
	$s['org']['alternate']         = (string) ( $t['company_alternate_name'] ?? '' );
	$s['org']['website_alternate'] = (string) ( $t['alternate_website_name'] ?? '' );
	$s['org']['logo_id']           = (int) ( $t['company_logo_id'] ?? 0 );
	$s['org']['logo']              = (string) ( $t['company_logo'] ?? '' );
	if ( isset( $t['disable-attachment'] ) ) {
		$s['attachments'] = empty( $t['disable-attachment'] ) ? 'off' : 'file';
	}

	$s['social']['opengraph']    = ! isset( $soc['opengraph'] ) || (bool) $soc['opengraph'];
	$s['social']['twitter']      = ! isset( $soc['twitter'] ) || (bool) $soc['twitter'];
	$s['social']['facebook']     = (string) ( $soc['facebook_site'] ?? '' );
	$s['social']['twitter_site'] = (string) ( $soc['twitter_site'] ?? '' );
	$s['social']['image_id']     = (int) ( $soc['og_default_image_id'] ?? 0 );
	$s['social']['image']        = (string) ( $soc['og_default_image'] ?? '' );
	$profiles                    = array_merge( (array) ( $soc['other_social_urls'] ?? array() ), array_filter( array( $soc['instagram_url'] ?? '', $soc['linkedin_url'] ?? '', $soc['youtube_url'] ?? '', $soc['pinterest_url'] ?? '', $soc['wikipedia_url'] ?? '' ) ) );
	$s['social']['profiles']     = array_values( array_unique( array_filter( array_map( 'strval', $profiles ) ) ) );

	$s['verify']['google'] = (string) ( $m['googleverify'] ?? '' );
	$s['verify']['bing']   = (string) ( $m['msverify'] ?? '' );
	if ( isset( $m['enable_xml_sitemap'] ) ) {
		$s['sitemap']['enabled'] = (bool) $m['enable_xml_sitemap'];
	}
	return $s;
}
