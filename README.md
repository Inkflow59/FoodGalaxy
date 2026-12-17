# FoodGalaxy – plateforme de livraison de repas (Symfony + MySQL)

Application web Symfony 7.4 / PHP 8.2+ / Doctrine ORM + Migrations / MySQL 8.4, organisée en
contextes DDD.

## Documentation

| Document | Contenu |
|---|---|
| [`docs/GUIDE_UTILISATEUR.md`](docs/GUIDE_UTILISATEUR.md) | utiliser l'application, rôle par rôle |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | organisation du code, données, routes, sécurité, évolutions |
| [`docs/DOMAINE.md`](docs/DOMAINE.md) | modèle de domaine, règles métier, contradictions à trancher |

## Prérequis

- PHP ≥ 8.2 avec `pdo_mysql`, `intl`, `mbstring`, `xml`, `ctype`, `iconv` (+ `pdo_sqlite` pour les tests)
- Composer 2
- Docker (recommandé, pour MySQL) ou un MySQL 8 installé localement

## Installation

```bash
composer install

# 1. Base MySQL (docker)
docker compose up -d database          # MySQL 8.4 sur 127.0.0.1:3306, base/utilisateur/mot de passe : foodgalaxy

# 2. Schéma
php bin/console doctrine:migrations:migrate --no-interaction

# 3. Premier administrateur (ou données de démonstration, voir plus bas)
php bin/console app:creer-admin admin@foodgalaxy.test "UnMotDePasseSolide"

# 4. Lancer le serveur
php -S 127.0.0.1:8000 -t public        # ou : symfony serve
```

Ouvrir http://127.0.0.1:8000.

Pour utiliser une autre base, copier `.env` en `.env.local` et modifier `DATABASE_URL`.
En production, définir aussi `APP_ENV=prod` et un `APP_SECRET` unique.

### Problèmes fréquents

- **Port 3306 déjà utilisé** (par exemple par le MySQL de XAMPP) : arrêter l'autre serveur, ou changer le port
  dans `compose.yaml` (`"3307:3306"`) et dans `DATABASE_URL`.
- **Utiliser MariaDB** (XAMPP) : créer la base et l'utilisateur, puis indiquer la version réelle dans
  `DATABASE_URL`, par exemple `serverVersion=10.4.32-MariaDB`.
- **`could not find driver`** : activer `pdo_mysql` (ou `pdo_sqlite` pour les tests) dans `php.ini`.

### Données de démonstration (base vide uniquement)

```bash
php bin/console app:donnees-demo
```

Crée 2 restaurants ouverts (Chez Luigi : minimum 15 €, Sakura : minimum 20 €), leurs restaurateurs, un livreur,
un utilisateur, un administrateur et le code promo `PIZZA5` (5 € de réduction). Mot de passe de tous les comptes : `motdepasse123`.

| Rôle | Email |
|---|---|
| Administrateur | admin@foodgalaxy.test |
| Restaurateur (Chez Luigi) | luigi@foodgalaxy.test |
| Restaurateur (Sakura) | sakura@foodgalaxy.test |
| Livreur | livreur@foodgalaxy.test |
| Utilisateur | jean@foodgalaxy.test |

## Parcours

- **Utilisateur** : s'inscrit (`/inscription`), choisit un restaurant ouvert, voit le menu et le minimum de commande,
  remplit son panier (un seul restaurant), saisit l'adresse de livraison et un code promo éventuel, valide, retrouve ses commandes
  et peut les annuler (avec un motif) tant qu'un livreur ne les a pas récupérées.
- **Restaurateur** (`/restaurateur`) : ouvre/ferme son restaurant, fixe son minimum, ajoute des produits,
  change les prix, masque les produits en rupture, accepte les commandes de son restaurant (et voit leurs annulations), uniquement les siennes.
- **Administrateur** (`/admin`) : crée restaurants, comptes restaurateurs et livreurs, consulte toutes les commandes (lecture seule).
- **Livreur** (`/livreur`) : voit les livraisons disponibles (adresse du restaurant + adresse de livraison), en accepte une (seulement si le restaurant a accepté la commande), indique la récupération puis la livraison. Ne peut rien créer ni modifier d'autre.

### Annulation automatique des commandes sans réponse (R16b)

Une commande restée 3 minutes sans réponse du restaurant est annulée et remboursée. Cette commande est à planifier
chaque minute (cron, planificateur de tâches Windows ou `watch`) :

```bash
php bin/console app:annuler-commandes-sans-reponse
```

## Tests
```bash
php bin/phpunit
```

Utilise SQLite (`.env.test`) : aucun MySQL requis. Les noms de tests reprennent ceux des user stories.

## Structure

```
src/
  Identity/    comptes, rôles, inscription          (Domain / Application / Infrastructure / UI)
  Catalogue/   restaurants, produits, rubriques, ouverture
  Commande/    panier, commande, lignes (prix figé)
  Livraison/   livraison et acceptation
  Shared/      exceptions métier, montants en centimes, administration, commandes console
migrations/    migration Doctrine (MySQL)
templates/     vues Twig
```

Les règles métier vivent dans les entités (`Domain/`) ; chaque violation lève une `RegleMetierViolee`
avec la référence de la règle (ex. « Restaurateur R5 »), affichée à l'utilisateur.

## Limites connues

- **Le paiement n'existe pas** : toute commande validée est considérée payée (annexe A).
- Pas de gestion de stock en quantité ni d'horaires d'ouverture (voir contradictions dans `docs/DOMAINE.md`).
- Un compte = un seul rôle.
- Développé et testé avec PHP 8.3 ; le parcours complet a été vérifié sur MariaDB 10.11 (compatible MySQL)
  et les tests automatisés sur SQLite. Le premier lancement sur **MySQL 8.4 réel** (docker compose) n'a pas été exécuté.
