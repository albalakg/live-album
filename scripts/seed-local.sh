#!/usr/bin/env bash
# Seed a local SnapShare API in apps/api.
# Usage: bash scripts/seed-local.sh
# Override the app path with SNAPSHARE_SERVER=/path/to/laravel if needed.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SERVER="${SNAPSHARE_SERVER:-$ROOT/apps/api}"
PHOTOS="$ROOT/apps/web/public/assets/marketing/album-02.jpg,$ROOT/apps/web/public/assets/marketing/album-03.jpg,$ROOT/apps/web/public/assets/marketing/album-13.jpg,$ROOT/apps/web/public/assets/marketing/photo-hat.jpg"

if [[ ! -f "$SERVER/artisan" ]]; then
  echo "Laravel app not found at $SERVER (expected apps/api/artisan)." >&2
  exit 1
fi

cd "$SERVER"
cp "$ROOT/scripts/LocalHostSeeder.php" "$SERVER/database/seeders/LocalHostSeeder.php"
export SNAPSHARE_PHOTOS="$PHOTOS"
php artisan db:seed --class=LocalHostSeeder --force
echo "Host: host@snapshare.test / Test1234!"
echo "Empty account: empty@snapshare.test / Test1234!"
echo "Guest album path: amit-gal"
