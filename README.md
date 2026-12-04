# OryxSEO

OryxSEO is an SEO plugin for WordPress. It has an SEO panel in the editor, an SEO and readability analysis, the head tags, a schema graph, XML sitemaps, a redirect manager, IndexNow, an internal link index and a read-only data API. It uses no AI: the analysis runs in the browser with fixed, published rules.

It was first made for the website of [Oryx Doors & Windows](https://oryxdoors.com), but nothing in it is tied to that site: it works on any WordPress site, with any theme and any content type. It also imports the data of Yoast SEO.

![The SEO panel in the block editor](.wordpress-org/screenshot-1.png)

## Features

- **SEO panel** in the block editor (sidebar) and in the classic editor (a box under the content): focus keyphrase, synonyms, related keyphrases, search result preview, SEO analysis, readability analysis, cornerstone content, social appearance, advanced robots settings, internal linking suggestions.
- **Head tags**: SEO title and meta description from the item or from a template, robots, canonical URL, Open Graph, X (Twitter) cards, verification codes.
- **Schema**: a JSON-LD graph with WebSite, WebPage, BreadcrumbList, Article and Person. Organization or LocalBusiness only when you fill in the settings.
- **XML sitemaps** at `/sitemap.xml`, with images. Items with noindex stay out.
- **Redirects**: 301, 302, 307, 410, 451, regex, CSV import and export, loop and chain checks, a 404 log, automatic redirects on slug changes.
- **IndexNow** (off by default).
- **Link index**: orphaned content and items that only listings or menus link to.
- **SEO dashboard** and **bulk editor**.
- **Breadcrumbs**: block, shortcode and PHP function.
- **Import** from Yoast SEO and from the oryx-core module.
- **WP-CLI**: `wp oryxseo status | import-yoast | migrate-legacy | reindex | analyse | cleanup`.
- **Data API** (off by default): a read-only REST API with API keys, scopes, rate limits and an OpenAPI 3.1 file, for a dashboard or a reporting tool.

| Dashboard | Redirects | Settings |
|---|---|---|
| ![SEO dashboard](.wordpress-org/screenshot-2.png) | ![Redirects](.wordpress-org/screenshot-3.png) | ![Settings](.wordpress-org/screenshot-4.png) |

## Requirements

- WordPress 6.5 or later.
- PHP 7.4 or later.
- Single site or multisite (activate on each site, or network-activate).

## Install

1. Download `oryxseo-<version>.zip` from the releases of this repository, or build it with `bin/build-zip.sh`.
2. In wp-admin, go to **Plugins → Add New Plugin → Upload Plugin**. Select the zip file and install it.
3. Activate the plugin.

OryxSEO needs no Composer and no build step. The JavaScript is plain browser code.

## Quick start

1. Go to **SEO → Settings → General**. Select the content types and the title separator. Check the title templates.
2. If you used Yoast SEO, go to **SEO → Settings → Tools** and select **Import from Yoast SEO**. Then deactivate Yoast SEO.
3. Optional: fill in the organisation in **SEO → Settings → Social and schema**.
4. Open an item in the editor. Select the "SEO" icon (a line chart) at the top right. Type a focus keyphrase.
5. Go to **SEO → Dashboard**. Select **Analyse all content** and **Rebuild the link index**.

## Data API

A dashboard or a reporting tool can read the SEO data of the site: the dashboard figures, the SEO fields of each item and term, orphaned content, the sitemaps, the redirects, the 404 log and the settings that are not secret. The API can only read. It is off by default.

1. Go to **SEO → API keys**. Turn on the data API.
2. Make a key with the scopes that the service needs. Copy the key: OryxSEO shows it one time.
3. Send the key in a header:

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/seo/summary \
  -H "Authorization: Bearer $ORYXSEO_KEY"
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/items?band=bad&per_page=100" \
  -H "Authorization: Bearer $ORYXSEO_KEY"
```

[docs/api.md](docs/api.md) has the routes, the objects, the limits, the errors and client examples. [docs/openapi.json](docs/openapi.json) is the OpenAPI 3.1 file.

![The API keys screen](docs/img/api-keys.png)

## How scoring works

Each check gives points: 8 or 9 is good (green), 5 to 7 is OK (orange), 4 or less needs improvement (red). The SEO score is the sum of the points as a percentage of 9 points for each check. The readability score comes from penalty points: each red result gives 3, each orange result 2. The checks follow the same published rules as the analysis of Yoast SEO (free version, English). [docs/scoring.md](docs/scoring.md) lists each check with its limits.

## Import from Yoast SEO

The import copies the post fields, the term fields and the settings. It never changes the Yoast SEO data. You can run it again: it copies only what changed. Before the import, OryxSEO reads the Yoast SEO value of each field that has no OryxSEO value. See [docs/migration.md](docs/migration.md).

OryxSEO is not affiliated with or endorsed by Yoast or Newfold Digital.

## Hooks overview

| Hook | Type | Use |
|---|---|---|
| `oryxseo_capability` | filter | Map an area (edit, advanced, redirects, settings) to another capability |
| `oryxseo_post_types`, `oryxseo_taxonomies` | filter | The content with SEO fields |
| `oryxseo_current`, `oryxseo_meta_tags` | filter | The values and tags of the page head |
| `oryxseo_schema_graph` | filter | The JSON-LD graph |
| `oryxseo_breadcrumbs` | filter | The breadcrumbs |
| `oryxseo_variables` | filter | Add or change title variables |
| `oryxseo_head_enabled` | filter | Turn the head output off |
| `oryxseo_redirect_saved`, `oryxseo_settings_saved` | action | Activity logs and alerts |
| `oryxseo_api_key_created`, `oryxseo_api_key_changed`, `oryxseo_api_key_revoked`, `oryxseo_api_key_deleted` | action | Log the changes of the API keys |
| `oryxseo_api_key_new_address`, `oryxseo_api_auth_failed_burst` | action | Alerts: a key used from a new address, many failed logins |
| `oryxseo_api_client_ip`, `oryxseo_api_rate_limits` | filter | The client address behind a proxy; the rate limits of a key |

[docs/developer.md](docs/developer.md) lists each hook with its arguments and an example, and the REST routes, the CLI commands and the data model.

## Development

1. Install Docker and Node.js 18 or later.
2. Start the test site: `cd .dev && docker compose up -d`. It listens on `http://localhost:8494` only.
3. Install WordPress: see [CONTRIBUTING.md](CONTRIBUTING.md).
4. Stop and delete it after the work: `cd .dev && docker compose down -v`.

## Tests

- Unit tests of the analysis: `node --test tests/unit/`
- All checks (lint, unit, WP-CLI integration tests, HTTP checks of the site and of the data API, activation and uninstall): `tests/integration/run.sh` while the test site runs.
- Plugin Check on the release zip: `bin/plugin-check.sh`

## Documentation

- [User guide](docs/user-guide.md)
- [Scoring](docs/scoring.md)
- [Data API](docs/api.md) and its [OpenAPI file](docs/openapi.json)
- [Developer reference](docs/developer.md)
- [Migration](docs/migration.md)
- [Release procedure](docs/release.md)

## Licence

GPL-3.0-or-later. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

## Credits

OryxSEO was built by and for [Oryx Doors & Windows](https://oryxdoors.com) (Oryx Door Systems LLC) and released as open source. Developer: Abubakr Sajith ([abubakrsajith.com](https://abubakrsajith.com), GitHub [@RuffBudda](https://github.com/RuffBudda)). The feedback texts and some word lists of the analysis come from the `yoastseo` package (GPL-3.0); see [NOTICE](NOTICE). Keep the copyright notices when you copy or change the code.
