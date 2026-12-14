#!/usr/bin/env bash
# Builds dist/qr-redirect-<version>.zip, the package WordPress installs: a `qr-redirect/`
# folder with the compiled admin app, without sources or tooling.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n 's/^ \* Version: *//p' qr-redirect.php | tr -d '[:space:]')
[ -n "$version" ] || { echo "No Version in qr-redirect.php" >&2; exit 1; }
main=$(cat qr-redirect.php)
[[ "$main" == *"define('QR_REDIRECT_VERSION', '$version')"* ]] || { echo "QR_REDIRECT_VERSION does not match Version $version" >&2; exit 1; }

# The admin app is built only when package.json has a build script.
has_app=$(node -e "process.stdout.write(require('./package.json').scripts?.build ? '1' : '0')" 2>/dev/null || echo 0)

if [ "${SKIP_BUILD:-0}" != "1" ]; then
    if [ "$has_app" = "1" ]; then
        npm ci --no-audit --no-fund
        npm run build
    fi
fi
if [ "$has_app" = "1" ]; then
    [ -f build/admin.js ] || { echo "build/admin.js missing: run npm run build" >&2; exit 1; }
fi

rm -rf dist && mkdir -p dist/qr-redirect
rsync -a --exclude-from=.distignore ./ dist/qr-redirect/
# What the plugin cannot run without: refuse a zip that lacks it.
for required in qr-redirect.php includes/Plugin.php build/admin.js \
    lib/chillerlan/php-qrcode/src/QRCode.php lib/chillerlan/php-settings-container/src/SettingsContainerAbstract.php; do
    [ -f "dist/qr-redirect/$required" ] || { echo "The zip would lack $required: check .distignore" >&2; exit 1; }
done
(cd dist && zip -qr "qr-redirect-$version.zip" qr-redirect)
rm -rf dist/qr-redirect
echo "dist/qr-redirect-$version.zip"
