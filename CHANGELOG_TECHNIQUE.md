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
