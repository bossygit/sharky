# Audit technique — Sharky (moteur e-commerce Nasande)

> Phase 1 de la mission d'audit. Aucun code applicatif n'a été modifié pour produire ce rapport.
> Date : 2026-12-04 · Branche auditée : `feat/nasande-vins` (HEAD `0d2f06a`) · Comparée à `origin/main` (`4a1e854`, déployée sur nasande.cg).

---

## 0. Méthode et niveau de preuve

- J'ai lu le code des 9 modules (`app/Modules/*`), des middlewares, des providers, des 13 migrations, des routes, des vues sensibles, des configurations, des fichiers de déploiement (`deploy.yml`, `render.yaml`, `Dockerfile`, `docker/start.sh`, `public/.htaccess`) et des 13 fichiers de tests.
- J'ai lancé la suite de tests existante : **35 tests, 128 assertions, tous verts** (PHP 8.4.16, SQLite en mémoire).
- J'ai lancé `composer audit`, `npm audit` et `pint --test`.
- **Preuves par test** : les constats marqués **[PoC]** ont été reproduits par des tests PHPUnit jetables, exécutés puis supprimés. Le dépôt est revenu à son état initial.
- **Comparaison avec la prod** : les constats marqués **[prod]** ont été vérifiés sur `origin/main` avec `git show`.
- Les points qui dépendent du moteur SQL (MySQL ou PostgreSQL) et ne sont pas reproductibles sous SQLite sont signalés comme tels.

Échelle de criticité : **Critique** (exploitable maintenant, impact majeur), **Élevé**, **Moyen**, **Faible**.

---

## 1. Résumé exécutif

### 1.1 Situation des branches et des déploiements (à lire en premier)

| Cible | Branche | Hébergement | État constaté |
|---|---|---|---|
| nasande.cg | `origin/main` | Planethoster cPanel (MySQL), déployé par `.github/workflows/deploy.yml` à chaque push sur `main` | Répond (HTTP 200). Checkout **avec** OTP. |
| nasande-vins.onrender.com | `feat/nasande-vins` | Render (Docker, PostgreSQL gratuit) | Ne répond pas (timeout). D'après `deploy/RENDER.md`, la base gratuite expirait le 13/11/2026. |
| `main` **local** | `main` (1 commit en avance, non poussé) | — | Contient `22093d7` « checkout without OTP », c'est-à-dire la faille SEC-01. **Un `git push origin main` la déploierait automatiquement sur nasande.cg.** |

`feat/nasande-vins` est un **produit différent** de `main` : un storefront « Nasande Vins » au lieu du catalogue généraliste Nasande issu de Drupal. 50 fichiers de `app/` divergent et le front a été réécrit sans HTMX. Il faut donc décider sur quelle base travailler (voir §8).

### 1.2 Les 10 constats les plus graves

| ID | Criticité | Constat | Présent sur |
|---|---|---|---|
| SEC-01 | **Critique** | Le checkout connecte l'acheteur au compte correspondant à l'email saisi, **y compris un compte admin**. Prise de contrôle totale. [PoC] | feat/nasande-vins, main local |
| SEC-02 | Élevé | `catalog-editor` = administrateur complet : commandes, frais de livraison, paramètres. Aucune Policy ni Gate. [PoC] | les deux |
| SEC-03 | Élevé | XSS stockée : descriptions HTML rendues sans échappement, injection JSON-LD par `</script>`, CSP en `unsafe-inline`. Le contenu IA issu du web passe par ce chemin. | les deux |
| PAY-01 | Élevé | Un webhook « non succès » (ex. `PENDING`) verrouille le paiement en `failed`, et le `SUCCESS` suivant est ignoré (« already processed »). Le client a payé, la commande reste impayée. | les deux |
| PAY-02 | Élevé | Webhooks sans vérification du montant ni de la devise, sans verrou ni transaction, avec une comparaison HMAC non constante, et un `provider_reference` ni unique ni indexé. | les deux |
| ORD-01 | Élevé | Aucune vérification de stock, de prix ni de disponibilité au moment de la commande. Le prix vient du panier en session (figé à l'ajout). Pas de décrément de stock : survente possible. | les deux |
| SEC-04 | Élevé | `trustProxies(at: '*')` : `X-Forwarded-For` falsifiable, ce qui contourne le rate-limit du login admin. [PoC] | feat/nasande-vins |
| SEC-05 | Élevé | OTP : aucune limite de tentatives sur la vérification, `POST /checkout` sans throttle, et l'OTP « client » ouvre une session admin si l'email est celui d'un admin. | **origin/main (prod)** |
| TRK-01 | Élevé | Le beacon public `/api/behavior/beacon` n'a ni throttle ni limite de taille. Il crée une nouvelle session visiteur à chaque appel (cookie illisible côté API). [PoC] | les deux |
| QUAL-01 | Élevé | Dépendances vulnérables : `laravel/framework` 12.64.0 (dont DoS par corps JSON et injection SQL dans la grammaire PostgreSQL), `symfony/http-foundation` (ReDoS sur l'en-tête Cache-Control), `guzzle`. | les deux |

### 1.3 Ce qui est sain

- La structure modulaire (`app/Modules/*` + `ModuleServiceProvider`) est cohérente et lisible.
- Le CSRF est actif partout sauf sur les webhooks. La session est régénérée au login admin.
- Les uploads vérifient le MIME réel (`finfo`) et les noms de fichiers sont générés côté serveur (UUID).
- Unicité en base déjà présente sur : `variants.sku`, `orders.order_number`, `orders.uuid`, `products.canonical_path`, `products.uuid`, `brands.slug`, `categories.slug`, `order_payments.idempotency_key`, `demand_signals.keyword`.
- Les URLs legacy Drupal sont servies 1:1 avec une redirection 301 vers le `canonical_path`.
- Les commandes artisan d'administration n'ont pas de mot de passe par défaut.

---

## 2. Cartographie réelle (stack annoncée ↔ code)

| Élément du cahier des charges | Réalité sur `feat/nasande-vins` | Réalité sur `origin/main` |
|---|---|---|
| Blade | Oui | Oui |
| Alpine.js | **Absent** | Absent |
| HTMX | **Absent** (retiré) | Chargé depuis unpkg |
| Tailwind CSS 4 / Vite 7 | Installés, mais **aucune vue n'appelle `@vite`** hormis `welcome.blade.php`. Le front utilise `public/css/vins.css` statique. | À vérifier lors du lot 4 |
| Meilisearch | Code présent, **non utilisé en prod** (`SCOUT_DRIVER=database` dans `render.yaml`) | Idem (`.env.production.example`) |
| PostgreSQL (`ARCHITECTURE.md` §3.2) | Render : PostgreSQL | Planethoster : **MySQL** |
| Queue | `sync` (Render) | `database` + cron worker |

Modules : Catalog, Search, Behavior, Demand, Enrichment, SEO, Commerce, Admin, Observability (9). Les dossiers `Contracts/`, `Domain/Events/` et `Domain/Services/` sont vides dans la plupart des modules.

---

## 3. Constats détaillés — Sécurité

### SEC-01 · Critique · Prise de contrôle de compte via le checkout [PoC]

- **Fichiers** : `app/Modules/Commerce/Http/Controllers/CheckoutController.php:59-60`, `app/Modules/Commerce/Application/CustomerIdentityService.php:13-35`.
- **Constat** : `findOrCreate($email, $name)` renvoie l'utilisateur **existant** correspondant à l'email saisi, quel que soit son rôle, puis `Auth::login($customer)` ouvre sa session. Le nom du compte est aussi écrasé par celui saisi dans le formulaire.
- **Reproduction** : un panier avec un article, puis `POST /checkout` avec l'email d'un admin. Le visiteur est authentifié comme admin et `GET /admin` répond 200.
- **Aggravant** : le dépôt GitHub est **public**, et l'email admin y est publié (`deploy/RENDER.md:11`, et valeur par défaut dans `CreateAdminUserCommand.php:14`).
- **Conséquences** :
  - techniques : accès complet au back-office, donc modification du catalogue, des prix, des commandes et des paramètres ;
  - métier : fraude, fuite des données personnelles des clients (nom, téléphone, adresse), atteinte à l'image.
- **Correction** :
  1. Ne jamais authentifier lors d'un checkout invité. La commande est rattachée par `customer_email`, éventuellement à un `user_id` de rôle `customer` uniquement, sans ouvrir de session.
  2. Ne jamais modifier un compte existant depuis le formulaire public.
  3. Refuser de rattacher une commande à un compte privilégié.
  4. Retirer l'email admin de la documentation publique.
  5. Ajouter un test de non-régression.
- **Dépendances** : aucune. À traiter en premier (hotfix).

### SEC-02 · Élevé · Isolation des rôles inexistante [PoC]

- **Fichiers** :
  - `app/Models/User.php` (`isAdmin()` et `isCatalogEditor()` renvoient la même chose) ;
  - `app/Http/Middleware/EnsureAdmin.php` ;
  - `app/Modules/Admin/routes/web.php` (un seul groupe `auth, admin` pour tout) ;
  - `CheckoutService.php:119` (les éditeurs reçoivent les emails de commande, qui contiennent des données personnelles).
- **Constat** : un `catalog-editor` peut modifier les frais de livraison et les contacts, changer le statut et le statut de paiement des commandes, gérer les synonymes et la demande. Le PoC l'a confirmé sur les frais de livraison. Il n'y a ni Policy ni Gate, ni table de permissions. Les rôles « gestionnaire des commandes », « gestionnaire commercial » et « analyste » n'existent pas.
- **Écart doc/code** : `ARCHITECTURE.md` §5.3 prévoit `catalog-editor` limité au catalogue, ainsi que spatie/laravel-permission, qui n'est pas installé.
- **Correction** :
  - définir les rôles dans un enum `App\Enums\Role` (admin, catalog-editor, order-manager, sales-manager, analyst, customer) ;
  - déclarer des Gates par capacité (`manage-catalog`, `manage-orders`, `manage-commerce-settings`, `view-analytics`, `manage-search`, `review-enrichment`) ;
  - ajouter une Policy sur `Order` ;
  - mettre un middleware `can:` par groupe de routes ;
  - remplacer `EnsureAdmin` par « possède au moins une capacité back-office » ;
  - envoyer les emails de commande aux seuls rôles commandes et admin ;
  - écrire les tests de la matrice rôle × route.
  - Pas de nouvelle dépendance : les Gates natives suffisent à 5 rôles.
- **Dépendances** : la matrice des rôles est une **décision métier** à valider (proposition en §8.3).

### SEC-03 · Élevé · XSS stockée (descriptions HTML et JSON-LD)

- **Fichiers** :
  - `app/Modules/Catalog/resources/views/products/show.blade.php:99` et `:199` (`{!! $product->short_description_html !!}`, `{!! $product->description_html !!}`) ;
  - `products/show.blade.php:298,301` et `home.blade.php:213,216` (`json_encode(..., JSON_UNESCAPED_SLASHES)` sans `JSON_HEX_TAG`) ;
  - `public/.htaccess` (CSP `script-src 'self' 'unsafe-inline'`).
- **Sources du HTML non filtré** :
  1. formulaire admin (`ProductController::validated`, simple `string`) ;
  2. enrichissement IA (`ApplyEnrichmentService::approveAll`) : le LLM reçoit du contenu web (Brave), donc une injection de prompt peut produire du HTML ou du JS ;
  3. import Drupal (`MigrateFromDrupalCommand`).
- **Rupture JSON-LD** : un titre produit contenant `</script><script>…` ferme la balise `application/ld+json`, car `/` n'est pas échappé.
- **Conséquences** : exécution de JS chez tous les visiteurs, vol de session admin si un admin consulte la fiche, défacement. Combiné à SEC-02, un simple éditeur peut viser un admin.
- **Correction** :
  - sanitiser à l'écriture **et** au rendu avec une liste blanche adaptée aux descriptions produit : `p, br, strong, em, b, i, u, ul, ol, li, h2-h4, blockquote, a[href|title|rel], table/thead/tbody/tr/th/td, span` ; schémas `http`, `https` et `mailto` uniquement ; `rel="noopener nofollow"` forcé sur les liens ;
  - implémentation proposée : `symfony/html-sanitizer`, déjà de l'écosystème Symfony présent. C'est une nouvelle dépendance directe, justifiée : un filtrage maison par regex n'est pas fiable ;
  - ajouter un cast `SanitizedHtml` sur les deux attributs et `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT` sur tout JSON-LD ;
  - écrire des tests XSS (`<script>`, `onerror`, `javascript:`, `</script>` dans le titre) **et** des tests de préservation de la mise en forme légitime ;
  - mesurer sur les données réelles avant activation (dry-run listant les produits dont le HTML change).
- **Dépendances** : aucune. Le resserrement de la CSP (nonces) est à faire au lot 4, car il demande de réécrire les scripts inline.

### SEC-04 · Élevé · Proxies de confiance trop larges [PoC]

- **Fichier** : `bootstrap/app.php:16` (`$middleware->trustProxies(at: '*')`), ajouté pour Render. Absent de `origin/main`.
- **Constat** : `X-Forwarded-For` est cru tel quel. Le PoC envoie 12 tentatives de login (limite 5/min) avec un `X-Forwarded-For` différent à chaque fois : aucun 429.
- **Précision (lot 1)** : avec `'*'`, Laravel ne fait confiance qu'au pair TCP direct. Derrière un proxy qui **ajoute** l'IP réelle en fin de `X-Forwarded-For` (cas habituel de Render), l'IP retenue est donc la bonne, et le risque est réduit sur Render. Il est **réel** dès que l'application est joignable sans ce proxy, ce qui est le cas sur Planethoster ou en accès direct, situation que reproduit le PoC. Je n'ai pas vérifié le comportement exact du proxy Render.
- **Conséquences** :
  - force brute du mot de passe admin possible ;
  - `ip_hash` et journaux falsifiables ;
  - si ce code est fusionné dans `main` et déployé sur Planethoster (sans proxy), le problème s'y étend.
- **Correction** :
  - liste de proxies configurable par variable d'environnement (`TRUSTED_PROXIES`, vide par défaut) ;
  - throttle du login sur la combinaison email + IP via `RateLimiter::for('admin-login')`.
- **Dépendances** : aucune.

### SEC-05 · Élevé · OTP client exploitable (prod actuelle) [prod]

- **Fichiers** (`origin/main`) : `CustomerOtpService::verify` (l.37), `routes/web.php:18` (`POST /checkout` sans throttle).
- **Constat** :
  - code à 6 chiffres valable 10 min, sans compteur d'échecs ni invalidation après N essais ;
  - seul l'envoi est limité (5/min) ;
  - après vérification, `Auth::login` s'applique à n'importe quel compte, y compris admin.
- **Conséquences** : force brute probabiliste sur l'email admin, plus un levier de DoS CPU (un `Hash::check` bcrypt par essai).
- **Correction** (hotfix sur `main`) :
  - 5 tentatives maximum par OTP, puis invalidation ;
  - throttle sur `POST /checkout` ;
  - aucune session ouverte sur un compte non-`customer` ;
  - comparaison en temps constant.
- **Dépendances** : la stratégie de branche (§8.1).

### SEC-06 · Moyen · Uploads d'images incomplets

- **Fichiers** : `ProductAdminService.php:110-140` (`attachImage`, `assertImage`), `:148` (`detachImage`), `ImageVariantService.php:36`.
- **Constat** :
  - MIME réel et taille ≤ 5 Mo sont vérifiés, mais il n'y a **aucune limite de dimensions** : une « pixel bomb » passe à `imagecreatefromstring`, d'où un risque d'épuisement mémoire ;
  - aucun ré-encodage (fichiers polyglottes conservés tels quels) ;
  - `detachImage` laisse la ligne `media` et le fichier : des orphelins s'accumulent ;
  - rien n'empêche l'exécution de scripts dans `storage/app/public` en cas de mauvaise configuration Apache.
- **Correction** :
  - limite de dimensions (`dimensions:max_width=6000,max_height=6000`) et de pixels, vérifiée avant décodage (`getimagesize`) ;
  - ré-encodage via GD (déjà installé) en JPEG/WebP avec suppression des métadonnées EXIF (vie privée, GPS) ;
  - suppression du fichier et de la ligne `media` quand plus aucun produit ou variante ne les référence ;
  - commande `media:prune-orphans` en dry-run par défaut ;
  - `.htaccess` « no exec » dans `storage/app/public`.
- **Antivirus** : un ClamAV est disproportionné pour des images ré-encodées, uploadées par du personnel authentifié. À réévaluer si un upload public (avis clients, par exemple) est ajouté.

### SEC-07 · Moyen · Cookie visiteur et sessions

- **Fichiers** : `VisitorSessionService.php:49` (`secure=false` codé en dur), `config/session.php:172` (`secure` vaut `null` par défaut).
- **Constat** :
  - `nasande_sid` : HttpOnly oui, SameSite Lax, durée 30 jours, mais jamais `Secure` ;
  - l'identifiant est un UUID v4 généré côté serveur et validé par `Str::isUuid` (correct) ;
  - la session Laravel n'est pas chiffrée (`SESSION_ENCRYPT=false`), ce qui est acceptable en base.
- **Correction** : `secure: config('session.secure') ?? $request->isSecure()`, ce qui garde le développement local en HTTP. Durée de vie configurable. Tests.

### SEC-08 · Moyen · `.htaccess` divergent entre les branches

- **Fichier** : `public/.htaccess`.
- **Constat** :
  - sur `feat/nasande-vins`, les redirections HTTP→HTTPS et www→non-www ont été retirées pour Render. Fusionner cette branche dans `main` supprimerait la redirection HTTPS de nasande.cg ;
  - la ligne 10 est corrompue sur les deux branches (`[E=HTTP_AUTHORIZATION:%{HTTP...on}]` au lieu de `%{HTTP:Authorization}`), sans impact aujourd'hui puisqu'il n'y a pas d'API à jeton ;
  - un `.htaccess` de prod distinct existe hors dépôt (`~/nasande-prod-htaccess`) : ce n'est pas une source de vérité unique.
- **Correction** : un `.htaccess` paramétré par cible, ou la redirection HTTPS gérée par l'application via `URL::forceScheme` et un middleware selon l'environnement. Réparer la ligne 10.

### SEC-09 · Faible · Durcissement de l'administration

- Pas de 2FA (prévue dans `ARCHITECTURE.md` §5.3).
- « remember me » permis.
- `role` est dans `$fillable` de `User` : aucun chemin public ne transmet aujourd'hui la requête à `User::create`, mais c'est un piège.
- Routes de webhooks dans le groupe `web` : session et cookies démarrés inutilement, pas de throttle.
- **Correction** : retirer `role` de `$fillable` (affectation via `forceFill` dans les commandes), groupe dédié pour les webhooks avec throttle, 2FA à la feuille de route.

---

## 4. Constats détaillés — Commandes et paiements

### PAY-01 · Élevé · Un statut intermédiaire verrouille le paiement en échec

- **Fichiers** : `PaymentWebhookController.php:47-58`, `MtnMomoProvider.php:73`, `AirtelMoneyProvider.php:75`.
- **Constat** : tout statut différent de SUCCESS est converti en `failed`, et `webhook_received_at` est renseigné dès le premier webhook. Le webhook suivant répond « already processed », quel que soit son contenu.
- **Scénario** : l'opérateur envoie `PENDING` puis `SUCCESSFUL`. Le paiement reste `failed` et la commande `awaiting_payment`, alors que le client a payé.
- **Correction** :
  - normaliser les statuts opérateur en `pending | succeeded | failed | cancelled | unknown` ;
  - n'appliquer que des transitions autorisées (`pending→succeeded|failed`, jamais `succeeded→failed`) ;
  - journaliser chaque notification dans une table `payment_webhook_events` (unicité sur l'ID d'événement ou la clé d'idempotence opérateur) ;
  - traiter plusieurs notifications par paiement.

### PAY-02 · Élevé · Webhooks sans contrôle d'intégrité métier ni idempotence réelle

- **Constat** :
  - le montant et la devise reçus ne sont jamais comparés à `order_payments.amount_minor` et `orders.currency_code` ;
  - pas de transaction ni de `lockForUpdate` : deux notifications simultanées passent toutes les deux le test `webhook_received_at` ;
  - l'ID de transaction opérateur n'est pas stocké séparément ; `provider_reference` est notre référence (`MTN-…`), ni unique ni indexée (seul l'index `(provider, status)` existe) ;
  - la recherche du paiement fait `latest('id')`, donc avec des doublons elle prend n'importe lequel ;
  - la signature est comparée par `!==` (`MtnMomoProvider.php:60`, `AirtelMoneyProvider.php:62`), pas par `hash_equals` ;
  - aucune fenêtre anti-rejeu (horodatage signé) ;
  - le payload complet du webhook est fusionné dans `payload` sans limite.
- **Correction** :
  - `DB::transaction` + `lockForUpdate()` sur le paiement puis la commande ;
  - vérifier montant, devise et commande, et marquer `amount_mismatch` sans payer si l'écart n'est pas nul ;
  - nouvelle colonne `provider_transaction_id` avec unicité `(provider, provider_transaction_id)`, unicité `(provider, provider_reference)` ;
  - `hash_equals` ;
  - fenêtre de tolérance sur l'horodatage si l'opérateur en fournit un ;
  - réponses HTTP adaptées pour que l'opérateur ne relance pas indéfiniment.
- **Migration** : ajout de colonnes et d'index uniques, réversible. **Pré-requis** : vérifier l'absence de doublons existants sur `(provider, provider_reference)` en prod. Requête de contrôle fournie au lot 2, sans aucune modification des données.

### PAY-03 · Élevé · Transitions d'état non contrôlées

- **Fichiers** : `Order.php` (`markPaid`), `OrderAdminController.php:35-53`.
- **Constat** :
  - `markPaid()` passe `payment_status` à `paid` même si la commande est `cancelled`, et écrase `paid_at` ;
  - l'admin peut appliquer **n'importe quelle** transition (ex. `delivered→pending`) et marquer `paid` sans paiement ni référence de transaction, sans journal (qui, quand, pourquoi) ;
  - les statuts sont des chaînes libres, répétées dans plusieurs fichiers ;
  - le libellé « confirmed » existe dans la vue mais pas dans la validation.
- **Correction** :
  - enums `OrderStatus` et `PaymentStatus` avec une table de transitions autorisées (`canTransitionTo()`) ;
  - méthodes métier `markPaid(PaymentConfirmation)`, `cancel()`, `ship()`, etc., qui lèvent une exception sur transition invalide ;
  - action admin dédiée « confirmer un paiement manuel » (référence opérateur obligatoire, montant, auteur) ;
  - historique dans `order_status_history` ou `domain_events` ;
  - tests de chaque transition.

### PAY-04 · Moyen · Mobile Money : USSD manuel présenté comme une intégration

- **Constat** :
  - `MtnMomoProvider` et `AirtelMoneyProvider` ne font qu'afficher des instructions USSD (`*133#`, `*128#`) avec une référence. Aucun appel aux API opérateur ;
  - les webhooks attendent des en-têtes `X-Mtn-Signature` et `X-Airtel-Signature` et des champs (`externalId`, `reference`, `status`) qui **ne correspondent à aucun contrat opérateur documenté dans le dépôt**. Rien ne prouve que ces webhooks puissent arriver un jour ;
  - le parcours réel est donc : le client paie par USSD, puis l'équipe confirme manuellement dans l'admin, sans outil dédié (voir PAY-03) ;
  - l'affichage client est honnête : « En attente de confirmation » et « Instructions de paiement », jamais « payé ».
- **Correction** :
  - séparer clairement `ManualUssdPaymentMethod` (instructions + confirmation manuelle tracée) et `PaymentGateway` (contrat : `initiate`, `fetchStatus`, `parseWebhook`, `verifySignature`) ;
  - garder les classes USSD fonctionnelles et préparer des adaptateurs MTN et Airtel vides **désactivés**, sans simulation ;
  - ajouter un job de réconciliation (`fetchStatus`) pour les API qui ne signent pas leurs callbacks.
- **Blocage externe** : contrats, documentation et identifiants sandbox MTN MoMo Collections et Airtel Money Congo, à fournir. Les codes USSD affichés sont à valider par le métier.

### ORD-01 · Élevé · Commande sans contrôle de stock, de prix ni de disponibilité

- **Fichiers** : `CheckoutService.php:40-110`, `CartService.php`.
- **Constat** :
  - le prix, le titre et le SKU viennent de la **session**, figés au moment de l'ajout au panier : un changement de prix n'est pas répercuté ;
  - une variante désactivée ou un produit archivé reste commandable depuis un panier existant ;
  - le stock n'est vérifié qu'à l'ajout et n'est **jamais décrémenté**, d'où une survente ;
  - aucune contrainte `CHECK` (quantité > 0, montants ≥ 0).
- **Correction**, dans la transaction de commande :
  - recharger les variantes avec `lockForUpdate()` ;
  - revalider statut, publication et stock ;
  - recalculer prix et totaux côté serveur, et informer le client si le prix a changé ;
  - décrémenter le stock (si non `NULL`) ;
  - remettre le stock en cas d'annulation ;
  - tests de concurrence (deux commandes sur le dernier article).
- **Décision métier** : décrémenter le stock à la commande ou au paiement, et que faire des commandes payées par USSD en rupture (§8.3).

### ORD-02 · Moyen · Page de commande publique et fuite de son URL

- **Fichiers** : `OrderController.php`, `TrackingMiddleware.php:35`, `layouts/app.blade.php:35-41` (GA4).
- **Constat** :
  - `/commande/{uuid}` affiche nom, téléphone et adresse à quiconque possède l'URL (URL à capacité, UUID v4 : acceptable en soi) ;
  - cette URL est enregistrée en clair dans `behavior_events.url` et `domain_events` ;
  - elle est envoyée à Google Analytics (`page_location`), ce qui transmet un lien d'accès aux données personnelles à un tiers.
- **Correction** :
  - ne pas tracer ce chemin, ou le masquer en `/commande/{uuid}` → `/commande/:id` ;
  - `noindex` et `Referrer-Policy: no-referrer` sur cette page ;
  - ne pas charger GA4 sur les pages commande et checkout ;
  - expiration possible de l'accès public après N jours.

---

## 5. Constats détaillés — Catalogue et intégrité des données

### DATA-01 · Moyen · Unicités garanties en base, mais erreurs 500 et cas limites

- **Constat** :
  - `variants.sku` est unique en base mais n'a pas de règle `unique` dans le formulaire (`ProductController::validated`) : un doublon provoque une `QueryException` (500) ;
  - les variantes soft-deleted réservent leur SKU ;
  - `Product::generateUniqueNewSlug` ignore les produits soft-deleted (scope global), alors que `canonical_path` reste unique en base : créer un produit au titre identique à un produit supprimé provoque un 500 ;
  - slugs de marques et catégories : boucle `exists()` puis insert, avec une course possible. La base protège, mais l'erreur n'est pas gérée ;
  - les numéros de commande sont aléatoires (6 caractères base 36 par jour) et uniques en base. La boucle `exists()` n'est pas atomique, mais la contrainte protège ; il manque une relance sur collision.
- **Correction** :
  - règles `Rule::unique(...)->ignore()` (y compris les supprimés) ;
  - relance sur `UniqueConstraintViolationException` pour slugs et numéros de commande ;
  - `withTrashed()` dans la génération de slug.

### DATA-02 · Moyen · Vider le champ stock met le stock à 0

- **Fichier** : `ProductAdminService.php:94`.
- **Constat** : à la création, un stock vide vaut `NULL` (non suivi, toujours disponible). À la mise à jour, `ConvertEmptyStringsToNull` produit `null`, puis `(int) null` donne `0` : le produit passe **en rupture** et devient impossible à ajouter au panier.
- **Correction** : `'stock' => $data['stock'] === null ? null : (int) $data['stock']`, et un test.

### DATA-03 · Moyen · Index et contraintes manquants

- PostgreSQL ne crée pas d'index pour les clés étrangères. Il manque donc des index sur `orders.user_id`, `order_items.order_id` et `order_items.variant_id`, `behavior_events.product_id`, `behavior_events.user_id`, `enrichment_drafts.reviewer_id`, etc.
- Il manque aussi :
  - `order_payments(provider, provider_reference)`, chemin critique des webhooks ;
  - `orders.customer_email` (recherche client) ;
  - `behavior_events.occurred_at` seul (purge) ;
  - `search_logs.occurred_at` (tableau de bord demande) ;
  - l'unicité d'une variante par défaut par produit (index unique partiel en PostgreSQL, à simuler en MySQL).
- **Correction** : migrations d'ajout d'index uniquement, réversibles et non destructives. Les unicités ne viennent qu'après une requête de contrôle des doublons.

### DATA-04 · Faible · Archivage et suppressions

- L'archivage est un changement de statut et le produit sort de la recherche (`shouldBeSearchable`).
- `NewProductController` filtre sur `status` mais pas sur `published_at`, contrairement au scope `published()`.
- La table `redirects` existe mais **aucun code ne l'utilise** (pas de modèle ni de middleware).
- La table `customer_otps` et `CustomerOtpService` sont inutilisés sur `feat/nasande-vins`.

---

## 6. Constats détaillés — Recherche, tracking et performances

### SRCH-01 · Moyen · Prod sans Meilisearch, repli SQL silencieux et pauvre

- **Fichiers** : `SearchService.php:36-56`, `config/scout.php`, `render.yaml`, `.env.production.example`.
- **Constat** :
  - en prod, `SCOUT_DRIVER=database`, donc `SearchService` fait un `LIKE '%q%'` sur `title`, `meta_title` et `description_html` ;
  - pas de normalisation des accents sur PostgreSQL (`ilike` y est sensible aux accents : « creme » ne trouve pas « crème ») ;
  - **aucun synonyme** (ils ne sont poussés qu'à Meilisearch) ;
  - aucune tolérance aux fautes ;
  - pas de recherche par SKU, marque ou catégorie ;
  - jokers `%` et `_` non échappés ;
  - balayage complet de la table, y compris du HTML ;
  - quand Meilisearch est configuré, toute exception est **avalée sans journal** (`SearchService.php:41`), ce qui donne un basculement invisible.
- **Correction** :
  - journaliser et compter les basculements (log `warning` + compteur en cache), avec une commande `search:health` ;
  - améliorer le repli SQL : colonne `search_text` normalisée (minuscules, sans accents, titre + marque + catégories + SKU + spécifications) maintenue à l'écriture, avec expansion des synonymes appliquée à la requête ;
  - activer Meilisearch en prod si l'hébergement le permet (décision d'infrastructure ; le mutualisé Planethoster ne le permet probablement pas).
- **Mesure d'impact** : construire un jeu de requêtes de référence (accents, fautes, marques, SKU, termes locaux) avec le résultat attendu, puis le comparer avant et après chaque modification, comme demandé.

### SRCH-02 · Moyen · Robustesse de la recherche publique

- **Constat** :
  - le paramètre `q` n'a **aucune longueur maximale**, alors que `search_logs.query` est en `varchar(255)`. MySQL strict et PostgreSQL rejettent l'insert, donc une erreur 500 sur `/recherche`. Non reproductible sous SQLite ; conclusion tirée du schéma et du mode strict configuré ;
  - les bots ne sont pas filtrés avant la journalisation : sessions, `search_logs` et `demand_signals` sont pollués ;
  - `DemandCaptureService` fait un `firstOrNew` puis un `save` : deux recherches simultanées du même mot clé nouveau violent l'unicité de `keyword` (500) ;
  - pas de throttle sur `/recherche/suggest` (appelé à chaque frappe) ;
  - le « suggest » exécute une recherche SQL complète sans cache.
- **Correction** :
  - `q` limité à 100 caractères ;
  - pas de journalisation pour les bots ;
  - `upsert` ou `firstOrCreate` avec relance pour les signaux de demande ;
  - throttle et cache court sur `suggest`.

### TRK-01 · Élevé · Endpoint beacon public ouvert [PoC]

- **Fichiers** : `BehaviorBeaconController.php`, `Behavior/routes/api.php`, `VisitorSessionService.php`.
- **Constat** :
  - le groupe `api` n'a pas de limiteur par défaut (Laravel 12), donc pas de throttle ;
  - `type` est libre (64 caractères), `payload` est un tableau arbitraire sans limite de profondeur ni de taille ;
  - l'URL enregistrée est le `Referer` (fourni par l'attaquant, illimité) ;
  - `product_id` n'est pas vérifié (violation de clé étrangère avalée silencieusement) ;
  - le cookie `nasande_sid` est chiffré par le groupe `web`, mais le groupe `api` ne le déchiffre pas : **chaque appel crée une nouvelle `visitor_session`** [PoC] ;
  - `public/js/nasande-track.js` n'est chargé par **aucune vue** de cette branche : l'endpoint ne sert à rien mais reste ouvert.
- **Conséquences** : gonflement illimité de la base, statistiques comportementales faussées, levier de DoS.
- **Correction** :
  - liste blanche des types (`rage_click`, `scroll_depth`, `time_on_page`, …) et schéma de payload par type ;
  - limite de taille du corps ;
  - `throttle:60,1` ;
  - route dans le groupe `web` (pour lire le cookie) sans CSRF, ou exclusion du cookie du chiffrement ;
  - `exists` sur `product_id` ;
  - écriture asynchrone (voir TRK-02).

### TRK-02 · Moyen · Tracking synchrone, sans rétention ni géographie réelle

- **Fichiers** : `TrackingMiddleware.php`, `BehaviorTracker.php:53`, `VisitorSessionService.php:42`, `DomainEventRecorder.php`.
- **Constat** :
  - **chaque GET public** déclenche 3 à 5 requêtes : recherche du produit par slug, `find` + `UPDATE` de la session, `INSERT` dans `behavior_events`, `INSERT` dans `domain_events` ;
  - les écritures sont synchrones, dans le cycle de la requête ;
  - un client sans cookie (moniteur, curl, bot non reconnu par la regex) crée une session à chaque requête ;
  - **aucune purge** : `behavior_events`, `domain_events`, `visitor_sessions`, `search_logs` et `sessions` grossissent indéfiniment ;
  - les erreurs de tracking sont avalées sans aucun log (`catch (\Throwable) {}`) ;
  - `country` est codé en dur à `'CG'` pour tous les visiteurs ;
  - l'URL complète (avec paramètres) est stockée : risque de collecter des paramètres sensibles (emails, jetons, UUID de commande).
- **Correction** :
  - séparer `country_detected` (nullable, rempli seulement par une source fiable : en-tête CDN ou GeoIP) de `market` (marché cible configuré, `CG`), avec `unknown` explicite ;
  - n'enregistrer que des paramètres en liste blanche (utm_*, q, catégorie, tri) ;
  - écriture différée via un job en queue ou `dispatchAfterResponse` ;
  - commande `behavior:prune` planifiée, avec durées configurables (proposition : événements bruts 180 jours, sessions 400 jours, journaux de recherche 365 jours ; **décision métier et juridique**) ;
  - log `warning` échantillonné en cas d'échec.
- **Données personnelles** : `ip_hash` utilise un sel quotidien (bonne pratique de pseudonymisation). La conformité à la réglementation congolaise sur les données personnelles (consentement GA4, information des visiteurs, durées de conservation) doit être **validée par un juriste**. Je ne l'invente pas.

### PERF-01 · Faible à moyen · Autres points de performance

- `DemandAdminController::index` charge **tous** les clusters et signaux en mémoire avant `take(50)`. `DemandProjectionService` charge aussi tous les signaux. Le problème apparaîtra avec la croissance des données.
- `CommerceSetting::getValue` interroge la base à chaque appel (contact, frais de livraison) plusieurs fois par page, sans cache.
- Risque de N+1 : `Product::primaryImage()` se rabat sur `variants.images`, non préchargé dans les listes. Il faut mesurer avec `Model::preventLazyLoading()` en local et en test (non activé aujourd'hui).
- `SearchSynonymController` et `DemandAdminController::refresh` exécutent `Artisan::call` de manière synchrone dans la requête HTTP.

---

## 7. Qualité, industrialisation, architecture

### QUAL-01 · Élevé · Dépendances vulnérables

- `composer audit` signale des avis de sécurité sur `laravel/framework` 12.64.0, dont :
  - DoS par corps JSON forgé (élevé) ;
  - injection SQL dans la grammaire PostgreSQL (moyen, Render utilise PostgreSQL) ;
  - contournement de la règle `in` par comparaison lâche (moyen ; la règle `in` est utilisée pour `payment_method` et les statuts de commande) ;
  - plusieurs DoS de validation.
- Autres paquets touchés : `symfony/http-foundation` (ReDoS via `Cache-Control`, élevé), `guzzlehttp/guzzle` (élevé), `symfony/routing`, `symfony/mime`, `symfony/mailer`, `league/commonmark` (non utilisé directement), `symfony/yaml`.
- `npm audit` : 10 vulnérabilités (vite, axios, concurrently…), toutes dans des outils de build ou de développement. Risque faible en prod, mais à corriger.
- **Correction** : `composer update` dans les contraintes existantes (^12, ^7), sans changement de version majeure, puis la suite de tests complète. Ensuite `npm audit fix` (sans `--force`).

### QUAL-02 · Moyen · CI/CD

- **Fichier** : `.github/workflows/deploy.yml`.
- **Constat** :
  - Pint est **non bloquant** (`|| echo`) ;
  - aucune analyse statique ;
  - les tests tournent uniquement sous SQLite, si bien que les bugs propres à MySQL ou PostgreSQL passent (ex. ADM-01) ;
  - PHP 8.3 en CI, 8.4 en local ;
  - pas de build frontend dans le job de test ;
  - le déploiement est automatique sur push vers `main`, avec `migrate --force` sans sauvegarde préalable ;
  - `scout:import ... || true` masque les erreurs ;
  - `feat/nasande-vins` n'est jamais testée en CI : seuls les PR et pushes vers `main` le sont.
- **Correction** :
  - pipeline `ci.yml` séparée (install, Pint bloquant, Larastan niveau 5 avec baseline, PHPUnit en matrice SQLite + MySQL 8 + PostgreSQL 16, `npm ci && npm run build`) sur toutes les branches et PR ;
  - déploiement conditionné au succès de la CI.
  - Les changements du job de déploiement lui-même (sauvegarde avant migration, approbation manuelle) seront **proposés, pas appliqués** : ils touchent la prod.

### QUAL-03 · Moyen · Hygiène du dépôt

- Scripts de débogage à la racine, versionnés et **synchronisés par rsync sur le serveur de prod** :
  - `fix_status.php` passe **tous** les produits en `published` ;
  - `count_products.php`, `debug_*.php`, `get_variant.php`, `process_enrichment.php`, `test_*.php`.
- Ils ne sont pas accessibles par le web (DocumentRoot = `public/`), mais une exécution accidentelle sur le serveur serait destructrice.
- `out/` (87 Mo d'export Drupal) est versionné.
- `.phpunit.result.cache` est versionné.
- `README.md` est le texte par défaut de Laravel.
- **Correction** : déplacer les scripts utiles vers des commandes artisan et supprimer les autres (**avec validation**), compléter `.gitignore`, ajouter `out/` à `.gitignore`. Les fichiers existants restent dans l'historique ; la purge de l'historique n'est pas proposée.

### QUAL-04 · Moyen · Échecs silencieux

- `BehaviorTracker.php:53` et `SearchService.php:41` : `catch (\Throwable)` sans log.
- `IndexProductsCommand` : erreur de configuration Meilisearch réduite à un `warn`.
- `deploy.yml` : `|| true` sur `scout:import` et `queue:restart`.
- `CheckoutService::sendNotifications` journalise bien (correct).
- **Correction** : log structuré (canal dédié `integrations`) et compteur, sans casser les pages publiques.

### ADM-01 · Moyen · Recherche admin cassée sur MySQL [prod]

- **Fichier** : `app/Modules/Admin/Http/Controllers/ProductController.php:35`, identique sur `origin/main`.
- **Constat** : `where('title', 'ilike', …)`. L'opérateur `ILIKE` n'existe pas en MySQL : la recherche admin renvoie une erreur SQL sur nasande.cg, et sous SQLite en test. Non couvert par les tests.
- **Correction** : utiliser le même opérateur conditionnel que `SearchService`, ou un `whereLike` insensible à la casse, plus un test.

### ARCH-01 · Moyen · Couplages entre modules contraires à `ARCHITECTURE.md` §5.1

| Dépendance directe | Fichier |
|---|---|
| Middleware global vers Catalog et Behavior | `TrackingMiddleware.php` |
| Search vers Demand (`app(DemandCaptureService::class)`) | `SearchService.php` |
| Admin vers Behavior, Search, Demand, Enrichment, Commerce | contrôleurs Admin (normal pour un back-office, à documenter) |
| Catalog vers Enrichment (relation `enrichmentDrafts`) | `Product.php` |
| Commerce vers Catalog (`Variant`) | `CartService.php` |

- Aucun événement de domaine Laravel n'est utilisé : les dossiers `Domain/Events` sont vides. `DomainEventRecorder` fait des écritures synchrones.
- **Correction progressive, sans réécriture** :
  - Search émet `SearchPerformed` et Demand l'écoute ;
  - Commerce dépend d'un contrat `CatalogPricing` (lecture variante + prix + stock) ;
  - Behavior écoute des événements plutôt que d'être appelé ;
  - documenter que l'Admin est une couche de composition autorisée à dépendre de tous les modules.

### ARCH-02 · Information · Deux produits divergents

- `main` (catalogue généraliste Drupal) et `feat/nasande-vins` (cave à vins) partagent le moteur mais divergent fortement (vues, seeders, `.htaccess`, proxies).
- Sans décision, chaque correctif devra être appliqué deux fois.
- Recommandation : une base de moteur commune, avec la spécificité « vins » isolée (thème, seeders, configuration de vitrine).

---

## 8. Écarts entre documentation et code

| Documentation | Code |
|---|---|
| `README.md` : description générique de Laravel | Rien sur Sharky |
| `ARCHITECTURE.md` §3.1 : Alpine + HTMX | Aucun des deux sur `feat/nasande-vins` |
| `ARCHITECTURE.md` §3.2 : PostgreSQL 16 | La prod nasande.cg est en MySQL |
| `ARCHITECTURE.md` §3.3 : Meilisearch en V1 | Pas de Meilisearch en prod |
| `ARCHITECTURE.md` §5.3 : spatie/laravel-permission, rôle `catalog-viewer`, 2FA TOTP | Absents ; `catalog-editor` = admin |
| `ARCHITECTURE.md` §5.3 : pipeline d'images (job, WebP/AVIF, 8192 px max) | Upload synchrone, pas de limite de dimensions |
| `ARCHITECTURE.md` §4.1 : table de redirections gérée en admin | Table créée, jamais utilisée |
| `ARCHITECTURE.md` §5.1 : pas d'import direct entre modules | Plusieurs imports directs (ARCH-01) |
| Horizon cité à plusieurs reprises | Non installé |
| `PROJECT_STATUS.md` : « CartController: Robust validation », « OTP/Checkout services: In place » | OTP retiré sur `feat/nasande-vins` ; panier sans revalidation (ORD-01) |
| Cahier des charges : « prod sur nasande.cg » | Vrai pour `main` ; `feat/nasande-vins` cible Render |

---

## 9. Couverture des tests

Les 35 tests existants couvrent le parcours nominal : checkout en paiement à la livraison, création et publication d'un produit admin, enrichissement, demande, recherche, webhook Airtel signé, rate-limit du login, pages vitrine.

**Zones non couvertes** (prioritaires) :

- autorisations par rôle (aucun test d'interdiction en dehors de « invité → login ») ;
- prise de contrôle de compte au checkout ;
- XSS (rendu des descriptions, JSON-LD) ;
- webhooks MTN, rejeu, concurrence, montant incohérent, statut intermédiaire, signature invalide ou absente ;
- transitions d'état des commandes ;
- stock et prix au checkout, concurrence sur le dernier article ;
- uploads (fichier non image, dimensions, orphelins) ;
- beacon (limites, types, session) ;
- recherche avec accents, synonymes et SKU, et requête trop longue ;
- recherche admin ;
- comportement sur MySQL et PostgreSQL (aucun test hors SQLite).

---

## 10. Plan d'exécution proposé

### 10.1 Stratégie de branches (décision requise)

Recommandation :

1. **Ne pas pousser `main` local** tant que SEC-01 n'est pas corrigé.
2. **Hotfix A** sur une branche issue de `origin/main` : SEC-05 (OTP), SEC-02 minimal (un éditeur n'est plus admin), SEC-03 (sanitisation), ADM-01. Ce sont les seuls correctifs qui protègent la prod actuelle (nasande.cg).
3. **Travail principal** sur `audit/sharky-hardening`, issue de `feat/nasande-vins` (le code le plus récent) : tous les lots ci-dessous, avec SEC-01 en premier commit.
4. Pas de push ni de PR sans votre accord explicite.

### 10.2 Lots

| Lot | Contenu | Pré-requis | Risque de régression | Tests ajoutés |
|---|---|---|---|---|
| **0. Hotfix** | SEC-01, puis la mise à jour de sécurité des dépendances (QUAL-01, versions mineures uniquement) | aucun | Faible : le checkout ne connecte plus le client (la page commande reste accessible par UUID) | prise de contrôle impossible, compte privilégié jamais rattaché ni modifié |
| **1. Sécurité** | SEC-02 (Gates, Policies, rôles), SEC-03 (sanitizer + JSON-LD), SEC-04 (proxies + throttle email+IP), SEC-06 (uploads), SEC-07 (cookie Secure), TRK-01 (beacon), SEC-08 (ligne `.htaccess`), SEC-09 (`$fillable`, webhooks hors session) | matrice des rôles validée | Moyen : la sanitisation peut altérer du HTML legacy (dry-run avant activation), et les droits réduits peuvent bloquer un utilisateur réel (liste des comptes et rôles à vérifier) | matrice rôles × routes, XSS et préservation de la mise en forme, uploads, beacon, proxies |
| **2. Fiabilité métier** | PAY-01/02/03/04, ORD-01, DATA-01/02/03 | requête de contrôle des doublons en prod (à exécuter par vous, en lecture seule) ; politique de stock validée | Moyen : nouvelles colonnes, index et contraintes via migrations réversibles et additives ; le comportement admin change (transitions refusées) | webhooks (rejeu, concurrence, montant, statut intermédiaire, signature), transitions, stock et prix, slugs et SKU |
| **3. Performance et recherche** | SRCH-01/02, TRK-02 (asynchrone, pays/marché, purge), DATA-03 (index), PERF-01, journalisation des basculements | jeu de requêtes de référence validé ; durées de rétention validées | Moyen : résultats de recherche différents (mesurés avant et après) | jeu de référence (accents, fautes, synonymes, SKU, marques), robustesse, purge |
| **4. Industrialisation** | QUAL-02 (CI + Larastan + matrice de bases de données), QUAL-03 (nettoyage, avec validation), QUAL-04, ARCH-01 (événements Search→Demand, contrat Catalog pour Commerce), README, CHANGELOG, ROADMAP, mise à jour d'ARCHITECTURE | lots précédents | Faible | — |

Chaque lot suivra la même procédure : constat, correction, tests, exécution de la suite complète, documentation, compte rendu, sans passer au suivant tant qu'une régression critique subsiste.

### 10.3 Décisions métier et accès externes nécessaires

1. **Matrice des rôles** (proposition) :
   - *Administrateur* : tout ;
   - *Éditeur catalogue* : produits, marques, catégories, médias, revue de l'enrichissement IA ;
   - *Gestionnaire des commandes* : commandes, confirmation des paiements manuels, statuts ;
   - *Gestionnaire commercial* : paramètres commerce (frais, contacts), synonymes, tableau de demande ;
   - *Analyste* : lecture seule des tableaux de bord demande, recherche et commandes, sans données personnelles complètes.
2. **Stock** : décrément à la commande (recommandé) ou au paiement ? Remise en stock à l'annulation ?
3. **Paiement manuel** : qui confirme un paiement USSD, et avec quelle preuve (ID de transaction opérateur obligatoire ?).
4. **Durées de conservation** des données comportementales et des journaux, et consentement GA4 (avis juridique).
5. **Accès externes** : documentation et identifiants sandbox MTN MoMo et Airtel Money Congo ; confirmation des codes USSD affichés.
6. **Requête de contrôle en prod** (lecture seule, par vous) avant d'ajouter des contraintes d'unicité.
7. **Hébergement de la recherche** : Meilisearch est-il envisageable (VPS, Meilisearch Cloud), ou reste-t-on sur SQL ?

---

## 11. Suivi des corrections (au 2026-12-05)

Légende :
- **vins** : branche de travail `audit/sharky-hardening` (PR #4 vers `feat/nasande-vins`) ;
- **PR #2 / PR #3** : correctifs pour `main`, **fusionnés et déployés sur nasande.cg le 04/12** ;
- **PR #5** : lot 2 pour `main`, **fusionnée et déployée le 04/12** ;
- **PR #6** : lot 3 et fin du lot 1 pour `main`, **fusionnée et déployée le 05/12** ;
- **PR #7** : pipeline de déploiement sécurisé, **fusionnée et en service le 05/12** ;
- **PR #8** : Larastan niveau 5 bloquant sur `main`, **fusionnée et déployée le 05/12** ;
- **PR #9 à #12** : synonymes de fautes, redirection de `/index.php`, recherche assouplie, **déployées le 05/12** ;
- **P1-x** : élément de `ROADMAP_TECHNIQUE.md`.

| ID | Criticité | Branche vins | Branche `main` (prod) | Reste à faire |
|---|---|---|---|---|
| SEC-01 | Critique | ✅ Corrigé (lot 0) | Absent d'`origin/main` ; présent dans le **`main` local non poussé** | Ne pas pousser `22093d7` (P0-2) |
| SEC-02 | Élevé | ✅ Corrigé (lot 1) | ✅ En production (PR #3, fusionnée le 04/12) | Écran de gestion des rôles (P1-6) |
| SEC-03 | Élevé | ✅ Corrigé (lot 1) | ✅ En production (PR #3 ; descriptions de marques et catégories en plus) | CSP sans `unsafe-inline` (P1-4) |
| SEC-04 | Élevé | ✅ Corrigé (lot 1) | Non concerné (pas de `trustProxies('*')`) ; limite du login par email : PR #3 | — |
| SEC-05 | Élevé | Non concerné (pas d'OTP) | ✅ En production (PR #2, fusionnée le 04/12) | — |
| SEC-06 | Moyen | ✅ Corrigé (lot 1) | ✅ En production (PR #6) | — |
| SEC-07 | Moyen | ✅ Corrigé (lot 1) | ✅ En production (PR #6) | — |
| SEC-08 | Moyen | ✅ Ligne `.htaccess` réparée | ✅ En production (PR #6, même ligne) | Unifier les `.htaccess` |
| SEC-09 | Faible | ✅ `role` non assignable, throttle des webhooks | ✅ `role` (PR #3) ; throttle des webhooks : PR #6, en production | 2FA (P1-5) |
| PAY-01 | Élevé | ✅ Corrigé (lot 2) | ✅ En production (PR #5) | — |
| PAY-02 | Élevé | ✅ Corrigé (lot 2) | ✅ En production (PR #5) | — |
| PAY-03 | Élevé | ✅ Corrigé (lot 2) | ✅ En production (PR #5) | Remboursements (P1-7) |
| PAY-04 | Moyen | 🟡 Architecture et confirmation manuelle faites ; API opérateurs **bloquées** (contrats) | 🟡 En production (PR #5, même état) | P0-5, P1-3 |
| ORD-01 | Élevé | ✅ Corrigé (lot 2) | ✅ En production (PR #5, avec pré-vérification avant OTP) | — |
| ORD-02 | Moyen | ✅ URL masquée dans le tracking, GA4 coupé sur le tunnel | ✅ En production (PR #6) | Expiration de l'accès public à la commande (à décider) |
| DATA-01 | Moyen | ✅ Corrigé (lot 2) | ✅ En production (PR #5) | — |
| DATA-02 | Moyen | ✅ Corrigé (lot 2) | ✅ En production (PR #5) | — |
| DATA-03 | Moyen | ✅ Index ajoutés (lots 2 et 3) | ✅ Index du commerce (PR #5) ; index de date (PR #6), en production | Variante par défaut unique, `CHECK` (P1-11) |
| DATA-04 | Faible | ⏳ Ouvert | ⏳ Ouvert | P1-10 |
| SRCH-01 | Moyen | ✅ 7/18 → 17/18 (SQLite, MySQL, PostgreSQL), bascule journalisée, `search:health` ; pluriels, apostrophes, traits d'union et synonymes de fautes : 23/23 | ✅ En production (PR #6) : **8/21 → 20/21** sur le catalogue réel (MySQL), pluriels et apostrophes en plus ; synonymes de fautes (PR #9, #11) et recherche assouplie (PR #12), en production | Tolérance aux fautes (P2-1), synonymes (P0-7) |
| SRCH-02 | Moyen | ✅ Corrigé (lot 3) | ✅ En production (PR #6) | — |
| TRK-01 | Élevé | ✅ Corrigé (lot 1) | ✅ En production (PR #6) | — |
| TRK-02 | Moyen | ✅ Différé, marché et pays séparés, commande de purge | ✅ En production (PR #6) | Planifier la purge après P0-6 |
| PERF-01 | Faible/Moyen | ✅ N+1 de la demande, bug d'urgence, paramètres mémorisés | ✅ En production (PR #6), plus le N+1 des grilles produits (propre à `main`) | — |
| QUAL-01 | Élevé | ✅ 0 avis composer et npm | ✅ En production (PR #2) | — |
| QUAL-02 | Moyen | ✅ `ci.yml` (Pint, Larastan, 3 bases, build, audit) | ✅ En service (PR #7) : tests SQLite et MySQL, migrations réversibles, build, audit, sauvegarde avant migration ; Larastan bloquant (PR #8) | — |
| QUAL-03 | Moyen | ✅ Scripts de debug supprimés, `.phpunit.result.cache` dé-versionné, README réécrit | ✅ Scripts supprimés (PR #5) ; `.phpunit.result.cache` (PR #6) ; copies serveur supprimées (PR #7, 05/12) | `out/` (87 Mo) : décision |
| QUAL-04 | Moyen | 🟡 Tracking, recherche et webhooks journalisés | ✅ Journalisation (PR #6) ; `\|\| true` supprimés (PR #7) ; en production | Centralisation des erreurs (P1-9) |
| ADM-01 | Moyen | ✅ Corrigé | ✅ En production (PR #2) | — |
| ARCH-01 | Moyen | 🟡 Search → Demand par événement | ✅ En production (PR #6) | P1-12 |
| ARCH-02 | Info | Décision d'organisation | | P2-7 |

**Constat ajouté pendant les corrections** :
- Le tableau de demande comparait l'urgence **par ordre alphabétique** (`max('urgency')` : « high » < « low »). Corrigé au lot 3.
- `migrate:from-drupal` lisait `env()`, qui renvoie `null` en production (configuration en cache). Corrigé au lot 4.
- `deploy/README.md` citait une commande inexistante (`catalog:migrate-from-drupal`). Corrigé (vins au lot 4, `main` dans la PR #6).
- Sur `main`, les grilles produits chargeaient l'image de la variante par défaut produit par produit (N+1), révélé par `preventLazyLoading`. Corrigé dans la PR #6.
- Le jeu de référence de la recherche était propre aux vins. Il ne mesurait rien sur le catalogue généraliste. `main` a désormais le sien (21 requêtes réelles).
