# Migration to OryxSEO

## 1 From Yoast SEO

### 1.1 What the import copies

| Yoast SEO | OryxSEO |
|---|---|
| Post meta `_yoast_wpseo_title`, `_metadesc`, `_focuskw`, `_canonical`, `_bctitle` | `oryxseo_title`, `oryxseo_description`, `oryxseo_focuskw`, `oryxseo_canonical`, `oryxseo_bctitle` |
| `_yoast_wpseo_meta-robots-noindex` (1 / 2), `-nofollow`, `-adv` | `oryxseo_noindex` (`noindex` / `index`), `oryxseo_nofollow`, `oryxseo_robots_adv` |
| `_yoast_wpseo_opengraph-*`, `_twitter-*` | `oryxseo_og_*`, `oryxseo_tw_*` |
| `_yoast_wpseo_is_cornerstone`, `_linkdex`, `_content_score` | `oryxseo_cornerstone`, `oryxseo_score`, `oryxseo_readability` |
| `_yoast_wpseo_keywordsynonyms`, `_focuskeywords` (Premium) | `oryxseo_synonyms`, `oryxseo_related` |
| Option `wpseo_taxonomy_meta` | Term meta `oryxseo_*` |
| Option `wpseo_titles`: separator, title and description templates, noindex per type, article type, breadcrumbs, organisation | `oryxseo_settings` |
| Option `wpseo_social`: Open Graph, X, Facebook page, profiles, default image | `oryxseo_settings` |
| Option `wpseo`: verification codes, XML sitemap on or off | `oryxseo_settings` |

The title variables of Yoast SEO use the same `%%name%%` syntax. OryxSEO removes a variable that it does not know (for example `%%primary_category%%`).

### 1.2 Rules of the import

- The import never changes or deletes Yoast SEO data.
- It copies a value only when the OryxSEO field is empty. A different OryxSEO value stays; the report counts it as a conflict. With "overwrite", the Yoast SEO value replaces it.
- It copies a setting only while the setting has its default value (or with "overwrite").
- You can run it again. A second run copies nothing new.
- Before the import, OryxSEO already reads the Yoast SEO value of each field that has no OryxSEO value ("lazy read").

### 1.3 Procedure

1. Make a backup of the database.
2. Activate OryxSEO. While Yoast SEO is active, both plugins print head tags: the OryxSEO screens show a notice.
3. Go to **SEO → Settings → Tools**. Keep "Test run" selected and select **Import from Yoast SEO**. Read the counts.
4. Clear "Test run" and select **Import from Yoast SEO** again.
5. Deactivate Yoast SEO.
6. Examine the site: some pages (title, description, canonical, robots, Open Graph, schema), `/sitemap.xml` and `/robots.txt`.
7. In Google Search Console and Bing Webmaster Tools, submit `/sitemap.xml`.
8. After some days without problems, delete Yoast SEO. Its post meta stays in the database.

WP-CLI: `wp oryxseo import-yoast --dry-run`, then `wp oryxseo import-yoast`, then `wp plugin deactivate wordpress-seo`.

### 1.4 Differences

- OryxSEO adds no Product, FAQ or HowTo nodes. Use the filter `oryxseo_schema_graph` to add them.
- OryxSEO has no author sitemap and no news or video sitemap.
- The sitemap file names are the same as in Yoast SEO (`/post-sitemap.xml`), so the addresses in Search Console stay valid. `/sitemap_index.xml` redirects to `/sitemap.xml`.

## 2 From the oryx-core module

OryxSEO was made from the SEO module of the `oryx-core` must-use plugin. That module kept its data under the prefix `oryx_seo_` (post meta, term meta and options). The migration copies the data to the OryxSEO keys.

### 2.1 What the migration copies

| oryx-core module | OryxSEO |
|---|---|
| Post meta and term meta `oryx_seo_<field>` (title, description, focuskw, …, score, readability, score_version) | `oryxseo_<field>` |
| Computed post meta `_oryx_seo_links`, `_oryx_seo_words`, `_oryx_seo_noindex_ok` | `_oryxseo_links`, `_oryxseo_words`, `_oryxseo_noindex_ok` |
| Option `oryx_seo_settings` | `oryxseo_settings` (only when OryxSEO has no settings yet; content types that do not exist are dropped) |
| Options `oryx_seo_redirects`, `_redirect_hits`, `_404_log`, `_indexnow_key`, `_indexnow_log`, `_links_built`, `_links_site` | `oryxseo_*` with the same suffix. The redirect lookup tables are made again |

### 2.2 Rules

- A value that already exists under the OryxSEO key stays.
- The old data stays as it is.
- You can run it again. A second run copies nothing.

### 2.3 Procedure

1. Make a backup of the database.
2. Install and activate OryxSEO.
3. Run `wp oryxseo migrate-legacy --dry-run`, then `wp oryxseo migrate-legacy`. Or: **SEO → Settings → Tools → Import from the oryx-core module** (the section shows only when old data exists).
4. Remove the SEO files from oryx-core (or stop loading them), so that the head tags are not printed twice.
5. Examine the site as in section 1.3, step 6.
6. The old capabilities of the module do not apply to OryxSEO. Check the roles: activation gave `oryxseo_edit`, `oryxseo_advanced`, `oryxseo_redirects` and `oryxseo_settings` to the default roles. Map other roles with the filter `oryxseo_capability`.
7. After a check, delete the old keys:

```sql
DELETE FROM wp_postmeta WHERE meta_key LIKE 'oryx\_seo\_%' OR meta_key LIKE '\_oryx\_seo\_%';
DELETE FROM wp_termmeta WHERE meta_key LIKE 'oryx\_seo\_%';
DELETE FROM wp_options WHERE option_name LIKE 'oryx\_seo\_%';
```

### 2.4 Differences from the module

- The site-specific parts are not in OryxSEO: the business data of the schema now comes from **SEO → Settings → Social and schema**, and site-specific post types, listing pages and legacy URL redirects are gone.
- The Search Console figures of the module are not in OryxSEO 1.0.0. The action `oryxseo_dashboard_after_summary` is the place for such a section.
- The activity log and the alerts of the module are now action hooks (`oryxseo_settings_saved`, `oryxseo_redirect_saved` and others; see [developer.md](developer.md)).
- IndexNow is off by default.
