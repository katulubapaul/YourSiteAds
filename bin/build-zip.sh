#!/usr/bin/env bash
# Build an installable plugin ZIP: dist/yourwordpressad-<version>.zip
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
VERSION="$(grep -m1 -E '^\s*\*\s*Version:' yourwordpressad.php | awk '{print $NF}')"
SLUG=yourwordpressad
BUILD_DIR="$ROOT/dist/$SLUG"

if [ "${SKIP_JS_BUILD:-0}" != "1" ]; then
  npm run build
fi
[ -f build/admin.js ] || { echo "build/admin.js missing. Run npm run build." >&2; exit 1; }

rm -rf "$ROOT/dist"
mkdir -p "$BUILD_DIR"
# Copy runtime files only (see .distignore for what is excluded).
tar --exclude-from="$ROOT/.distignore" --exclude=./dist -cf - . | tar -xf - -C "$BUILD_DIR"

cd "$ROOT/dist"
if command -v zip >/dev/null 2>&1; then
  zip -rq "$SLUG-$VERSION.zip" "$SLUG"
else
  python3 -c "import shutil; shutil.make_archive('$SLUG-$VERSION', 'zip', '.', '$SLUG')"
fi
rm -rf "$BUILD_DIR"
echo "Created dist/$SLUG-$VERSION.zip"
