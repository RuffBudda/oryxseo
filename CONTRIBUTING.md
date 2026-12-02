# Contributing to OryxSEO

Thank you for your help. Read this page before you open a pull request.

## Rules

- Each function, constant, hook, option, meta key, script handle and CSS class starts with `oryxseo` (`ORYXSEO_` for constants).
- Sanitize each input, escape each output late, and check a nonce and a capability for each change.
- Each user-facing string is translatable with the text domain `oryxseo` (PHP and JavaScript).
- The code must run on PHP 7.4 and WordPress 6.5.
- No AI features, no tracking, no requests to outside services without an opt-in and a note in "External services" of `readme.txt`.
- A new route of the data API goes into the registry `oryxseo_api_routes()` with a scope and a schema. Then run `bin/openapi.sh` and update `docs/api.md`.
- The JavaScript has no build step. Use the `wp.*` globals and `wp.element.createElement`.
- When you change a scoring rule, change `SCORE_VERSION` and `ORYXSEO_SCORE_VERSION` and add a test case.
- Write documentation in short, plain sentences: one instruction in each sentence, active voice.

## The test site

The folder `.dev/` has a Docker Compose file for a throwaway WordPress site on `127.0.0.1:8494`. The plugin folder is mounted into it.

```sh
cd .dev
docker compose up -d
docker compose run --rm cli wp core install --url=http://localhost:8494 --title="OryxSEO Test" --admin_user=admin --admin_password=admin --admin_email=admin@example.invalid --skip-email
docker compose run --rm cli wp rewrite structure "/%postname%/" --hard
docker compose run --rm cli wp plugin install plugin-check classic-editor
docker compose run --rm cli wp plugin activate oryxseo
```

Open http://localhost:8494/wp-admin/ (user `admin`, password `admin`). Another port: `ORYXSEO_PORT=8500 docker compose up -d`.

When you are done, stop the site and delete its data:

```sh
cd .dev && docker compose down -v
```

## Tests

```sh
node --test tests/unit/          # unit tests of the analysis
tests/integration/run.sh         # all checks; the test site must run
bin/openapi.sh                   # write docs/openapi.json after a change of the data API
bin/plugin-check.sh              # Plugin Check on the release zip
```

Each pull request must pass these three commands.

## Pull requests

1. Make a branch from `main`.
2. Make one change in each pull request.
3. Add or change the tests.
4. Add a line to `CHANGELOG.md` under "Unreleased".
5. By contributing, you agree that your contribution is licensed under GPL-3.0-or-later.
