#!/usr/bin/env bash
# OryxSEO checks: lint, unit tests, WP-CLI integration tests, HTTP checks (also of the data API) and the
# activation/uninstall lifecycle.
# Run from the plugin folder while the test site in .dev/ runs (cd .dev && docker compose up -d, see CONTRIBUTING.md):
#   tests/integration/run.sh
# Each test restores the data that it changes. The lifecycle test runs uninstall.php with --skip-delete: the plugin
# files stay. The site must not be "local" or "development" (WP_ENVIRONMENT_TYPE): the data API tests check the
# HTTPS rule. The admin user of the test site is admin / admin (CONTRIBUTING.md).
set -u
cd "$(dirname "$0")/../.."
PORT="${ORYXSEO_PORT:-8494}"
BASE="http://localhost:${PORT}"
COMPOSE=(docker compose -f .dev/docker-compose.yml)
fails=0
passes=0
ok() { echo "ok   $*"; passes=$((passes + 1)); }
bad() { echo "FAIL $*"; fails=$((fails + 1)); }
wp() { "${COMPOSE[@]}" run --rm cli wp "$@" 2>/dev/null; }

echo "== 1. Lint and unit tests"
for f in *.php includes/*.php tests/integration/*.php; do
	"${COMPOSE[@]}" exec -T wordpress php -l "/var/www/html/wp-content/plugins/oryxseo/$f" >/dev/null 2>&1 && ok "php -l $f" || bad "php -l $f"
done
if docker image inspect php:7.4-cli >/dev/null 2>&1; then
	for f in *.php includes/*.php; do
		docker run --rm -v "$PWD:/p:ro" php:7.4-cli php -l "/p/$f" >/dev/null 2>&1 && ok "php 7.4 -l $f" || bad "php 7.4 -l $f"
	done
fi
for f in assets/js/*.js tests/unit/*.js; do
	node --check "$f" && ok "node --check $f" || bad "node --check $f"
done
node --test tests/unit/ >/tmp/oryxseo-unit.txt 2>&1 && ok "unit tests ($(grep -E '^. pass' /tmp/oryxseo-unit.txt | tr -dc 0-9) passed)" || bad "unit tests: $(grep -E '^. fail' /tmp/oryxseo-unit.txt)"

echo "== 2. WP-CLI integration tests"
wp option delete oryxseo_api_enabled >/dev/null
for t in rest-auth-test redirects-test slug-test generic-test api-test; do
	out=$(wp eval-file "/tests/integration/$t.php")
	echo "$out" | grep -E "FAIL|passed" | tail -4
	if echo "$out" | grep -q "FAIL" || ! echo "$out" | grep -q "passed"; then bad "$t"; else ok "$t"; fi
done

echo "== 3. Page head"
pid=$(wp post create --post_type=post --post_status=publish --post_title="Head test" --post_name=head-test --post_content='<!-- wp:paragraph --><p>Head test text.</p><!-- /wp:paragraph -->' --porcelain)
wp post meta update "$pid" oryxseo_description "A test description for the head." >/dev/null
html=$(curl -s "$BASE/head-test/")
echo "$html" | grep -q '<meta name="description" content="A test description for the head." />' && ok "meta description" || bad "meta description"
echo "$html" | grep -q "<link rel=\"canonical\" href=\"$BASE/head-test/\" />" && ok "canonical" || bad "canonical"
echo "$html" | grep -q '<meta property="og:title"' && ok "Open Graph" || bad "Open Graph"
echo "$html" | grep -q '<meta name="twitter:card" content="summary_large_image" />' && ok "X card" || bad "X card"
echo "$html" | grep -q '"@type":"WebPage"' && echo "$html" | grep -q '"@type":"BreadcrumbList"' && echo "$html" | grep -q '"@type":"Article"' && ok "schema WebPage, BreadcrumbList, Article" || bad "schema nodes"
echo "$html" | grep -q '"@type":"Organization"' && bad "Organization node without settings" || ok "no Organization node without settings"
echo "$html" | grep -q -E "oryxseo-(dashboard|analysis|editor|classic|admin)\.(js|css)|assets/js/analysis" && bad "admin assets on the front end" || ok "no OryxSEO JavaScript or CSS on the front end"
echo "$html" | grep -qi "oryx doors\|oryxdoors" && bad "branding on the front end" || ok "no credit or branding on the front end"
wp post meta update "$pid" oryxseo_noindex noindex >/dev/null
curl -s "$BASE/head-test/" | grep -q "<meta name='robots' content='noindex, follow" && ok "noindex per item" || bad "noindex per item"
wp post meta delete "$pid" oryxseo_noindex >/dev/null

echo "== 4. Sitemaps and robots.txt"
tmp=$(mktemp -d)
curl -s "$BASE/robots.txt" | grep -q "^Sitemap: $BASE/sitemap.xml" && ok "robots.txt lists /sitemap.xml" || bad "robots.txt sitemap line"
curl -s "$BASE/sitemap.xml" >"$tmp/index.xml"
python3 -c "import sys,xml.dom.minidom as m; m.parse(sys.argv[1])" "$tmp/index.xml" && ok "index is valid XML" || bad "index XML"
wp post meta update "$pid" oryxseo_noindex noindex >/dev/null
for child in $(grep -o '<loc>[^<]*</loc>' "$tmp/index.xml" | sed 's/<\/\?loc>//g'); do
	n=$(basename "$child")
	curl -s "$child" >"$tmp/$n"
	python3 -c "import sys,xml.dom.minidom as m; m.parse(sys.argv[1])" "$tmp/$n" && ok "$n valid XML ($(grep -c '<url>' "$tmp/$n") URLs)" || bad "$n XML"
	grep -q "<loc>$BASE/head-test/</loc>" "$tmp/$n" && bad "$n contains a noindex URL"
done
wp post meta delete "$pid" oryxseo_noindex >/dev/null
grep -q "<loc>$BASE/head-test/</loc>" <(curl -s "$BASE/post-sitemap.xml") && ok "item back in the sitemap after noindex removed (cache refreshed)" || bad "sitemap cache not refreshed"
code() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE$1"; }
[[ "$(code /sitemap_index.xml)" == "301 $BASE/sitemap.xml" ]] && ok "/sitemap_index.xml redirects" || bad "sitemap_index redirect: $(code /sitemap_index.xml)"
[[ "$(code /wp-sitemap.xml)" == "301 $BASE/sitemap.xml" ]] && ok "core sitemap off, redirects" || bad "wp-sitemap redirect"
[[ "$(code /nothing-sitemap.xml)" == 404* ]] && ok "unknown sitemap is a 404" || bad "unknown sitemap: $(code /nothing-sitemap.xml)"
rm -rf "$tmp"

echo "== 5. Redirects over HTTP (open-redirect attempts included)"
wp eval-file /tests/integration/redirects-test.php http-setup >/dev/null
[[ "$(code /old-gates/)" == "301 $BASE/shop/garden-gates/" ]] && ok "301 plain" || bad "301 plain: $(code /old-gates/)"
[[ "$(code /gone-page/)" == "410 " ]] && ok "410" || bad "410: $(code /gone-page/)"
[[ "$(code /old-blog/12/termites/)" == "301 $BASE/blogs/termites/" ]] && ok "301 regex" || bad "regex: $(code /old-blog/12/termites/)"
[[ "$(code '/pass-q/?utm_source=x')" == "302 $BASE/contact/?utm_source=x" ]] && ok "302 with the query string passed on" || bad "pass: $(code '/pass-q/?utm_source=x')"
for evil in '/r/%2F%2Fevil.com' '/r//evil.com' '/r/%5C%5Cevil.com' '/old-gates/?redirect_to=https://evil.com' '/r/https:%2F%2Fevil.com'; do
	loc=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE$evil")
	[[ -z "$loc" || "$loc" == "$BASE"* ]] && ok "no open redirect: $evil -> ${loc:-none}" || bad "open redirect: $evil -> $loc"
done
curl -s -o /dev/null "$BASE/this-does-not-exist-404/"
wp eval 'echo isset( get_option( "oryxseo_404_log" )["/this-does-not-exist-404/"] ) ? "yes" : "no";' | grep -q yes && ok "404 logged (path only)" || bad "404 log"
wp eval-file /tests/integration/redirects-test.php http-teardown >/dev/null && ok "redirect fixtures removed"
wp post delete "$pid" --force >/dev/null

echo "== 6. Data API over HTTP"
API="$BASE/wp-json/oryxseo/data/v1"
IN_BASE="http://127.0.0.1/wp-json/oryxseo/data/v1"
# A request from inside the container comes from 127.0.0.1: the HTTPS rule allows it.
ic() { "${COMPOSE[@]}" exec -T wordpress curl -s -H "Host: localhost:${PORT}" "$@"; }
hdr() { tr -d '\r' | grep -i "^$1:" | head -1 | cut -d' ' -f2-; }
wp option delete oryxseo_api_enabled >/dev/null
[[ "$(curl -s -o /dev/null -w '%{http_code}' "$API/")" == "404" ]] && ok "off by default: the namespace does not exist (404)" || bad "namespace exists while off"
curl -s "$BASE/wp-json/" | grep -q 'oryxseo\\/data' && bad "REST index lists the data API while off" || ok "REST index has no data API while off"
wp eval 'oryxseo_api_set_enabled( true );' >/dev/null
key=$(wp eval 'echo oryxseo_api_key_create( array( "name" => "HTTP test", "scopes" => array( "seo:read", "redirects:read", "settings:read" ) ), 1 )[1];' | tail -1)
small=$(wp eval 'echo oryxseo_api_key_create( array( "name" => "HTTP test small", "scopes" => array( "seo:read" ) ), 1 )[1];' | tail -1)
[[ "$key" =~ ^oryxseo_[0-9a-f]{8}_[A-Za-z0-9_-]{43}$ ]] && ok "key made" || bad "key: $key"
code=$(curl -s -o /dev/null -w '%{http_code}' "$API/" -H "Authorization: Bearer $key")
[[ "$code" == "403" ]] && ok "plain HTTP from another address: 403 https_required" || bad "plain HTTP gave $code"
# Not tested over HTTP: forwarding headers. The Docker image trusts them at the server level (mod_remoteip for
# X-Forwarded-For from private networks, and its wp-config.php sets HTTPS from X-Forwarded-Proto). api-test.php checks
# that the plugin itself does not read them.
[[ "$(ic -o /dev/null -w '%{http_code}' "$IN_BASE/" -H "Authorization: Bearer $key")" == "200" ]] && ok "from 127.0.0.1: 200 (Bearer)" || bad "localhost Bearer"
[[ "$(ic -o /dev/null -w '%{http_code}' "$IN_BASE/seo/items" -H "X-Api-Key: $key")" == "200" ]] && ok "from 127.0.0.1: 200 (X-Api-Key)" || bad "localhost X-Api-Key"
h=$(ic -D - -o /dev/null "$IN_BASE/seo/items?per_page=1" -H "X-Api-Key: $key")
[[ "$(echo "$h" | hdr Cache-Control)" == "no-store" && "$(echo "$h" | hdr X-Robots-Tag)" == "noindex" && "$(echo "$h" | hdr X-Content-Type-Options)" == "nosniff" && -n "$(echo "$h" | hdr X-RateLimit-Limit)" && -n "$(echo "$h" | hdr X-RateLimit-Remaining)" ]] && ok "headers over HTTP: Cache-Control, X-Robots-Tag, nosniff, X-RateLimit-*" || bad "headers over HTTP"
echo "$h" | hdr Link | grep -q 'rel="next"' && ok "Link rel=next over HTTP" || bad "Link header: $(echo "$h" | hdr Link)"
h=$(ic -D - -o /dev/null -X OPTIONS "$IN_BASE/seo/items" -H "Origin: https://evil.example" -H "Access-Control-Request-Method: GET")
echo "$h" | grep -qi '^access-control-allow-origin' && bad "OPTIONS sends Access-Control-Allow-Origin" || ok "OPTIONS preflight: no Access-Control-Allow-Origin"
h=$(ic -D - -o /dev/null "$IN_BASE/seo/items" -H "Origin: https://evil.example" -H "X-Api-Key: $key")
echo "$h" | grep -qi '^access-control-allow-origin' && bad "GET sends Access-Control-Allow-Origin" || ok "GET with an Origin: no Access-Control-Allow-Origin"
[[ "$(ic "$IN_BASE/seo/items?api_key=$key" | grep -o '"code":"[a-z_]*"')" == '"code":"key_in_query"' ]] && ok "key in the query: 400 key_in_query" || bad "key in the query"
[[ "$(ic "$IN_BASE/nothing" -H "X-Api-Key: $key" | grep -o '"error":{"code":"not_found"')" != "" ]] && ok "unknown route: 404 in the error format" || bad "unknown route"
[[ "$(ic "$IN_BASE/settings" -H "X-Api-Key: $small" | grep -o '"code":"scope_required"')" != "" ]] && ok "wrong scope over HTTP: 403 scope_required" || bad "scope over HTTP"
ic "$IN_BASE/" | grep -q '"code":"invalid_key"' && ok "the namespace address without a key: 401" || bad "namespace without key"
ic "http://127.0.0.1/wp-json/" | grep -q 'oryxseo\\/data' && bad "REST index lists the data API" || ok "the REST index does not list the data API"
ic "http://127.0.0.1/wp-json/" -H "X-Api-Key: $key" | grep -q 'oryxseo\\/data' && bad "REST index lists the data API with a key" || ok "the REST index does not list the data API (with a key)"
ic "$IN_BASE/openapi.json" -H "X-Api-Key: $small" >/tmp/oryxseo-openapi.json
cmp -s /tmp/oryxseo-openapi.json docs/openapi.json && ok "docs/openapi.json is byte-identical to /openapi.json" || bad "docs/openapi.json differs from /openapi.json (make it again: see docs/release.md)"
rm -f /tmp/oryxseo-openapi.json
# A logged-in administrator (cookie, also with a REST nonce) and no key.
jar=/tmp/oryxseo-cookies.txt
ic -c $jar -b "wordpress_test_cookie=WP%20Cookie%20check" -o /dev/null -d "log=admin&pwd=admin&testcookie=1&redirect_to=/wp-admin/" "http://127.0.0.1/wp-login.php"
"${COMPOSE[@]}" exec -T wordpress sh -c "test -s $jar" && ok "admin cookie for the test" || bad "login for the cookie test (admin/admin)"
nonce=$(ic -b $jar "http://127.0.0.1/wp-admin/admin-ajax.php?action=rest-nonce")
[[ "$(ic -b $jar -o /dev/null -w '%{http_code}' "$IN_BASE/seo/items")" == "401" ]] && ok "admin cookie, no key: 401" || bad "admin cookie gave access"
[[ "$(ic -b $jar -o /dev/null -w '%{http_code}' "$IN_BASE/seo/items" -H "X-WP-Nonce: $nonce")" == "401" ]] && ok "admin cookie and REST nonce, no key: 401" || bad "admin cookie and nonce gave access"
# The screen: the new key shows one time and is not stored.
page=$(ic -b $jar "http://127.0.0.1/wp-admin/admin.php?page=oryxseo-api-keys")
echo "$page" | grep -q 'id="oryxseo-keyform"' && ok "SEO → API keys opens for the administrator" || bad "API keys screen"
form=$(echo "$page" | tr '\n' ' ' | grep -o '<form[^>]*page=oryxseo-api-keys[^>]*>.*name="oryxseo_api_what" value="create".*' | head -1)
wpn=$(echo "$form" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | cut -d'"' -f4)
tok=$(echo "$form" | grep -o 'name="form_token" value="[^"]*"' | head -1 | cut -d'"' -f4)
post() { ic -b $jar "http://127.0.0.1/wp-admin/admin.php?page=oryxseo-api-keys" --data-urlencode "_wpnonce=$wpn" -d "_wp_http_referer=/wp-admin/admin.php?page=oryxseo-api-keys&oryxseo_api_what=create&form_token=$tok&name=Screen+test&scopes[]=seo:read&expires=&ips="; }
out=$(post)
shown=$(echo "$out" | grep -o 'id="oryxseo-newkey"[^>]*value="oryxseo_[^"]*"' | grep -o 'oryxseo_[0-9a-f]\{8\}_[A-Za-z0-9_-]\{43\}')
[[ -n "$shown" ]] && ok "the screen shows the new key after the form" || bad "the screen did not show the new key"
[[ "$(ic -o /dev/null -w '%{http_code}' "$IN_BASE/" -H "X-Api-Key: $shown")" == "200" ]] && ok "the key from the screen works" || bad "the key from the screen"
secret=${shown:17}
[[ "$(wp db query "SELECT COUNT(*) FROM wp_options WHERE option_value LIKE '%${secret}%' OR option_name LIKE '%${secret}%'" --skip-column-names 2>/dev/null | tr -d '[:space:]')" == "0" ]] && ok "the key from the screen is not in the options table" || bad "the key from the screen is stored"
ic -b $jar "http://127.0.0.1/wp-admin/admin.php?page=oryxseo-api-keys" | grep -q "$secret" && bad "the key shows again" || ok "the key does not show again on the next page view"
post | grep -q "already sent" && ok "the same form a second time makes no second key" || bad "the same form made a second key"
"${COMPOSE[@]}" exec -T wordpress rm -f $jar
editor=$(wp user create api-test-editor api-test-editor@example.invalid --role=editor --user_pass=editor-pass-123 --porcelain | tail -1)
ic -c $jar -b "wordpress_test_cookie=WP%20Cookie%20check" -o /dev/null -d "log=api-test-editor&pwd=editor-pass-123&testcookie=1" "http://127.0.0.1/wp-login.php"
[[ "$(ic -b $jar -o /dev/null -w '%{http_code}' "http://127.0.0.1/wp-admin/admin.php?page=oryxseo-api-keys")" == "403" ]] && ok "an editor cannot open SEO → API keys" || bad "editor opened the API keys screen"
"${COMPOSE[@]}" exec -T wordpress rm -f $jar
wp user delete "$editor" --yes >/dev/null
wp eval 'foreach ( array_keys( oryxseo_api_keys() ) as $id ) { oryxseo_api_key_delete( $id, 1 ); } oryxseo_api_set_enabled( false );' >/dev/null
[[ "$(curl -s -o /dev/null -w '%{http_code}' "$API/")" == "404" ]] && ok "switched off again: the namespace is gone" || bad "namespace after switch-off"

echo "== 7. Lifecycle: deactivate, uninstall, activate"
wp post meta update 1 oryxseo_title "Kept title" >/dev/null
wp plugin deactivate oryxseo >/dev/null
wp eval 'oryxseo_api_set_enabled( true ); oryxseo_api_key_create( array( "name" => "Uninstall test", "scopes" => array( "seo:read" ) ), 1 ); set_transient( "oryxseo_api_rl_00000000", array( "pending" => 1 ), 60 ); update_post_meta( 1, "_oryxseo_modified", time() );' >/dev/null
[[ "$(wp option get oryxseo_db_version)" == "2" ]] && ok "deactivation keeps the options" || bad "deactivation deleted options"
wp plugin uninstall oryxseo --skip-delete >/dev/null
[[ -z "$(wp option get oryxseo_db_version 2>/dev/null)" ]] && ok "uninstall deletes the options" || bad "uninstall left options"
left=$(wp db query "SELECT COUNT(*) FROM wp_options WHERE option_name LIKE '%oryxseo_api%'" --skip-column-names 2>/dev/null | tr -d '[:space:]')
[[ "$left" == "0" ]] && ok "uninstall deletes the API keys, the site key, the events and the API transients" || bad "uninstall left $left API options"
[[ -z "$(wp post meta get 1 _oryxseo_modified 2>/dev/null)" ]] && ok "uninstall deletes the SEO change times" || bad "uninstall left _oryxseo_modified"
[[ "$(wp eval 'echo get_role("editor")->has_cap("oryxseo_edit") ? "yes" : "no";')" == "no" ]] && ok "uninstall removes the capabilities" || bad "capabilities left"
[[ "$(wp post meta get 1 oryxseo_title)" == "Kept title" ]] && ok "uninstall keeps the SEO fields (default)" || bad "SEO fields deleted without the setting"
wp plugin activate oryxseo >/dev/null
[[ "$(wp eval 'echo get_role("editor")->has_cap("oryxseo_redirects") ? "yes" : "no";')" == "yes" ]] && ok "activation gives the capabilities again" || bad "activation caps"
wp eval 'oryxseo_save_settings( array( "uninstall" => array( "delete_meta" => true ) ) );' >/dev/null
wp plugin deactivate oryxseo >/dev/null
wp plugin uninstall oryxseo --skip-delete >/dev/null
[[ -z "$(wp post meta get 1 oryxseo_title 2>/dev/null)" ]] && ok "uninstall with \"Delete all data\" deletes the SEO fields" || bad "SEO fields left"
wp plugin activate oryxseo >/dev/null
[[ "$(wp option get oryxseo_db_version)" == "2" ]] && ok "plugin active again" || bad "reactivation"
[[ "$(wp eval 'echo oryxseo_api_enabled() ? "on" : "off";')" == "off" ]] && ok "after a new activation the data API is off" || bad "data API on after activation"

echo
echo "Result: ${passes} passed, ${fails} failed"
[[ $fails -eq 0 ]]
