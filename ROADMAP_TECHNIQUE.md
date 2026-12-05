# Feuille de route technique — Sharky

> État au 2026-12-05, après les lots 0 à 4 de l'audit et leur report sur `main` (PR #5 et #6 en production, PR #7 ouverte). Les identifiants (SEC-…, PAY-…) renvoient à `AUDIT_TECHNIQUE.md`, et le détail des corrections se trouve dans `CHANGELOG_TECHNIQUE.md`.
>
> Effort indicatif : **S** (moins d'un jour), **M** (2 à 5 jours), **L** (plus d'une semaine).

---

## P0 — Actions et décisions immédiates (hors code)

| # | Action | Responsable | Pourquoi |
|---|---|---|---|
| 1 | ~~PR #2, #3, #5 et #6~~ ✅ **En production** (04/12 et 05/12, migrations exécutées, site vérifié). **Reste : fusionner la PR #7** (pipeline sécurisé). Sa fusion déclenche le premier déploiement avec sauvegarde. | Vous | Sauvegarde de la base avant chaque migration, échecs visibles. |
| 2 | **Ne pas pousser le `main` local** (commit `22093d7`, « checkout without OTP ») | Vous | Il réintroduit la faille critique SEC-01 sur la prod. S'il contient des éléments utiles (contacts, pages légales), les reprendre dans une branche **sans** le retrait de l'OTP. |
| 3 | Revoir les **comptes du personnel** et leur rôle après déploiement (`admin:create-user --role=…`) | Vous | Les comptes `catalog-editor` perdent l'accès aux commandes et aux paramètres. |
| 4 | Définir **`TRUSTED_PROXIES`** : vide sur Planethoster, `*` sur Render | Vous | Sans cette variable, l'IP client est mal lue derrière un proxy, ou falsifiable sans proxy. |
| 5 | Obtenir la **documentation et les accès sandbox MTN MoMo et Airtel Money Congo** | Vous et les opérateurs | Seule voie vers une confirmation automatique des paiements. Bloque la P1-3. |
| 6 | Valider les **durées de conservation** des données comportementales et le **consentement GA4** | Métier et juridique | Ensuite seulement, planifier `behavior:prune --force`. |
| 7 | Saisir les **synonymes locaux** dans l'admin. nasande.cg : maybeline → maybelline, et les fautes fréquentes visibles dans les recherches sans résultat (admin → Demande). Vins : porto → port, champ → champagne, cliquot → clicquot. Termes usuels en lingala ou kituba. | Métier | Effet immédiat sur la recherche SQL : il n'y a pas de tolérance aux fautes de frappe sans Meilisearch. Après la PR #6, lancer `php artisan search:evaluate` sur le serveur (lecture seule). |
| 8 | Décider de l'**hébergement de Nasande Vins** | Vous | La base Render gratuite a expiré (13/11) et le service ne répond plus. |
| 9 | Scripts de debug : ✅ supprimés du dépôt (PR #4, PR #5). Leurs copies sur le serveur seront supprimées par le post-déploiement de la PR #7 (`rsync` sans `--delete`). `out/` (87 Mo) : décision en attente. | Vous | `fix_status.php` passe tous les produits en « publié ». |
| 10 | ✅ Branche `audit/sharky-hardening` publiée : **PR #4** vers `feat/nasande-vins`. La fusion déclenche un déploiement Render. | Vous | Lots 0 à 4 : 230 tests, CI multi-bases. |

## P1 — Court terme (prochain mois)

| # | Chantier | Effort | Dépend de |
|---|---|---|---|
| 1 | **Reporter les lots sur `main`**. Lot 2 : ✅ en production (PR #5). Lot 3 et fin du lot 1 : ✅ en production (PR #6). `catalog:audit-html` était déjà sur `main` (PR #3) ; le correctif `env()` de `migrate:from-drupal` (lot 4) est dans la PR #6. En sens inverse, reporter sur la vitrine vins la gestion des pluriels et des apostrophes de la recherche (PR #6). | S | PR #6 |
| 2 | ~~Sécuriser `deploy.yml`~~ ✅ **PR #7** : sauvegarde avant migration, plus de `\|\| true`, tests MySQL, vérification du site, verrou de déploiement. Restent : activer l'approbation manuelle si souhaité (réglages GitHub), Larastan sur `main`. | S | — |
| 3 | **Adaptateurs API opérateurs** (`MtnMomoApiProvider`, `AirtelMoneyApiProvider`) implémentant `PaymentProvider` : `initiate` (request-to-pay), `parseWebhook` selon le contrat officiel, et un job de **réconciliation** (`fetchStatus`) pour les paiements sans callback. Les parcours USSD restent disponibles. | L | P0-5 |
| 4 | **CSP sans `unsafe-inline`** pour les scripts (nonces). Déplacer les scripts inline (GA4, galerie, suggestions) dans des fichiers ou leur attribuer un nonce. | M | — |
| 5 | **2FA (TOTP)** pour le back-office, prévue dans `ARCHITECTURE.md` | M | — |
| 6 | Écran de **gestion des comptes et rôles** dans l'admin (aujourd'hui en ligne de commande seulement) | S | — |
| 7 | **Remboursements** : action « rembourser » tracée (montant, référence) et politique de remise en stock | S | Décision métier |
| 8 | **Worker de queue en production**, puis passage en `ShouldQueue` de l'abonnement Demand et des écritures de tracking | S | Hébergement |
| 9 | **Supervision** : `search:health` en cron avec alerte ; alerte sur les webhooks `held_*` (paiements à revoir) ; centralisation des erreurs (Sentry ou équivalent) | S | — |
| 10 | Nettoyage : table `redirects` inutilisée (l'implémenter comme le prévoit `ARCHITECTURE.md` §4.1, ou la supprimer), code OTP mort sur la branche vins | S | Décision |
| 11 | Intégrité en base : **une seule variante par défaut** par produit (index partiel PostgreSQL ou colonne générée MySQL), contraintes `CHECK` (montants ≥ 0, quantités > 0) | S | — |
| 12 | Couplages restants entre modules (ARCH-01) : contrat `CatalogPricing` pour Commerce, résolution produit du tracking via un service Catalog, relation Product → Enrichment | M | — |
| 13 | Réduire la baseline Larastan (11 remarques), puis viser le niveau 6 | S | — |

## P2 — Moyen terme : préparer la couverture nationale

| # | Chantier | Effort | Notes |
|---|---|---|---|
| 1 | **Recherche à l'échelle** : Meilisearch hébergé (tolérance aux fautes, facettes prix, région, cépage, marque) **ou**, en restant sur PostgreSQL, une colonne `search_text` normalisée avec index `pg_trgm` | M | Le `LIKE '%…%'` actuel parcourt la table : convenable jusqu'à quelques milliers de produits. Mesurer avec `search:evaluate` avant et après. |
| 2 | **Livraison multi-villes** : zones (Brazzaville, Pointe-Noire, Dolisie…), frais et délais par zone. Aujourd'hui `delivery_city` est fixe. | M | Décision métier sur les zones |
| 3 | **Images** : stockage objet compatible S3 et CDN, génération des variantes en tâche de fond (WebP/AVIF), comme le prévoit `ARCHITECTURE.md` §5.3 | M | |
| 4 | **Hébergement** : le mutualisé n'offre ni worker permanent, ni Meilisearch, ni Redis. Pour le national, passer à un VPS ou à un hébergement managé (PHP-FPM, Redis, worker supervisé, sauvegardes automatiques). | M | Coût |
| 5 | **Cache** : cache HTTP des pages catalogue, cache applicatif Redis | S | Après P2-4 |
| 6 | **Observabilité** : métriques (commandes par heure, délai de confirmation des paiements, issues des webhooks, taux de recherches vides) et tableaux de bord | M | |
| 7 | **Mutualiser le moteur** entre `main` et la vitrine vins : isoler le spécifique (thème, seeders, configuration de vitrine) pour qu'un correctif ne soit écrit qu'une fois | L | Décision d'organisation |

## P3 — Intelligence commerciale (vision Sharky)

Fondations déjà en place : sessions et événements anonymisés, journal des recherches, signaux et clusters de demande, journal d'événements de domaine, marché distinct du pays.

| # | Capacité | Approche proposée |
|---|---|---|
| 1 | **Produits recherchés mais indisponibles** | Croiser `search_logs` (avec résultats) et les produits en rupture (`stock = 0`), et les clusters de demande sans produit. Liste « à réapprovisionner » dans l'admin. |
| 2 | **Tendances** | Agrégats quotidiens asynchrones (`product_metrics` : vues, ajouts au panier, commandes, recherches) et variation d'une semaine sur l'autre. |
| 3 | **Comportements d'achat** | Entonnoir vue → panier → checkout → paiement confirmé, par catégorie et par moyen de paiement. Taux d'abandon USSD (commande non confirmée sous 24 h). |
| 4 | **Segmentation** | Par marché, ville de livraison, panier moyen, fréquence. Prérequis : validation juridique (P0-6) et pays réellement détecté (CDN). |
| 5 | **Aide à l'approvisionnement** | Score « demande × marge × délai fournisseur » à partir des points 1 et 2. Validation humaine, comme pour l'enrichissement IA. |

---

## Décisions en attente (récapitulatif)

| Sujet | Options | Bloque |
|---|---|---|
| Hébergement de Nasande Vins | Render payant, autre PaaS, VPS | Remise en ligne de la vitrine vins |
| Hébergement national | Mutualisé actuel ou VPS / managé | P2-1, P2-4, P2-5, P1-8 |
| Durées de conservation, consentement analytics | Selon avis juridique | Planification de `behavior:prune`, segmentation |
| Zones de livraison | Liste des villes, frais | P2-2 |
| Politique de remboursement | Remise en stock ou non | P1-7 |
| Contrats MTN MoMo et Airtel Money | — | P1-3 |
| Scripts de debug et `out/` | Supprimer, déplacer, conserver | Hygiène du dépôt |
