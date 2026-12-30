#!/bin/sh
set -eu
test -f vendor/autoload.php
test -f public/assets/chart.umd.min.js
archive=${1:-Meeha-Nosh-local.zip}
test ! -e "$archive" || { echo "Choose a new filename for the ZIP."; exit 1; }
php bin/schema.php | cmp - database/meeha-empty.sql
zip -qr "$archive" app bin public vendor migrations database tests .env.example composer.json composer.lock package.json package-lock.json build.sh package.sh README.md LOCAL-SETUP.md CHANGELOG.md docs AGENTS.md .gitignore .github -x '*/.DS_Store' '*.log' '*/.git/*' '*.ufm.json' '*.afm.json' '*.key' '*.enc' '*/.env'
unzip -tq "$archive"
