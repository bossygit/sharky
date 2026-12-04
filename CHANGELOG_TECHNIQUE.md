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
- **SEC-02 et SEC-03** (rôles, XSS) seront rétroportés sur cette branche après le lot 1.
