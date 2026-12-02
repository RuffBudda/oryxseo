# Changelog

All notable changes to OryxSEO. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the versions follow [Semantic Versioning](https://semver.org/).

## [1.1.0] - 2026-12-02

### Added

- Read-only data API at `/wp-json/oryxseo/data/v1/` (namespace `oryxseo/data/v1`). Off by default; while it is off, the namespace is not registered. Routes: `/`, `/openapi.json`, `/seo/summary`, `/seo/items`, `/seo/items/{id}`, `/seo/terms`, `/seo/links/orphans`, `/seo/sitemaps`, `/redirects`, `/not-found`, `/settings`. See [docs/api.md](docs/api.md).
- API keys (SEO → API keys, capability `oryxseo_settings`): scopes `seo:read`, `redirects:read`, `settings:read`; optional expiry date and allowed addresses; edit, roll, revoke, delete; the last 50 events. Keys are stored as HMAC-SHA256 only.
- Rate limits (120 a minute, 5,000 a day, filter `oryxseo_api_rate_limits`) and a 10-minute block after 20 failed authentications from one address.
- Actions `oryxseo_api_key_created`, `oryxseo_api_key_changed`, `oryxseo_api_key_revoked`, `oryxseo_api_key_deleted`, `oryxseo_api_auth_failed_burst`, `oryxseo_api_key_new_address`. Filter `oryxseo_api_client_ip`.
- `docs/openapi.json`: the OpenAPI 3.1 document, generated from the route registry. `bin/openapi.sh` writes it.
- Post and term meta `_oryxseo_modified`: the time of the last change of an SEO field.

### Changed

- Each redirect record has `modified`. Data version 2: the upgrade sets it to the creation time for older records.

## [1.0.0] - 2026-12-02

### Added

- SEO panel in the block editor and a SEO box in the classic editor: focus keyphrase, synonyms, related keyphrases, search result preview, SEO and readability analysis, cornerstone content, social appearance, advanced robots fields, internal linking suggestions.
- Head tags: title, meta description, robots, canonical, Open Graph, X cards, verification codes.
- JSON-LD graph: WebSite, WebPage, BreadcrumbList, Article, Person; Organization or LocalBusiness from the settings.
- Title templates and variables for each content type, taxonomy and special page.
- XML sitemaps with images.
- Redirect manager with regex, CSV import and export, loop checks, a 404 log and automatic redirects.
- IndexNow (off by default).
- Link index with orphaned content.
- SEO dashboard, bulk editor, breadcrumbs block, shortcode and function.
- Import from Yoast SEO; migration from the oryx-core module.
- Capabilities `oryxseo_edit`, `oryxseo_advanced`, `oryxseo_redirects`, `oryxseo_settings`.
- WP-CLI commands.
