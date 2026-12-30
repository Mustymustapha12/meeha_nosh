#!/bin/sh
set -eu
test -f vendor/autoload.php
test -f public/assets/chart.umd.min.js
test ! -e Meeha-Nosh-staging.zip || { echo "Move the previous archive first."; exit 1; }
zip -qr Meeha-Nosh-staging.zip app bin public vendor migrations .env.example composer.json composer.lock README.md CHANGELOG.md docs -x '*/.DS_Store' '*.log' '*/.git/*'
unzip -tq Meeha-Nosh-staging.zip
