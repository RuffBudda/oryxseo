# Release procedure

## 1 Prepare the version

1. Change the version in these places. Use the same number in each:
   - `oryxseo.php`: the header `Version:` and the constant `ORYXSEO_VERSION`.
   - `readme.txt`: `Stable tag:`, and a new entry under `== Changelog ==` and `== Upgrade Notice ==`.
   - `CHANGELOG.md`: a new section.
2. When the scoring rules changed, increase `SCORE_VERSION` in `assets/js/analysis.js` and `ORYXSEO_SCORE_VERSION` in `includes/data.php` (see [scoring.md](scoring.md)).
3. When the stored data changes, increase `ORYXSEO_DB_VERSION` in `includes/install.php` and add a step to `oryxseo_upgrade()`.
4. Update `Tested up to:` in `readme.txt` to the newest WordPress version that you tested.
5. Make the translation template again. The `cli` container cannot write into the plugin folder, so it writes to `/tmp` and prints the file:

   ```sh
   cd .dev && docker compose run --rm -T cli sh -c 'cd wp-content/plugins/oryxseo && wp i18n make-pot . /tmp/oryxseo.pot --slug=oryxseo --domain=oryxseo --exclude=.dev,tests,dist,docs,bin,node_modules >/dev/null && cat /tmp/oryxseo.pot' > ../languages/oryxseo.pot
   ```

6. Make the OpenAPI file of the data API again: `bin/openapi.sh`. It writes `docs/openapi.json` (the version of the plugin is in the file). When a route or a schema changed, update `docs/api.md` too.

## 2 Test

1. Start the test site (see [CONTRIBUTING.md](../CONTRIBUTING.md)).
2. Run `tests/integration/run.sh`. All checks must pass. It also checks that `docs/openapi.json` is byte-identical to the answer of `/openapi.json`.
3. Run `bin/plugin-check.sh`. It must show no errors and no warnings.
4. Run `bin/build-zip.sh`. Install `dist/oryxseo-<version>.zip` on a clean site and activate it.
5. Stop the test site: `cd .dev && docker compose down -v`.

## 3 Tag on GitHub

1. Commit the changes. Merge them to `main`.
2. Make the tag: `git tag -a v<version> -m "OryxSEO <version>"` and push it: `git push origin v<version>`.
3. Make a GitHub release from the tag. Attach `dist/oryxseo-<version>.zip`. Copy the section of `CHANGELOG.md` into the release notes.

## 4 First submission to WordPress.org

1. Log in to WordPress.org with the account of the owner. The account name must be in `Contributors:` of `readme.txt`.
2. Go to https://wordpress.org/plugins/developers/add/ and upload `dist/oryxseo-<version>.zip`.
3. Answer the e-mail of the review team. Make each change they ask for, then upload the new zip in the same thread.
4. After the approval, you get an SVN repository: `https://plugins.svn.wordpress.org/oryxseo/`.

## 5 Publish a version with SVN

The SVN repository has three folders: `trunk` (the current code), `tags/<version>` (one folder for each version) and `assets` (the images of the plugin page).

```sh
svn checkout https://plugins.svn.wordpress.org/oryxseo svn-oryxseo
cd svn-oryxseo

# 1. The code: replace trunk with the content of the release zip.
rm -rf trunk/*
unzip -q ../dist/oryxseo-<version>.zip -d /tmp/oryxseo-release
cp -R /tmp/oryxseo-release/oryxseo/. trunk/

# 2. The images of the plugin page (not in the zip).
cp ../.wordpress-org/*.png assets/

# 3. Add new files, remove deleted files.
svn add --force trunk assets
svn status | awk '/^!/ {print $2}' | xargs -r svn rm

# 4. The tag of the version.
svn cp trunk tags/<version>

# 5. Send it.
svn commit -m "OryxSEO <version>" --username <wordpress.org user name>
```

**NOTE:** WordPress.org uses the folder `tags/<Stable tag>`. The `Stable tag` of `trunk/readme.txt` must agree with a folder in `tags/`.

## 6 The images of the plugin page

The folder `.wordpress-org/` holds the files of the SVN folder `assets/`:

| File | Use |
|---|---|
| `icon-128x128.png`, `icon-256x256.png` | The icon in the directory |
| `banner-772x250.png`, `banner-1544x500.png` | The banner of the plugin page |
| `screenshot-1.png` … `screenshot-6.png` | The screenshots. The numbers agree with `== Screenshots ==` in `readme.txt`. `screenshot-6.png` is the same image as `docs/img/api-keys.png` |

To make new screenshots, use the test site at 1440 × 900 pixels with the content of a neutral demo site. Do not show personal data.
