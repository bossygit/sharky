# Changelog technique — Sharky

Modifications issues de l'audit (`AUDIT_TECHNIQUE.md`). Les identifiants (SEC-01, PAY-02…) renvoient aux constats de l'audit.
Branche de travail : `audit/sharky-hardening`, issue de `feat/nasande-vins`. Rien n'est poussé sans accord.

---

## Lot 0 — Correctif critique et dépendances (2026-12-04)

### Sécurité

- **SEC-01 — Le checkout n'authentifie plus personne.**
  - **Avant** : `CheckoutController::store` appelait `Auth::login()` sur le compte correspondant à l'email saisi, admin compris, et écrasait son nom.
  - **Après** : `CustomerIdentityService::resolveForGuestCheckout()` rattache la commande à un compte `customer` existant ou nouvellement créé. Il n'ouvre jamais de session et ne modifie jamais un compte existant. Il ne rattache jamais un compte non client (`user_id = null`, la commande reste identifiée par `customer_email`).
  - L'email de commande est normalisé (minuscules, sans espaces).
  - Les comptes clients créés au checkout n'ont plus `email_verified_at` : l'adresse n'a pas été vérifiée.
  - Fichiers : `CheckoutController.php`, `CustomerIdentityService.php` (l'ancienne méthode `findOrCreate` est remplacée), `CheckoutService.php` (`placeOrder(?User …)`).
- **Email admin retiré de la documentation publique** : `deploy/RENDER.md`, et plus aucune valeur par défaut dans `admin:create-user`. `--email` est désormais obligatoire et validé.
  - ⚠️ L'adresse reste visible dans l'historique Git du dépôt public. Depuis SEC-01, la connaître ne suffit plus pour accéder au back-office.

### Dépendances (QUAL-01)

- `composer update` dans les contraintes existantes, sans version majeure : `laravel/framework` 12.64.0 → 12.75.0, `guzzlehttp/guzzle` 7.15.1 → 7.17.2, `symfony/*` 7.4.x → derniers correctifs, `league/commonmark` 2.8.3 → 2.10.11, etc.
  - `composer audit` : **0 avis** (contre 55 avant).
- `composer.json` : ajout de `config.platform.php = 8.3.0`. Les serveurs de prod tournent en PHP 8.3 (`ea-php83` sur Planethoster, `php:8.3-apache` dans le Dockerfile). Le lock ne peut donc plus embarquer une dépendance réservée à PHP 8.4.
- `npm audit fix` (sans `--force`) : **0 vulnérabilité** (contre 10 avant). `npm run build` réussit.

### Tests

- Nouveau `tests/Feature/CheckoutAccountSafetyTest.php` (4 tests) : un email admin ou éditeur au checkout n'authentifie pas et ne rattache pas la commande ; un client existant n'est ni connecté ni renommé ; un nouvel email crée un compte `customer` sans session.
- `SecurityHardeningTest::test_admin_create_user_requires_explicit_email`.
- Suite complète : **40 tests, 160 assertions, 0 échec** (PHP 8.4.16, SQLite).

### Risques de régression identifiés

- Le client n'est plus « connecté » après sa commande. Aucune page ne dépendait de cette session : la page de commande s'ouvre par son UUID.
- Les commandes passées avec l'email d'un compte admin ou éditeur ne sont plus rattachées à ce compte.

---

## Hotfix prod — branche `hotfix/prod-security` (issue de `origin/main`, 2026-12-04)

Correctifs ciblés pour nasande.cg (commit `704b613`, local, non poussé). Aucune migration.

- **SEC-05** :
  - 5 codes OTP erronés par email invalident les codes en cours. Le compteur (cache, durée de vie de l'OTP) n'est pas remis à zéro par un renvoi de code.
  - `POST /checkout` est limité à 10 requêtes par minute.
  - Le checkout n'ouvre plus de session. Un OTP valide ne rattache jamais la commande à un compte admin ou éditeur et ne modifie aucun compte.
- **ADM-01** : la recherche produits de l'admin utilisait `ILIKE`, qui n'existe qu'en PostgreSQL. L'opérateur est désormais choisi selon le moteur (MySQL en prod).
- **QUAL-01** : mêmes mises à jour de dépendances que le lot 0 (0 avis composer, 0 vulnérabilité npm, build OK).
- **Tests** : `ProdSecurityHotfixTest` (5 tests, tous en échec avant correctif). Suite complète : **34/34** sur `origin/main` + hotfix.
- **SEC-02 et SEC-03** sont reportés sur une branche empilée, `hotfix/prod-roles-xss` (commit `681a124`, issu de `hotfix/prod-security`, local, non poussé).
  - Report adapté à la boutique généraliste : en plus des descriptions produit, les **descriptions de marques et de catégories**, affichées sans échappement sur `main`, sont assainies.
  - Le report reprend aussi le login limité par email+IP, IP et email.
  - Suite complète : **133/133**.

---

## Lot 1 — Sécurité (2026-12-04)

### SEC-02 — Rôles et permissions

- **Rôles** : enums `App\Modules\Admin\Domain\Authorization\Role` (admin, catalog-editor, order-manager, sales-manager, analyst, customer) et `Ability` (10 capacités). La matrice validée se trouve dans `Role::abilities()`.
- **Gates** : une Gate Laravel par capacité, déclarée dans `AppServiceProvider`. Chaque groupe de routes admin est protégé par `can:<capacité>`.
- **Accès au back-office** :
  - le middleware `admin` laisse entrer tout rôle non client ;
  - un client connecté reçoit désormais un **403** (auparavant, il était redirigé) ;
  - `User::isAdmin()` ne renvoie plus `true` pour un éditeur.
- **Analyste** :
  - la liste des commandes affiche nom et email masqués (`J. C.`, `j***@domaine`) ;
  - le détail d'une commande exige la capacité `view-customer-data`.
- **Interface** : le menu et les boutons de l'admin n'affichent que les actions autorisées.
- **Emails de nouvelle commande** : envoyés aux seuls rôles admin et gestionnaire des commandes. Les éditeurs ne reçoivent plus de données personnelles.
- **`admin:create-user --role=<rôle>`** permet de créer les comptes des nouveaux rôles.
- **SEC-09** : `role` est retiré de `$fillable`. Il ne se modifie plus que par `forceFill` dans les commandes artisan.
- ⚠️ **Effet sur les comptes existants** : un compte `catalog-editor` perd l'accès aux commandes, aux paramètres commerce, aux synonymes et à la demande. Pour lui donner un autre rôle : `php artisan admin:create-user --email=… --password=… --role=…`.

### SEC-03 — XSS stockée

- **Sanitizer** : `ProductHtmlSanitizer`, basé sur `symfony/html-sanitizer` ^7.4 (nouvelle dépendance, avec `masterminds/html5`), fonctionne par liste blanche.
  - Conservé : paragraphes, titres h2 à h6, listes, gras et italique, tableaux, liens http, https, mailto et tel (avec `rel="noopener noreferrer nofollow"`), images https ou relatives.
  - Supprimé : scripts, attributs `on*`, URLs `javascript:` et `data:`, iframes, formulaires, `style`.
- **Cast Eloquent** `SanitizedHtml` sur `short_description_html` et `description_html`, appliqué à l'écriture (formulaire admin, enrichissement IA, imports) **et** à la lecture. Les données déjà en base sont neutralisées à l'affichage sans être modifiées.
- **JSON-LD** (fiche produit, accueil) : `JSON_HEX_TAG|AMP|APOS|QUOT`. Un titre contenant `</script>` ne peut plus sortir du bloc.
- **Contrôle en lecture seule** : `php artisan catalog:audit-html` liste les descriptions dont la mise en forme serait altérée.
  - Données locales : 24 produits, 0 altéré.
  - Export Drupal : seules les balises p, br, strong, li, span, ul, h2 et h4 sont utilisées, sans attribut, et toutes sont conservées.

### SEC-04 — Proxies de confiance et force brute

- `trustProxies(at: '*')` codé en dur est remplacé par `TrustConfiguredProxies`, piloté par `TRUSTED_PROXIES`. Valeur vide par défaut : aucun proxy, donc `X-Forwarded-For` est ignoré.
- `render.yaml` définit `TRUSTED_PROXIES="*"`, puisque l'application n'y est joignable que via le proxy Render.
- **Login back-office** : limité à 5 tentatives par minute par couple email+IP, 20 par minute par IP et 50 par heure par email. Une rotation d'IP ne permet donc plus une force brute illimitée sur un compte.

### SEC-06 — Uploads d'images

- `ImageUploadProcessor` :
  - vérifie le type réel (finfo) : JPEG, PNG, WebP ou GIF ;
  - limite la taille à 5 Mo ;
  - limite les dimensions **avant décodage** : 6000 px de côté et 25 Mpx au maximum ;
  - **ré-encode** via GD, ce qui supprime les charges cachées et les métadonnées EXIF (GPS), après application de l'orientation EXIF ;
  - génère le nom de fichier (UUID) et son extension côté serveur ;
  - enregistre largeur et hauteur dans `media`.
- Le formulaire admin ajoute les règles `mimes` et `dimensions` et accepte 10 images au plus par envoi. Une image refusée n'annule pas l'enregistrement du produit : un message d'erreur s'affiche.
- **Orphelins** :
  - retirer une image supprime fichier, variantes et ligne `media` si l'image vient du back-office (`products/backoffice/`) et que plus rien ne la référence ;
  - `php artisan media:prune-orphans` liste les orphelins sans rien modifier, et ne supprime ceux du back-office qu'avec `--force`. Les médias Drupal ne sont jamais supprimés.
- `ImageVariantService` refuse de décoder une image aux dimensions démesurées (pixel bomb).
- `Dockerfile` : GD compilé avec WebP, extension `exif` ajoutée.
- Pas de `.htaccess` « no-exec » dans `storage/` : nom et extension étant fixés par le serveur et le contenu ré-encodé, aucun fichier exécutable ne peut être déposé. Une directive `Require` ou `Options` refusée par l'hébergeur (AllowOverride) aurait en revanche cassé l'affichage de toutes les images.

### SEC-07 et TRK-01 — Cookie visiteur et tracking

- **Cookie `nasande_sid`** :
  - `Secure` en HTTPS ou si `SESSION_SECURE_COOKIE=true` ; reste utilisable en HTTP local ;
  - HttpOnly, SameSite=Lax, durée configurable (`config/behavior.php`) ;
  - il n'est plus chiffré : c'est un UUID aléatoire sans privilège, et le beacon (groupe `api`) peut enfin le lire.
  - Avant ce correctif, chaque beacon créait une nouvelle session visiteur. Effet : les visiteurs actuels recevront un nouvel identifiant à leur prochaine visite (réinitialisation unique).
- **Beacon `/api/behavior/beacon`** :
  - throttle de 60 requêtes par minute et par IP ;
  - corps limité à 16 Ko (sinon 413) ;
  - types d'événements en liste blanche (`rage_click`, `scroll_depth`, `time_on_page`) ;
  - champs de payload en liste blanche, convertis en entiers bornés ;
  - `product_id` inconnu ignoré ;
  - `Referer` conservé seulement s'il vient du même site, réduit au chemin.
- **URLs suivies** (beacon et `TrackingMiddleware`), via `TrackedUrl` :
  - paramètres en liste blanche (q, categorie, tri, page, utm_*) ;
  - `/commande/{uuid}` masqué en `/commande/:uuid` (ORD-02, partiel : GA4 reçoit encore l'URL, voir lot 3) ;
  - longueur bornée.
- **QUAL-04** : les échecs du tracking sont journalisés (`Log::warning`) au lieu d'être avalés en silence.

### SEC-08 et SEC-09

- `public/.htaccess` : la ligne `HTTP_AUTHORIZATION` corrompue est réparée.
- Webhooks de paiement : 120 requêtes par minute au plus. Les URLs sont inchangées.

### Tests ajoutés (lot 1)

| Fichier | Tests | Ce qui est vérifié |
|---|---|---|
| `AdminAuthorizationTest` | 81 | Matrice 5 rôles × 15 routes, refus des clients, login par rôle, masquage analyste, `role` non assignable, commande `--role` |
| `ProductHtmlSanitizationTest` | 17 | 9 vecteurs XSS, préservation de la mise en forme et du HTML Drupal, données anciennes neutralisées au rendu, JSON-LD, commande d'audit en lecture seule |
| `TrustedProxiesTest` | 3 | — |
| `ImageUploadSecurityTest` | 8 | Faux JPEG, dimensions, polyglotte, orphelins, image partagée, prune en lecture seule, pixel bomb |
| `BehaviorTrackingSecurityTest` | 12 | Attributs du cookie, réutilisation de session (testée avec la valeur réelle de `Set-Cookie`), types, bornes, taille, throttle, Referer, masquage d'URL |

Les tests de rendu XSS et de réutilisation de session ont été vérifiés **en échec sans le correctif**.

Suite complète : **161 tests, 386 assertions, 0 échec**. `composer audit` : 0 avis.

---

## Lot 2 — Commandes, paiements, intégrité (2026-12-04)

Décisions métier appliquées :
- le stock est décompté **à la commande** et restitué à l'annulation ;
- en Mobile Money (USSD), l'**identifiant de transaction opérateur est obligatoire** pour confirmer un paiement à la main.

### Migration `2026_12_04_000100_harden_orders_and_payments` (additive, réversible)

- `orders` : `stock_reserved_at` et `stock_released_at`, nullables. Les commandes existantes restent à `NULL` : elles n'avaient rien réservé et ne seront donc jamais « restockées ».
- `order_payments` : `provider_transaction_id`, `amount_received_minor`, `currency_code`, `confirmed_by_user_id` et `confirmed_at`.
  - **Unicité `(provider, provider_transaction_id)`** : une transaction opérateur ne paie qu'une seule commande. La colonne est nouvelle, aucun doublon préexistant n'est donc possible.
  - Index `(provider, provider_reference)` : chemin de recherche des webhooks.
- Nouvelles tables :
  - `order_status_history` : qui, quand, source, transition, motif ;
  - `payment_webhook_events` : une ligne par notification, avec unicité `(provider, event_key)` contre le rejeu.
- Index sur les clés étrangères et `orders.customer_email`, créés **uniquement s'ils manquent** : PostgreSQL ne les crée pas automatiquement, MySQL si.
- Vérifiée : `migrate`, `rollback`, `migrate` sur SQLite **et sur PostgreSQL 16** (base locale jetable, supprimée ensuite). MySQL n'était pas disponible localement : il sera couvert par la CI au lot 4.

### PAY-03 — États contrôlés

- Enums `OrderStatus` et `PaymentStatus`, avec une table de transitions autorisées.
- Méthodes métier sur `Order` :
  - `transitionTo()` lève `InvalidOrderTransition` sur toute transition interdite ;
  - `markPaid()` est idempotent et ne réécrit pas `paid_at`. Un paiement reçu sur une commande annulée la laisse **annulée** et note un remboursement à traiter. Un paiement remboursé ne repasse jamais « payé » ;
  - `markPaymentFailed()` et `changePaymentStatus()`.
- Chaque changement est historisé (`order_status_history`).
- **Admin** :
  - le formulaire ne propose plus que les transitions autorisées ;
  - « payé » ne peut **plus** être choisi à la main ;
  - un motif peut être saisi ;
  - la page commande affiche paiements, historique et notifications opérateur.
- Les libellés de statut de la page commande publique viennent des enums : les statuts `awaiting_payment`, `paid` et `out_for_delivery` n'avaient pas de libellé.

### PAY-01 / PAY-02 — Webhooks idempotents et vérifiés

- `PaymentWebhookProcessor` traite chaque notification ainsi :
  1. **Anti-rejeu** : clé d'événement tirée de l'en-tête `X-Idempotency-Key`, sinon empreinte SHA-256 du contenu signé.
  2. **Verrouillage** : transaction avec `lockForUpdate` sur le paiement puis sur la commande.
  3. **Statuts normalisés** (`succeeded`, `failed`, `pending`, `unknown`). Un `PENDING` ou un `FAILED` ne bloque plus un succès ultérieur : c'était le bug PAY-01. Un succès n'est jamais rétrogradé.
  4. **Conditions du succès** : il n'est appliqué que si **montant et devise** correspondent et qu'un **identifiant de transaction** est fourni et jamais utilisé. Sinon, le paiement est mis en attente de revue (`held_*`), journalisé et visible dans l'admin.
- Signature HMAC comparée par `hash_equals` (temps constant).
- Une référence inconnue renvoie 404 et libère la clé, pour qu'une nouvelle tentative soit traitée.

### PAY-04 — Mobile Money : manuel et API séparés

- Le contrat `PaymentProvider` expose `requiresManualConfirmation()` (vrai pour USSD et espèces) et `parseWebhook()`, qui renvoie une `WebhookNotification` normalisée.
- `ManualPaymentConfirmation` :
  - exige l'ID de transaction (Mobile Money) et un montant égal au total ;
  - refuse une commande annulée ou déjà payée ;
  - trace l'auteur et l'heure ;
  - l'unicité de la transaction est garantie **en base**.
- **Blocage externe documenté** : aucun adaptateur d'API opérateur n'a été créé, faute de documentation et d'identifiants officiels MTN MoMo et Airtel Money. Les noms d'en-têtes et de champs des webhooks restent à valider contre ces contrats. Brancher une API se limitera à implémenter `PaymentProvider`, sans toucher au reste du module.

### ORD-01 — Checkout fiable

- Dans la transaction de commande, les variantes sont **verrouillées**, puis disponibilité (variante active, produit publié), stock et **prix courant** sont revérifiés.
- Si un prix a changé, la commande est refusée et le panier est mis à jour avec le nouveau prix : le client voit le nouveau total avant de valider.
- Le stock suivi est décrémenté par une mise à jour conditionnelle (`stock >= quantité`). Un stock non suivi (`NULL`) reste non suivi.
- En cas de collision du numéro de commande, l'enregistrement est retenté dans un point de sauvegarde (compatible PostgreSQL).

### DATA-01 / DATA-02

- Le SKU est validé `unique` avant la base, y compris face aux variantes supprimées : un message d'erreur au lieu d'une erreur 500.
- Les slugs de produit, marque et catégorie tiennent compte des éléments supprimés (soft delete), qui réservent toujours leur slug et `canonical_path`.
- Vider le champ stock d'un produit le laisse **non suivi** : auparavant, il passait à 0, c'est-à-dire en rupture.

### Tests (lot 2)

| Fichier | Tests | Ce qui est vérifié |
|---|---|---|
| `OrderLifecycleTest` | 17 | Transitions, historique, idempotence, annulation, stock, confirmation manuelle |
| `PaymentWebhookReliabilityTest` | 11 | Rejeu, PENDING ou FAILED puis SUCCESS, non-rétrogradation, montant, devise, transaction dupliquée, signatures, référence inconnue, MTN |
| `CheckoutIntegrityTest` | 10 | Stock, prix, disponibilité, SKU, slugs, champ stock vidé |

`SecurityHardeningTest::test_signed_airtel_webhook_marks_order_paid` a été mis à jour : un « SUCCESS » sans montant ni transaction ne suffit plus pour marquer une commande payée.

Suite complète : **199 tests, 508 assertions, 0 échec**, sous SQLite **et** PostgreSQL 16.

---

## Lot 3 — Recherche et performances (2026-12-04)

### SRCH-01 — Recherche mesurée, plus pertinente et observable

- **Mesure avant/après** : jeu de requêtes de référence `database/data/search-reference.json` (18 cas) et commande en lecture seule `php artisan search:evaluate`. Les cas couvrent les accents omis, le singulier et le pluriel, les marques, catégories, SKU, régions, cépages, la faute de frappe, un terme local et le joker SQL.

  | Moteur | Avant | Après |
  |---|---|---|
  | SQLite (local) | 7 / 18 | **17 / 18** |
  | PostgreSQL 16 (base jetable, seeder vins) | 7 / 18 | **17 / 18** |

  Le seul cas en échec est la faute de frappe (« veuve cliquot »). Elle demande Meilisearch, `pg_trgm` ou un synonyme : je ne l'ai pas simulée.
- **Nouveau chemin SQL**, qui est le moteur réel de la prod (`SCOUT_DRIVER=database`) :
  - chaque mot (mots vides français exclus) doit apparaître dans le titre, la marque, une catégorie, le **SKU**, la fiche produit ou la description ;
  - recherche insensible aux **accents** et à la casse, selon le moteur : `TRANSLATE` en PostgreSQL, collation en MySQL, fonction enregistrée en SQLite ;
  - **synonymes** de la table `search_synonyms` appliqués dans les deux sens (ils ne servaient qu'à Meilisearch) ;
  - jokers `%` et `_` **échappés** : `%` renvoyait tout le catalogue ;
  - tri par pertinence : requête dans le titre, puis premier mot dans le titre, puis mise en avant ;
  - requête limitée à 100 caractères.
- **Bascule Meilisearch → SQL visible** : `Log::warning` et compteur journalier. `php artisan search:health` affiche le moteur, la joignabilité et la synchronisation de l'index, ainsi que les bascules du jour. Son code de sortie n'est pas nul en cas de problème, ce qui permet de l'utiliser en supervision.

### SRCH-02 — Robustesse de la recherche publique

- `q` est tronqué à 100 caractères. Auparavant, une requête de plus de 255 caractères faisait échouer l'insertion dans `search_logs` (erreur 500 en MySQL strict et PostgreSQL).
- Les robots ne sont plus journalisés et ne créent plus de signaux de demande.
- `DemandCaptureService` utilise `createOrFirst` : deux recherches simultanées d'un même mot nouveau provoquaient une erreur 500 sur l'unicité.
- `/recherche/suggest` est limité à 120 requêtes par minute et par IP (cette route est appelée à chaque frappe).

### TRK-02 — Tracking différé, géographie honnête, conservation

- **Tracking différé** :
  - l'identifiant visiteur et le cookie sont fixés de façon synchrone, sans accès à la base ;
  - la recherche du produit et les écritures (session, événement, journal de domaine) sont faites **après l'envoi de la réponse** (`terminating`) ;
  - `last_seen_at` n'est mis à jour qu'une fois toutes les 5 minutes ;
  - une session est créée par `createOrFirst`, donc une seule ligne même avec des requêtes simultanées.
- **Pays et marché** : `visitor_sessions.market` contient le marché cible (configurable, `CG` par défaut) ; `country` n'est renseigné que s'il est **réellement détecté**, par l'en-tête d'un CDN de confiance configuré, sinon `NULL` (inconnu).
  - Les lignes existantes ne sont pas modifiées. Leur `country = 'CG'`, autrefois codé en dur, n'est pas fiable dans les analyses.
- **Conservation** : `php artisan behavior:prune` compte seulement ; `--force` supprime par lots au-delà des durées de `config/behavior.php`. Seuls les événements de domaine issus du tracking sont concernés : l'historique métier est conservé. **La commande n'est pas planifiée** : les durées sont à valider (métier et juridique).
- **ORD-02 (suite)** : Google Analytics n'est plus chargé sur le checkout ni sur la page de commande.
- Migration `2026_12_04_000200_add_market_and_retention_indexes` (additive, réversible, testée sur SQLite et PostgreSQL) : colonne `market`, index de date et `behavior_events.product_id`.

### PERF-01 — N+1 et requêtes répétées

- **Tableau de demande** : `DemandCluster::frequency7d()` et `urgencyScore()` lançaient une requête **par cluster**, pour tous les clusters. Désormais :
  - les 200 clusters ayant les signaux ouverts les plus fréquents sont présélectionnés en SQL (`withSum`) ;
  - les signaux préchargés sont réutilisés ;
  - le nombre de requêtes ne dépend plus du nombre de clusters (test : 3 puis 33 clusters, même nombre de requêtes).
- **Bug de scoring corrigé** : `max('urgency')` comparait des chaînes, si bien que « high » passait sous « low ». L'urgence utilise maintenant un rang (low < medium < high < viral).
- **Paramètres commerce** (contact, frais de livraison) : mémorisés le temps d'une requête (liaison `scoped`), au lieu de plusieurs lectures en base par page.
- **`Model::preventLazyLoading()`** est activé hors production : tout N+1 lève une exception en local et en test.
  - Vérification sur une **copie** migrée de la base locale (24 vins), en `APP_ENV=local` : accueil, cave, catégories, fiche produit, recherche, suggestions, panier et sitemap répondent en 200, sans N+1.
  - Votre `.env` local est en `APP_ENV=production`, ce qui désactive cette garde. Passer en `local` pour en profiter.

### Tests (lot 3)

| Fichier | Tests | Ce qui est vérifié |
|---|---|---|
| `SearchRelevanceTest` | 21 | 11 cas de pertinence, synonymes, jokers, classement, produits non publiés, requête longue, robots, panne Meilisearch, `search:health`, throttle des suggestions |
| `TrackingAndPerformanceTest` | 9 | Marché et pays, un seul identifiant par requête, GA4, purge, scoring d'urgence, N+1 du tableau de demande, mémorisation des paramètres |

Les tests du scoring et du N+1 ont été vérifiés **en échec sans le correctif**.

Suite complète : **229 tests, 565 assertions, 0 échec**, sous SQLite **et** PostgreSQL 16.

### Non traité (feuille de route)

- **Tolérance aux fautes de frappe** : Meilisearch (si l'hébergement le permet) ou `pg_trgm` sur PostgreSQL.
- **Volumétrie nationale** : la recherche `LIKE '%…%'` parcourt la table. Au-delà de quelques milliers de produits, il faudra une colonne `search_text` normalisée avec un index trigramme, ou Meilisearch.
- **Synonymes locaux à saisir dans l'admin** (décision métier). Exemples pour la boutique vins : porto → port, champ → champagne, cliquot → clicquot.

---

## Lot 4 — Qualité et industrialisation (2026-12-04)

- **Analyse statique** : Larastan 3 (PHPStan 2), niveau 5, configuré dans `phpstan.neon`.
  - L'analyse a d'abord relevé 55 erreurs. **44 ont été corrigées en typant réellement le code** : annotations `@property` et génériques des relations sur 12 modèles. Les 11 restantes sont des remarques cosmétiques dans du code Enrichment et Demand antérieur à l'audit, sans bug identifié ; elles sont gelées dans `phpstan-baseline.neon`. Tout nouveau code doit passer sans erreur.
  - Bugs réels révélés :
    - `migrate:from-drupal` appelait `env()`, qui renvoie `null` une fois la configuration en cache. Il lit désormais `config('services.drupal.export_dir')`.
    - Le correctif ADM-01 utilisait une méthode absente de l'interface de connexion. Le typage est corrigé.
- **Formatage** : Pint appliqué à tout le dépôt (formatage uniquement), et vérification **bloquante** en CI.
- **CI** (`.github/workflows/ci.yml`, toutes branches et PR) :
  1. installation des dépendances ;
  2. Pint ;
  3. Larastan ;
  4. tests en matrice **SQLite, MySQL 8.4 et PostgreSQL 16** ;
  5. réversibilité complète des migrations (`migrate:refresh`) ;
  6. build Vite ;
  7. `composer audit` et `npm audit`.

  `deploy.yml` n'a pas été modifié : il pilote la prod, et ses améliorations sont proposées en P1-2 de la feuille de route.
- **ARCH-01** : Search publie l'événement de domaine `SearchReturnedNoResults`, auquel Demand s'abonne (`CaptureDemandFromSearch`). L'appel direct d'un module à l'autre est supprimé, sans changement de comportement.
- **ADM-01 sur cette branche** : le correctif n'existait que dans le hotfix de `main`. Il est désormais appliqué et testé ici aussi.
- **Documentation** :
  - `README.md` réécrit pour Sharky ;
  - `ROADMAP_TECHNIQUE.md` créé ;
  - suivi des corrections ajouté dans `AUDIT_TECHNIQUE.md` (§11) ;
  - note d'écarts en tête d'`ARCHITECTURE.md` ;
  - nom de commande corrigé dans `deploy/README.md`.
- **Hygiène** : `.phpunit.result.cache` n'est plus versionné. Les scripts de debug à la racine et `out/` attendent votre validation avant suppression (ROADMAP P0-9).

---

## Bilan des tests

### Vérification finale (2026-12-04, branche `audit/sharky-hardening`, PHP 8.4.16)

| Contrôle | Résultat |
|---|---|
| Pint (`--test`, tout le dépôt) | ✅ conforme |
| Larastan niveau 5 | ✅ 0 erreur (baseline : 11 remarques antérieures) |
| PHPUnit sous SQLite (`:memory:`) | ✅ **230 tests, 567 assertions, 0 échec** |
| PHPUnit sous **MySQL 9.6** (base locale jetable, supprimée) | ✅ 230 / 230 |
| PHPUnit sous **PostgreSQL 16** (base locale jetable, supprimée) | ✅ 230 / 230 |
| Migrations : `migrate`, `rollback` et `migrate:refresh` | ✅ SQLite, MySQL, PostgreSQL |
| Build Vite | ✅ |
| `composer audit` / `npm audit` | ✅ 0 avis / 0 vulnérabilité |
| Pertinence de la recherche (`search:evaluate`, 18 cas) | 7/18 avant → **17/18** après, sur SQLite, MySQL et PostgreSQL |
| Contrôle des pages réelles (24 vins, copie migrée de la base locale, `APP_ENV=local`, garde anti-N+1 active) | ✅ 11 pages en 200, aucun N+1 |

### Évolution du nombre de tests

| Étape | Tests | Assertions |
|---|---|---|
| Avant l'audit | 35 | 128 |
| Lot 0 | 40 | 160 |
| Lot 1 | 161 | 386 |
| Lot 2 | 199 | 508 |
| Lot 3 | 229 | 565 |
| Lot 4 | **230** | **567** |
| `main` après la PR #5 (lot 2) | 172 | — |
| `main` avec la PR #6 (lot 3 et fin du lot 1) | **233** | **547** |

### Hotfixes pour `main`

| Branche | Résultat |
|---|---|
| `hotfix/prod-security` (PR #2) | 34 tests en local ; CI GitHub « Lint + Tests » ✅ |
| `hotfix/prod-roles-xss` (PR #3) | 133 tests en local ; CI GitHub « Lint + Tests » ✅ |

### Preuves d'efficacité

Pour s'assurer que les tests protègent réellement, ceux-ci ont été vérifiés **en échec sans le correctif**, puis en succès avec :

- prise de contrôle de compte au checkout ;
- XSS rendue et sortie du bloc JSON-LD ;
- réutilisation de la session par le beacon ;
- checkout et OTP du hotfix ;
- N+1 et scoring du tableau de demande ;
- recherche admin hors PostgreSQL.

### Limites connues

- Les adaptateurs d'API MTN MoMo et Airtel Money ne sont pas testables : il n'existe aucun contrat officiel dans le dépôt.
- MySQL n'a été testé qu'en version 9.6 en local ; la CI couvrira la 8.4. La version exacte de MySQL ou MariaDB de Planethoster n'a pas été vérifiée.
- La concurrence réelle (deux commandes simultanées sur le dernier article) est garantie par verrous et mises à jour conditionnelles, mais testée de façon séquentielle : PHPUnit ne simule pas deux transactions parallèles.

---

## Mise en production et report sur `main` (2026-12-04)

### PR #2 et PR #3 fusionnées et déployées sur nasande.cg

- PR #2 (OTP, session du checkout, recherche admin, dépendances), puis PR #3 (rôles, sanitisation HTML).
  - Fusion par commit de fusion, la PR #3 étant empilée sur la #2.
  - La PR #3 n'a été fusionnée qu'**après la fin du déploiement de la #2**, car `deploy.yml` n'a pas de verrou de concurrence.
- **Déploiements réussis** : « Deploy OK », `symfony/html-sanitizer` installé sur le serveur, `Nothing to migrate`.
- **Contrôle du site après déploiement** : accueil, recherche, connexion admin, sitemap, 8 fiches produit Drupal (JSON-LD présent), marques et catégories répondent en **200**.
- Anomalies **antérieures** relevées dans le journal de déploiement (ROADMAP P1-2) :
  - `scout:import --force` échoue (l'option n'existe pas) et `|| true` masque l'échec ;
  - `storage:link` signale un lien déjà présent ;
  - le job de tests de `deploy.yml` affiche des avertissements dus à l'absence de `.env` (déjà présents en septembre).

### Branche vins publiée

- `audit/sharky-hardening` poussée, **PR #4** vers `feat/nasande-vins`.
- Scripts de debug supprimés : `count_products.php`, `debug_behavior.php`, `debug_search.php`, `fix_status.php`, `get_variant.php`, `process_enrichment.php`, `test_demand.php`, `test_nvidia.php`.
- CI : un `.env` sans secret est créé avant les tests.

### Lot 2 reporté sur `main` — PR #5 (`feat/main-lot2-commerce`)

- **Fichiers reportés tels quels** : 14, identiques sur `main` à l'état de la vitrine vins avant le lot 2.
- **Fichiers adaptés** : `CheckoutService` (OTP), `CheckoutController`, `ProductController` et `ProductAdminService` (fiche produit généraliste), page commande client, `SecurityHardeningTest`.
- **Propre à `main`** :
  - **pré-vérification du panier avant la consommation du code OTP** : un client dont le prix a changé garde son code. Test vérifié en échec sans la correction ;
  - email de confirmation **sorti de la transaction** : une panne SMTP annulait la commande ;
  - libellés de statut sur la page commande client, qui affichait des codes bruts.
- Scripts de debug supprimés. ⚠️ Leurs copies sur le serveur restent à supprimer (`rsync` sans `--delete`).
- **172 tests, 0 échec** sous SQLite, **MySQL 9.6** et PostgreSQL 16 ; migration réversible vérifiée sur MySQL.
- **Fusionnée le 04/12 à 12 h 17 et déployée** : « Deploy OK », migration `2026_12_04_000100_harden_orders_and_payments` exécutée en production (448 ms), site en 200.

---

## Report du lot 3 et du reste du lot 1 sur `main` — PR #6 (2026-12-05)

Branche `feat/main-lot3-search-tracking`, issue d'`origin/main` après la fusion de la PR #5. Quatre commits, à relire séparément.

### Ce qui est reporté

- **Repris tels quels** : 27 fichiers (Behavior, Search, Demand, Commerce, Catalog, `AppServiceProvider`, `ModuleServiceProvider`, migration, deux tests), identiques à ceux de la branche d'audit. Les fichiers d'origine étaient identiques sur `main` et sur la vitrine vins avant l'audit.
- **Fichiers adaptés** :
  - `bootstrap/app.php` : pas de `TrustConfiguredProxies`, car `main` n'a pas de `trustProxies('*')` ;
  - `.env.example` et `.env.production.example` : sans `TRUSTED_PROXIES` ;
  - `public/.htaccess`, gabarit public (GA4), routes Commerce (débit des webhooks) ;
  - back-office produit (fiche généraliste) ;
  - `ImageVariantService` : contrôle de chemin vide conservé ;
  - `SearchService`, contrôleurs des grilles et trois fichiers de tests (voir ci-dessous).
- **Lot 1** : SEC-06 (uploads), SEC-07 et TRK-01 (cookie et beacon), SEC-08 (`.htaccess`), SEC-09 (débit des webhooks).
- **Lot 3** : SRCH-01, SRCH-02, TRK-02, PERF-01, et l'abonnement Search → Demand par événement (ARCH-01).
- `catalog:audit-html` était déjà sur `main` (PR #3), version identique : rien à reporter.

### Propre à `main`

- **Recherche adaptée au catalogue généraliste** :
  - **pluriels** : « couches » trouve « Pampers Couche 4 age ». Le mot est réduit à un préfixe, si bien que le `LIKE` trouve toujours la forme saisie ;
  - **apostrophes** : « loreal » trouve « L'Oréal », « johnson's » trouve « Johnson Baby Shampoo ». Elles sont retirées des colonnes comparées et séparent les mots de la requête ;
  - **traits d'union** séparateurs : « apres-rasage » trouve « Après Rasage » ;
  - synonymes comparés au singulier comme au pluriel.
- **Jeu de référence réécrit** pour nasande.cg : `database/data/search-reference.json`, 21 requêtes réelles du catalogue (parapharmacie, beauté, bébé). Celui des vins ne mesurait rien sur `main`.
- **N+1 des grilles produits** : `Product::primaryImage()` retombe sur l'image de la variante par défaut, qui était chargée produit par produit sur l'accueil, les catégories, les marques et la recherche. Elle est désormais préchargée (`variants.images`). Révélé par `preventLazyLoading`. Test vérifié **en échec sans le correctif**.
- `deploy/README.md` : commandes d'exploitation documentées ; `catalog:migrate-from-drupal` corrigé en `migrate:from-drupal`.
- `.phpunit.result.cache` retiré du dépôt (QUAL-03).
- `migrate:from-drupal` lit son dossier d'export dans la configuration (`services.drupal.export_dir`) : `env()` était ignoré une fois la configuration en cache. Même correctif que le lot 4 côté vins.

### Mesure de la recherche

Catalogue : les **719 fiches publiées** de nasande.cg, récupérées depuis les pages publiques (titre, marque, catégories, sans les descriptions), puis rechargées dans des bases jetables. Je n'ai lancé **aucune recherche sur la prod**, car chaque recherche y est journalisée et alimente les signaux de demande. L'« avant » est le moteur actuel de la prod, reproduit à l'identique.

| Moteur | Avant | Lot 3 reporté tel quel | Lot 3 adapté à `main` |
|---|---|---|---|
| MySQL 9.6 (moteur de la prod) | 8 / 21 | 13 / 20¹ | **20 / 21** |
| PostgreSQL 16 | 2 / 21 | — | **20 / 21** |
| SQLite | 2 / 21 | — | **20 / 21** |

¹ Mesuré sur une version intermédiaire du jeu de référence (20 cas). Les échecs portaient sur les pluriels et les apostrophes.

- MySQL part de plus haut grâce à sa collation, déjà insensible aux accents.
- Seul échec restant : la faute de frappe « maybeline ». Il faut un synonyme (admin) ou Meilisearch.
- **Temps de réponse** (MySQL, 719 produits) : 16 ms en médiane et 25 ms au pire, contre 4 ms avant. Chaque mot ajoute des sous-requêtes (marque, catégories, SKU). C'est convenable à cette taille ; au-delà de quelques milliers de produits, voir ROADMAP P2-1.

### Vérifications

- **233 tests, 547 assertions, 0 échec** sous SQLite, MySQL 9.6 et PostgreSQL 16. Le premier commit seul : 192 tests.
- CI de la PR (`deploy.yml`, job de tests seulement) : verte. Les 233 tests y sont signalés en « warning » à cause de l'absence de `.env` dans ce job, un défaut antérieur (P1-2).
- Migration `2026_12_04_000200` : rollback puis ré-exécution vérifiés sur MySQL. L'index `behavior_events.product_id` est ignoré sur MySQL, où la clé étrangère en fournit déjà un.
- **Test de fumée** en `APP_ENV=local` (garde anti-N+1 active) sur la base MySQL jetable, avec un compte admin temporaire :
  - pages publiques : accueil, catégorie, marque, fiches produit (URLs Drupal), recherche, suggestions, panier, sitemap ;
  - 14 écrans de l'admin ;
  - résultat : **200 partout, sans N+1**. Le tracking écrit `market = CG` et laisse le pays à `NULL`.
- GD, nécessaire au ré-encodage des uploads, est déjà exigé par `deploy/README.md`. Les variantes d'images générées sur le serveur confirment sa présence.

### Effets visibles après fusion

- Les visiteurs reçoivent un nouvel identifiant de tracking à leur prochaine visite, une seule fois : l'ancien cookie chiffré n'est pas un UUID.
- Les images du back-office sont ré-encodées : un GIF animé devient une image PNG fixe.
- Les variantes ne sont plus générées pour une image de plus de 6000 px de côté (pixel bomb). Les variantes déjà présentes sur le serveur ne sont pas touchées. Au moins une image Drupal fait 6378 px de large (`1256_P1.jpg`), et ses variantes existent déjà.

### Mise en production (2026-12-05)

- **PR #6 fusionnée à 10 h 33 et déployée** : « Deploy OK », migration `2026_12_04_000200_add_market_and_retention_indexes` exécutée en production (4 s).
- **Contrôle de la prod**, avec un User-Agent de robot pour que les recherches de contrôle ne soient ni journalisées ni comptées :
  - accueil, catégorie, marque, fiche produit Drupal, panier, sitemap, `robots.txt`, connexion admin et suggestions : 200 ;
  - recherche : « loreal age perfect », « couches », « johnson's baby », « apres rasage », « deo vichy » et « creme solaire » trouvent le produit attendu ;
  - cookie visiteur : `secure; httponly; samesite=lax`, valeur UUID en clair.
- Restait dans le journal : `scout:import --force` en échec masqué. Traité par la PR #7.

---

## Pipeline de déploiement sécurisé — PR #7 (2026-12-05)

Branche `ci/secure-deploy`. ROADMAP P1-2, QUAL-02, QUAL-04.

### Avant le déploiement (aussi sur chaque PR)
- Tests sous **SQLite et MySQL 8.0**, et aller-retour des migrations (`migrate:refresh`) sur MySQL.
- `.env` sans secret dans la CI : les 233 « warnings » `.env introuvable` disparaissent.
- Build Vite dans un job dédié, réutilisé par le déploiement.
- Audit `composer` et `npm` signalé en rouge, sans bloquer un correctif urgent.

### Déploiement
- **Sauvegarde de la base avant le rsync** (`deploy/backup-database.sh`). Si elle échoue, rien n'est modifié en production.
  - Dump `mysqldump --single-transaction`, avec `--set-gtid-purged=OFF` si l'outil le connaît. Repli sur `--lock-tables` si l'instantané est refusé.
  - Dump vérifié (archive intègre, ligne de fin présente). Les 10 plus récents sont conservés dans `~/backups/nasande/`, en `0600`.
  - Identifiants lus dans la configuration Laravel du serveur, passés par un fichier temporaire `0600`.
- **Post-déploiement versionné** (`deploy/post-deploy.sh`) en `set -euo pipefail`, sans aucun `|| true`.
  - `scout:import --force` est remplacé par une réindexation, lancée seulement si Meilisearch est le moteur, puis `search:health`.
  - `storage:link` n'est lancé que si le lien manque.
  - Les copies serveur des 8 scripts de debug sont supprimées.
- **Vérification** après déploiement : `/up`, l'accueil et une recherche doivent répondre en 200.
- Un seul déploiement à la fois, jamais annulé en cours. Environnement GitHub `production`. Jeton GitHub en lecture seule, secrets SSH passés par l'environnement, clé supprimée en fin de job.
- Scripts distants lancés par `bash -l` : le shell de connexion charge le PATH du compte (PHP 8.3), comme l'ancienne session SSH.

### Tests de la sauvegarde (local)
Conditions de mutualisé : MySQL 9.6 avec GTID actifs, utilisateur sans privilège `RELOAD`, mot de passe contenant guillemets, antislash, espace et `$`.

- Dump, rotation (3 conservés sur 5), permissions `0600` : OK.
- **Restauration** dans une base vide : 34 tables, 20 migrations, accents et emoji intacts.
- Mauvais mot de passe : échec, sans fichier partiel.
- Instantané refusé (simulé) : repli `--lock-tables`, dump restaurable.
- Deux défauts trouvés et corrigés pendant ces tests :
  - sans `--set-gtid-purged=OFF`, `--single-transaction` exige `RELOAD`, et le dump ne se restaure pas (GTID) ;
  - la détection de cette option par `mysqldump --help | grep -q` échouait toujours sous `pipefail`.

### CI de la PR
Verte : 233 tests sous SQLite et MySQL 8.0, sans warning ; `migrate:refresh` OK ; build et audit OK.

### Premier déploiement avec ce pipeline (2026-12-05, 10 h 53)

PR #7 fusionnée avec votre accord. Toutes les étapes ont réussi :

| Étape | Résultat |
|---|---|
| PHP utilisé sur le serveur | 8.3.37 (`bash -l` charge bien le PATH du compte) |
| Sauvegarde | `nasande-20261205T105320Z-9e8500f.sql.gz`, **4,6 Mo**, vérifiée ; instantané transactionnel accepté, sans repli ni avertissement |
| Post-déploiement | caches reconstruits, `storage:link` sauté (lien présent), « Nothing to migrate », `search:health` OK (moteur `database`, 741 produits publiés), `queue:restart`, scripts de debug supprimés, « Deploy OK » |
| Vérification | `/up`, `/` et `/recherche?q=savon` en 200 |

- Plus aucune erreur masquée dans le journal : ni `scout:import --force`, ni avertissement `storage:link`.
- Le build Vite fourni par la CI n'a aucun effet visible : le site public et l'admin n'utilisent pas Vite (styles intégrés). Seul `public/js/nasande-track.js` est servi (200).
- Seule annotation : GitHub signale que `actions/checkout@v4` et `actions/download-artifact@v4` ciblent Node 20, déprécié. Sans effet aujourd'hui ; passer aux versions suivantes à l'occasion.

---

## Recherche de la vitrine vins : pluriels, apostrophes, traits d'union (2026-12-05)

Branche `audit/sharky-hardening` (PR #4), commit `72de7f9`. Report du moteur livré sur `main` par la PR #6 : même fichier `SearchService`, aucune divergence entre les deux branches.

- Pluriels réduits au singulier (« chateaux » → chateau, « rieslings » → riesling). Les mots de 4 lettres ou moins (« doux », « gras ») et les finales en « ss » ne changent pas. Les synonymes s'appliquent aussi au pluriel (« portos » trouve le synonyme « port »).
- Apostrophes droite et typographique ignorées dans les colonnes, et séparatrices dans la requête : « chateau desclans » et « château d’esclans » trouvent Château d'Esclans.
- Traits d'union séparateurs (« cotes-du-rhone »). Lettres isolées ignorées, chiffres conservés.
- **Jeu de référence vins : 18 → 23 cas. Score SQL 17/18 → 22/23** (mesuré par `search:evaluate` sur le catalogue de démonstration). Avant le report, les 4 nouveaux cas de pluriel échouaient. Seul échec restant : « veuve cliquot », une faute de frappe (synonyme ou Meilisearch).
- **Même N+1 que sur `main`** sur les grilles produits (accueil, `/vins`, catégories, marques, produits liés) : les images des variantes sont maintenant préchargées. Le nouveau test couvre 8 pages, et il échoue si on retire la correction.
- 238 tests, Pint et Larastan OK.

---

## Larastan sur `main` — PR #8 (2026-12-05)

Branche `ci/larastan`. ROADMAP P1-2, QUAL-02.

- Larastan 3.16 (PHPStan 2.4) au niveau 5, en dépendance de développement. **Étape bloquante** de la CI : le déploiement n'a lieu que si elle passe.
- 51 erreurs initiales sur `main` :
  - **38** corrigées par le typage des modèles repris de la branche d'audit (`@property` alignés sur les casts, génériques des relations). S'y ajoutent des imports, et un test mort retiré dans `ImageVariantService` (`media.path` est `NOT NULL` en base).
  - **2** réécritures sans changement de comportement :
    - OTP : le nombre d'échecs est lu dans le retour de `RateLimiter::hit()` ;
    - recherche admin : la connexion est obtenue par le modèle.
  - **11** remarques de code défensif (Enrichment, Demand) gelées dans `phpstan-baseline.neon`, identique à celle de la branche d'audit.
- Test OTP renforcé : il vérifie maintenant que les codes sont invalidés **dès le 5e échec**. Avant, une invalidation à la 6e tentative seulement passait aussi. Vérifié par mutation.
- Aucune dépendance de production modifiée (`composer install --no-dev` sur le serveur), aucune migration.
- CI de la PR verte : Larastan « No errors », 233 tests sous SQLite et MySQL.
- **Fusionnée le 05/12 à 12 h 43**, avec votre accord, puis déployée. Sauvegarde préalable de 4,6 Mo (2 conservées), « Nothing to install » (aucune dépendance de production touchée), « Nothing to migrate », « Deploy OK ».
- Vérification : `/up`, l'accueil et une recherche répondent en 200. Contrôles complémentaires :
  - panier, fiche catégorie, connexion admin, sitemap et suggestions : 200 ;
  - `/checkout` sans panier redirige vers `/panier`, comportement attendu.

---

## Synonymes pour deux fautes de frappe — PR #9 (main) et branche vins (2026-12-05)

La recherche SQL ne tolère pas les fautes de frappe : seul Meilisearch le fait. Les deux derniers échecs des jeux de référence étaient des fautes sur un nom de marque.

- Migration de données `2026_12_05_000100_add_typo_synonyms`, sur le modèle de `2026_05_26_000031` : maybelline ↔ maybeline, clicquot ↔ cliquot.
  - Le même fichier sert aux deux lignes de produit : chaque synonyme est sans effet sur l'autre catalogue.
  - Un groupe déjà créé dans l'admin pour la marque est complété, jamais écrasé. La migration peut être relancée sans effet supplémentaire.
  - Le retour arrière ne retire que les fautes ajoutées.
- **Vitrine vins : 22/23 → 23/23** (`search:evaluate` sur le catalogue de démonstration).
- **nasande.cg** : PR #9 fusionnée avec votre accord, et déployée le 05/12 à 13 h 37.
  - Sauvegarde préalable : 4,5 Mo, vérifiée ; 3 sauvegardes conservées.
  - Migration exécutée en 3 ms. « Deploy OK », site en 200.
  - **En production, « maybeline » trouve les produits Maybelline**, dans les résultats comme dans les suggestions (contrôle fait avec un User-Agent de robot, donc non journalisé). Jeu de référence attendu : 21/21, à confirmer par `php artisan search:evaluate` sur le serveur.
- Tests : les deux requêtes trouvent le bon produit, et échouent sans la migration. Complément d'un groupe existant, idempotence et retour arrière vérifiés. 241 tests sur la branche vins, 237 sur `main`.

---

## Après l'analyse GA4 : redirection, synonymes, recherche assouplie — PR #10, #11, #12 (2026-12-05)

Point de départ : le rapport GA4 (90 jours), et les termes réellement recherchés relancés sur le site avec un User-Agent de robot, donc sans être journalisés. 22 termes distincts sur une cinquantaine ne donnaient aucun résultat.

- **PR #10, `seo/redirect-index-php`** :
  - Constat : `/index.php` et `/index.php/<chemin>` répondaient en 200, chacune se déclarant canonique (contenu dupliqué ; 17 vues de `/index.php` en 30 jours).
  - Correctif : middleware global, redirection 301 vers l'adresse sans `index.php`, paramètres conservés. GET et HEAD seulement.
  - 3 tests.
- **PR #11, `search/ga4-typo-synonyms`** :
  - Migration `2026_12_05_000200` : neutrogena ↔ neutrofena, posay ↔ posey, ictyane ↔ ictyqne. Même logique que `000100`.
  - Jeu de référence nasande.cg : 24 cas.
- **PR #12, `search/relaxed-fallback`** :
  - Quand aucun produit ne contient tous les mots (au moins 2 mots), la recherche affiche les produits qui en contiennent au moins la moitié. Ils sont classés par nombre de mots trouvés, avec la même correspondance que la recherche stricte.
  - La page le signale. La recherche reste journalisée avec 0 résultat, pour que la demande non satisfaite reste visible.
  - Exemples débloqués : « Neutrogena crème pour le visage », « crème contre boutons ».
- Les trois PR ne partagent aucun fichier. Combinées en local : 248 tests, Larastan OK. CI verte pour chacune, MySQL compris.
- **Branche vins** : recherche assouplie reportée (même `SearchService` que la PR #12, page de résultats adaptée au thème vins). 244 tests, jeu de référence vins toujours 23/23.
- **Hors code**, à décider côté commerce : les produits absents du catalogue mais cherchés. Supernatural (4 recherches), Avène XeraCalm (4), acide lactique (3), CeraVe (2), préservatifs (Manix, Durex) alors que Sexualité est la catégorie la plus vue, Anthelios UVMune 400, Anua, Weleda.

### Mise en production (2026-12-05, 14 h 44 à 14 h 49)

Fusion avec votre accord, une PR à la fois, chacune déployée avant la suivante. Chaque déploiement a fait une sauvegarde de 4,6 Mo (6 conservées), s'est terminé par « Deploy OK », et le site répondait en 200 ensuite.

| PR | Vérification en production (User-Agent de robot, rien n'est journalisé) |
|---|---|
| #10 | `/index.php` → 301 vers `/` ; `/index.php/871/155/dermobacter-solution?utm_source=test` → 301 vers la fiche, paramètres conservés ; `/index.php/` → `/index.php` (règle Apache des barres finales) → `/`, 2 redirections puis 200 |
| #11 | Migration `000200` exécutée (11 ms). « neutrofena » : 16 résultats Neutrogena ; « la roche Posey » : 11 La Roche-Posay ; « Ictyqne » : Ducray Ictyane |
| #12 | Aucune migration. Sur les 22 recherches réelles qui ne donnaient rien, **8 donnent maintenant des résultats** : 2 par synonyme, 6 en résultats approchés (« Neutrogena crème pour le visage », « Gel nettoyant visage neutrofena », « Savon éclaircissant », « Avene xracalm », « Acide lactique », « Acide salycique ») |

Les 14 restantes :
- **Produits absents du catalogue** : Supernatural, XeraCalm, CeraVe, Anua, Weleda, Manix et préservatifs, Anthelios UVMune 400, peroxyde de benzoyle.
- **Moins de la moitié des mots trouvés** : « Neutrogena a l'acide hyaluronique nettoyant lavant » (2 mots sur 5).
- **Pas de lien en base entre « bouton » et « acné »** : « crème contre boutons ». Un synonyme bouton ↔ acné à créer dans l'admin le réglerait.
- **Autres** : « pointe noire » (la ville) et « B » (une lettre seule).

---

## Vérifications sur le serveur de production (2026-12-05, accès SSH, lecture seule)

### Clés de l'enrichissement IA
Valeurs jamais affichées.

| Réglage | État en production |
|---|---|
| `LLM_PROVIDER` | `deepseek` |
| `DEEPSEEK_API_KEY` | **absente** |
| `NVIDIA_API_KEY` | absente |
| `WEBSEARCH_PROVIDER` | `brave` |
| `BRAVE_SEARCH_API_KEY` | présente (31 caractères) |
| Clients actifs | `DeepSeekClient` et `BraveSearchClient` |

- L'enrichissement n'a **jamais tourné** en production : 0 tâche, 0 brouillon, donc aucun brouillon bâti sur les fausses sources du client de secours.
- `LLM_PROVIDER=deepseek` étant explicite, une tâche lancée sans clé DeepSeek échouerait avec une erreur visible, sans passer sur le client de secours.
- Pour activer l'enrichissement : renseigner `DEEPSEEK_API_KEY` (ou NVIDIA) dans le `.env` du serveur, puis lancer `php artisan config:cache`.

### `search:evaluate` sur le catalogue réel : 23/24
- Le seul échec, « maybeline », est un défaut du **jeu de référence**, pas de la recherche. Le synonyme fonctionne : 73 résultats, tous Maybelline, aucun bruit.
- Mais le produit attendu, « Maybelline Superstay Primer », arrive 73e par ordre alphabétique, au-delà des 24 résultats évalués.
- « maybeline superstay » le trouve seul : c'est la requête à mettre dans le jeu de référence.
- Correction de la mention précédente : « 21/21 attendu après la PR #9 » était faux pour cette raison.

---

## Enrichissement IA activé avec NVIDIA en production (2026-12-05)

Vous avez ajouté `NVIDIA_API_KEY` au `.env` du serveur.

### Vérifications (clé jamais affichée)
- Clé présente dans le `.env`, mais absente de la configuration en cache, qui datait du dernier déploiement.
- Catalogue NVIDIA de votre compte : 31 modèles, dont `nvidia/nemotron-3.5-super-vl-120b-a12b`. Le modèle par défaut du code, `google/gemma-4-31b-it`, **n'y figure pas**.
- Test court en mode JSON :

| Modèle | Temps | JSON valide |
|---|---|---|
| super-vl, raisonnement activé | 2,9 s | oui |
| super-vl, raisonnement désactivé | 0,8 s | oui |
| nemotron-3.5-lightning-30b | 0,9 s | oui |
| mistral-large-4 | 55 s | oui |

### Changement sur le serveur
- Sauvegarde préalable : `.env.bak-20261205-nvidia` (0600, hors racine web, ignorée par le déploiement).
- Modification : `LLM_PROVIDER=nvidia` (au lieu de `deepseek`), ajout de `NVIDIA_MODEL_CHAT=nvidia/nemotron-3.5-super-vl-120b-a12b`.
- Puis `config:cache` et `queue:restart`. Le worker cron reprend la nouvelle configuration chaque minute. Site vérifié en 200.

### Essai à blanc de bout en bout (transaction annulée, aucune écriture conservée)
Produit #525, Rogé Cavaillès Savon Surgras Lait et Miel. Mêmes étapes que `EnrichmentOrchestrator` : 5 sources trouvées par Brave (Pharmacie Polygone, Amazon, 3P Pharma…), puis appel au modèle et validation.

| Mode | Temps du modèle | Jetons en sortie | Validateur |
|---|---|---|---|
| Raisonnement activé (configuration actuelle) | **33 s** | 3 910 | `meta_title` > 60 caractères |
| Raisonnement désactivé | **6,7 s** | 680 | idem, plus une `meta_description` hors plage |

- Les deux fiches sont cohérentes et fidèles aux sources : description, points clés, FAQ, champs SEO.
- **Risque** : la limite d'attente est de 60 s, et le mode actuel en prend 33 sur un produit simple.
- **Recommandation** : une petite PR pour pouvoir désactiver le raisonnement (`NVIDIA_ENABLE_THINKING=false`). Elle remplacerait aussi le modèle par défaut inexistant et corrigerait un réglage mal rattaché : le client NVIDIA lit son nombre de tentatives dans la configuration DeepSeek.

### PR #13 et raisonnement désactivé (2026-12-05, 15 h 48)
- PR #13 fusionnée avec votre accord, puis déployée.
  - Une première tentative de fusion a reçu une erreur 401 passagère de GitHub. La PR était restée ouverte, et le second essai a réussi.
  - Déploiement : sauvegarde de 4,6 Mo (7 conservées), « Nothing to migrate », « Deploy OK », site en 200.
- `.env` du serveur :
  - sauvegarde préalable `.env.bak-20261205-thinking` ;
  - ajout de `NVIDIA_ENABLE_THINKING=false`, seule ligne changée ;
  - puis `config:cache` et `queue:restart`. Le cache indique `enable_thinking=false`.
- Essai à blanc avec le client de l'application (transaction annulée), aucun jeton de raisonnement :

| Produit | Temps du modèle | Jetons | Validateur |
|---|---|---|---|
| #525 Rogé Cavaillès Savon Surgras Lait et Miel | **4,4 s** (33 s avant) | 599 | `meta_title` > 60 caractères |
| #218 La Roche-Posay Eau Micellaire Ultra | **2,4 s** | 379 | aucun problème |

---

## Premier enrichissement IA réel : les 5 fiches les plus vues (2026-12-05)

Sélection : GA4, fiches produits les plus vues sur 90 jours (pages `/index.php/…` regroupées avec leur URL propre).

| GA4 (90 j) | Produit | Tâche | Durée | Confiance des brouillons |
|---|---|---|---|---|
| 18 vues | #698 Vagigel 35g | #1 | 4 s | 0,55 à 0,90 |
| 17 vues | #525 Rogé Cavaillès Savon Surgras Lait et Miel | #2 | 5 s | 0,90 partout |
| 13 vues | #741 Pur Beurre de Karité SINA | #3 | 5 s | 0,90 partout |
| 7 vues | #353 Mega Penis Tb/75ml | #4 | 5 s | 0,10 à 0,90 |
| 6 vues | #397 Ellya Intima Sol Hygiène Intime 100ml | #5 | 3 s | 0,45 à 0,90 |

- Lancement par `EnrichmentOrchestrator::enqueue()`, le même chemin que le bouton « Enrichir » de l'admin. Traitement par le worker cron : 1 tentative chacune, 0 échec.
- **Rien n'est publié** : 25 brouillons attendent une relecture dans `/admin/enrichment`.

### Points de relecture
- **Prix dans les champs SEO** : 4 fiches sur 5 citent le prix (« 2 880 FCFA ») dans `meta_title` ou `meta_description`. Le prompt fournit le prix au modèle (`EnrichmentPromptBuilder`). Ce texte deviendra faux au prochain changement de prix. À retirer avant approbation, et une consigne de prompt est à prévoir.
- **Mega Penis** : les sources sont des sex-shops, et les textes reprennent leurs promesses d'efficacité (« développement du pénis », « performance sexuelle »). SEO à 0,10 : à réécrire ou à rejeter.
- **Vagigel** : une des 4 sources est nasande.cg (référence circulaire), et la description reste mince.
- **Beurre de karité SINA** : les sources portent des noms proches (Sine, Sana), donc pas forcément la même marque, malgré une confiance de 0,90. Le contenu reste générique au karité.
- **Rogé Cavaillès** : `meta_title` de 71 caractères (au-delà de 60).
- **Ellya Intima** : contenu sobre et fidèle, avec le site officiel parmi les sources.

### PR #14 et Vichy Deo Homme (2026-12-05)
- **PR #14** (ouverte, CI verte), sur le prix dans les textes générés :
  - le prompt ne transmet plus le prix au modèle et lui interdit d'en écrire un ;
  - le validateur signale tout prix restant sur la page de relecture, y compris un prix repris d'une source.
  - 23 tests, dont 15 qui échouent sur l'ancien code.
- **Vichy Deo Homme 50ml** (#494, 4ᵉ fiche la plus vue sur 30 jours) : tâche #6, 5 brouillons en 8 s, 5 sources (Boticinal, Pharma360, E.Leclerc, Beautyshop, Amazon).
  - Contenu fidèle : anti-transpirant 48 h, peaux sensibles, roll-on 50 ml.
  - À corriger pendant la relecture : `meta_description` contient « Prix : 9 675 FCFA », car la PR #14 n'est pas encore en production. `meta_title` fait 66 caractères. La confiance SEO est de 0,10.

### PR #14 en production (2026-12-05, 16 h 15)
- Fusionnée avec votre accord. Déploiement : sauvegarde de 4,6 Mo (8 conservées), « Nothing to migrate », « Deploy OK », site en 200.
- **Essai à blanc avec le code déployé** (transaction annulée) : le prompt ne contient plus de prix.

| Produit | Temps | Textes SEO |
|---|---|---|
| Vichy Deo Homme (9 675 FCFA au catalogue) | 4,5 s | sans prix ; `meta_title` > 60 caractères |
| Vagigel (2 880 FCFA au catalogue) | 2,8 s | sans prix, aucun avertissement |

- **Correction** : j'avais écrit que 4 brouillons SEO sur 5 contenaient le prix. Le nouveau contrôle, passé en lecture seule sur les brouillons existants, en trouve **6 sur 6** : `meta_description` partout, plus `meta_title` pour Vagigel. Ces brouillons datent d'avant la PR : leurs avertissements ne le mentionnent pas, et il faut retirer le prix à la main ou les régénérer.

### Régénération des 6 brouillons sans prix (2026-12-05)
- Vérification préalable : les 30 brouillons étaient tous « en attente » (aucun modifié ni approuvé). Un seul compte admin (#1).
- **Rejet** des anciens brouillons par `ApplyEnrichmentService::rejectAll()`, le même code que le bouton « Rejeter ». Relecteur : #1. Note : « Régénéré sans prix dans les textes (PR #14), à la demande de l'administrateur, par Claude Code ».
- **Relance** des tâches #7 à #12 : 4 à 7 s chacune, 0 échec, 30 nouveaux brouillons en attente, **aucun prix** détecté.
- Avertissements restants, à corriger pendant la relecture :

| Produit | Point |
|---|---|
| Vagigel | aucun |
| Rogé Cavaillès | `meta_title` 70 car., `meta_description` 173 car. ; contient `&amp;` au lieu de « & » (champ texte brut) |
| Karité SINA | `meta_description` 167 car. ; nombre de points clés hors 3 à 7 |
| Mega Penis | `meta_title` 68 car. ; promesses d'efficacité toujours présentes (« développement du pénis ») |
| Ellya Intima | nombre de points clés hors 3 à 7 |
| Vichy Deo Homme | `meta_title` 62 car. |

### Corrections des brouillons (2026-12-05)
- Corrections appliquées par `ApplyEnrichmentService::updateDraft()`, le même code que le bouton « Modifier » de l'admin (relecteur #1), dans une transaction.
  - Les 11 brouillons corrigés passent au statut « edited » ; les autres restent « pending ».
  - **Rien n'est approuvé** : 0 fiche publiée modifiée.
- Vérification avant écriture, en local, avec le validateur de `main`, puis après écriture en production : **aucun avertissement** sur les 6 fiches.

| Produit | Corrigé | Résultat |
|---|---|---|
| Vagigel | rien à corriger | — |
| Rogé Cavaillès | `meta_title`, `meta_description` | 59 et 143 car. ; « & » au lieu de `&amp;` |
| Karité SINA | `features`, `meta_description` | 6 points clés (« Naturel » et « Non raffiné » fusionnés, doublon retiré) ; 143 car. |
| Mega Penis | les 5 champs, réécrits | seulement les faits des sources : marque RUF, crème de massage au fenugrec, 75 ml, mode d'application, odeur. Promesses d'efficacité retirées (taille, « performance sexuelle »). |
| Ellya Intima | `features` | 7 points clés (« Sans SLS ni parabène ») |
| Vichy Deo Homme | `meta_title` | 60 car. |

- Limite connue : la ligne « Avertissements » de la page de relecture vient de la génération (`enrichment_jobs.error`). Elle n'est pas recalculée après une modification et affiche donc encore les anciens avertissements.

### Les 6 fiches approuvées et publiées (2026-12-05, 20 h 16)
- À votre demande (« les 6 »).
- Sauvegarde préalable : `nasande-20261205T191626Z-avant-approbation-ia.sql.gz` (4,6 Mo, 9 conservées).
- Approbation par `ApplyEnrichmentService::approveAll()`, le même code que le bouton « Approuver » de l'admin (relecteur #1), après un contrôle : 5 brouillons par produit, tous issus des tâches #7 à #12.
  - Résultat : 30 brouillons sur 30 et 6 tâches sur 6 approuvés.
  - Les anciens textes restent dans `enrichment_drafts.value_current`, ce qui permet un retour fiche par fiche.
- Le filtre HTML (SEC-03) encode l'apostrophe des descriptions en `&#039;` à l'écriture. L'affichage est normal.
- **Pages publiques** (6 en HTTP 200) : nouveaux `<title>` et meta description en ligne, sans prix ni double encodage ; description visible.
- **Constat** : les points clés (`features`) et la FAQ (`faqs`) sont enregistrés, mais **aucune vue publique ne les affiche** (aucune référence dans les vues du catalogue).

### PR #15 : points clés et FAQ sur la fiche produit (2026-12-05)
- Ouverte, CI verte, pas encore fusionnée.
- Points clés sous la description ; FAQ en bas de page, en accordéon `<details>` sans JavaScript ; texte échappé ; données mal formées ignorées.
- 5 tests, dont 3 qui échouent sans la modification. Rendu vérifié sur bureau et mobile. 288 tests au total.

### PR #15 en production (2026-12-05, 20 h 29)
- Fusionnée avec votre accord. Déploiement : sauvegarde de 4,6 Mo (10 conservées, le maximum), « Nothing to migrate », « Deploy OK », site en 200.
- **Vérification des pages publiques** : sur les 6 fiches enrichies, le nombre de points clés et de questions affichés correspond aux données (4 à 7 points clés, 2 à 4 questions), dans le bon ordre (description, points clés, puis FAQ sous l'article).
- Une fiche non enrichie (Neutrogena Pureté Pamplemousse) reste inchangée : aucun des deux blocs.

---

## Parcours d'achat : état des lieux (2026-12-05)

Lecture seule : code de `main`, base de production, journaux Apache, GA4.

### Constat principal : personne n'a jamais pu commander
- Base de production :
  - **0 commande** depuis le lancement ;
  - **0 code OTP demandé** : aucune suppression automatique n'existe, et chaque demande laisse une ligne ;
  - 0 compte client.
- Journaux Apache, novembre et décembre :
  - 38 `GET /checkout` et 20 `POST /panier/ajouter` ;
  - **0 `POST /checkout/otp`** et **0 `POST /checkout`**.
- GA4, 90 jours, sur le site Laravel (adresses exactes `/panier` et `/checkout`, de septembre à décembre) : 95 vues du panier, 28 de la page de commande (20 utilisateurs), 0 page de confirmation.

### Cause, vérifiée dans un navigateur sur la vraie page rendue
- Le bouton « Envoyer le code OTP » est un bouton d'envoi du formulaire de commande lui-même (`formaction`), **sans `formnovalidate`**.
- Le navigateur valide donc tout le formulaire avant l'envoi et bloque sur les champs obligatoires vides, dont le **champ du code lui-même** (« Veuillez renseigner ce champ »). Le code est demandé avant d'avoir été envoyé.
- Même en contournant ce blocage, `sendOtp()` redirige avec `back()` sans `withInput()` : tout ce que le client a saisi est effacé.

### Autres points relevés
- **Mise en forme** : le site ne charge aucune feuille de style au-delà du `<style>` du gabarit (pas de `@vite`). Le formulaire n'a aucun style de champ : libellés et champs s'enchaînent sur la même ligne. 49 % des sessions viennent d'un mobile.
- **Paiement mobile** : les instructions sont manuelles (USSD), et la confirmation se fait à la main dans l'admin.
  - Airtel : code marchand **non configuré**, la page affiche « NASANDE » à la place.
  - MTN : aucun numéro marchand affiché.
  - Webhooks non configurés (sans effet tant que la confirmation reste manuelle).
- **Notifications** :
  - le client reçoit seulement l'email du code et l'email de confirmation ;
  - **la boutique n'est pas prévenue d'une nouvelle commande** (aucun envoi vers l'admin) ;
  - rien n'est envoyé au client quand le statut change.
- **Email** : envoi SMTP depuis nasande.cg, **jamais exercé en production** (0 envoi). À tester avant d'en dépendre.
- **Mesure** : GA4 ne reçoit que des `page_view`, aucun événement d'e-commerce.

### Précision de votre part : commandes prévues sur WhatsApp (2026-12-05)
- Le blocage était voulu dans un premier temps : les commandes devaient passer par WhatsApp, sans paiement sur le site.
- Constat :
  - **aucun lien WhatsApp** n'existe sur le site, ni dans le code ni sur les pages en ligne (accueil, fiche produit, panier) ;
  - le bouton « Ajouter au panier », le panier et le formulaire de commande restent affichés.
- Conséquence : les visiteurs qui veulent acheter (20 sur la page de commande en 90 jours) aboutissent à un formulaire qu'ils ne peuvent pas envoyer, sans autre moyen de vous joindre depuis le site.

### PR #16 : commande par WhatsApp, avec trace dans l'admin (2026-12-05)
- Vos choix : numéro +242 06 478 14 14, trace des commandes dans l'admin, « Ajouter au panier » conservé.
- **Client** :
  - « Commander sur WhatsApp » sur la fiche produit (ce produit seul) et dans le panier (tous les articles) ;
  - commande enregistrée, puis page « Dernière étape » avec le bouton vers wa.me et le message pré-rempli (numéro, articles, total, nom et adresse à compléter, lien du récapitulatif) ;
  - `/checkout` renvoie au panier.
- **Admin** :
  - badge WhatsApp, et date à laquelle le client a ouvert WhatsApp ;
  - coordonnées du client à compléter ;
  - stock décompté à la confirmation par la boutique, et non au clic ;
  - paiement confirmé sans identifiant obligatoire.
- **Migration** : `channel`, `whatsapp_opened_at` ; coordonnées facultatives. Réversible, vérifiée sur SQLite avec une commande en base et sur MySQL par la CI.
- **Tests** : 17 nouveaux (tous en échec sans le code). 305 tests au total. CI verte.
- **Production** : aucun réglage serveur nécessaire, car le numéro est la valeur par défaut.

### PR #16 en production (2026-12-05, 23 h 17)
- Fusionnée avec votre accord. Déploiement : sauvegarde de 4,6 Mo (10 conservées), migration `add_whatsapp_channel_to_orders` appliquée, « Deploy OK », site en 200.
- **Vérifications en production**, sans créer de commande :
  - fiche Vichy : « Ajouter au panier » et « Commander sur WhatsApp » (formaction `/commande/whatsapp`) ;
  - panier, dans une session de test vidée ensuite : bouton WhatsApp (`/panier/whatsapp`), plus de « Passer commande », total 11 175 XAF ;
  - `/checkout` redirige vers `/panier` ;
  - configuration en cache : `whatsapp={"enabled":true,"number":"242064781414"}` ; colonne `channel` présente ; 0 commande.

### PR #17 : clics WhatsApp mesurés, « Demander sur WhatsApp » en rupture (2026-12-06)
- Ouverte, CI verte, pas encore fusionnée.
- **Google Analytics** : événement `whatsapp_commande` (fiche produit : produit, quantité, valeur ; panier : valeur, nombre d'articles) et `whatsapp_rupture` (produit). Script chargé seulement avec Google Analytics ; « Ajouter au panier » et un formulaire invalide ne sont pas comptés ; page « Dernière étape » toujours sans Google Analytics.
- **Produit en rupture** (6 sur 741) : bouton « Demander sur WhatsApp » avec message pré-rempli (nom du produit, lien de la fiche, sans prix) à la place de l'impasse « Indisponible ».
- **Tests** : 7 nouveaux (4 en échec sans le code). 312 tests au total. Aucune migration, aucun réglage serveur.
- À faire dans l'admin GA4 après déploiement : déclarer `emplacement` et `produit` comme dimensions personnalisées.

### PR #17 en production (2026-12-06, 12 h 25)
- Fusionnée avec votre accord (commit `5d90a9a`). Workflow : tests SQLite et MySQL, audit, build, puis « Deploy to production » réussis ; vérification automatique `/up`, `/` et `/recherche` en HTTP 200.
- **Vérifications sur les pages publiques**, avec un user-agent de robot (non suivi par le tracking) et sans créer de commande :
  - fiche en stock (A-Derma Baume Emollient 400ml) : bouton « Commander sur WhatsApp » avec `whatsapp_commande`, `emplacement=fiche_produit`, prix unitaire 23 600 ; script de suivi présent avec Google Analytics ;
  - fiche en rupture (Avène Cleanance Gel Nettoyant) : texte « Momentanément indisponible… » et lien « Demander sur WhatsApp » vers wa.me/242064781414, message pré-rempli correct, `rel="noopener nofollow"`, événement `whatsapp_rupture` ;
  - panier, dans une session de test vidée ensuite : `whatsapp_commande`, `emplacement=panier`, valeur 47 200 XAF pour 2 unités (`articles` compte les lignes du panier, pas les unités).
- Vérification sur le serveur (sauvegarde, migrations) non faite : accès SSH refusé par le contrôle des permissions pendant cette session. Aucune migration dans cette PR.

### PR #4 fusionnée dans `feat/nasande-vins` (2026-12-06, 14 h 50)
- Fusionnée à votre demande (commit `7548f93`) : lots 0 à 4 de l'audit sur la vitrine vins, plus les reports faits ensuite (pluriels et apostrophes, synonymes de fautes, recherche assouplie) et la documentation.
- CI sur la branche fusionnée : tests SQLite, MySQL et PostgreSQL, Pint et Larastan, build, audit des dépendances : tout est vert.
- nasande.cg n'est pas concerné : le déploiement Planethoster ne suit que `main`.
- Render suit `feat/nasande-vins` : la fusion déclenche un déploiement, mais la base gratuite a expiré le 13/11 et la vitrine ne répondait déjà plus. Remise en ligne : dépend de la décision d'hébergement.

## Design de la vitrine

### PR #18 : nouvelle identité, Aqua Splash et Surf Spray (2026-12-06)
- Ouverte, CI verte, pas encore fusionnée.
- Vos consignes : inspiration du thème « Organic Beauty Store » (rien n'en est copié) et palette PANTONE 14-4812 Aqua Splash (#85CED1) et 14-4807 Surf Spray (#B4C8C2).
- **Palette** :
  - les deux Pantone servent de fonds et d'accents ;
  - le texte et les boutons prennent des teintes profondes de la même famille (contraste de 5,9:1 à 12,6:1).
- **Typographie** : titres en Bodoni Moda (OFL, 32 Ko, hébergée sur le site, compatible avec la CSP actuelle).
- **Pages** :
  - en-tête avec bandeau WhatsApp ;
  - accueil avec une conversation WhatsApp d'exemple (vrai produit en stock, prix du jour) ;
  - index des rayons de A à Z ;
  - cartes sans bordure ;
  - 2 colonnes sur mobile (accueil mobile de 20 300 à 9 700 px de haut) ;
  - nouvelles fiche produit, panier, listes et pied de page.
- **Corrections** : marge horizontale perdue sur mobile (5 pages), classe `.muted` jamais stylée.
- Nouvel événement Google Analytics `whatsapp_contact`.
- **Tests** : 7 nouveaux, 319 au total. Captures bureau et mobile sur une copie locale avec de vrais produits ; aucun débordement à 320, 390 et 768 px.
- **Données relevées en production**, hors PR :
  - Mustela Eau Nettoyante Sans Rinsage 300ml à 0 FCFA ;
  - des noms de produits enregistrés comme marques.

### PR #18 en production (2026-12-06, 16 h 20)
- Fusionnée avec votre accord (commit `9ca3db3`). Workflow : tests SQLite et MySQL, audit, build, puis « Deploy to production » réussis.
- **Vérifications en ligne**, avec un user-agent de robot et Google Analytics bloqué pendant les captures :
  - 6 pages en HTTP 200 (accueil, fiche, rupture, rayon, panier, recherche) ;
  - polices servies en `font/woff2` (15 et 17 Ko), compatibles avec la CSP (`font-src 'self'`) ; nouveau favicon servi ;
  - accueil : conversation d'exemple avec un produit en stock (Rogé Cavaillès, 3 900 FCFA), 2 liens de contact WhatsApp, index de 47 rayons ;
  - captures sur bureau (1 440 px) et mobile (390 px) identiques à l'aperçu : police Bodoni chargée, aucun débordement horizontal, aucune erreur dans la console.

## Catalogue et approvisionnement

### PR #19 : état « Sur commande » (2026-12-06)
- Ouverte, CI verte (SQLite et MySQL, dont `migrate:refresh`), pas encore fusionnée.
- **Contexte** : fin du partenariat avec la parapharmacie qui fournissait la plupart des produits. Les stocks du site sont les siens, et le site affichait « En stock » des produits que la boutique n'a pas. Vous avez choisi l'option « Sur commande ».
- **Modèle** : `variants.on_order`. Un produit sur commande se commande sans limite de stock. Le stock n'est ni vérifié (panier, commande WhatsApp, commande du site), ni décompté à la confirmation, ni restitué à l'annulation. `availability()` renvoie `BackOrder`.
- **Migration** : tout produit affiché « En stock » (actif, stock positif ou non suivi) passe « Sur commande » ; les ruptures restent des ruptures. Les valeurs de stock ne sont pas touchées, donc la migration est réversible.
- **Vitrine** :
  - fiche : pastille et encadré « livraison sous 2 à 5 jours, après confirmation de la disponibilité sur WhatsApp » ;
  - panier : mention sous l'article ;
  - message WhatsApp : « (sur commande) » sur la ligne et délai après le total ;
  - cartes : pas d'étiquette.
- **Admin** : case « Sur commande » sur la fiche produit ; délai dans Paramètres commerce (`on_order_delay`, défaut `COMMERCE_ON_ORDER_DELAY` = « 2 à 5 jours ») ; articles à faire venir signalés sur la page d'une commande.
- **Tests** : 8 nouveaux, 327 au total. Rendu vérifié sur une copie locale après migration.

### PR #19 en production (2026-12-06, 17 h)
- Fusionnée avec votre accord (commit `3850c2a`). Workflow réussi : tests SQLite et MySQL, audit, build, déploiement.
- **Déploiement** : sauvegarde de la base avant tout changement (`nasande-20261206T155814Z-3850c2a.sql.gz`, 4,6 Mo), puis migration `2026_12_06_000100_add_on_order_to_variants` appliquée (232 ms).
- **Vérifications en ligne** (user-agent de robot, Google Analytics bloqué pendant les captures) :
  - sur les 28 fiches liées depuis l'accueil, 27 affichent « Sur commande » ; Pur Beurre de Karité SINA, déjà en rupture, reste « Indisponible » ;
  - fiche Vichy Deo Homme : encadré « livraison sous 2 à 5 jours, après confirmation de la disponibilité sur WhatsApp », les deux boutons de commande, données structurées `BackOrder` ;
  - accueil : exemple « Rogé Cavaillès … 3 900 FCFA (sur commande) » ;
  - panier : ajout de 3 unités accepté, mention « Sur commande · livraison sous 2 à 5 jours » (panier de session seulement, aucune commande créée) ;
  - captures bureau et mobile : aucun débordement, aucune erreur dans la console.
