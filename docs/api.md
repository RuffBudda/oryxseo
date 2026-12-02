# OryxSEO data API

The data API lets another service read the SEO data of a WordPress site that runs OryxSEO. Examples of such a service: a dashboard, a reporting tool, a monitor. The API can only read. No route can change data.

This document is for the developers of such a service and for the administrators of the site. The machine-readable description is [openapi.json](openapi.json) (OpenAPI 3.1). Each site also serves it at `/wp-json/oryxseo/data/v1/openapi.json`.

## Contents

1. [Overview](#1-overview)
2. [Turn on the API and make a key](#2-turn-on-the-api-and-make-a-key)
3. [Authentication](#3-authentication)
4. [Scopes](#4-scopes)
5. [Limits](#5-limits)
6. [Errors](#6-errors)
7. [Lists, pages and the incremental pull](#7-lists-pages-and-the-incremental-pull)
8. [Routes](#8-routes)
9. [Objects](#9-objects)
10. [Change policy](#10-change-policy)
11. [Security](#11-security)
12. [Client examples](#12-client-examples)
13. [For the developers of the plugin](#13-for-the-developers-of-the-plugin)

## 1 Overview

| Item | Value |
|---|---|
| Base address | `https://<site>/wp-json/oryxseo/data/v1/` |
| Version | `v1` in the path. A change that breaks clients gets a new version (`v2`). |
| Methods | `GET` only |
| Format | JSON (`application/json`) only |
| Authentication | An API key in a header. A WordPress login does not give access. |
| Transport | HTTPS only |
| State on a new site | Off. While the API is off, its addresses do not exist (404). |

The API gives the data of the wp-admin screens of OryxSEO: the SEO dashboard, the SEO fields of each item and term, the link index, the sitemaps, the redirects, the 404 log and the settings that are not secret. It never gives the content of an item, a password-protected item, the IndexNow key or another secret. By default it gives only published items.

**NOTE:** On a site with plain permalinks (no "pretty" addresses), the base address is `https://<site>/?rest_route=/oryxseo/data/v1/`.

## 2 Turn on the API and make a key

You must be an administrator (or have the capability `oryxseo_settings`).

1. In wp-admin, go to **SEO → API keys**.
2. Under **Data API**, select **Turn on the read-only data API**.
3. Select **Save**.
4. Under **Add a key**, type a name. Use the name of the service, for example "Reporting dashboard".
5. Select the scopes that the service needs. See [4 Scopes](#4-scopes).
6. Optional: set an expiry date. The key stops at the end of that day (time zone of the site).
7. Optional: type the allowed addresses of the service. Type one IP address or CIDR range on each line.
8. Select **Make the key**.
9. Copy the key at once. Select **Copy the key**, or select the text and copy it.
10. Put the key in the secret store of the service.

**CAUTION:** OryxSEO shows the key only one time. It stores only a hash of the key. If you lose the key, select **Roll** to get a new secret for the same key, or make a new key.

![The API keys screen: the data API is on, three keys with their scopes, addresses, expiry, last use, requests and status](img/api-keys.png)

The list of keys shows for each key: the name, the start of the key (`oryxseo_<key id>_…`), the scopes, the allowed addresses, the expiry date, the last use, the number of requests and the status (Active, Expired or Revoked).

| Action | Result |
|---|---|
| **Edit** | Change the name, the scopes, the expiry date and the allowed addresses. The secret does not change. |
| **Roll** | Make a new secret for the same key id. The old secret stops at once. The screen shows the new key one time. |
| **Revoke** | The key stops at once. It stays in the list with the date. You cannot use it again. |
| **Delete** | The key stops at once and leaves the list. |

**Last events** shows the last 50 events: a key was made, changed, rolled, revoked or deleted; a key was used from a new address; an address was blocked after many failed logins. The list has no addresses and no secrets.

**NOTE:** "Last used" changes at most one time in 5 minutes. The request count is the number of requests that passed the checks.

## 3 Authentication

A key has this format:

```text
oryxseo_<8 hex characters: the key id>_<43 characters: the secret>
```

Example (not a real key): `oryxseo_00000000_EXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLE0`

Send the key in one of these two headers:

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/ \
  -H "Authorization: Bearer oryxseo_00000000_EXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLE0"
```

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/ \
  -H "X-Api-Key: oryxseo_00000000_EXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLEEXAMPLE0"
```

Use `Authorization: Bearer` first. Some hosts remove the `Authorization` header before WordPress gets it. On such a host, use `X-Api-Key`.

Rules:

- Do not put the key in the address. A key in the query string gives `400 key_in_query`. Addresses go into server logs, proxy logs and browser histories.
- A key is not a WordPress user. The request runs with no WordPress user and gets no WordPress capability.
- A WordPress login (a cookie, also with a REST nonce, or an application password) does not give access. Each client needs a key. Thus the API is the same for each client.
- The API answers only over HTTPS. Over plain HTTP it gives `403 https_required`. Exceptions: a request from the server itself (`127.0.0.1`, `::1`), and a site with `WP_ENVIRONMENT_TYPE` set to `local` or `development`.
- An unknown key, a wrong secret, a revoked key, an expired key and a request from an address that the key does not allow all give the same answer: `401 invalid_key`. The answer does not tell which check failed.

## 4 Scopes

Each key has one or more scopes. A route that needs a scope that the key does not have gives `403 scope_required`. The message names the scope.

| Scope | Routes | Data |
|---|---|---|
| (any valid key) | `/`, `/openapi.json` | The API itself |
| `seo:read` | `/seo/summary`, `/seo/items`, `/seo/items/{id}`, `/seo/terms`, `/seo/links/orphans`, `/seo/sitemaps` | Items, terms, scores, the dashboard summary, the link index, the sitemaps |
| `redirects:read` | `/redirects`, `/not-found` | The redirects and the 404 log. The 404 log can hold addresses that visitors typed. |
| `settings:read` | `/settings` | The settings that are not secret: content types, title templates, social and organisation data. Never the IndexNow key, never the verification codes. |

Give each key only the scopes that its service needs.

## 5 Limits

| Limit | Default | Answer |
|---|---|---|
| Requests of one key in one minute | 120 | `429 rate_limited` |
| Requests of one key in one day (UTC) | 5,000 | `429 rate_limited` |
| Failed authentications from one address in 10 minutes | 20 | The address gets `429 too_many_failures` for 10 minutes, also with a valid key |

The site can change the two request limits with the filter `oryxseo_api_rate_limits` (see [developer.md](developer.md)). The root route (`GET /`) shows the limits of the calling key.

Each answer has these headers:

| Header | Value |
|---|---|
| `X-RateLimit-Limit` | The requests that the key can send in one minute. Before the key is checked (a `400 key_in_query`, a `401`, a `403 https_required` or a `429 too_many_failures`): the failed authentications that an address can have in 10 minutes. |
| `X-RateLimit-Remaining` | The requests that are left: the smaller number of the minute and the day. Before the key is checked: the failed authentications that the address has left. |
| `Retry-After` | Only on a `429`: the seconds to wait. |
| `Cache-Control` | `no-store` |
| `X-Robots-Tag` | `noindex` |
| `X-Content-Type-Options` | `nosniff` |

The API sends no CORS headers. It is for server-to-server use. A browser on another site cannot read the answers.

## 6 Errors

Each error has this format:

```json
{
  "error": {
    "code": "scope_required",
    "message": "This key does not have the scope \"redirects:read\". Give the key this scope in SEO → API keys.",
    "status": 403
  }
}
```

Use `code` in your program. Do not parse `message`: the text can change.

| Status | `code` | Meaning | What to do |
|---|---|---|---|
| 400 | `invalid_parameter` | A parameter has a wrong type or value, for example `per_page=500` or `modified_after=2026-01-01` | Correct the parameter |
| 400 | `invalid_date_range` | `from` is after `to`, or the range has more than 400 days | Use a shorter range |
| 400 | `key_in_query` | The query string has a key | Send the key in a header. Roll the key: it is in a log now |
| 401 | `invalid_key` | The key is missing, unknown, wrong, revoked or expired, or the address is not allowed | Check the key and the allowed addresses |
| 403 | `scope_required` | The key does not have the scope of the route | Give the key the scope, or use another key |
| 403 | `https_required` | The request used plain HTTP | Use HTTPS |
| 404 | `not_found` | The route or the object does not exist, or the API is off | Check the address and the id |
| 429 | `rate_limited` | The key sent too many requests | Wait for the seconds in `Retry-After` |
| 429 | `too_many_failures` | The address had too many failed authentications | Wait for the seconds in `Retry-After`. Check the key |

**NOTE:** While the API is off, each address of the API gives the normal WordPress answer `404 rest_no_route`, not the format above.

## 7 Lists, pages and the incremental pull

### 7.1 Pages

Each list route has the parameters `page` (default 1) and `per_page` (default 50, maximum 200). The answer has this envelope:

```json
{
  "data": [ { "id": 97 }, { "id": 98 } ],
  "meta": {
    "page": 1,
    "per_page": 2,
    "total": 3,
    "total_pages": 2,
    "generated_at": "2026-12-02T03:00:00Z"
  }
}
```

When there is a next page, the `Link` header has its address:

```text
Link: <https://example.com/wp-json/oryxseo/data/v1/seo/items?per_page=2&page=2>; rel="next"
```

Follow `rel="next"` until it is not there. A page after the last page gives an empty `data` list. An empty list has `total_pages` 0.

The sort order is stable: by id (items, terms, redirects, orphans), or by the last hit, then the path (404 log).

### 7.2 Times, ids and missing values

- Times are ISO 8601 in UTC with `Z`, for example `2026-12-02T03:00:00Z`.
- Ids are integers.
- Numbers are JSON numbers, never formatted text.
- A missing value is `null`, never an empty string. An empty list is `[]`.
- Field names are snake_case.

### 7.3 Incremental pull: `modified_after`

The routes `/seo/items`, `/seo/terms` and `/redirects` accept `modified_after=<time>`. The time is UTC with `Z`. The answer has only the objects that changed at that time or later.

| Route | "Changed" means |
|---|---|
| `/seo/items` | The item changed (`modified`), or an SEO field or a score of the item changed (`seo_modified`) |
| `/seo/terms` | An SEO field of the term changed (`seo_modified`). Terms have no other change time. |
| `/redirects` | The redirect changed (`modified`). A new hit is not a change. |

**NOTE:** OryxSEO records `seo_modified` from version 1.1.0. Older changes have no `seo_modified`. Do one full pull first.

### 7.4 Worked example: pull everything every night

The service keeps one value: the `generated_at` of the last good run.

1. The first night, do a full pull. Read `/seo/items` with no `modified_after`. Follow `rel="next"` to the last page.
2. Keep the `meta.generated_at` of the first page as `last_run`.
3. The next night, read `/seo/items?modified_after=<last_run>`. Follow `rel="next"` to the last page.
4. Update or add each object by its `id`. The same object can come two times: the filter includes the time itself.
5. Keep the new `meta.generated_at` of the first page as `last_run`.
6. Read `/seo/summary` for the figures of the dashboard. It is not a list.
7. One time each week, do a full pull. Thus you also find deleted items and items that left the content types with SEO fields.

The first night (3 items, `per_page=2`):

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/items?per_page=2" -H "X-Api-Key: $ORYXSEO_KEY"
```

The answer has 2 items, `"total": 3`, `"total_pages": 2`, `"generated_at": "2026-12-01T02:00:00Z"`, and the header `Link: <…/seo/items?per_page=2&page=2>; rel="next"`. Read page 2. It has 1 item and no `rel="next"`.

The next night:

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/items?per_page=2&modified_after=2026-12-01T02:00:00Z" -H "X-Api-Key: $ORYXSEO_KEY"
```

An editor changed the meta description of item 98 during the day. The answer has only item 98, with `"seo_modified": "2026-12-01T14:12:09Z"`.

### 7.5 Date ranges: `from` and `to`

The route `/not-found` accepts `from` and `to` as `YYYY-MM-DD` in the time zone of the site. The root route (`GET /`) shows the time zone.

- Default: the last 30 days, today included (`to` = today, `from` = 29 days before).
- The range has at most 400 days, `from` and `to` included.
- `meta` of the answer has the `from` and `to` that the API used.

## 8 Routes

Each route is `GET`. Each example uses the base address `https://example.com/wp-json/oryxseo/data/v1` and a key in `$ORYXSEO_KEY`. The answers come from a test site; the names and addresses are invented.

### 8.1 `GET /` — about the API and the calling key

Scope: any valid key. The address of the namespace (`…/oryxseo/data/v1/`) gives this answer. Without a valid key it gives `401`: the route list is not public.

Parameters: none.

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/ -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "name": "OryxSEO data API",
  "api_version": "1",
  "plugin_version": "1.1.0",
  "base_url": "https://example.com/wp-json/oryxseo/data/v1/",
  "site_url": "https://example.com/",
  "timezone": "+00:00",
  "key_id": "00000000",
  "scopes": [
    "seo:read",
    "redirects:read",
    "settings:read"
  ],
  "limits": {
    "per_minute": 120,
    "per_day": 5000
  },
  "routes": [
    {
      "path": "/",
      "method": "GET",
      "scope": null,
      "summary": "About the API and the calling key"
    },
    {
      "path": "/openapi.json",
      "method": "GET",
      "scope": null,
      "summary": "The OpenAPI 3.1 document of this API"
    },
    {
      "path": "/seo/summary",
      "method": "GET",
      "scope": "seo:read",
      "summary": "The figures of the SEO dashboard"
    },
    {
      "path": "/seo/items",
      "method": "GET",
      "scope": "seo:read",
      "summary": "The SEO data of the items"
    },
    {
      "path": "/seo/items/{id}",
      "method": "GET",
      "scope": "seo:read",
      "summary": "The SEO data of one item, with its analysis and its links"
    },
    {
      "path": "/seo/terms",
      "method": "GET",
      "scope": "seo:read",
      "summary": "The SEO data of the terms"
    },
    {
      "path": "/seo/links/orphans",
      "method": "GET",
      "scope": "seo:read",
      "summary": "Orphaned content from the link index"
    },
    {
      "path": "/seo/sitemaps",
      "method": "GET",
      "scope": "seo:read",
      "summary": "The XML sitemaps and their item counts"
    },
    {
      "path": "/redirects",
      "method": "GET",
      "scope": "redirects:read",
      "summary": "The redirects"
    },
    {
      "path": "/not-found",
      "method": "GET",
      "scope": "redirects:read",
      "summary": "The 404 log"
    },
    {
      "path": "/settings",
      "method": "GET",
      "scope": "settings:read",
      "summary": "The settings that are not secret"
    }
  ],
  "documentation_url": "https://github.com/RuffBudda/oryxseo/blob/main/docs/api.md",
  "openapi_url": "https://example.com/wp-json/oryxseo/data/v1/openapi.json"
}
```

### 8.2 `GET /openapi.json` — the OpenAPI document

Scope: any valid key. The answer is the same as [openapi.json](openapi.json) of this repository, byte for byte, for the same plugin version.

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/openapi.json -H "X-Api-Key: $ORYXSEO_KEY" -o oryxseo-openapi.json
```

### 8.3 `GET /seo/summary` — the figures of the SEO dashboard

Scope: `seo:read`. The figures of **SEO → Dashboard**: published items of the content types with SEO fields. The counts "without …" count only items that are in search results, as the dashboard does.

Parameters: none.

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/seo/summary -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "generated_at": "2026-12-02T08:27:29Z",
  "items": 3,
  "items_by_type": {
    "page": 2,
    "post": 1
  },
  "seo_bands": {
    "good": 1,
    "ok": 0,
    "bad": 0,
    "no_keyphrase": 2,
    "not_analysed": 0,
    "outdated": 0
  },
  "readability_bands": {
    "good": 0,
    "ok": 1,
    "bad": 0,
    "not_analysed": 2,
    "outdated": 0
  },
  "without_focus_keyphrase": 2,
  "without_seo_title": 3,
  "without_meta_description": 2,
  "meta_description_length_off": 0,
  "without_own_social_image": 3,
  "noindex": 0,
  "noindex_to_check": 0,
  "orphaned": 0,
  "linked_only_from_listings": 1,
  "cornerstone": 1,
  "cornerstone_not_updated": 0,
  "duplicate_seo_titles": {
    "groups": 0,
    "items": 0
  },
  "duplicate_meta_descriptions": {
    "groups": 0,
    "items": 0
  },
  "duplicate_focus_keyphrases": {
    "groups": 0,
    "items": 0
  },
  "link_index": {
    "built_at": "2026-12-02T08:25:01Z",
    "stale_since": null,
    "errors": 0
  },
  "sitemap_enabled": true,
  "indexnow_enabled": false,
  "score_rules_version": 2
}
```

### 8.4 `GET /seo/items` — the SEO data of the items

Scope: `seo:read`. Items of the content types with SEO fields (SEO → Settings → General). Default: published items only. Password-protected items are never in the list. The answer never has the content of an item.

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `page` | integer (1 or more) | `1` | The page number. |
| `per_page` | integer (1 to 200) | `50` | The number of objects on one page. |
| `modified_after` | string | – | Only objects that changed at this time (UTC, ISO 8601 with Z) or later. |
| `type` | string | – | Only this content type (a post type name, for example "page"). |
| `band` | string: `good`, `ok`, `bad`, `no_keyphrase`, `not_analysed`, `outdated` | – | Only items with this SEO band. |
| `readability_band` | string: `good`, `ok`, `bad`, `not_analysed`, `outdated` | – | Only items with this readability band. |
| `noindex` | boolean | – | true: only items that are not in search results. false: only items that are. |
| `cornerstone` | boolean | – | true: only cornerstone content. false: only other content. |
| `search` | string | – | Only items with this text in the title. |
| `status` | comma list of string: `publish`, `future`, `draft`, `pending`, `private` | `publish` | The post statuses, as a comma list. Default: publish. Password-protected items are never in the answer. |

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/items?per_page=1&cornerstone=true" -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "data": [
    {
      "id": 98,
      "type": "post",
      "title": "How to choose solar garden lights",
      "url": "https://example.com/solar-garden-lights/",
      "status": "publish",
      "published": "2026-12-02T08:25:01Z",
      "modified": "2026-12-02T08:25:01Z",
      "seo_modified": "2026-12-02T08:25:01Z",
      "focus_keyphrase": "solar garden lights",
      "synonyms": [
        "solar lamps",
        "garden lamps"
      ],
      "related_keyphrases": [],
      "seo_title": null,
      "seo_title_rendered": "How to choose solar garden lights - Green Garden Journal",
      "meta_description": "Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them in your garden.",
      "meta_description_rendered": "Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them in your garden.",
      "seo_score": 78,
      "seo_band": "good",
      "readability_score": 64,
      "readability_band": "ok",
      "noindex": false,
      "noindex_setting": "default",
      "nofollow": false,
      "robots_advanced": [],
      "canonical": null,
      "cornerstone": true,
      "breadcrumbs_title": null,
      "social_title": null,
      "social_description": null,
      "social_image": null,
      "social_image_rendered": null,
      "x_title": null,
      "x_description": null,
      "x_image": null,
      "in_sitemap": true,
      "links": {
        "inbound_total": 2,
        "inbound_text": 1,
        "inbound_listing": 0,
        "inbound_archive": 1,
        "inbound_menu": 0,
        "outbound_internal": 1,
        "outbound_external": 1
      }
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 1,
    "total_pages": 1,
    "generated_at": "2026-12-02T08:27:28Z"
  }
}
```

More examples:

```text
/seo/items?band=bad                       items with a low SEO score
/seo/items?noindex=true                   items that are not in search results
/seo/items?type=page&readability_band=ok  pages with an OK readability score
/seo/items?status=draft,pending           drafts and items that wait for review
```

### 8.5 `GET /seo/items/{id}` — one item, with its analysis and its links

Scope: `seo:read`. All fields of the list, and the stored analysis results, the reason for a noindex, and the links in and out. `404 not_found` when the item does not exist, has no SEO fields, has a password, or does not have one of the requested statuses.

**NOTE:** The analysis runs in the editor of the browser. OryxSEO stores the two scores and the version of the rules. It does not store the result of each check.

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `id` (path) | integer (1 or more) | – | The id of the item. |
| `status` | comma list of string: `publish`, `future`, `draft`, `pending`, `private` | `publish` | The post statuses, as a comma list. Default: publish. Password-protected items are never in the answer. |

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/seo/items/98 -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "id": 98,
  "type": "post",
  "title": "How to choose solar garden lights",
  "url": "https://example.com/solar-garden-lights/",
  "status": "publish",
  "published": "2026-12-02T08:25:01Z",
  "modified": "2026-12-02T08:25:01Z",
  "seo_modified": "2026-12-02T08:25:01Z",
  "focus_keyphrase": "solar garden lights",
  "synonyms": [
    "solar lamps",
    "garden lamps"
  ],
  "related_keyphrases": [],
  "seo_title": null,
  "seo_title_rendered": "How to choose solar garden lights - Green Garden Journal",
  "meta_description": "Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them in your garden.",
  "meta_description_rendered": "Solar garden lights need no cable. Read how to compare brightness, battery life and price, and where to put them in your garden.",
  "seo_score": 78,
  "seo_band": "good",
  "readability_score": 64,
  "readability_band": "ok",
  "noindex": false,
  "noindex_setting": "default",
  "nofollow": false,
  "robots_advanced": [],
  "canonical": null,
  "cornerstone": true,
  "breadcrumbs_title": null,
  "social_title": null,
  "social_description": null,
  "social_image": null,
  "social_image_rendered": null,
  "x_title": null,
  "x_description": null,
  "x_image": null,
  "in_sitemap": true,
  "links": {
    "inbound_total": 2,
    "inbound_text": 1,
    "inbound_listing": 0,
    "inbound_archive": 1,
    "inbound_menu": 0,
    "outbound_internal": 1,
    "outbound_external": 1
  },
  "analysis": {
    "seo_score": 78,
    "readability_score": 64,
    "rules_version": 2,
    "current_rules_version": 2,
    "outdated": false
  },
  "noindex_reason": null,
  "noindex_confirmed": false,
  "links_in": [
    {
      "id": 97,
      "type": "page",
      "title": "Garden lighting",
      "url": "https://example.com/garden-lighting/",
      "via": "text"
    }
  ],
  "links_out": [
    {
      "id": 97,
      "type": "page",
      "title": "Garden lighting",
      "url": "https://example.com/garden-lighting/",
      "via": "text"
    }
  ]
}
```

### 8.6 `GET /seo/terms` — the SEO data of the terms

Scope: `seo:read`. Terms of the taxonomies with SEO fields, also terms with no items.

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `page` | integer (1 or more) | `1` | The page number. |
| `per_page` | integer (1 to 200) | `50` | The number of objects on one page. |
| `modified_after` | string | – | Only objects that changed at this time (UTC, ISO 8601 with Z) or later. |
| `taxonomy` | string | – | Only this taxonomy (for example "category"). |
| `noindex` | boolean | – | true: only items that are not in search results. false: only items that are. |
| `search` | string | – | Only terms with this text in the name. |

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/terms?taxonomy=category&per_page=1" -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "data": [
    {
      "id": 1,
      "taxonomy": "category",
      "name": "Uncategorized",
      "slug": "uncategorized",
      "url": "https://example.com/category/uncategorized/",
      "count": 0,
      "seo_modified": null,
      "focus_keyphrase": null,
      "seo_title": null,
      "seo_title_rendered": "Uncategorized - Green Garden Journal",
      "meta_description": null,
      "meta_description_rendered": null,
      "noindex": false,
      "noindex_setting": "default",
      "canonical": null,
      "breadcrumbs_title": null,
      "social_title": null,
      "social_description": null,
      "social_image": null,
      "x_title": null,
      "x_description": null,
      "x_image": null,
      "in_sitemap": false
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 2,
    "total_pages": 2,
    "generated_at": "2026-12-02T08:27:28Z"
  }
}
```

### 8.7 `GET /seo/links/orphans` — orphaned content

Scope: `seo:read`. From the link index of **SEO → Dashboard**. `kind=orphaned`: published items that nothing links to. `kind=listing_only`: items that only listings, archive pages or menus link to. The front page and items that are not in search results are never in these lists. The list is empty until the link index was built one time (`meta.link_index_built_at` is then `null`).

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `page` | integer (1 or more) | `1` | The page number. |
| `per_page` | integer (1 to 200) | `50` | The number of objects on one page. |
| `kind` | string: `orphaned`, `listing_only` | `orphaned` | The list. |

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/seo/links/orphans?kind=listing_only" -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "data": [
    {
      "id": 100,
      "type": "page",
      "title": "Old price list",
      "url": "https://example.com/old-price-list/",
      "modified": "2026-12-02T08:25:01Z",
      "links": {
        "inbound_total": 1,
        "inbound_text": 0,
        "inbound_listing": 0,
        "inbound_archive": 0,
        "inbound_menu": 1,
        "outbound_internal": 0,
        "outbound_external": 0
      }
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 50,
    "total": 1,
    "total_pages": 1,
    "generated_at": "2026-12-02T08:27:28Z",
    "link_index_built_at": "2026-12-02T08:25:01Z"
  }
}
```

### 8.8 `GET /seo/sitemaps` — the XML sitemaps

Scope: `seo:read`. The sitemap index and each sitemap file with its number of URLs. A file has at most 1,000 URLs.

Parameters: none.

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/seo/sitemaps -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "enabled": true,
  "index_url": "https://example.com/sitemap.xml",
  "images": true,
  "total": 4,
  "sitemaps": [
    {
      "name": "post",
      "kind": "post_type",
      "page": 1,
      "url": "https://example.com/post-sitemap.xml",
      "items": 1
    },
    {
      "name": "page",
      "kind": "post_type",
      "page": 1,
      "url": "https://example.com/page-sitemap.xml",
      "items": 2
    },
    {
      "name": "category",
      "kind": "taxonomy",
      "page": 1,
      "url": "https://example.com/category-sitemap.xml",
      "items": 1
    }
  ]
}
```

### 8.9 `GET /redirects` — the redirects

Scope: `redirects:read`. All redirects of **SEO → Redirects**: active, off and suggested.

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `page` | integer (1 or more) | `1` | The page number. |
| `per_page` | integer (1 to 200) | `50` | The number of objects on one page. |
| `modified_after` | string | – | Only objects that changed at this time (UTC, ISO 8601 with Z) or later. |
| `status` | string: `active`, `off`, `suggested` | – | Only redirects with this status. |
| `code` | integer: `301`, `302`, `307`, `410`, `451` | – | Only redirects with this HTTP status code. |

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/redirects?status=active" -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "data": [
    {
      "id": 12,
      "source": "/old-garden-lights/",
      "regex": false,
      "destination": "/solar-garden-lights/",
      "code": 301,
      "query": "ignore",
      "status": "active",
      "automatic": "slug",
      "post_id": 98,
      "note": null,
      "created": "2026-12-02T08:25:01Z",
      "modified": "2026-12-02T08:25:01Z",
      "hits": 0,
      "last_hit": null
    },
    {
      "id": 13,
      "source": "/spring-sale/",
      "regex": false,
      "destination": null,
      "code": 410,
      "query": "ignore",
      "status": "active",
      "automatic": null,
      "post_id": null,
      "note": "Offer ended",
      "created": "2026-12-02T08:25:01Z",
      "modified": "2026-12-02T08:25:01Z",
      "hits": 0,
      "last_hit": null
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 50,
    "total": 2,
    "total_pages": 1,
    "generated_at": "2026-12-02T08:27:28Z"
  }
}
```

### 8.10 `GET /not-found` — the 404 log

Scope: `redirects:read`. The paths that gave "page not found". The log keeps only the path: no query string, no IP address and no browser data. It keeps at most 200 paths. A path can contain text that a visitor typed. Treat it as personal data when you store it.

Parameters:

| Name | Type | Default | Meaning |
|---|---|---|---|
| `page` | integer (1 or more) | `1` | The page number. |
| `per_page` | integer (1 to 200) | `50` | The number of objects on one page. |
| `from` | string | – | The first day (YYYY-MM-DD, time zone of the site). Default: 29 days before "to". |
| `to` | string | – | The last day (YYYY-MM-DD, time zone of the site). Default: today. The range is 400 days or less. |

```sh
curl -s "https://example.com/wp-json/oryxseo/data/v1/not-found?from=2026-11-01&to=2026-12-02" -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "data": [
    {
      "path": "/garden-light/",
      "hits": 5,
      "first_seen": "2026-11-28T08:25:01Z",
      "last_seen": "2026-12-02T07:25:01Z"
    },
    {
      "path": "/wp-login.php.bak",
      "hits": 2,
      "first_seen": "2026-11-30T08:25:01Z",
      "last_seen": "2026-11-30T08:25:01Z"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 50,
    "total": 2,
    "total_pages": 1,
    "generated_at": "2026-12-02T08:27:28Z",
    "from": "2026-11-01",
    "to": "2026-12-02"
  }
}
```

### 8.11 `GET /settings` — the settings that are not secret

Scope: `settings:read`. Never the IndexNow key. The verification codes are only `true` or `false` (set or not set). The organisation data is public: the page head prints it in the schema.

Parameters: none.

```sh
curl -s https://example.com/wp-json/oryxseo/data/v1/settings -H "X-Api-Key: $ORYXSEO_KEY"
```

Answer:

```json
{
  "separator": "-",
  "content_types": [
    {
      "name": "post",
      "label": "Posts"
    },
    {
      "name": "page",
      "label": "Pages"
    }
  ],
  "taxonomies": [
    {
      "name": "category",
      "label": "Categories"
    },
    {
      "name": "post_tag",
      "label": "Tags"
    }
  ],
  "title_templates": {
    "post": {
      "title": "%%title%% %%page%% %%sep%% %%sitename%%",
      "description": null,
      "noindex": false,
      "sitemap": true,
      "schema": "Article"
    },
    "page": {
      "title": "%%title%% %%page%% %%sep%% %%sitename%%",
      "description": null,
      "noindex": false,
      "sitemap": true,
      "schema": null
    },
    "tax-category": {
      "title": "%%term_title%% %%page%% %%sep%% %%sitename%%",
      "description": null,
      "noindex": false,
      "sitemap": true,
      "schema": null
    }
  },
  "social": {
    "opengraph": true,
    "x_cards": true,
    "default_image": null,
    "facebook_page": null,
    "x_site": null,
    "profiles": []
  },
  "organisation": {
    "type": "LocalBusiness",
    "name": "Green Garden Shop",
    "alternate_name": null,
    "website_alternate_name": null,
    "logo": null,
    "description": null,
    "email": "shop@example.com",
    "phone": "+44 20 7946 0000",
    "street": "1 Example Street",
    "locality": "Exampletown",
    "region": null,
    "postal_code": null,
    "country": "GB",
    "opening_hours": [
      "Mo-Fr 08:00-17:00"
    ],
    "price_range": null
  },
  "verification": {
    "google": false,
    "bing": false
  },
  "sitemap": {
    "enabled": true,
    "images": true
  },
  "indexnow": {
    "enabled": false
  },
  "redirects": {
    "auto_slug": true,
    "trash_410": true,
    "log_404": true,
    "allowed_hosts": []
  },
  "breadcrumbs": {
    "home_text": "Home",
    "separator": "»"
  },
  "attachment_pages": "file"
}
```

The example shows 3 of the title templates. The real answer has one for each content type, each taxonomy and each special page.

## 9 Objects

The types: `string`, `integer`, `boolean`, `array`, `object`. "(time)" is a time in ISO 8601 UTC with `Z`. "or null" means that the field can be `null`. Each field in these tables is always in the answer.

### 9.1 Item

The SEO data of one item. Never the content of the item.

| Field | Type | Meaning |
|---|---|---|
| `id` | integer | The post ID. |
| `type` | string | The content type (post type name). |
| `title` | string | The title of the item (plain text). |
| `url` | string | The permalink. |
| `status` | string | The post status. Values: `publish`, `future`, `draft`, `pending`, `private`. |
| `published` | string or null (time) | The publication time. null for drafts and pending items. |
| `modified` | string (time) | The last change of the item. |
| `seo_modified` | string or null (time) | The last change of an SEO field or score. null when no change was recorded (before version 1.1.0). |
| `focus_keyphrase` | string or null | The focus keyphrase. |
| `synonyms` | array of string | The synonyms of the focus keyphrase. |
| `related_keyphrases` | array of objects | Up to 4 related keyphrases. |
| `seo_title` | string or null | The SEO title that the item stores (can contain variables such as %%title%%). null: the template of the content type is used. |
| `seo_title_rendered` | string | The SEO title as the page head prints it. |
| `meta_description` | string or null | The meta description that the item stores. null: the template is used. |
| `meta_description_rendered` | string or null | The meta description as the page head prints it. null: no description. |
| `seo_score` | integer or null | The SEO score, 0 to 100. null: not analysed or no focus keyphrase. |
| `seo_band` | string | good (71-100), ok (41-70), bad (0-40), no_keyphrase, not_analysed, or outdated (the score comes from older rules). |
| `readability_score` | integer or null | The readability score, 0 to 100. null: not analysed. |
| `readability_band` | string | good, ok, bad, not_analysed or outdated. |
| `noindex` | boolean | true: the item is not in search results (its own setting, else the setting of the content type). |
| `noindex_setting` | string | The setting of the item: default (the content type decides), noindex or index. |
| `nofollow` | boolean | true: the robots meta tag has nofollow. |
| `robots_advanced` | array of string | More robots values: noarchive, nosnippet, noimageindex. |
| `canonical` | string or null | The canonical URL that the item stores. null: its own URL. |
| `cornerstone` | boolean | true: cornerstone content. |
| `breadcrumbs_title` | string or null | The breadcrumbs title. |
| `social_title` | string or null | The Facebook (Open Graph) title. |
| `social_description` | string or null | The Facebook (Open Graph) description. |
| `social_image` | string or null | The Facebook (Open Graph) image that the item stores. |
| `social_image_rendered` | string or null | The image that the page head prints: the stored image, else the featured image, the first image or the default image. |
| `x_title` | string or null | The X title. |
| `x_description` | string or null | The X description. |
| `x_image` | string or null | The X image. |
| `in_sitemap` | boolean | true: the item is in the XML sitemap. |
| `links` | object (ItemLinks) or null | The link counts. null when the link index does not know the item yet. |

`related_keyphrases` (each):

| Field | Type | Meaning |
|---|---|---|
| `keyphrase` | string | The keyphrase. |
| `synonyms` | array of string | Its synonyms. |

### 9.2 ItemLinks

The link counts from the link index. null when the link index does not know the item yet.

| Field | Type | Meaning |
|---|---|---|
| `inbound_total` | integer | The number of sources that link to the item: items, listings, archive pages and the menu. |
| `inbound_text` | integer | Other items that link to it in their text. |
| `inbound_listing` | integer | Other items that link to it only in their rendered page (listings, cards). |
| `inbound_archive` | integer | Archive pages (category pages, content type archives) that link to it. |
| `inbound_menu` | integer | 1 when the header or footer menu links to it, else 0. |
| `outbound_internal` | integer | Links in its text to pages of this site. |
| `outbound_external` | integer | Links in its text to other sites. |

### 9.3 LinkRef

A linked item.

| Field | Type | Meaning |
|---|---|---|
| `id` | integer | The post ID. |
| `type` | string | The content type. |
| `title` | string | The title. |
| `url` | string | The permalink. |
| `via` | string | text: a link in the text. listing: a link only in the rendered page (a listing or a card). |

### 9.4 Term

The SEO data of one term.

| Field | Type | Meaning |
|---|---|---|
| `id` | integer | The term ID. |
| `taxonomy` | string | The taxonomy. |
| `name` | string | The name. |
| `slug` | string | The slug. |
| `url` | string or null | The address of the term archive. |
| `count` | integer | The number of items with this term. |
| `seo_modified` | string or null (time) | The last change of an SEO field. null when no change was recorded. |
| `focus_keyphrase` | string or null | The focus keyphrase. |
| `seo_title` | string or null | The stored SEO title. |
| `seo_title_rendered` | string | The SEO title as the page head prints it. |
| `meta_description` | string or null | The stored meta description. |
| `meta_description_rendered` | string or null | The meta description as the page head prints it. |
| `noindex` | boolean | true: not in search results. |
| `noindex_setting` | string | default, noindex or index. |
| `canonical` | string or null | The stored canonical URL. |
| `breadcrumbs_title` | string or null | The breadcrumbs title. |
| `social_title` | string or null | The Facebook (Open Graph) title. |
| `social_description` | string or null | The Facebook (Open Graph) description. |
| `social_image` | string or null | The Facebook (Open Graph) image URL. |
| `x_title` | string or null | The X title. |
| `x_description` | string or null | The X description. |
| `x_image` | string or null | The X image URL. |
| `in_sitemap` | boolean | true: the term is in the XML sitemap. |

### 9.5 LinkedItem

An item from the link index.

| Field | Type | Meaning |
|---|---|---|
| `id` | integer | The post ID. |
| `type` | string | The content type. |
| `title` | string | The title. |
| `url` | string | The permalink. |
| `modified` | string or null (time) | The last change of the item. |
| `links` | object (ItemLinks) or null | The link counts. null when the link index does not know the item yet. |

### 9.6 Summary

The figures of the SEO dashboard. Published items of the content types with SEO fields.

| Field | Type | Meaning |
|---|---|---|
| `generated_at` | string (time) | The time of the answer. |
| `items` | integer | Published items. |
| `items_by_type` | object | Published items for each content type. |
| `seo_bands` | object | Items in each SEO band. |
| `readability_bands` | object | Items in each readability band. |
| `without_focus_keyphrase` | integer | Items in search results without a focus keyphrase. |
| `without_seo_title` | integer | Items in search results without an own SEO title (the template is used). |
| `without_meta_description` | integer | Items in search results without a meta description. |
| `meta_description_length_off` | integer | Items in search results with a meta description shorter than 120 or longer than 156 characters. |
| `without_own_social_image` | integer | Items in search results that use the default social image or no image. |
| `noindex` | integer | Items that are not in search results. |
| `noindex_to_check` | integer | Items with noindex that nobody confirmed and that have no known reason. |
| `orphaned` | integer or null | Orphaned items. null until the link index was built. |
| `linked_only_from_listings` | integer or null | Items that only listings, archive pages or menus link to. null until the link index was built. |
| `cornerstone` | integer | Cornerstone items. |
| `cornerstone_not_updated` | integer | Cornerstone items not changed in 6 months. |
| `duplicate_seo_titles` | object | Groups of items that share the same value (items that are not in search results do not count). |
| `duplicate_meta_descriptions` | object | Groups of items that share the same value (items that are not in search results do not count). |
| `duplicate_focus_keyphrases` | object | Groups of items that share the same value (items that are not in search results do not count). |
| `link_index` | object | The state of the link index. |
| `sitemap_enabled` | boolean | true: the XML sitemap of OryxSEO is on. |
| `indexnow_enabled` | boolean | true: IndexNow is on. |
| `score_rules_version` | integer | The version of the scoring rules. |

`seo_bands`:

| Field | Type | Meaning |
|---|---|---|
| `good` | integer | Items in the band good. |
| `ok` | integer | Items in the band ok. |
| `bad` | integer | Items in the band bad. |
| `no_keyphrase` | integer | Items in the band no_keyphrase. |
| `not_analysed` | integer | Items in the band not_analysed. |
| `outdated` | integer | Items in the band outdated. |

`readability_bands`:

| Field | Type | Meaning |
|---|---|---|
| `good` | integer | Items in the band good. |
| `ok` | integer | Items in the band ok. |
| `bad` | integer | Items in the band bad. |
| `not_analysed` | integer | Items in the band not_analysed. |
| `outdated` | integer | Items in the band outdated. |

`duplicate_seo_titles`:

| Field | Type | Meaning |
|---|---|---|
| `groups` | integer | The number of groups. |
| `items` | integer | The number of items in the groups. |

`duplicate_meta_descriptions`: the same fields as `duplicate_seo_titles`.

`duplicate_focus_keyphrases`: the same fields as `duplicate_seo_titles`.

`link_index`:

| Field | Type | Meaning |
|---|---|---|
| `built_at` | string or null (time) | The last full rebuild. null: never. |
| `stale_since` | string or null (time) | Content, terms or menus changed after the rebuild at this time. null: up to date. |
| `errors` | integer | Pages that the last rebuild could not read. |

### 9.7 Sitemaps

The XML sitemaps.

| Field | Type | Meaning |
|---|---|---|
| `enabled` | boolean | true: the XML sitemap of OryxSEO is on. |
| `index_url` | string or null | The address of the sitemap index. null when the sitemap is off. |
| `images` | boolean | true: the sitemaps list the images of each item. |
| `total` | integer | The URLs in all sitemap files. |
| `sitemaps` | array of objects | The sitemap files. Empty when the sitemap is off. |

`sitemaps` (each):

| Field | Type | Meaning |
|---|---|---|
| `name` | string | The post type or the taxonomy. |
| `kind` | string | post_type or taxonomy. |
| `page` | integer | The page of the file (1,000 URLs on each page). |
| `url` | string | The address of the file. |
| `items` | integer | The URLs in the file. |

### 9.8 Redirect

One redirect.

| Field | Type | Meaning |
|---|---|---|
| `id` | integer | The redirect ID. |
| `source` | string | The path (or the regular expression) that the redirect matches. |
| `regex` | boolean | true: source is a regular expression. |
| `destination` | string or null | The destination path or URL. null for 410 and 451. |
| `code` | integer | The HTTP status code. |
| `query` | string | The query string mode: ignore, pass or exact. |
| `status` | string | active, off or suggested. |
| `automatic` | string or null | Why the plugin made it: slug (a changed URL), trash, import or 404. null: a person made it. |
| `post_id` | integer or null | The item that the redirect belongs to. |
| `note` | string or null | The note. |
| `created` | string (time) | The time when it was made. |
| `modified` | string (time) | The last change of the redirect. |
| `hits` | integer | The number of times it redirected. |
| `last_hit` | string or null (time) | The last time it redirected. |

### 9.9 NotFound

One path of the 404 log.

| Field | Type | Meaning |
|---|---|---|
| `path` | string | The path, without query string. |
| `hits` | integer | The number of requests. |
| `first_seen` | string or null (time) | The first request. |
| `last_seen` | string or null (time) | The last request. |

### 9.10 Settings

The settings that are not secret.

| Field | Type | Meaning |
|---|---|---|
| `separator` | string | The title separator. |
| `content_types` | array of objects | The content types with SEO fields. |
| `taxonomies` | array of objects | The taxonomies with SEO fields. |
| `title_templates` | object | The templates for each content type, each taxonomy (tax-<name>) and the special pages (home, author, ptarchive, archive, search, 404). |
| `social` | object | Social settings. |
| `organisation` | object | The organisation or local business of the schema (public data that the page head prints). |
| `verification` | object | Whether a verification code is set. The codes are not in the answer. |
| `sitemap` | object | Sitemap settings. |
| `indexnow` | object | IndexNow. The key is never in the answer. |
| `redirects` | object | Redirect settings. |
| `breadcrumbs` | object | Breadcrumbs settings. |
| `attachment_pages` | string | file (redirect to the file), parent (redirect to the item) or off (show the page). |

`content_types` (each):

| Field | Type | Meaning |
|---|---|---|
| `name` | string | The name. |
| `label` | string | The label in the language of the site. |

`taxonomies`: the same fields as `content_types`.

`social`:

| Field | Type | Meaning |
|---|---|---|
| `opengraph` | boolean | Open Graph tags on. |
| `x_cards` | boolean | X card tags on. |
| `default_image` | string or null | The default share image. |
| `facebook_page` | string or null | The Facebook page URL. |
| `x_site` | string or null | The X account of the site. |
| `profiles` | array of string | Other social profile URLs. |

`organisation`:

| Field | Type | Meaning |
|---|---|---|
| `type` | string or null | The schema type. null: no organisation schema. |
| `name` | string or null | The name. |
| `alternate_name` | string or null | Another name. |
| `website_alternate_name` | string or null | Another name of the website. |
| `logo` | string or null | The logo URL. |
| `description` | string or null | The description. |
| `email` | string or null | The public e-mail address. |
| `phone` | string or null | The public telephone number. |
| `street` | string or null | The street address. |
| `locality` | string or null | The town or city. |
| `region` | string or null | The region. |
| `postal_code` | string or null | The postal code. |
| `country` | string or null | The country code. |
| `opening_hours` | array of string | Opening hours, for example "Mo-Fr 08:00-17:00". |
| `price_range` | string or null | The price range. |

`verification`:

| Field | Type | Meaning |
|---|---|---|
| `google` | boolean | A Google Search Console code is set. |
| `bing` | boolean | A Bing Webmaster Tools code is set. |

`sitemap`:

| Field | Type | Meaning |
|---|---|---|
| `enabled` | boolean | The sitemap is on. |
| `images` | boolean | The sitemap lists images. |

`indexnow`:

| Field | Type | Meaning |
|---|---|---|
| `enabled` | boolean | IndexNow is on. |

`redirects`:

| Field | Type | Meaning |
|---|---|---|
| `auto_slug` | boolean | A 301 when the URL of a published item changes. |
| `trash_410` | boolean | A 410 suggestion when an item goes to the trash. |
| `log_404` | boolean | The 404 log is on. |
| `allowed_hosts` | array of string | Other hosts that redirects can go to. |

`breadcrumbs`:

| Field | Type | Meaning |
|---|---|---|
| `home_text` | string | The text of the home crumb. |
| `separator` | string | The separator. |

### 9.11 Root

About the API and the calling key.

| Field | Type | Meaning |
|---|---|---|
| `name` | string | OryxSEO data API. |
| `api_version` | string | The version of the API ("1" for /v1/). |
| `plugin_version` | string | The version of OryxSEO. |
| `base_url` | string | The address of the API on this site. |
| `site_url` | string | The home address of the site. |
| `timezone` | string | The time zone of the site (for from and to), for example Europe/London or +04:00. |
| `key_id` | string | The id of the calling key (8 hex characters). |
| `scopes` | array of string | The scopes of the calling key. |
| `limits` | object | The rate limits of the calling key. |
| `routes` | array of objects | The routes that the calling key can use. |
| `documentation_url` | string | The documentation. |
| `openapi_url` | string | The OpenAPI document. |

`limits`:

| Field | Type | Meaning |
|---|---|---|
| `per_minute` | integer | Requests in one minute. |
| `per_day` | integer | Requests in one day (UTC). |

`routes` (each):

| Field | Type | Meaning |
|---|---|---|
| `path` | string | The path after the base address. |
| `method` | string | Always GET. |
| `scope` | string or null | The scope that the route needs. null: any valid key. |
| `summary` | string | What the route gives. |

### 9.12 ListMeta

The page of a list.

| Field | Type | Meaning |
|---|---|---|
| `page` | integer | The page number. |
| `per_page` | integer | Objects on one page. |
| `total` | integer | Objects in the whole list. |
| `total_pages` | integer | Pages in the whole list (0 when the list is empty). |
| `generated_at` | string (time) | The time of the answer. Use it as modified_after of the next pull. |
| `link_index_built_at` | string or null (time) | Only /seo/links/orphans: the last full rebuild of the link index. null: never. |
| `from` | string | Only /not-found: the first day of the range. |
| `to` | string | Only /not-found: the last day of the range. |

### 9.13 ItemDetail

The SEO data of one item, with the stored analysis results and the links in and out. All fields of Item, and these:

| Field | Type | Meaning |
|---|---|---|
| `analysis` | object | The stored results of the analysis. The analysis runs in the editor; the plugin stores the two scores and the rules version. |
| `noindex_reason` | string or null | Why the item is not in search results on purpose (for example the setting of its content type). null when there is no known reason. |
| `noindex_confirmed` | boolean | true: a person confirmed on the dashboard that the noindex is correct. |
| `links_in` | array of LinkRef | The published items that link to this item. |
| `links_out` | array of LinkRef | The published items that this item links to. |

`analysis`:

| Field | Type | Meaning |
|---|---|---|
| `seo_score` | integer or null | The stored SEO score, also when it is outdated. |
| `readability_score` | integer or null | The stored readability score, also when it is outdated. |
| `rules_version` | integer or null | The version of the rules that made the scores. |
| `current_rules_version` | integer | The version of the rules of this plugin version. |
| `outdated` | boolean | true: the scores come from older rules. Run "Analyse all content" again. |

## 10 Change policy

The API version is in the path (`/v1/`).

These changes are **not** breaking. They can come in any plugin version. Make your client accept them:

- A new field in an object.
- A new route.
- A new value in a field that has a list of values (for example a new `seo_band`), when the API documentation says so in the changelog.
- A new error `code`.
- A new optional parameter.
- Other text in a `message` or a `description`.

These changes are breaking. They come only in a new version (`/v2/`). `/v1/` then stays for at least one more minor version of the plugin:

- A field is removed or renamed.
- The type of a field changes.
- The meaning of a field changes.
- A route is removed or renamed.
- A parameter is removed, renamed or gets another meaning or default.
- A new required scope for an existing route.

`CHANGELOG.md` lists each change of the API.

## 11 Security

- **Store the key in a secret store.** For example the secret manager of your platform, or an environment variable that only the service reads. Do not put the key in source code, in a ticket or in a chat.
- **Use one key for each service.** Then you can revoke one service and keep the others.
- **Give each key only the scopes that it needs.** A dashboard of scores needs only `seo:read`.
- **Set the allowed addresses** when the service has fixed addresses. Then a stolen key does not work from another address.
- **Set an expiry date** for a key of a test or a project with an end date.
- **Roll the key** regularly, for example each 6 months, and each time a person who knew it leaves. Roll it at once when it was in a log, in an address or in a message.
- **Watch the events.** "First use from a new address" can show a stolen key.
- **Turn the API off** when no service uses it. Then its addresses do not exist.

How OryxSEO keeps the keys:

- `random_bytes()` makes the 32 random bytes of each secret and the 32 bytes of the site key.
- The database has only `HMAC-SHA256(secret, site key)`. The site key is in the option `oryxseo_api_secret` (not autoloaded). A copy of the keys table alone does not give a working key.
- The check uses `hash_equals()`. The API computes the HMAC also for an unknown key id.
- No secret goes into a log, an event or an action argument.

### 11.1 The client address behind a proxy or a CDN

The allowed addresses, the block after failed logins and the event "First use from a new address" use the client address. OryxSEO reads only `$_SERVER['REMOTE_ADDR']`. It does not read `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP` or other forwarding headers. Each client can send these headers with any value, so a plugin cannot trust them.

Behind a proxy or a CDN, `REMOTE_ADDR` is the address of the proxy. Do one of these:

- Configure the web server to set `REMOTE_ADDR` from the header of your proxy, and only for requests from your proxy (Apache `mod_remoteip` with `RemoteIPTrustedProxy`, nginx `real_ip_header` with `set_real_ip_from`).
- Or use the filter `oryxseo_api_client_ip` (see [developer.md](developer.md)). Read the header only when the request comes from your proxy.

**CAUTION:** A server that trusts forwarding headers from each address lets each client choose its address. Then the allowed addresses of a key do not protect it.

The same applies to HTTPS: some servers set `HTTPS` from `X-Forwarded-Proto`. Let only your proxy set this header.

## 12 Client examples

### 12.1 curl: all items, page by page

```sh
#!/usr/bin/env bash
# Needs curl and jq. The key is in the environment variable ORYXSEO_KEY.
set -euo pipefail
url="https://example.com/wp-json/oryxseo/data/v1/seo/items?per_page=200"
while [[ -n "$url" ]]; do
  headers=$(mktemp)
  curl -sS --fail-with-body -D "$headers" -H "X-Api-Key: $ORYXSEO_KEY" "$url" | jq -c '.data[] | {id, url, seo_band}'
  url=$(tr -d '\r' <"$headers" | sed -n 's/^[Ll]ink: .*<\([^>]*\)>; rel="next".*/\1/p')
  rm -f "$headers"
done
```

### 12.2 Python (`requests`): the nightly pull

```python
import os
import time
import requests

BASE = "https://example.com/wp-json/oryxseo/data/v1"
session = requests.Session()
session.headers["Authorization"] = "Bearer " + os.environ["ORYXSEO_KEY"]


def get(url, params=None):
    """GET with a wait after a 429."""
    while True:
        r = session.get(url, params=params, timeout=30)
        if r.status_code == 429:
            time.sleep(int(r.headers.get("Retry-After", "60")))
            continue
        if r.status_code >= 400:
            error = r.json()["error"]
            raise RuntimeError(f"{error['status']} {error['code']}: {error['message']}")
        return r


def pull_items(modified_after=None):
    """All items (or only the changed items) and the generated_at of the first page."""
    params = {"per_page": 200}
    if modified_after:
        params["modified_after"] = modified_after
    r = get(f"{BASE}/seo/items", params)
    generated_at = r.json()["meta"]["generated_at"]
    items = r.json()["data"]
    while "next" in r.links:
        r = get(r.links["next"]["url"])
        items += r.json()["data"]
    return items, generated_at


items, last_run = pull_items()                   # First night: everything.
store = {item["id"]: item for item in items}
changed, last_run = pull_items(last_run)          # Next night: only the changes.
store.update({item["id"]: item for item in changed})
summary = get(f"{BASE}/seo/summary").json()
print(len(store), "items,", summary["seo_bands"]["bad"], "with a low SEO score")
```

### 12.3 JavaScript (`fetch`, Node.js 18 or later)

```js
const BASE = 'https://example.com/wp-json/oryxseo/data/v1';
const headers = { Authorization: `Bearer ${process.env.ORYXSEO_KEY}` };

async function get(url) {
  for (;;) {
    const res = await fetch(url, { headers });
    if (res.status === 429) {
      await new Promise((r) => setTimeout(r, Number(res.headers.get('Retry-After') || 60) * 1000));
      continue;
    }
    const body = await res.json();
    if (!res.ok) {
      throw new Error(`${body.error.status} ${body.error.code}: ${body.error.message}`);
    }
    return { body, next: /<([^>]+)>;\s*rel="next"/.exec(res.headers.get('Link') || '')?.[1] };
  }
}

async function allOrphans() {
  const out = [];
  let url = `${BASE}/seo/links/orphans?per_page=200`;
  while (url) {
    const { body, next } = await get(url);
    out.push(...body.data);
    url = next;
  }
  return out;
}

const orphans = await allOrphans();
console.log(orphans.map((item) => `${item.id} ${item.url}`).join('\n'));
```

Do not call the API from a browser. The API sends no CORS headers, and a key in a browser is not secret.

## 13 For the developers of the plugin

- The routes, the OpenAPI document and the scope test come from one registry: `oryxseo_api_routes()` in `includes/api-data.php`. See [developer.md](developer.md).
- `bin/openapi.sh` writes [openapi.json](openapi.json). `tests/integration/run.sh` checks that the file is byte-identical to the answer of `/openapi.json` on the test site.
- The actions for an activity log and the filters are in [developer.md](developer.md).
