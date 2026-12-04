# Sharky — moteur e-commerce de Nasande

Sharky est le moteur technique des boutiques en ligne **Nasande** (République du Congo). Il gère le catalogue, la recherche, le panier, les commandes, les paiements (paiement à la livraison et Mobile Money), le suivi du comportement des visiteurs, l'analyse de la demande non satisfaite et l'enrichissement des fiches produit par IA.

Deux vitrines partagent ce moteur :

| Vitrine | Branche | Hébergement | Base de données |
|---|---|---|---|
| **Nasande** — boutique généraliste (catalogue issu de Drupal) | `main` | nasande.cg, Planethoster (cPanel), déployée par `.github/workflows/deploy.yml` | MySQL |
| **Nasande Vins** — cave en ligne | `feat/nasande-vins` | Render (Docker), `render.yaml` | PostgreSQL |

> Les deux branches ont fortement divergé (vues, catalogue, configuration d'hébergement). Un correctif du moteur doit être reporté et **adapté** sur chacune.

Documents de référence :

- [`AUDIT_TECHNIQUE.md`](AUDIT_TECHNIQUE.md) : audit de décembre 2026 (constats, criticité, suivi des corrections).
- [`CHANGELOG_TECHNIQUE.md`](CHANGELOG_TECHNIQUE.md) : modifications réalisées, lot par lot, avec le bilan des tests.
- [`ROADMAP_TECHNIQUE.md`](ROADMAP_TECHNIQUE.md) : priorités à venir et décisions en attente.
- [`ARCHITECTURE.md`](ARCHITECTURE.md) : vision et décisions d'origine. Certaines ne sont pas (encore) appliquées : voir son en-tête.
- [`deploy/README.md`](deploy/README.md) (Planethoster) et [`deploy/RENDER.md`](deploy/RENDER.md) (Render) : déploiement.

---

## Stack

| Élément | Utilisé réellement |
|---|---|
| PHP | 8.3 en production, `^8.2` requis (`composer.json` fige la plateforme à 8.3) |
| Framework | Laravel 12 |
| Vues | Blade (SSR). CSS statique `public/css/vins.css` sur la vitrine vins. HTMX (via unpkg) sur `main` uniquement. |
| Front build | Vite 7 + Tailwind CSS 4 (installés ; peu utilisés par les vues actuelles) |
| Recherche | SQL par défaut (`SCOUT_DRIVER=database`). Meilisearch possible (`SCOUT_DRIVER=meilisearch`), avec retour automatique et **journalisé** vers SQL |
| Queue / cache | `database` (pas de Redis en production) |
| Qualité | PHPUnit 11, Pint, Larastan (niveau 5), GitHub Actions |

## Architecture

Code métier découpé en modules sous `app/Modules/<Module>/`, sur le modèle :

```
Application/      services applicatifs, commandes artisan (*Command.php, chargées automatiquement)
Contracts/        interfaces exposées aux autres modules
Domain/           modèles, enums, événements, services de domaine
Http/             contrôleurs
Infrastructure/   adaptateurs externes (paiement, LLM, recherche web)
resources/views/  vues Blade, espace de noms "<module>::"
routes/           web.php / api.php, chargés par App\Providers\ModuleServiceProvider
```

Les migrations se trouvent dans `database/migrations/modules/<module>/`.

| Module | Responsabilité |
|---|---|
| **Catalog** | Produits, variantes, marques, catégories, médias. URLs canoniques `/produits/{slug}` et URLs Drupal historiques (redirection 301). Sanitisation du HTML des descriptions. Traitement sûr des images. |
| **Search** | Recherche (SQL ou Meilisearch), synonymes, journal des recherches. Publie `SearchReturnedNoResults`. |
| **Behavior** | Session visiteur anonyme (cookie `nasande_sid`), tracking des pages vues (après la réponse), beacon client, conservation des données. |
| **Demand** | Demande non satisfaite (recherches sans résultat → signaux → clusters). S'abonne à `SearchReturnedNoResults`. |
| **Commerce** | Panier, checkout, commandes (états contrôlés + historique), paiements (contrat `PaymentProvider`), webhooks idempotents, confirmation manuelle des paiements. |
| **Enrichment** | Brouillons de fiches produit générés par IA (DeepSeek ou NVIDIA + recherche Brave), revus par un humain avant publication. |
| **SEO** | `sitemap.xml`, `robots.txt`, `llms.txt`. |
| **Admin** | Back-office (composition des autres modules). Rôles et capacités (`Admin\Domain\Authorization`). |
| **Observability** | Journal d'événements de domaine (`domain_events`). |

**Règle entre modules** : un module ne dépend pas des détails internes d'un autre. Il passe par un événement de domaine (ex. Search → Demand) ou par un service public. L'Admin, couche de composition, peut lire tous les modules. Les dépendances directes restantes sont listées dans `AUDIT_TECHNIQUE.md` (ARCH-01) et dans la feuille de route.

## Installation locale

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # SQLite par défaut en local
php artisan migrate
php artisan db:seed --class=VinsCatalogSeeder   # catalogue de démonstration (vitrine vins)
php artisan admin:create-user --email=vous@exemple.cg --password='…' --role=admin
npm ci && npm run build
php artisan serve
```

> Pour profiter de la détection des requêtes N+1 (`Model::preventLazyLoading`), gardez `APP_ENV=local` en développement.

## Configuration

Variables propres à Sharky, en plus des variables Laravel habituelles. Les fichiers `.env.example` et `.env.production.example` en donnent la liste commentée.

| Variable | Rôle | Défaut |
|---|---|---|
| `TRUSTED_PROXIES` | Proxies de confiance : vide = aucun (`X-Forwarded-*` ignorés), `*` = derrière une plateforme accessible uniquement par son proxy (Render), sinon liste d'IP ou CIDR | vide |
| `SESSION_SECURE_COOKIE` | Force `Secure` sur les cookies (sinon automatique en HTTPS) | — |
| `SCOUT_DRIVER` | `database` (SQL) ou `meilisearch` | `collection` (tests) |
| `MEILISEARCH_HOST`, `MEILISEARCH_KEY` | Si Meilisearch est utilisé | — |
| `AIRTEL_MONEY_ENABLED`, `AIRTEL_MONEY_MERCHANT_CODE`, `AIRTEL_MONEY_WEBHOOK_SECRET` | Airtel Money (instructions USSD ; webhook signé HMAC) | activé |
| `MTN_MOMO_ENABLED`, `MTN_MOMO_WEBHOOK_SECRET` | MTN MoMo (idem) | activé |
| `COMMERCE_DELIVERY_CITY`, `COMMERCE_SHIPPING_FEE` | Ville et frais de livraison par défaut (modifiables dans l'admin) | Brazzaville, 1500 |
| `BEHAVIOR_MARKET` | Marché cible enregistré sur les sessions | `CG` |
| `BEHAVIOR_COUNTRY_HEADER` | En-tête pays d'un CDN de confiance (ex. `CF-IPCountry`) ; vide = pays inconnu | vide |
| `BEHAVIOR_RETENTION_*_DAYS` | Durées de conservation appliquées par `behavior:prune --force` | 180, 365, 400, 365 |
| `LLM_PROVIDER`, `DEEPSEEK_*`, `NVIDIA_*`, `BRAVE_SEARCH_API_KEY` | Enrichissement IA (stub automatique sans clé) | — |
| `ANALYTICS_GA4_ID` | Google Analytics 4 (jamais chargé sur le checkout ni la page commande) | vide |
| `DRUPAL_EXPORT_DIR` | Export Drupal lu par `migrate:from-drupal` | `./out` |

## Back-office et rôles

Le back-office est servi sous `/admin`. Chaque rôle n'a que les capacités nécessaires : matrice dans `app/Modules/Admin/Domain/Authorization/Role.php`, une Gate Laravel par capacité.

| Rôle | Accès |
|---|---|
| `admin` | tout |
| `catalog-editor` | produits, marques, catégories, médias, revue de l'enrichissement IA |
| `order-manager` | commandes, statuts, confirmation des paiements, données client |
| `sales-manager` | frais de livraison et contacts, synonymes de recherche, demande |
| `analyst` | tableaux de bord, demande, liste des commandes **avec données client masquées** |
| `customer` | aucun accès au back-office |

Créer ou modifier un compte : `php artisan admin:create-user --email=… --password=… --role=<rôle>`.

## Commandes et paiements

- **Checkout invité** : il n'ouvre jamais de session. La commande est rattachée à un compte **client** existant ou nouveau, jamais à un compte du personnel.
- **Revérification sous verrou** : prix, disponibilité et stock sont revérifiés au moment de la commande. Le stock est **décompté à la commande** et restitué une seule fois en cas d'annulation.
- **États contrôlés** : `OrderStatus` et `PaymentStatus` définissent les transitions autorisées. Chaque changement est historisé (`order_status_history`). « Payé » ne s'obtient que par une preuve.
- **Mobile Money (MTN, Airtel)** : parcours **USSD manuel**. Le client reçoit des instructions et le paiement n'est **jamais** considéré comme confirmé automatiquement. Un gestionnaire le confirme dans l'admin avec l'**identifiant de transaction opérateur** (obligatoire, utilisable une seule fois) et un montant égal au total.
- **Webhooks** (`/webhooks/payments/{airtel,mtn}`) :
  - signature HMAC vérifiée en temps constant ;
  - anti-rejeu (`payment_webhook_events`), transaction et verrous ;
  - montant, devise et identifiant de transaction contrôlés ;
  - un statut intermédiaire ou un échec ne bloque jamais un succès ultérieur.
  - ⚠️ Les noms d'en-têtes et de champs n'ont pas encore été validés avec les contrats officiels des opérateurs (voir la feuille de route).

## Recherche

- **Moteur SQL** (production) : insensible aux accents et à la casse, mot par mot sur le titre, la marque, la catégorie, le SKU, la fiche produit et la description. Les synonymes de l'admin s'appliquent. Pas de tolérance aux fautes de frappe.
- **Meilisearch** : en cas d'indisponibilité, la recherche bascule vers SQL. La bascule est journalisée et comptée.
- `php artisan search:health` : moteur, état de l'index, bascules du jour. Code de sortie non nul en cas de problème.
- `php artisan search:evaluate` : pertinence mesurée sur `database/data/search-reference.json`. **À lancer avant et après toute modification de l'algorithme.**

## Tracking et données personnelles

- **Cookie `nasande_sid`** : UUID aléatoire, HttpOnly, SameSite=Lax, `Secure` en HTTPS, 30 jours.
- **Pages vues** : enregistrées **après** l'envoi de la réponse. Les URLs sont réduites aux paramètres utiles (`q`, `categorie`, `tri`, `page`, `utm_*`) et les URLs de commande sont masquées.
- **Beacon `/api/behavior/beacon`** : débit limité, corps de 16 Ko maximum, types et champs en liste blanche.
- **Géographie** : `market` (cible) est distinct de `country`, qui n'est renseigné que s'il est réellement détecté.
- **Conservation** : `php artisan behavior:prune` compte les lignes concernées ; `--force` les supprime. **Non planifiée** tant que les durées ne sont pas validées.

## Commandes utiles

| Commande | Effet |
|---|---|
| `admin:create-user` | Créer ou mettre à jour un compte du back-office (`--role`) |
| `vins:admin` | Créer ou promouvoir l'administrateur (déploiement Render) |
| `catalog:audit-html` | Lister, sans rien modifier, les descriptions altérées par la sanitisation |
| `catalog:audit-urls` | Vérifier que les URLs canoniques répondent 200 |
| `catalog:generate-image-variants` | Générer les dérivés 400w et 800w des images |
| `media:prune-orphans` | Lister les images orphelines (`--force` : supprimer celles du back-office) |
| `migrate:from-drupal` | Importer l'export Drupal |
| `search:health` / `search:evaluate` | Santé et pertinence de la recherche |
| `search:index-products` / `search:sync-synonyms` | Indexation et synonymes Meilisearch |
| `demand:project-clusters` | Recalculer les clusters de demande (planifiée toutes les heures) |
| `behavior:prune` | Conservation des données comportementales (`--force` pour supprimer) |
| `enrichment:backfill` | Lancer l'enrichissement IA des fiches incomplètes |

## Tests et qualité

```bash
php artisan test                                       # SQLite en mémoire (phpunit.xml)
./vendor/bin/pint --test                               # formatage
./vendor/bin/phpstan analyse --memory-limit=1G         # Larastan niveau 5 (baseline : phpstan-baseline.neon)
```

Tester sur un vrai moteur : les variables d'environnement l'emportent sur `phpunit.xml`.

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_DATABASE=sharky_test DB_USERNAME=… DB_PASSWORD=… php artisan test
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=sharky_test DB_USERNAME=… DB_PASSWORD=… php artisan test
```

⚠️ Ces commandes **effacent** la base visée (`RefreshDatabase`) : utilisez toujours une base dédiée aux tests.

**CI** (`.github/workflows/ci.yml`, toutes branches et PR) :

1. installation des dépendances ;
2. Pint (bloquant) ;
3. Larastan (bloquant) ;
4. tests sur SQLite, MySQL 8.4 et PostgreSQL 16 ;
5. réversibilité des migrations (`migrate:refresh`) ;
6. build Vite ;
7. audit des dépendances.

## Déploiement

- **nasande.cg** (`main`) : un push sur `main` lance `deploy.yml`, qui exécute les tests, `rsync`, `composer install --no-dev`, `migrate --force` et les caches. Runbook : [`deploy/README.md`](deploy/README.md).
- **Nasande Vins** (`feat/nasande-vins`) : Render construit le `Dockerfile` ; `docker/start.sh` lance les migrations et le seeder idempotent. Voir [`deploy/RENDER.md`](deploy/RENDER.md).

Après le déploiement des correctifs de l'audit :

1. Vérifier que les migrations sont passées (`php artisan migrate:status`).
2. Définir `TRUSTED_PROXIES` selon l'hébergement : vide sur Planethoster, `*` sur Render.
3. Contrôler les descriptions : `php artisan catalog:audit-html` (lecture seule).
4. Revoir les rôles des comptes du personnel (`admin:create-user --role=…`).
5. Vérifier la recherche : `php artisan search:health` et `php artisan search:evaluate`.
