#!/usr/bin/env bash
# Installs a throwaway Drupal site on SQLite, applies a recipe, switches on
# every gov feature and runs the smoke test. Used by CI; runs locally too.
set -euo pipefail
cd "$(dirname "$0")/.."
DRUSH=vendor/bin/drush
DB="sqlite://sites/default/files/.ht.sqlite"
find web -name ".ht.sqlite*" -delete; rm -f web/sites/default/settings.php
chmod -R u+w web/sites/default || true
$DRUSH site:install minimal --db-url="$DB" -y --account-pass=admin --site-name="Gov Test"
$DRUSH recipe ../recipes/gov_municipal_standard
$DRUSH en -y gov_tourism gov_econdev
test "$($DRUSH cget system.theme default --format=string)" = "gov_base"
$DRUSH php:script tests/smoke.php
echo "All gov checks passed."
