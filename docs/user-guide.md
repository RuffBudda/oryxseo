# OryxSEO user guide

This guide is for the people who write and edit the content of the site. In wp-admin, OryxSEO has the menu **SEO**.

## 1 Where to find each part

| Part | Where | Who (default roles) |
|---|---|---|
| SEO panel of an item | Block editor: the "SEO" icon (a line chart) at the top right, and the "SEO" box in the post settings. Classic editor: the "SEO" box under the content | Administrators, editors, authors |
| Score columns and filter | The lists of posts, pages and other content types | Administrators, editors, authors |
| SEO of a term | Posts → Categories (or Tags) → edit a term | Each user who can edit the term |
| SEO dashboard | **SEO → Dashboard** | Administrators, editors, authors |
| Redirects and 404 log | **SEO → Redirects** | Administrators, editors |
| Settings, tools, bulk editor | **SEO → Settings** | Administrators |
| Data API and API keys | **SEO → API keys** | Administrators |

## 2 The SEO panel

### 2.1 Tab "SEO"

1. **Focus keyphrase.** Type the search phrase for which the item must rank, for example `solar garden lights`. Use each phrase for one item only.
2. **Synonyms.** Optional. Type other words for the same thing, with commas between them.
3. **Search result preview.** The box shows how a search engine can show the item. Select "Mobile result" or "Desktop result".
   - **SEO title.** Leave it empty to use the template of the content type (SEO → Settings). You can use variables, for example `%%title%% %%sep%% %%sitename%%`. The bar shows the width: up to 600 pixels is good.
   - **Slug.** The last part of the URL. When you change the slug of a published item, OryxSEO adds a redirect from the old URL.
   - **Meta description.** Write 120 to 156 characters.
4. **SEO analysis.** The results are in groups: Problems, Improvements, Notes and Good results. Each result has a colour, a shape and a text: a green circle with a tick (good), an orange triangle (OK), a red square with a cross (needs improvement).
5. **Related keyphrases.** Up to 4 other phrases, each with its synonyms. Each one gets a short analysis.
6. **Cornerstone content.** Mark the most important items. The analysis is then stricter. The dashboard shows cornerstone content that is older than 6 months.
7. **Internal linking suggestions.** Select **Get suggestions**. The list shows other items about the same words. Select **Copy link** and add the link to your text.
8. **Insights.** Word count, reading time, Flesch reading ease (not a check), the most frequent words and the links to this item.
9. **Advanced.** Only editors and administrators can change the robots and canonical fields:
   - Show this item in search results (Default, Yes, No). "No" adds `noindex` and removes the item from the sitemap.
   - Follow the links (Yes, No). "No" adds `nofollow`.
   - Meta robots advanced: `noarchive`, `nosnippet`, `noimageindex`.
   - Breadcrumbs title: a shorter title for the breadcrumbs.
   - Canonical URL: only when another URL has the same content.

### 2.2 Tab "Readability"

The list shows the readability results. The checks are for English text. [scoring.md](scoring.md) explains each check.

### 2.3 Tab "Social"

- **Facebook appearance.** This also applies to LinkedIn and messaging apps. Select an image, and type a title and a description. Empty fields use the SEO title, the meta description and the featured image.
- **X appearance.** Empty fields use the Facebook values.

### 2.4 When the values save

The SEO fields save with the item: select **Save** or **Update**. The two scores save after each save. An item that nobody opened in the editor shows "Not analysed" in the lists. To give scores to all items, use **Analyse all content** on the dashboard.

### 2.5 The classic editor

With the Classic Editor plugin, the SEO panel is a box under the content. It has the keyphrase, the search result preview, the SEO title, the meta description, cornerstone content, both analyses, the social fields and the advanced fields. Related keyphrases and the linking suggestions are in the block editor only.

## 3 The SEO dashboard (SEO → Dashboard)

| Part | What it shows |
|---|---|
| Summary | SEO scores and readability scores as a bar and as numbers; the number of published items; **Analyse all content** (administrators); the link index and **Rebuild the link index** |
| Status | Sitemap, IndexNow, active redirects, Yoast SEO import |
| Needs attention | Real problems, the most important first. Each row has a count, one line of explanation and the first 5 items. **Show all** opens the rest |
| Suggestions | Not errors. Select a suggestion to see the items |
| Hidden from search on purpose | Items that are not in search results for a known reason, or that a person confirmed |
| All good | The checks that found nothing |
| Links per item | The links to and from each item |
| Quick links | Redirects, settings, tools, bulk editor, and the search engine tools |

The order of **Needs attention**: orphaned content; items not in search results that nobody checked; no meta description; low SEO score; low readability; the same SEO title, meta description or focus keyphrase on two or more items; no focus keyphrase; pages that the link index could not read.

### 3.1 Orphaned content and the link index

An item is **orphaned** when nothing links to it: no text of another item, no listing, no archive page and no menu. Add a link from a related item or from a menu.

Each save updates the in-text links of the item. Listings, archive pages and menus are read only by the full rebuild: select **Rebuild the link index** (editors and administrators) or run `wp oryxseo reindex`. The dashboard tells you when a rebuild is necessary.

**NOTE:** With a classic (not block) theme, the rebuild reads the menus of the theme locations. It does not read the archive templates.

### 3.2 Items that are not in search results

Items of a content type that has "Hide (noindex)" in the settings are hidden on purpose. Each other item with `noindex` is in **Needs attention**. Do one of these steps:

1. If the item must be in search results, open it and change **Show this item in search results** in the Advanced part.
2. If `noindex` is correct, select **This is correct**. The item moves to **Hidden from search on purpose**. To cancel, select **Undo** there.

**NOTE:** A change of the noindex field removes the confirmation.

### 3.3 Analyse all content

An administrator selects **Analyse all content**. The browser analyses one item after the other with the same analysis as the editor. **Cancel** stops after the current item. By default, the analysis takes only the items without scores and the items with scores from older rules. To analyse all items again, select **Also analyse items that have scores** first.

## 4 Redirects (SEO → Redirects)

### 4.1 Add a redirect

1. Go to **SEO → Redirects**.
2. In **Old URL (source)**, type the path, for example `/old-page/`. Upper and lower case and the last "/" do not matter.
3. Select the type: 301 (the page moved; use it in most cases), 302 or 307 (temporary), 410 (deleted on purpose; no destination), 451 (removed for a legal reason; no destination).
4. In **New URL (destination)**, type a path on this site, for example `/new-page/`.
5. Select what to do with the query string: ignore it, or send it on to the destination. To match one query string exactly, type it in the source, for example `/page/?id=4`.
6. Select **Add redirect**.

To change or stop a redirect, select **Edit**. Set the status to **Off** to stop it without deleting it.

### 4.2 Rules and limits

- A destination is a path on this site. A full URL of this site changes to its path.
- A destination on another site works only for a host in **SEO → Settings → Advanced → Other hosts allowed as destination**.
- OryxSEO refuses `//host`, `https:host`, a backslash, spaces and control characters.
- OryxSEO refuses a loop (A → B → A). It shows a warning for a chain (A → B → C).
- **Regex.** Select "Regex" for a pattern, for example `/blog/(\d+)/(.*)` with the destination `/$2`. At most 200 characters, no `~`. The pattern must match the full path. A regex redirect runs only when the URL does not exist (404). OryxSEO refuses slow patterns. At most 100 regex redirects.
- At most 5,000 redirects.

### 4.3 Automatic redirects and suggestions

- When the URL of a published item changes, OryxSEO adds a 301 from the old URL to the new URL.
- When a published item goes to the trash, the tab **Suggestions** shows its URL. Select **Confirm 410**, type a new URL and select **Redirect (301)**, or select **Dismiss**.
- You can turn off both functions in **SEO → Settings → Advanced**.

### 4.4 The 404 log

The tab **404 log** shows the last 200 missing paths, with the number of hits and the dates. Select **Create redirect** to open the form with the path. The log keeps only the path: no query string, no IP address and no browser data.

### 4.5 Import and export

The tab **Import and export** downloads all redirects as a CSV file with the columns `source, destination, code, type, query, note, status`. To import, upload a CSV file of 1 MB or less, or paste the text.

## 5 Settings (SEO → Settings)

| Tab | Contents |
|---|---|
| General | The title separator. The content types and taxonomies with SEO fields. A title and a description template, "Search results", "Sitemap" and the article schema for each content type, taxonomy and special page |
| Social and schema | Open Graph and X cards, the default share image, the Facebook page, the X user name, other profiles, the organisation or local business (type, name, logo, address, telephone, opening hours) |
| Site connections | The verification codes of Google Search Console and Bing Webmaster Tools |
| Advanced | The sitemap, IndexNow, the redirect options, the allowed hosts, the breadcrumbs, the attachment pages, "Delete all data on uninstall" |
| Tools | Import from Yoast SEO, import from the oryx-core module, export and import of the settings |
| Bulk editor | A table with the SEO title and the meta description of each item |

**Variables:** `%%title%%`, `%%parent_title%%`, `%%sitename%%`, `%%sitedesc%%`, `%%sep%%`, `%%page%%`, `%%excerpt%%`, `%%term_title%%`, `%%term_description%%`, `%%category%%`, `%%name%%`, `%%searchphrase%%`, `%%pt_single%%`, `%%pt_plural%%`, `%%date%%`, `%%modified%%`, `%%currentyear%%`, `%%currentmonth%%`. OryxSEO removes an unknown variable, and a separator at the start or end of a title.

## 6 Sitemap, IndexNow and breadcrumbs

**Sitemap.** The address is `/sitemap.xml`. It links one file for each content type and taxonomy, for example `/post-sitemap.xml`. Items with `noindex`, with a canonical URL to another page, or with a password are not in the sitemap. `/sitemap_index.xml` and `/wp-sitemap.xml` redirect to `/sitemap.xml`. robots.txt lists the sitemap. Submit `/sitemap.xml` in Google Search Console and Bing Webmaster Tools.

**IndexNow.** Off by default. When an administrator turns it on, OryxSEO tells IndexNow search engines about published, changed and removed items, 30 seconds after the change. A local or test site never sends: the log shows "skipped".

**Breadcrumbs.** Add the block **Breadcrumbs (OryxSEO)**, the shortcode `[oryxseo_breadcrumbs]` or the PHP function `oryxseo_breadcrumbs_html()` to the theme. The BreadcrumbList schema is always in the page head.

## 7 The data API (SEO → API keys)

The data API lets another service read the SEO data of the site, for example a dashboard or a reporting tool. It can only read. It is off by default. Only administrators can open **SEO → API keys**. The developers of the service find the details in [api.md](api.md).

![The API keys screen](img/api-keys.png)

### 7.1 Turn on the data API

1. Go to **SEO → API keys**.
2. Select **Turn on the read-only data API**.
3. Select **Save**. The screen shows the address of the API.

While the API is off, its addresses do not exist and no key works. Turn it off when no service uses it.

### 7.2 Make a key

1. Under **Add a key**, type a name: the name of the service that uses the key.
2. Select the scopes. Select only the scopes that the service needs:
   - **SEO data** (`seo:read`): items, terms, scores, the dashboard figures, the link index, the sitemaps.
   - **Redirects and 404 log** (`redirects:read`): the redirects and the 404 log. The 404 log can hold addresses that visitors typed.
   - **Settings** (`settings:read`): the settings that are not secret.
3. Optional: type an expiry date. The key stops at the end of that day.
4. Optional: type the addresses of the service, one IP address or range on each line, for example `203.0.113.10` or `203.0.113.0/24`. Then the key works only from these addresses.
5. Select **Make the key**.
6. Select **Copy the key**. Give the key to the service in a safe way, for example in its secret store. Do not send it in an e-mail or a chat.

**CAUTION:** OryxSEO shows the key only one time. It does not store the key. If you lose it, select **Roll** in the list.

### 7.3 The list of keys

| Column | Contents |
|---|---|
| Name | The name, the date and the user who made the key |
| Key | The start of the key, for example `oryxseo_1a2b3c4d_…`. The rest is secret |
| Scopes | What the key can read |
| Allowed addresses | "All", or the addresses that can use the key |
| Expires | "Never", or the last day |
| Last used | The time of the last request (it changes at most one time in 5 minutes) |
| Requests | The number of requests |
| Status | Active, Expired or Revoked |

| Button | Result |
|---|---|
| **Edit** | Change the name, the scopes, the expiry date or the addresses. The key stays the same |
| **Roll** | Make a new key for the same entry. The old key stops at once. Copy the new key |
| **Revoke** | Stop the key at once. It stays in the list |
| **Delete** | Stop the key and remove it from the list |

### 7.4 Last events

The list shows the last 50 events: a key was made, changed, rolled, revoked or deleted; a key was used from a new address for the first time; an address was blocked after 20 failed logins in 10 minutes. The list has no addresses and no secrets.

When a key is used from a new address that you do not expect, roll or revoke the key.
