# OryxSEO developer reference

All functions, constants, hooks, options, meta keys, REST routes, script handles, CSS classes, cron hooks, capabilities and CLI commands use the prefix `oryxseo` (`ORYXSEO_` for constants). The code is in `includes/`; each file starts with a comment that says what it does.

## 1 Actions

### `oryxseo_settings_saved`

Fires after the settings were saved.

```php
do_action( 'oryxseo_settings_saved', array $settings );
```

```php
add_action( 'oryxseo_settings_saved', function ( $settings ) {
	my_activity_log( 'SEO settings changed', get_current_user_id() );
} );
```

### `oryxseo_settings_action`

Fires after each action on the settings page: `save`, `yoast`, `legacy`, `import_json` or `bulk`.

```php
do_action( 'oryxseo_settings_action', string $what, string $tab );
```

### `oryxseo_redirect_saved`

Fires after a redirect was added or changed (by a person, an import or an automatic redirect).

```php
do_action( 'oryxseo_redirect_saved', array $record, array $warnings );
```

`$record`: `id`, `source`, `regex`, `dest`, `code`, `query`, `note`, `status` (`active`, `off`, `suggested`), `auto` (`slug`, `trash`, `import` or empty), `post`, `created`, `modified` (since 1.1.0).

```php
add_action( 'oryxseo_redirect_saved', function ( $record ) {
	if ( 'slug' === $record['auto'] ) {
		my_alert( 'Automatic redirect: ' . $record['source'] . ' → ' . $record['dest'] );
	}
} );
```

### `oryxseo_redirects_deleted`

```php
do_action( 'oryxseo_redirects_deleted', int[] $ids );
```

### `oryxseo_yoast_imported`, `oryxseo_legacy_migrated`

Fire after an import (not after a test run).

```php
do_action( 'oryxseo_yoast_imported', array $report );
do_action( 'oryxseo_legacy_migrated', array $report );
```

### `oryxseo_link_index_error`

Fires when the full rebuild of the link index cannot render a page. The rebuild continues.

```php
do_action( 'oryxseo_link_index_error', string $label, Throwable $error );
```

```php
add_action( 'oryxseo_link_index_error', function ( $label, $error ) {
	error_log( "OryxSEO link index: {$label}: " . $error->getMessage() );
}, 10, 2 );
```

### Actions of the data API

These actions let a site send the events of the data API to its activity log or its alerts. The arguments never contain a key, a secret, a hash or a full client address.

`$key` is the public record of a key: `id` (8 hex characters), `name`, `scopes`, `created`, `created_by` (user ID), `expires` (Unix time, 0 = never), `allowed_addresses`, `last_used`, `requests`, `revoked` (Unix time, 0 = active), `rolled` (Unix time of the last roll, 0 = never).

| Action | Arguments | Fires |
|---|---|---|
| `oryxseo_api_key_created` | `array $key, int $user_id` | After a key was made |
| `oryxseo_api_key_changed` | `array $key, int $user_id, string $change` | After a key was edited (`$change` = `edited`) or got a new secret (`rolled`) |
| `oryxseo_api_key_revoked` | `array $key, int $user_id` | After a key was revoked |
| `oryxseo_api_key_deleted` | `array $key, int $user_id` | After a key was deleted |
| `oryxseo_api_key_new_address` | `array $key, string $address, string $address_hash` | On the first request of a key from an address that the key did not use before. `$address` is shortened (IPv4 /24, IPv6 /48); `$address_hash` is a keyed hash of the full address (16 hex characters) |
| `oryxseo_api_auth_failed_burst` | `string $address, int $failures, int $window` | When an address reaches 20 failed authentications in 10 minutes. The address is blocked for 10 minutes. `$address` is shortened |

```php
add_action( 'oryxseo_api_key_created', function ( $key, $user_id ) {
	my_activity_log( 'API key made: ' . $key['name'] . ' (' . implode( ', ', $key['scopes'] ) . ')', $user_id );
}, 10, 2 );

add_action( 'oryxseo_api_key_new_address', function ( $key, $address ) {
	my_alert( 'API key "' . $key['name'] . '" was used from a new address: ' . $address );
}, 10, 2 );
```

### `oryxseo_dashboard_after_summary`

Fires on the SEO dashboard after the summary. Use it to add a section, for example search performance data from your own service.

```php
add_action( 'oryxseo_dashboard_after_summary', function () {
	echo '<section class="oryxseo-section"><h2>' . esc_html__( 'Search performance', 'my-plugin' ) . '</h2>…</section>';
} );
```

## 2 Filters

| Filter | Arguments | Default and use |
|---|---|---|
| `oryxseo_capability` | `string $cap, string $area` | The capability of an area: `edit` → `oryxseo_edit`, `advanced` → `oryxseo_advanced`, `redirects` → `oryxseo_redirects`, `settings` → `oryxseo_settings` |
| `oryxseo_default_role_caps` | `array $roles` | The areas that activation gives to each role |
| `oryxseo_post_types` | `string[] $types` | The post types with SEO fields (public types minus the excluded ones) |
| `oryxseo_taxonomies` | `string[] $tax` | The taxonomies with SEO fields |
| `oryxseo_head_enabled` | `bool $enabled` | `true`. Return `false` to print no SEO head tags |
| `oryxseo_current` | `array $c` | The values that the head prints for the request |
| `oryxseo_meta_tags` | `array $tags, array $c` | The meta tags: a list of `[attribute, name, content]` |
| `oryxseo_schema_graph` | `array $graph, array $c` | The JSON-LD nodes |
| `oryxseo_breadcrumbs` | `array $crumbs` | A list of `[name, url]`; the last one is the current page |
| `oryxseo_variables` | `array $vars, array $ctx` | The values of the title variables; add a key to add a variable |
| `oryxseo_post_noindex` | `bool $noindex, WP_Post $post` | Is the post kept out of search results |
| `oryxseo_noindex_reason` | `string $reason, WP_Post $post` | Why a noindex post is hidden on purpose ('' = a person must check it) |
| `oryxseo_sitemap_sources` | `array $sources` | Name => `post` or `term` |
| `oryxseo_sitemap_include_post` | `bool $in, WP_Post $post` | Is the post in the sitemap |
| `oryxseo_analysis_content` | `string $content, WP_Post $post` | The markup that the analysis reads |
| `oryxseo_indexnow_endpoint` | `string $url` | `https://api.indexnow.org/indexnow` |
| `oryxseo_other_seo_plugins` | `string[] $found` | The names of active SEO plugins for the notice |
| `oryxseo_api_client_ip` | `string $ip` | The client address of the data API. Default: `$_SERVER['REMOTE_ADDR']`. Forwarding headers are not read (see below) |
| `oryxseo_api_rate_limits` | `array $limits, array $key` | `array( 'minute' => 120, 'day' => 5000 )` for each key. `$key` is the public record |

Examples:

```php
// Let only administrators manage redirects.
add_filter( 'oryxseo_capability', function ( $cap, $area ) {
	return 'redirects' === $area ? 'manage_options' : $cap;
}, 10, 2 );

// Add a Product node for a product post type.
add_filter( 'oryxseo_schema_graph', function ( $graph, $c ) {
	if ( 'singular' === $c['kind'] && 'product' === $c['object']->post_type ) {
		$graph[] = array( '@type' => 'Product', 'name' => get_the_title( $c['object'] ) );
	}
	return $graph;
}, 10, 2 );

// Add the variable %%brand%%.
add_filter( 'oryxseo_variables', function ( $vars ) {
	$vars['brand'] = 'Example Brand';
	return $vars;
} );

// Data API behind a reverse proxy at 10.0.0.5 that sets X-Forwarded-For. Trust the header only from that proxy.
add_filter( 'oryxseo_api_client_ip', function ( $ip ) {
	if ( '10.0.0.5' === $ip && isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$list = array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) );
		$last = end( $list ); // The address that the proxy added.
		return filter_var( $last, FILTER_VALIDATE_IP ) ? $last : $ip;
	}
	return $ip;
} );

// More requests for one key.
add_filter( 'oryxseo_api_rate_limits', function ( $limits, $key ) {
	return 'Reporting dashboard' === $key['name'] ? array( 'minute' => 300, 'day' => 20000 ) : $limits;
}, 10, 2 );

// Keep a post type out of the sitemap.
add_filter( 'oryxseo_sitemap_sources', function ( $sources ) {
	unset( $sources['landing_page'] );
	return $sources;
} );
```

**Why the data API does not read forwarding headers.** Each client can send `X-Forwarded-For` or `X-Real-IP` with any value. If the plugin trusted them, a client could choose its address: the allowed addresses of a key and the block after failed logins would not work. Only the site knows which proxy it has. Configure the web server (Apache `mod_remoteip`, nginx `real_ip`) or use the filter `oryxseo_api_client_ip`, and trust the header only from your proxy.

## 3 Template functions

| Function | Returns |
|---|---|
| `oryxseo_breadcrumbs_html( array $args = array() )` | The breadcrumbs as `<nav>` HTML (`class` adds a CSS class). Also: block `oryxseo/breadcrumbs`, shortcode `[oryxseo_breadcrumbs]` |
| `oryxseo_breadcrumbs()` | The crumbs as a list of `[name, url]` |
| `oryxseo_current()` | The head values of the request |
| `oryxseo_get( $post_id, $key )` | One SEO field of a post (with the Yoast SEO lazy read) |
| `oryxseo_get_term( $term, $key )` | One SEO field of a term |
| `oryxseo_post_title( $post )`, `oryxseo_post_description( $post )` | The resolved SEO title and description |
| `oryxseo_setting( 'path.to.key' )` | One setting |

## 4 REST routes

### 4.1 The routes of the editor

Namespace `oryxseo/v1`. Logged-in users only. Each write route checks the capability and the post.

| Route | Use | Permission |
|---|---|---|
| `POST render` `{id, content}` | Render block markup for the analysis | `oryxseo_edit` and `edit_post` |
| `POST scores` `{id, seo, readability, version}` | Save the two scores (0-100) and the rules version | `oryxseo_edit` and `edit_post` |
| `GET keyphrase` `?keyphrase=&exclude_id=` | Other content with the same focus keyphrase | `oryxseo_edit` and `edit_posts` |
| `POST suggestions` `{id, words}` | Internal linking suggestions | `oryxseo_edit` and `edit_post` |
| `GET bulk` `?all=1` | The items for "Analyse all content" | `oryxseo_settings` |
| `GET bulk/<id>` | The analysis input of one item | `oryxseo_settings` and `edit_post` |

The SEO fields are also in the core REST API, in `meta` of each post (and term) of a type with SEO fields.

### 4.2 The data API

Namespace `oryxseo/data/v1`. Read-only, for other services. Only an API key gives access (no WordPress login). Off by default: while it is off, `rest_api_init` registers nothing in this namespace. [api.md](api.md) is the documentation for the clients.

| Route | Scope | Function |
|---|---|---|
| `GET /` | any valid key | `oryxseo_api_get_root()` |
| `GET /openapi.json` | any valid key | `oryxseo_api_get_openapi()` |
| `GET /seo/summary` | `seo:read` | `oryxseo_api_get_summary()`: the data of `oryxseo_dashboard_data()` |
| `GET /seo/items` | `seo:read` | `oryxseo_api_get_items()` |
| `GET /seo/items/{id}` | `seo:read` | `oryxseo_api_get_item()` |
| `GET /seo/terms` | `seo:read` | `oryxseo_api_get_terms()` |
| `GET /seo/links/orphans` | `seo:read` | `oryxseo_api_get_orphans()`: `oryxseo_orphans()`, `oryxseo_listing_only()` |
| `GET /seo/sitemaps` | `seo:read` | `oryxseo_api_get_sitemaps()` |
| `GET /redirects` | `redirects:read` | `oryxseo_api_get_redirects()` |
| `GET /not-found` | `redirects:read` | `oryxseo_api_get_not_found()` |
| `GET /settings` | `settings:read` | `oryxseo_api_get_settings()` |

**One registry.** `oryxseo_api_routes()` (in `includes/api-data.php`) has each route: the path in OpenAPI form, the scope, the summary, the description, the WordPress REST arguments, the callback, the list flag and the name of its answer schema. These use the registry:

- `oryxseo_api_register()` registers the routes. The root route takes the address of the namespace (filter `rest_endpoints`), so WordPress never shows the route list of the namespace.
- `oryxseo_api_openapi()` makes the OpenAPI 3.1 document: the parameters come from the arguments, the answers from `oryxseo_api_schemas()`. `oryxseo_api_openapi_json()` prints it with 2-space indentation and a new line at the end. The document has no site address, no date and no translated text, so it is the same on each site.
- `GET /` lists the routes that the calling key can use.
- `tests/integration/api-test.php` checks the scope of each route of the registry, and validates the answer of each route against its schema.

To add a route: add it to `oryxseo_api_routes()` with a scope, add its schema to `oryxseo_api_schemas()` (with an example), run `bin/openapi.sh`, and add the route to [api.md](api.md). A route without a known scope fails the tests.

**The request path.** `rest_pre_dispatch` (priority 5) runs `oryxseo_api_gate()` for each request in the namespace, also for unknown routes and OPTIONS: blocked address → HTTPS → key in the query → key → rate limit. It sets the current user to 0. The permission callback of each route checks only the scope (`oryxseo_api_permission()`). `oryxseo_api_finish()` converts errors to `{ "error": { "code", "message", "status" } }` and adds the headers (`rest_request_after_callbacks` and `rest_post_dispatch`). `rest_pre_serve_request` removes the CORS headers and prints `/openapi.json` byte for byte.

**Messages.** The API messages and the OpenAPI text are in English and not translated: clients need stable text, and the OpenAPI file must be the same on each site. The screen **SEO → API keys** is translated as usual.

## 5 WP-CLI

| Command | Function |
|---|---|
| `wp oryxseo status` | Version, content types, other SEO plugins, import state, redirects, sitemap, IndexNow |
| `wp oryxseo import-yoast [--overwrite] [--dry-run]` | Import the Yoast SEO data. Idempotent |
| `wp oryxseo migrate-legacy [--dry-run]` | Copy the data of the oryx-core module. Idempotent |
| `wp oryxseo reindex` | Rebuild the link index and show the orphaned items |
| `wp oryxseo analyse` | Count the items without scores. Exit code 2 when items wait |
| `wp oryxseo cleanup --yes` | Delete the options and the computed meta. The SEO fields stay |

## 6 Data model

OryxSEO has no custom database tables. It keeps its data in options and in post and term meta.

### 6.1 Post meta (also term meta, where marked)

| Key | Content | Term |
|---|---|---|
| `oryxseo_title`, `oryxseo_description` | SEO title and meta description (variables allowed) | yes |
| `oryxseo_focuskw` | Focus keyphrase | yes |
| `oryxseo_synonyms` | Synonyms, comma list | |
| `oryxseo_related` | JSON: up to 4 `{keyphrase, synonyms}` | |
| `oryxseo_cornerstone` | Boolean | |
| `oryxseo_canonical` | URL | yes |
| `oryxseo_noindex` | `''` (default of the type), `noindex` or `index` | yes |
| `oryxseo_nofollow` | Boolean | |
| `oryxseo_robots_adv` | Comma list of `noarchive`, `nosnippet`, `noimageindex` | |
| `oryxseo_bctitle` | Breadcrumbs title | yes |
| `oryxseo_og_title`, `oryxseo_og_description`, `oryxseo_og_image`, `oryxseo_og_image_id` | Facebook values | yes |
| `oryxseo_tw_title`, `oryxseo_tw_description`, `oryxseo_tw_image`, `oryxseo_tw_image_id` | X values | yes |
| `oryxseo_score`, `oryxseo_readability` | Scores 0 to 100. No row: not analysed | |
| `oryxseo_score_version` | The rules version of the scores | |
| `_oryxseo_modified` | Unix time of the last change of an `oryxseo_*` field or score (computed, since 1.1.0). The data API uses it for `modified_after` | yes |
| `_oryxseo_links` | Link index (computed). JSON: `out`, `dyn`, `int`, `ext`, `err` | |
| `_oryxseo_words` | Prominent words (computed) | |
| `_oryxseo_noindex_ok` | `[user id, time]`: a person confirmed the noindex | |

All `oryxseo_*` fields are registered with `show_in_rest`. To write a field, a user needs `edit_post` for the item and `oryxseo_edit`; the robots and canonical fields also need `oryxseo_advanced`.

**Yoast SEO lazy read.** When an OryxSEO field of a post was never saved, `oryxseo_get()` reads the Yoast SEO field (for example `_yoast_wpseo_metadesc`; terms: option `wpseo_taxonomy_meta`).

### 6.2 Options

| Option | Content | Autoload |
|---|---|---|
| `oryxseo_settings` | All settings | yes |
| `oryxseo_db_version` | Data version (upgrade routine) | no |
| `oryxseo_activated` | Time of the first activation | no |
| `oryxseo_redirects` | All redirect records | no |
| `oryxseo_redirects_map`, `oryxseo_redirects_regex` | The lookup tables of the active redirects | yes |
| `oryxseo_redirect_hits` | Hits and last hit of each redirect | no |
| `oryxseo_404_log` | Path => [hits, first, last], at most 200 | no |
| `oryxseo_indexnow_key` | The IndexNow key | yes |
| `oryxseo_indexnow_log`, `oryxseo_indexnow_queue` | The last 50 events and the queue | no |
| `oryxseo_sitemap_version` | Cache version of the sitemaps | yes |
| `oryxseo_links_built`, `oryxseo_links_site`, `oryxseo_links_stale` | The link index | no |
| `oryxseo_yoast_imported`, `oryxseo_legacy_migrated` | Time and report of the imports | no |
| `oryxseo_api_enabled` | `'1'` when the data API is on | yes |
| `oryxseo_api_secret` | The site key of the HMAC of the API keys (base64 of 32 random bytes, made on first use) | no |
| `oryxseo_api_keys` | Key id => record: `id`, `name`, `scopes`, `expires`, `ips`, `created`, `created_by`, `hash` (HMAC-SHA256 of the secret), `last_used`, `requests`, `revoked`, `rolled`, `seen` (keyed hashes of the last 50 addresses). Never the secret | no |
| `oryxseo_api_events` | The last 50 events of the data API: `[time, type, key id, key name, detail]`. No addresses, no secrets | no |

Transients: `oryxseo_sm_*` (sitemaps), `oryxseo_link_counts`, `oryxseo_flash_<user>`, `oryxseo_404_rate_*`, `oryxseo_api_rl_<key id>` (rate limit counters and the requests not yet added to the record), `oryxseo_api_fail_<hash>` (failed authentications of one address), `oryxseo_api_form_<token>` (stops a second key when a form is sent again). User meta: `oryxseo_notice_dismissed`. Cron event: `oryxseo_indexnow_send`.

The data API keeps everything in options and transients, as the rest of the plugin. It has no custom tables. Multisite: each site has its own options, so each site has its own keys, site key and events.

### 6.3 Capabilities

`oryxseo_edit`, `oryxseo_advanced`, `oryxseo_redirects`, `oryxseo_settings`. Activation gives them to roles (`oryxseo_default_role_caps`). A user with `manage_options` always has them. Uninstall removes them. **SEO → API keys** needs the area `settings`. The data API itself uses no capability: a key has scopes, not capabilities.

### 6.4 Uninstall

`uninstall.php` deletes the options (also the API keys, the site key and the events of the data API), transients (also the API counters), cron event, capabilities, computed post and term meta and user meta. With "Delete all data on uninstall" (SEO → Settings → Advanced), it also deletes all `oryxseo_*` post and term meta. On multisite it runs on each site. Deactivation deletes nothing.

## 7 Scripts and styles

| Handle | File | Where |
|---|---|---|
| `oryxseo-analysis` | `assets/js/analysis.js` | Editor, classic box, dashboard. Global `window.oryxseoAnalysis` |
| `oryxseo-editor` | `assets/js/editor.js` | Block editor |
| `oryxseo-classic` | `assets/js/classic.js` | Classic editor |
| `oryxseo-dashboard` | `assets/js/dashboard.js` | SEO dashboard (settings area) |
| `oryxseo-admin` | `assets/js/admin.js` | SEO screens (media picker; on SEO → API keys: the copy button and the questions before roll, revoke and delete) |
| `oryxseo-breadcrumbs-block` | `assets/js/breadcrumbs-block.js` | Block editor |
| `oryxseo-admin` (style) | `assets/css/admin.css` | Admin screens and editor |

The front end gets no OryxSEO script or style. The scripts have no build step; translations load with `wp_set_script_translations()`.
