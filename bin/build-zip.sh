#!/usr/bin/env bash
# Build dist/oryxseo-<version>.zip with only the files that belong in the plugin (see .distignore).
# Run from anywhere: bin/build-zip.sh
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' oryxseo.php | head -1 | tr -d '[:space:]')
stable=$(sed -n 's/^Stable tag: *//p' readme.txt | tr -d '[:space:]')
if [[ "$version" != "$stable" ]]; then
	echo "Version in oryxseo.php ($version) and Stable tag in readme.txt ($stable) differ." >&2
	exit 1
fi
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/oryxseo" dist
# Copy the files, then remove each path of .distignore.
tar --exclude-vcs -cf - . | tar -xf - -C "$work/oryxseo"
while IFS= read -r line; do
	line="${line%%#*}"
	line="$(echo "$line" | xargs)"
	[[ -z "$line" ]] && continue
	if [[ "$line" == /* ]]; then
		rm -rf "$work/oryxseo${line}"
	else
		find "$work/oryxseo" -name "$line" -prune -exec rm -rf {} +
	fi
done < .distignore
out="dist/oryxseo-${version}.zip"
rm -f "$out"
(cd "$work" && zip -qr -X "$OLDPWD/$out" oryxseo)
echo "$out ($(du -h "$out" | cut -f1))"
unzip -l "$out" | tail -n +4 | head -n -2 | awk '{print $4}'
