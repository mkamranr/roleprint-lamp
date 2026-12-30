#!/usr/bin/env bash
# Builds the complete bundle: full source (tests and docs included) plus production
# dependencies in vendor/, ready to upload to shared hosting or to commit as a repository.
# Never included: .env, the local database, sessions, logs, uploads, exports, backups.
# Usage: bin/make-release.sh [output-dir]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/dist}"
VERSION="$(cat "$ROOT/VERSION")"
NAME="roleprint-$VERSION"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$OUT"
STAGE="$WORK/roleprint"
mkdir -p "$STAGE"

# Copy the source, leaving out development files and anything created at runtime.
tar -C "$ROOT" -cf - \
  --exclude='./.git' --exclude='./vendor' --exclude='./dist' \
  --exclude='./.env' --exclude='./.phpunit.result.cache' --exclude='./.phpunit.cache' --exclude='./node_modules' \
  --exclude='./storage/*.sqlite*' --exclude='./storage/sessions/sess_*' \
  --exclude='./storage/cache/*' --exclude='./storage/logs/*.log' \
  --exclude='./storage/private/uploads/*' --exclude='./storage/exports/*' \
  --exclude='./storage/backups' --exclude='./storage/updates' --exclude='./storage/migrated-version' --exclude='./storage/migrate.lock' --exclude='./storage/installed.lock' --exclude='./storage/install-code.txt' \
  . | tar -C "$STAGE" -xf -

# Keep the protective files in runtime folders.
for f in exports/.htaccess exports/.gitignore private/uploads/.gitignore cache/.gitignore cache/.htaccess \
         logs/.gitignore logs/.htaccess sessions/.gitignore sessions/.htaccess; do
  mkdir -p "$(dirname "$STAGE/storage/$f")"
  cp "$ROOT/storage/$f" "$STAGE/storage/$f"
done

# Production dependencies only. Composer falls back to git clones when it cannot
# download zips; strip their .git folders so the bundle stays small.
(cd "$STAGE" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet)
find "$STAGE/vendor" -name .git -type d -prune -exec rm -rf {} +

# Plain, predictable permissions (some source files arrive as owner-only).
find "$STAGE" -type d -exec chmod 755 {} +
find "$STAGE" -type f -exec chmod 644 {} +
chmod 755 "$STAGE/bin/"*

# GitHub rejects files over 100 MB and warns above 50 MB.
if find "$STAGE" -type f -size +50M | grep -q .; then
  echo "Files over 50 MB found:"; find "$STAGE" -type f -size +50M; exit 1
fi

# Sanity check: every PHP file in the app parses.
find "$STAGE/app" "$STAGE/config" "$STAGE/routes" "$STAGE/public" "$STAGE/database" -name '*.php' -print0 \
  | xargs -0 -n1 php -l >/dev/null

rm -f "$OUT/$NAME.zip"
(cd "$WORK" && zip -qr -X "$OUT/$NAME.zip" roleprint)
echo "$OUT/$NAME.zip ($(du -h "$OUT/$NAME.zip" | cut -f1))"
