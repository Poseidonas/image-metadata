#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MAIN="$(grep -lsE '^[[:space:]]*\*[[:space:]]*Plugin Name:' "$ROOT"/*.php | head -n1)"

if [[ -z "$MAIN" ]]; then
	echo "No file with a Plugin Name header found in $ROOT" >&2
	exit 1
fi

SLUG="$(basename "$MAIN" .php)"
VERSION="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([0-9][^[:space:]]*).*/\1/p' "$MAIN" | head -n1)"

if [[ -z "$VERSION" ]]; then
	echo "Version header not found in $MAIN" >&2
	exit 1
fi

DIST="$ROOT"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

rm -f "$DIST/$SLUG.zip"

rsync -a --exclude-from="$ROOT/.distignore" --exclude="*.zip" --exclude=".*" "$ROOT/" "$STAGE/$SLUG/"
find "$STAGE" \( -name '.DS_Store' -o -name '._*' -o -name '__MACOSX' \) -prune -exec rm -rf {} + 2>/dev/null || true

(
	cd "$STAGE"
	COPYFILE_DISABLE=1 zip -X -r -q "$DIST/$SLUG.zip" "$SLUG"
)

if unzip -l "$DIST/$SLUG.zip" | awk 'NR>3 {print $4}' | grep -Eq '(^|/)(\.|__MACOSX)'; then
	echo "Hidden or metadata files found inside the archive:" >&2
	unzip -l "$DIST/$SLUG.zip" | awk 'NR>3 {print $4}' | grep -E '(^|/)(\.|__MACOSX)' >&2
	exit 1
fi

echo "Built $DIST/$SLUG.zip (version $VERSION)"
unzip -l "$DIST/$SLUG.zip"
