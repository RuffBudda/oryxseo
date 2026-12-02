#!/usr/bin/env bash
# Multisite test. It makes the test site in .dev/ a multisite network (subdirectories): this cannot be undone, so use
# a throwaway site and delete it afterwards (cd .dev && docker compose down -v).
#   tests/integration/multisite.sh
# Checks: the data API keys are per site (multisite-test.php), and uninstall removes the API data of each site.
set -u
cd "$(dirname "$0")/../.."
COMPOSE=(docker compose -f .dev/docker-compose.yml)
fails=0
passes=0
ok() { echo "ok   $*"; passes=$((passes + 1)); }
bad() { echo "FAIL $*"; fails=$((fails + 1)); }
wp() { "${COMPOSE[@]}" run --rm cli wp "$@" 2>/dev/null; }

if [[ "$(wp eval 'echo is_multisite() ? "yes" : "no";')" != "yes" ]]; then
	wp core multisite-convert --title="OryxSEO network" >/dev/null
fi
[[ "$(wp eval 'echo is_multisite() ? "yes" : "no";')" == "yes" ]] && ok "the site is a network" || bad "multisite-convert"
wp plugin deactivate oryxseo >/dev/null
wp plugin activate oryxseo --network >/dev/null
[[ "$(wp plugin get oryxseo --field=status)" == "active-network" ]] && ok "network-activated" || bad "network activation"

out=$(wp eval-file /tests/integration/multisite-test.php)
echo "$out" | grep -E "FAIL|passed" | tail -6
if echo "$out" | grep -q "FAIL" || ! echo "$out" | grep -q "passed"; then bad "multisite-test"; else ok "multisite-test"; fi

# Uninstall on a network: the API data of each site goes.
site=$(wp site create --slug=api-ms-uninstall --porcelain | tail -1)
url2=$(wp site list --site__in="$site" --field=url | tail -1)
for u in "" "$url2"; do
	wp ${u:+--url=$u} eval 'oryxseo_api_set_enabled( true ); oryxseo_api_key_create( array( "name" => "Uninstall", "scopes" => array( "seo:read" ) ), 1 );' >/dev/null
done
[[ "$(wp --url="$url2" option get oryxseo_api_enabled)" == "1" ]] && ok "the second site has API data before the uninstall" || bad "API data on the second site"
wp plugin deactivate oryxseo --network >/dev/null
wp plugin uninstall oryxseo --skip-delete >/dev/null
for u in "" "$url2"; do
	left=$(wp ${u:+--url=$u} eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"%oryxseo_api%\"" );')
	[[ "$left" == "0" ]] && ok "uninstall removed the API data of ${u:-the main site}" || bad "uninstall left $left API options on ${u:-the main site}"
done
wp site delete "$site" --yes >/dev/null
wp plugin activate oryxseo --network >/dev/null

echo
echo "Result: ${passes} passed, ${fails} failed"
[[ $fails -eq 0 ]]
