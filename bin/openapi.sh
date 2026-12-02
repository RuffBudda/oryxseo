#!/usr/bin/env bash
# Write docs/openapi.json from the route registry of the data API (includes/api-data.php).
# Needs the test site in .dev/ (docker compose up -d). tests/integration/run.sh checks that the file is byte-identical
# to what the route /wp-json/oryxseo/data/v1/openapi.json serves.
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose -f .dev/docker-compose.yml run --rm -T cli wp eval 'echo oryxseo_api_openapi_json();' 2>/dev/null >docs/openapi.json.tmp
python3 -c "import json,sys; json.load(open(sys.argv[1]))" docs/openapi.json.tmp
mv docs/openapi.json.tmp docs/openapi.json
echo "docs/openapi.json ($(wc -c <docs/openapi.json) bytes)"
