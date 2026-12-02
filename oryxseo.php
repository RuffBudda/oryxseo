<?php
/**
 * Plugin Name:       OryxSEO
 * Plugin URI:        https://github.com/RuffBudda/oryxseo
 * Description:       SEO for WordPress: editor panel with SEO and readability analysis, titles, meta descriptions, schema, social cards, XML sitemaps, redirects, IndexNow, internal links and a read-only data API. No AI.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Oryx Doors & Windows
 * Author URI:        https://oryxdoors.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       oryxseo
 * Domain Path:       /languages
 *
 * @package OryxSEO
 *
 * OryxSEO
 * Copyright (C) 2026 Oryx Doors & Windows (Oryx Door Systems LLC), https://oryxdoors.com
 *
 * This program is free software: you can redistribute it and/or modify it under the terms of the GNU General
 * Public License as published by the Free Software Foundation, either version 3 of the License, or (at your
 * option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the
 * implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 *
 * You should have received a copy of the GNU General Public License along with this program. If not, see
 * <https://www.gnu.org/licenses/>.
 */

defined( 'ABSPATH' ) || exit;

define( 'ORYXSEO_VERSION', '1.1.0' );
define( 'ORYXSEO_FILE', __FILE__ );
define( 'ORYXSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'ORYXSEO_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'capabilities', 'install', 'data', 'head', 'schema', 'sitemaps', 'breadcrumbs', 'redirects', 'indexnow', 'links', 'editor', 'classic', 'admin', 'dashboard', 'settings', 'redirects-admin', 'api-keys', 'api-data', 'api-keys-admin', 'import-yoast', 'migrate-legacy', 'compat', 'cli' ) as $oryxseo_part ) {
	require_once ORYXSEO_DIR . 'includes/' . $oryxseo_part . '.php';
}
unset( $oryxseo_part );

register_activation_hook( __FILE__, 'oryxseo_activate' );
register_deactivation_hook( __FILE__, 'oryxseo_deactivate' );
