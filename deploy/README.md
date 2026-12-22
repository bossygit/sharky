# Runbook de déploiement — Nasande (prod)

Hébergement cible : **Linux + Apache + MySQL** (mutualisé ou VPS). Pas de Redis/Meilisearch
en prod : la recherche utilise le driver **Scout "database"** et la queue le driver **"database"**.

## 0. Prérequis serveur
- PHP 8.2+ avec extensions : mbstring, intl, sqlite3 (pour tests), gd, curl, bcmath, xml, zip.
- MySQL 5.7+ (ou 8) ; Apache avec `mod_rewrite`, `mod_headers`, `mod_expires`, `mod_deflate`/`brotli`.
- Composer, `mysqldump` (sauvegarde avant chaque déploiement), accès SSH. Node n'est pas
  nécessaire sur le serveur : les assets sont construits par la CI.
- Domaine `nasande.cg` pointant sur le serveur ; SSL (Let's Encrypt) **obligatoire** (HSTS posé).

## 1. Premier déploiement
```bash
# 1. Récupérer le code (ou laisser le CI/rsync le faire)
git clone <repo> /var/www/nasande
cd /var/www/nasande

# 2. Fichier d'environnement
cp .env.production.example .env
#   -> remplir TOUTES les valeurs (DB, MAIL, DEEPSEEK, BRAVE, paiements)

# 3. Clé d'application (À NE PAS RÉUTILISER la locale)
php artisan key:generate --force

# 4. Dépendances
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# 5. Base de données
php artisan migrate --force
#   (importer le catalogue Drupal si besoin : php artisan migrate:from-drupal)

# 6. Storage + caches
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 7. Recherche : rien à indexer avec SCOUT_DRIVER=database (lecture directe en base).
#    Avec Meilisearch : php artisan search:index-products && php artisan search:sync-synonyms
php artisan search:health

# 8. Permissions
chmod -R 755 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# 9. Worker de queue (voir §3)
```

## 2. Apache — DocumentRoot
Pointer `DocumentRoot` sur `/var/www/nasande/public`. Le `public/.htaccess` (livré)
gère déjà : front-controller, **www→non-www (301)**, **HTTP→HTTPS (301)**, headers
sécurité (HSTS, CSP, X-Frame-Options…), cache navigateur, compression.

## 3. Worker de queue (CRITIQUE — sinon l'enrichissement ne tourne pas)
`EnrichProductJob` est `ShouldQueue` : il atterrit dans la table `jobs` MySQL et
nécessite un worker continu. Deux options :

**Option A — Supervisor (recommandé, VPS)**
```bash
sudo cp deploy/supervisor-nasande-worker.conf /etc/supervisor/conf.d/nasande-worker.conf
sudo sed -i 's#/chemin/absolu/vers/nasande#/var/www/nasande#' /etc/supervisor/conf.d/nasande-worker.conf
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status nasande-worker
```

**Option B — Cron (mutualisé sans Supervisor)**
```bash
# crontab -e  ->  * * * * * /var/www/nasande/deploy/cron-worker.sh
```

Vérifier : `php artisan queue:work database --once` doit consommer un job.

## 3 bis. Alertes « retour en stock » par WhatsApp
Sur la fiche d'un produit indisponible, le visiteur laisse son numéro WhatsApp. Dès que le
produit redevient commandable (stock remis, « sur commande », variante réactivée, produit
publié), ses alertes passent « à prévenir ».

- **Sans configuration** : l'admin (Ventes → Alertes stock) liste les clients à prévenir.
  « Envoyer sur WhatsApp » ouvre la conversation avec le message pré-rempli (envoyé depuis le
  WhatsApp de la boutique) et marque l'alerte comme envoyée.
- **Envoi automatique** (API WhatsApp Business de Meta, payante au message) :
  1. Dans le gestionnaire WhatsApp de Meta, créer un modèle **Utilitaire**, langue *Français*,
     nommé `retour_en_stock`, corps :
     `Bonne nouvelle : {{1}} est de nouveau disponible sur nasande.cg. Commandez-le ici : {{2}}`
     `Vous recevez ce message car vous avez demandé à être prévenu(e) de son retour.`
  2. Renseigner `WHATSAPP_CLOUD_TOKEN` (jeton d'un utilisateur système, permanent) et
     `WHATSAPP_CLOUD_PHONE_NUMBER_ID` dans `.env`, puis `php artisan config:cache`.
  3. Les envois passent par la queue (`SendStockAlertJob`, 3 essais) : le worker du §3 est
     nécessaire. Un envoi en échec reste « à prévenir » dans l'admin, avec l'erreur.
- Rattrapage et purge : `php artisan stock-alerts:sweep` (planifié toutes les heures si
  `schedule:run` tourne en cron) libère les alertes des produits revenus par un autre chemin
  que l'admin et supprime les alertes envoyées depuis plus de 90 jours.

## 4. Déploiements suivants (via CI/CD)
Le push sur `main` déclenche `.github/workflows/deploy.yml`. Une pull request vers `main`
exécute les mêmes contrôles, sans déployer.

1. **Contrôles** : analyse statique Larastan (niveau 5, bloquante ; remarques antérieures
   gelées dans `phpstan-baseline.neon`, à lancer en local avec
   `./vendor/bin/phpstan analyse`), tests PHPUnit sous SQLite **et MySQL** (moteur de la prod),
   réversibilité des migrations (`migrate:refresh` sur MySQL), build Vite, Pint (non
   bloquant). Le déploiement n'a lieu que si les tests et le build passent.
   L'audit des dépendances (`composer audit`, `npm audit`) s'affiche en rouge en cas
   d'avis, sans bloquer un correctif urgent.
2. **Sauvegarde de la base** (`deploy/backup-database.sh`), **avant** tout changement.
   Si elle échoue, le déploiement s'arrête et la production reste intacte.
3. **rsync** du code (sans `--delete` : `.env`, `vendor`, `storage` sont préservés).
4. **Post-déploiement** (`deploy/post-deploy.sh`) : composer, caches, `migrate --force`,
   recherche (`search:health`), copies allégées des images (7 minutes au plus),
   `queue:restart`. Toute erreur fait échouer le job, sauf celle des images (simple
   avertissement : les originaux restent servis).
5. **Vérification** : `/up`, l'accueil et une recherche doivent répondre en 200.

Deux déploiements ne tournent jamais en même temps. Chaque déploiement apparaît dans
GitHub → Environments → `production`. Pour exiger une validation manuelle avant chaque
mise en production : Settings → Environments → production → *Required reviewers*.

### Sauvegardes
- Emplacement : `~/backups/nasande/` sur le serveur (hors du site web), fichiers
  `nasande-<date UTC>-<commit>.sql.gz` en lecture seule pour le compte (`0600`).
- Les **10** plus récentes sont conservées (`BACKUP_KEEP` dans `deploy.yml`).
- Le dump est vérifié (archive intègre, fin de dump présente) avant d'être retenu.
- Identifiants lus dans la configuration Laravel du serveur, passés à `mysqldump` par un
  fichier temporaire `0600` : le mot de passe n'apparaît ni dans les journaux ni dans la
  liste des processus.
- Sauvegarde manuelle, depuis la racine du site sur le serveur :
  `bash deploy/backup-database.sh "$PWD" ~/backups/nasande 10 manuel`

## 5. Paiements mobiles (Airtel Money / MTN MoMo)
Providers présents (`MtnMomoProvider`, `AirtelMoneyProvider`). Renseigner les clés
dans `.env` (voir `.env.production.example`). Commencer en `MTN_MOMO_ENVIRONMENT=sandbox`,
passer en `live` après validation opérateur. Le fallback **Cash on delivery** reste actif.

## 6. Rollback
- **Code seul** (aucune migration en cause) : `git revert <commit>` sur `main` (le push
  redéploie), ou revenir à un commit précédent par une pull request.
- **Migration à annuler** : sur le serveur, `php artisan migrate:rollback --step=1`
  (chaque migration est testée en aller-retour par la CI), puis revert du code.
- **Restaurer la base** (perte de données depuis la sauvegarde : dernier recours) :
  ```bash
  cd ~/nasande-site
  php artisan down
  ls -1t ~/backups/nasande/          # choisir la sauvegarde (date et commit dans le nom)
  gunzip -c ~/backups/nasande/<fichier>.sql.gz | mysql -u <utilisateur> -p <base>
  php artisan up
  ```
  Utilisateur, mot de passe et base : ceux de `.env` (`DB_USERNAME`, `DB_PASSWORD`,
  `DB_DATABASE`).

## 7. Commandes d'exploitation

Toutes sont en **lecture seule** sauf mention contraire.

| Commande | Rôle |
|---|---|
| `php artisan search:health` | Moteur de recherche actif, joignabilité et synchronisation de Meilisearch, bascules SQL du jour. Code de sortie non nul en cas de problème (utilisable en supervision). |
| `php artisan search:evaluate` | Pertinence de la recherche sur `database/data/search-reference.json` (requêtes réelles du catalogue). À lancer avant et après un changement de la recherche ; mettre le fichier à jour si un produit attendu est renommé ou dépublié. |
| `php artisan catalog:audit-html` | Liste les descriptions produits contenant du HTML dangereux (neutralisé à l'affichage). |
| `php artisan catalog:generate-image-variants` | **Écrit** les copies allégées (WebP) des images pas encore traitées ; ne modifie jamais les originaux. Lancée à chaque déploiement. `--force` recrée tout. |
| `php artisan media:prune-orphans` | Liste les images orphelines. `--force` supprime celles du back-office (jamais les médias Drupal). |
| `php artisan behavior:prune` | Compte les données de tracking au-delà des durées de `config/behavior.php`. `--force` supprime. **Ne pas planifier** avant validation des durées (métier et juridique). |

Les synonymes de recherche (admin → menu « Synonymes ») s'appliquent immédiatement à la recherche SQL : y saisir les termes locaux et les fautes fréquentes (ex. `maybeline` → `maybelline`).

## 8. Variables secrets (GitHub, pour le CI)
`SSH_HOST`, `SSH_USER`, `SSH_KEY` (clé privée déploy), `SSH_KNOWN_HOSTS`.
Jamais de `.env` complet dans GitHub.
