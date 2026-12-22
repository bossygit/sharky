#!/usr/bin/env bash
# Étapes exécutées sur le serveur APRÈS le rsync du code (voir .github/workflows/deploy.yml) :
#   ssh <serveur> "bash -l -s -- <racine_laravel>" < deploy/post-deploy.sh
#
# Toute erreur arrête le script et fait échouer le déploiement : plus aucun « || true »
# ne masque un échec. La base a été sauvegardée juste avant (deploy/backup-database.sh).
set -euo pipefail

ROOT="${1:?racine Laravel manquante}"
cd "$ROOT"
echo "PHP $(php -r 'echo PHP_VERSION;') ($(command -v php))"

# Dépendances (optimisées, sans dev)
composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader --no-progress

# Caches Laravel
php artisan config:cache
php artisan route:cache
php artisan view:cache
[ -L public/storage ] || php artisan storage:link

# Schéma
php artisan migrate --force --no-interaction

# Recherche. Avec SCOUT_DRIVER=database (cas actuel), la recherche lit directement la
# base : il n'y a rien à indexer. Avec Meilisearch, on réindexe le catalogue et les synonymes.
SCOUT_DRIVER="$(php -r '$c = require "bootstrap/cache/config.php"; echo $c["scout"]["driver"] ?? "";')"
if [ "$SCOUT_DRIVER" = "meilisearch" ]; then
  php artisan search:index-products
  php artisan search:sync-synonyms
fi
# Code de sortie non nul si Meilisearch est configuré mais injoignable ou désynchronisé.
php artisan search:health

# Copies allégées (WebP) des images pas encore traitées. Durée bornée : le reste est fait au
# déploiement suivant. Un échec n'arrête pas la mise en ligne : les originaux restent servis.
php artisan catalog:generate-image-variants --max-seconds=420 \
  || echo "::warning::copies allégées des images incomplètes"

# Worker de queue (enrichissement, commandes) : redémarrage propre au prochain job
php artisan queue:restart

# Scripts de debug retirés du dépôt (QUAL-03) : le rsync sans --delete laissait leurs copies.
rm -f count_products.php debug_behavior.php debug_search.php fix_status.php \
  get_variant.php process_enrichment.php test_demand.php test_nvidia.php

# Permissions
chmod -R 755 storage bootstrap/cache

echo "Deploy OK"
