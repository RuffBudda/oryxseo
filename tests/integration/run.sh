#!/usr/bin/env bash
# OryxSEO checks: lint, unit tests, WP-CLI integration tests, HTTP checks and the activation/uninstall lifecycle.
# Run from the plugin folder while the test site in .dev/ runs (cd .dev && docker compose up -d, see CONTRIBUTING.md):
#   tests/integration/run.sh
# Each test restores the data that it changes. The lifecycle test runs uninstall.php with --skip-delete: the plugin
# files stay.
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
for t in rest-auth-test redirects-test slug-test generic-test; do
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

echo "== 6. Lifecycle: deactivate, uninstall, activate"
wp post meta update 1 oryxseo_title "Kept title" >/dev/null
wp plugin deactivate oryxseo >/dev/null
[[ "$(wp option get oryxseo_db_version)" == "1" ]] && ok "deactivation keeps the options" || bad "deactivation deleted options"
wp plugin uninstall oryxseo --skip-delete >/dev/null
[[ -z "$(wp option get oryxseo_db_version 2>/dev/null)" ]] && ok "uninstall deletes the options" || bad "uninstall left options"
[[ "$(wp eval 'echo get_role("editor")->has_cap("oryxseo_edit") ? "yes" : "no";')" == "no" ]] && ok "uninstall removes the capabilities" || bad "capabilities left"
[[ "$(wp post meta get 1 oryxseo_title)" == "Kept title" ]] && ok "uninstall keeps the SEO fields (default)" || bad "SEO fields deleted without the setting"
wp plugin activate oryxseo >/dev/null
[[ "$(wp eval 'echo get_role("editor")->has_cap("oryxseo_redirects") ? "yes" : "no";')" == "yes" ]] && ok "activation gives the capabilities again" || bad "activation caps"
wp eval 'oryxseo_save_settings( array( "uninstall" => array( "delete_meta" => true ) ) );' >/dev/null
wp plugin deactivate oryxseo >/dev/null
wp plugin uninstall oryxseo --skip-delete >/dev/null
[[ -z "$(wp post meta get 1 oryxseo_title 2>/dev/null)" ]] && ok "uninstall with \"Delete all data\" deletes the SEO fields" || bad "SEO fields left"
wp plugin activate oryxseo >/dev/null
[[ "$(wp option get oryxseo_db_version)" == "1" ]] && ok "plugin active again" || bad "reactivation"

echo
echo "Result: ${passes} passed, ${fails} failed"
[[ $fails -eq 0 ]]
