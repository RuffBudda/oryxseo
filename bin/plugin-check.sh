#!/usr/bin/env bash
# Run the official Plugin Check on the release zip (not on the development folder with its tests).
# Needs the test site in .dev/ (docker compose up -d) with the plugin "plugin-check" installed.
set -euo pipefail
cd "$(dirname "$0")/.."
build_out=$(bin/build-zip.sh)
zip=$(printf "%s\n" "$build_out" | head -1 | cut -d" " -f1)
docker compose -f .dev/docker-compose.yml cp "$zip" wordpress:/tmp/oryxseo-check.zip
# Unpack into the shared WordPress volume, outside wp-content/plugins (the development folder is mounted there).
docker compose -f .dev/docker-compose.yml exec -T wordpress sh -c 'd=/var/www/html/wp-content/oryxseo-check; rm -rf $d && mkdir -p $d && php -r "\$z=new ZipArchive; \$z->open(\"/tmp/oryxseo-check.zip\"); \$z->extractTo(\"$d\");" && chmod -R a+rX $d'
docker compose -f .dev/docker-compose.yml run --rm cli wp plugin check /var/www/html/wp-content/oryxseo-check/oryxseo --include-experimental "$@" 2>&1 | grep -v '^ Container' || true
docker compose -f .dev/docker-compose.yml exec -T wordpress rm -rf /var/www/html/wp-content/oryxseo-check /tmp/oryxseo-check.zip
