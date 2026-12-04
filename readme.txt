=== OryxSEO ===
Contributors: oryxdoors
Tags: seo, xml sitemap, schema, redirects, meta description
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

SEO for any WordPress site, no AI: SEO and readability analysis, meta titles and descriptions, schema, XML sitemaps, redirects and Yoast SEO import.

== Description ==

OryxSEO is a complete SEO plugin for any WordPress site: blogs, business sites, shops and portfolios. It uses no AI. The analysis runs in your browser with fixed, published rules.

OryxSEO was first made for the website of [Oryx Doors & Windows](https://oryxdoors.com). Nothing in it is tied to that site: it works with any theme and any content type, and it is free and open source under the GPL.

= The SEO panel in the editor =

* Focus keyphrase, synonyms and up to 4 related keyphrases.
* A search result preview for mobile and desktop, with the title width in pixels and the description length.
* SEO analysis and readability analysis with red, orange and green results, and a score for each.
* Cornerstone content: a stricter analysis for your most important items.
* Social appearance: title, description and image for Facebook, LinkedIn and X, with a preview card.
* Advanced: noindex, nofollow, noarchive, nosnippet, noimageindex, canonical URL and a breadcrumbs title.
* Internal linking suggestions and the number of links to the item.
* The panel works in the block editor (sidebar) and in the classic editor (a box under the content).

= The page head =

* SEO title and meta description, from the item or from a template for each content type (with variables such as %%title%% and %%sitename%%).
* Robots meta tag and canonical URL for each item and for each content type.
* Open Graph and X (Twitter) card tags.
* A JSON-LD schema graph: WebSite, WebPage, BreadcrumbList, Article and Person. Organization or LocalBusiness (with address and opening hours) when you fill in the settings. Without these settings, OryxSEO prints no organisation schema.
* Verification codes for Google Search Console and Bing Webmaster Tools.

= Site tools =

* XML sitemaps at /sitemap.xml, with images. Items with noindex are not in the sitemap.
* Redirect manager: 301, 302, 307, 410 and 451; regex redirects; CSV import and export; loop and chain checks; a 404 log that keeps only the path.
* Automatic 301 redirect when the slug of a published item changes, and a 410 suggestion when an item goes to the trash.
* IndexNow (off by default): tell search engines about changed items.
* Link index: orphaned content and items that only listings or menus link to.
* SEO dashboard: the scores of all content, problems first, then suggestions.
* Bulk editor for SEO titles and meta descriptions.
* Breadcrumbs: a block, a shortcode and a PHP function.
* WP-CLI commands: `wp oryxseo status`, `import-yoast`, `migrate-legacy`, `reindex`, `analyse` and `cleanup`.

= Data API (off by default) =

* A read-only REST API for a dashboard or a reporting tool: the dashboard figures, the SEO data of each item and term, orphaned content, the sitemaps, the redirects, the 404 log and the settings that are not secret.
* API keys in SEO → API keys: a name, scopes, an optional expiry date and an optional list of allowed IP addresses. The plugin shows a key one time and stores only a hash of it.
* Rate limits, a block after many failed logins, HTTPS only, and no access with a WordPress login: only a key opens the API.
* Hooks for an activity log: a key was made, changed, revoked or deleted, a key was used from a new address, many failed logins.
* The documentation, with an OpenAPI 3.1 file: https://github.com/RuffBudda/oryxseo/blob/main/docs/api.md

= How the scores work =

The SEO analysis and the readability analysis follow the same published rules as the analysis of Yoast SEO (the free version, in English). The checks, the limits and the points are the same, so the panel works in a familiar way. A keyphrase also finds its English word forms ("lamp" also finds "lamps"). The analysis is in English only. The documentation lists each check with its limits.

= Switch from Yoast SEO =

Looking for an alternative to Yoast SEO? OryxSEO imports the Yoast SEO data: the titles, descriptions, focus keyphrases, social data, robots settings, canonical URLs, cornerstone marks, term SEO and the settings. The import never changes the Yoast SEO data, and you can run it again. Before the import, OryxSEO already reads the Yoast SEO values of an item that has no OryxSEO value.

OryxSEO is not affiliated with or endorsed by Yoast or Newfold Digital.

= Privacy =

OryxSEO sends no data to the developer and has no tracking. The data API only answers requests that carry a key that you made; it sends nothing by itself. The front end gets no OryxSEO JavaScript and no OryxSEO CSS. The 404 log keeps only the path: no query string, no IP address and no browser data.

= Who makes OryxSEO =

OryxSEO began as the in-house SEO plugin of [Oryx Doors & Windows](https://oryxdoors.com). The company released it as open source so that every WordPress site can use it.

* Developer: Abubakr Sajith, [abubakrsajith.com](https://abubakrsajith.com)
* GitHub: [@RuffBudda](https://github.com/RuffBudda)
* Source code, issues and contributions: [github.com/RuffBudda/oryxseo](https://github.com/RuffBudda/oryxseo)

== External services ==

OryxSEO connects to one outside service, and only when an administrator turns it on.

= IndexNow =

* What it is: IndexNow is an open protocol. Search engines that take part (for example Microsoft Bing, Yandex, Seznam.cz and Naver) share the URLs that a site sends.
* When it is used: only when "IndexNow" is on in SEO → Settings → Advanced. It is off by default. A site on a local or test address, a site that is not in the "production" environment and a site that blocks search engines never send.
* What is sent, and when: 30 seconds after an item with SEO fields is published, changed, unpublished or moved to the trash, OryxSEO sends one request to https://api.indexnow.org/indexnow. The request contains the host name of the site, the IndexNow key of the site, the address of the key file and the URLs of the changed items. It contains no personal data and no data about visitors.
* The key file is served at /<key>.txt of the site, so the search engines can check the key.
* IndexNow: https://www.indexnow.org/ (protocol and FAQ: https://www.indexnow.org/faq)
* Terms and privacy of the search engines that receive the URLs: Microsoft (Bing) https://www.microsoft.com/servicesagreement and https://privacy.microsoft.com/privacystatement ; Yandex https://yandex.com/legal/rules/ and https://yandex.com/legal/confidential/

The dashboard shows links to Google Search Console, Bing Webmaster Tools and the Google Rich Results Test. These are normal links: OryxSEO sends nothing to these services.

== Installation ==

1. In wp-admin, go to Plugins → Add New Plugin and search for "OryxSEO". Or upload the zip file under Plugins → Add New Plugin → Upload Plugin.
2. Activate the plugin.
3. Go to SEO → Settings. Check the content types, the title templates and the separator.
4. If you used Yoast SEO: go to SEO → Settings → Tools and select "Import from Yoast SEO". Then deactivate Yoast SEO.
5. Optional: fill in the organisation or local business in SEO → Settings → Social and schema.
6. Open an item in the editor and select the "SEO" icon at the top right.

== Frequently Asked Questions ==

= Can I use OryxSEO together with another SEO plugin? =

Yes, it does not stop, but two SEO plugins print duplicate title, description, social and schema tags. Use one SEO plugin. The OryxSEO screens show a notice while another SEO plugin is active.

= Does OryxSEO use AI? =

No. The analysis uses fixed rules and runs in your browser.

= Which languages does the analysis know? =

English. The screens of the plugin can be translated.

= Who can use the SEO panel and the settings? =

Activation gives the capabilities to the roles: administrators get all of them; editors get the SEO panel, the robots and canonical fields and the redirects; authors get the SEO panel. A developer can change this with the filter `oryxseo_capability`.

= What happens to my data when I delete the plugin? =

Deactivation deletes nothing. When you delete the plugin, OryxSEO deletes its settings, redirects, logs and capabilities. The SEO fields of your content stay, unless you turn on "Delete all data on uninstall" in SEO → Settings → Advanced.

= Where do I show the breadcrumbs? =

Add the block "Breadcrumbs (OryxSEO)", the shortcode `[oryxseo_breadcrumbs]` or the PHP function `oryxseo_breadcrumbs_html()` to your theme. The BreadcrumbList schema is always in the page head.

= Does the data API send my data anywhere? =

No. The data API is off by default, and it never sends data by itself. When you turn it on, it only answers requests that carry an API key that you made in SEO → API keys. It answers only over HTTPS and gives only the data of the scopes of the key: never the content of your items, never drafts (unless the key asks for them), never the IndexNow key. When you revoke or delete a key, it stops at once. Turn the API off and the addresses of the API do not exist.

= How do I report a security problem? =

Use the private security advisories of the GitHub repository: https://github.com/RuffBudda/oryxseo/security/advisories/new

== Screenshots ==

1. The SEO panel in the block editor: focus keyphrase, search result preview and SEO analysis.
2. The SEO dashboard: scores, problems and suggestions.
3. The redirect manager.
4. The settings: title templates for each content type.
5. The XML sitemap index.
6. The API keys: turn on the read-only data API and manage the keys.

== Changelog ==

= 1.1.0 =
* New: a read-only data API (off by default) at /wp-json/oryxseo/data/v1/, with API keys in SEO → API keys. Routes for the dashboard summary, items, terms, orphaned content, sitemaps, redirects, the 404 log and the settings. OpenAPI 3.1 document included.
* New: actions for an activity log: oryxseo_api_key_created, oryxseo_api_key_changed, oryxseo_api_key_revoked, oryxseo_api_key_deleted, oryxseo_api_auth_failed_burst and oryxseo_api_key_new_address. Filters: oryxseo_api_client_ip and oryxseo_api_rate_limits.
* New: each redirect records the time of its last change.
* New: OryxSEO records when the SEO fields of an item or a term change (for the incremental pull of the API).

= 1.0.0 =
* First public version.

== Upgrade Notice ==

= 1.1.0 =
Adds a read-only data API with API keys. It is off by default. Your data stays as it is.

= 1.0.0 =
First public version.

== Credits ==

OryxSEO was built by and for Oryx Doors & Windows (Oryx Door Systems LLC), https://oryxdoors.com, and released as open source under the GPL. The feedback texts and some word lists of the analysis come from the `yoastseo` package (GPL-3.0). Copyright notices must be kept, as the GPL requires.
