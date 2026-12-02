#!/usr/bin/env bash
# Upgrade test: install an older release zip (default dist/oryxseo-1.0.0.zip, from the GitHub releases), make data,
# put the files of the current version over it (as a plugin update does), run the upgrade and check that the data
# stays. Runs on the test site in .dev/ in a second plugin folder (oryxseo-upgrade); the development plugin is
# deactivated during the test and active again at the end. The test starts as a site of the old version (no data
# version, no data API options) and deletes its data at the end. Use a throwaway site only.
#   tests/integration/upgrade.sh [path/to/old.zip]
set -u
cd "$(dirname "$0")/../.."
OLD_ZIP="${1:-dist/oryxseo-1.0.0.zip}"
COMPOSE=(docker compose -f .dev/docker-compose.yml)
fails=0
passes=0
ok() { echo "ok   $*"; passes=$((passes + 1)); }
bad() { echo "FAIL $*"; fails=$((fails + 1)); }
wp() { "${COMPOSE[@]}" run --rm cli wp "$@" 2>/dev/null; }
[[ -f "$OLD_ZIP" ]] || { echo "Old zip not found: $OLD_ZIP" >&2; exit 2; }
new_zip=$(bin/build-zip.sh | head -1 | cut -d" " -f1)
dir=/var/www/html/wp-content/plugins/oryxseo-upgrade
unpack() {
	"${COMPOSE[@]}" cp "$1" wordpress:/tmp/oryxseo-upgrade.zip >/dev/null 2>&1
	"${COMPOSE[@]}" exec -T wordpress sh -c "rm -rf /tmp/oryxseo-unzip $dir && mkdir -p /tmp/oryxseo-unzip && php -r '\$z=new ZipArchive; \$z->open(\"/tmp/oryxseo-upgrade.zip\"); \$z->extractTo(\"/tmp/oryxseo-unzip\");' && mv /tmp/oryxseo-unzip/oryxseo $dir && chown -R www-data:www-data $dir && rm -rf /tmp/oryxseo-unzip /tmp/oryxseo-upgrade.zip"
}

echo "== Install $(basename "$OLD_ZIP") and make data"
wp plugin deactivate oryxseo >/dev/null
wp option delete oryxseo_db_version oryxseo_api_enabled oryxseo_api_keys oryxseo_api_secret oryxseo_api_events >/dev/null
unpack "$OLD_ZIP"
wp plugin activate oryxseo-upgrade >/dev/null
old_version=$(wp eval 'echo ORYXSEO_VERSION;')
[[ "$old_version" == "1.0.0" ]] && ok "old version active: $old_version" || bad "old version: $old_version"
pid=$(wp post create --post_type=post --post_status=publish --post_title="Upgrade test" --porcelain | tail -1)
wp eval "
update_post_meta( $pid, 'oryxseo_title', 'Upgrade title' );
update_post_meta( $pid, 'oryxseo_focuskw', 'upgrade keyphrase' );
oryxseo_save_settings( array( 'separator' => '|', 'org' => array( 'type' => 'Organization', 'name' => 'Upgrade Test Org' ) ) );
oryxseo_redirect_save( array( 'source' => '/upgrade-old/', 'dest' => '/upgrade-new/', 'code' => 301 ) );
update_option( 'oryxseo_404_log', array( '/upgrade-missing/' => array( 2, time() - 60, time() ) ), false );
" >/dev/null
created=$(wp eval 'foreach ( oryxseo_redirects() as $r ) { if ( "/upgrade-old/" === $r["source"] ) { echo $r["created"]; } }')
[[ "$(wp option get oryxseo_db_version)" == "1" ]] && ok "data version 1 before the update" || bad "data version before the update"

echo "== Put the files of $(basename "$new_zip") over the old files"
unpack "$new_zip"
[[ "$(wp eval 'echo ORYXSEO_VERSION;')" == "$(sed -n 's/^ \* Version: *//p' oryxseo.php | tr -d '[:space:]')" ]] && ok "new files active" || bad "new files"
wp eval 'do_action( "admin_init" );' >/dev/null
[[ "$(wp option get oryxseo_db_version)" == "2" ]] && ok "the upgrade routine ran: data version 2" || bad "data version after the update: $(wp option get oryxseo_db_version)"
[[ "$(wp post meta get "$pid" oryxseo_title)" == "Upgrade title" && "$(wp post meta get "$pid" oryxseo_focuskw)" == "upgrade keyphrase" ]] && ok "SEO fields kept" || bad "SEO fields"
[[ "$(wp eval 'echo oryxseo_setting( "separator" ) . "/" . oryxseo_setting( "org.name" );')" == "|/Upgrade Test Org" ]] && ok "settings kept" || bad "settings"
red=$(wp eval 'foreach ( oryxseo_redirects() as $r ) { if ( "/upgrade-old/" === $r["source"] ) { echo $r["dest"], " ", $r["code"], " ", $r["created"], " ", $r["modified"] ?? "none"; } }')
[[ "$red" == "/upgrade-new/ 301 $created $created" ]] && ok "redirect kept, modified = created after the upgrade" || bad "redirect after the upgrade: $red (created $created)"
[[ "$(wp eval 'echo isset( get_option( "oryxseo_404_log" )["/upgrade-missing/"] ) ? "yes" : "no";')" == "yes" ]] && ok "404 log kept" || bad "404 log"
[[ "$(wp eval 'echo get_role( "editor" )->has_cap( "oryxseo_redirects" ) ? "yes" : "no";')" == "yes" ]] && ok "capabilities kept" || bad "capabilities"
[[ "$(wp eval 'echo oryxseo_api_enabled() ? "on" : "off";')" == "off" ]] && ok "the data API is off after the update" || bad "data API on after the update"
[[ "$(wp eval 'rest_get_server(); echo count( array_filter( array_keys( rest_get_server()->get_routes() ), "oryxseo_api_is_own_route" ) );')" == "0" ]] && ok "no data API routes after the update" || bad "data API routes after the update"

echo "== Clean up"
wp eval "
wp_delete_post( $pid, true );
oryxseo_redirect_delete( array_keys( array_filter( oryxseo_redirects(), static function ( \$r ) { return 0 === strpos( \$r['source'], '/upgrade-' ) || $pid === (int) \$r['post']; } ) ) );
delete_option( 'oryxseo_404_log' );
delete_option( ORYXSEO_OPTION );
" >/dev/null
wp plugin deactivate oryxseo-upgrade >/dev/null
"${COMPOSE[@]}" exec -T wordpress rm -rf "$dir"
wp plugin activate oryxseo >/dev/null
[[ "$(wp plugin get oryxseo --field=status)" == "active" ]] && ok "development plugin active again" || bad "development plugin"

echo
echo "Result: ${passes} passed, ${fails} failed"
[[ $fails -eq 0 ]]
