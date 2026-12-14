#!/usr/bin/env bash
# Regenerates the translations: languages/qr-redirect.pot from the PHP and the built admin
# app, then the .mo and the JSON the admin app loads, for every languages/*.po.
#
# Run after `npm run build`. Needs Docker (WP-CLI's i18n commands in wordpress:cli).
# Updating an existing .po with new strings: msgmerge -U languages/qr-redirect-it_IT.po languages/qr-redirect.pot
#
# The descriptions of the abilities (Integrations/Abilities.php) stay in English on purpose:
# they are read by AI assistants, not shown to people.
set -euo pipefail
shopt -s nullglob
cd "$(dirname "$0")/.."

wp() { docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/p -w /p wordpress:cli-php8.3 wp "$@"; }

wp i18n make-pot . languages/qr-redirect.pot --slug=qr-redirect --domain=qr-redirect \
    --exclude=node_modules,vendor,lib,src,dist,docs,tests,design \
    --headers='{"Report-Msgid-Bugs-To":"https://github.com/frascella-dev/qr-redirect/issues"}'
wp i18n make-mo languages
rm -f languages/qr-redirect-*-*.json
wp i18n make-json languages --no-purge

# WordPress finds each JSON by the md5 of its script's path relative to the plugin
# (build/admin.js); WP-CLI names it after its own idea of the path. Rename and relabel.
md5of() { printf '%s' "$1" | md5sum 2>/dev/null | cut -d' ' -f1 || md5 -qs "$1"; }
for f in languages/qr-redirect-*-*.json; do
    locale=$(basename "$f" .json | sed -E 's/^qr-redirect-(.+)-[0-9a-f]{32}$/\1/')
    script='build/admin.js'
    target="languages/qr-redirect-$locale-$(md5of "$script").json"
    [ "$f" = "$target" ] && continue
    sed -E "s#\"source\":\"[^\"]*\"#\"source\":\"${script//\//\\\\/}\"#" "$f" > "$f.tmp" && rm "$f" && mv "$f.tmp" "$target"
    echo "$target ($script)"
done
