# Architecture technique de FoodGalaxy

Ce document explique comment le code est organisé et comment le faire évoluer.
Les règles métier, leur traçabilité (règle → code → test) et les contradictions à trancher sont dans
[`DOMAINE.md`](DOMAINE.md).

## 1. Pile technique

| Élément | Choix |
|---|---|
| Langage | PHP ≥ 8.2 (`declare(strict_types=1)`) |
| Framework | Symfony 7.4 |
| Persistance | Doctrine ORM 3 (mapping par attributs) et Doctrine Migrations |
| Base de données | MySQL 8.4 (développement), SQLite (tests) |
| Vues | Twig, rendu côté serveur, CSS dans `templates/base.html.twig`, sans JavaScript |
| Tests | PHPUnit 11 |

## 2. Contextes

Chaque contexte a son dossier dans `src/`.

| Contexte | Responsabilité | Objets du domaine |
|---|---|---|
| `Identity` | comptes, rôles, inscription, connexion | `Compte`, `Role` |
| `Catalogue` | restaurants, carte, ouverture, minimum | `Restaurant`, `Produit`, `Rubrique` |
| `Commande` | panier, validation, historique, cycle de vie (acceptée, récupérée, livrée, annulée) | `Commande`, `LigneCommande`, `EtatCommande`, `MotifAnnulation`, événements `CommandeAnnuleeParLeClient` et `CommandeLivree`, `NotificationClient` |
| `Livraison` | livraisons disponibles, acceptation, récupération, livraison, annulation avec indemnité | `Livraison` |
| `Paiement` | remboursements et reversements au restaurant | `Remboursement`, `ReversementRestaurant` |
| `Promotions` | codes promo et leur utilisation | `Promotion`, `UtilisationCode`, `CodePromo` |
| `Shared` | montants, exception métier, base des contrôleurs, administration, console | `Argent`, `RegleMetierViolee` |

Les dépendances entre contextes sont directes : les entités se référencent par association Doctrine.

```mermaid
flowchart LR
    Catalogue -->|restaurateur| Identity
    Commande -->|utilisateur| Identity
    Commande -->|restaurant, produits| Catalogue
    Livraison -->|livreur| Identity
    Livraison -->|commande| Commande
    Commande -.->|PasserCommande crée la livraison| Livraison
```

**Événements** : `Commande` est la seule porte d'entrée de son état. L'annulation (par le client ou automatique après
3 minutes) et la livraison produisent un événement, diffusé par `EventDispatcherInterface` dans la transaction du cas d'usage.
Les contextes `Livraison`, `Paiement`, `Promotions` et `Catalogue` y réagissent par des classes `QuandCommande…`
(`#[AsEventListener]`) et ne connaissent la commande que par son identifiant (sauf `Livraison`, qui garde son association).

`Commande` et `Livraison` se connaissent donc mutuellement. De même, l'espace restaurateur
(contexte `Catalogue`) lit `CommandeRepository`, et `AdminController` (dans `Shared`) utilise
`Identity`, `Catalogue` et `Commande`.

## 3. Couches

Chaque contexte suit le même découpage :

| Couche | Contenu | Rôle |
|---|---|---|
| `Domain/` | entités, énumérations | porte les règles métier |
| `Application/` | cas d'usage (`GestionCatalogue`, `PasserCommande`, `AccepterLivraison`, `CreerCompte`, `Panier`) | charge, appelle le domaine, enregistre |
| `Infrastructure/` | repositories Doctrine | requêtes |
| `UI/` | contrôleurs, commandes console, extension Twig | HTTP et CSRF |

Le découpage est pragmatique, pas hexagonal strict :

- les entités portent les attributs Doctrine et désignent leur classe de repository (`Infrastructure/`) ;
- `Compte` implémente les interfaces de sécurité de Symfony ;
- il n'y a pas d'interfaces de repository dans le domaine ;
- `Panier` utilise directement la session HTTP (`RequestStack`).

## 4. Modèle de données

```mermaid
erDiagram
    COMPTE |o--o| RESTAURANT : "gère"
    RESTAURANT ||--o{ PRODUIT : "propose"
    COMPTE ||--o{ COMMANDE : "passe"
    RESTAURANT ||--o{ COMMANDE : "reçoit"
    COMMANDE ||--|{ LIGNE_COMMANDE : "contient"
    PRODUIT |o--o{ LIGNE_COMMANDE : "référencé par"
    COMMANDE ||--o| LIVRAISON : "donne lieu à"
    COMPTE |o--o{ LIVRAISON : "accepte"
    PROMOTION ||--o{ UTILISATION_CODE : "utilisée par"
    RESTAURANT ||--o{ NOTIFICATION_RESTAURANT : "prévenu par"
    COMPTE ||--o{ NOTIFICATION_CLIENT : "prévenu par"
```

Points à connaître :

- **Montants** : entiers en centimes d'euro (`prix`, `total`, `minimum_commande`, `prix_unitaire`).
  `Argent::enCentimes()` lit la saisie (`15`, `15,50`, `15.50 €`) et `Argent::format()`, exposé en Twig
  par le filtre `euros`, l'affiche.
- **Prix figé** : `ligne_commande` copie le nom et le prix du produit. Modifier la carte ne change pas
  les commandes passées.
- **Unicité** : `compte.email`, `restaurant.restaurateur_id`, `livraison.commande_id`.
- **Panier** : il n'est pas en base. La session contient
  `['restaurant' => ?int, 'lignes' => [idProduit => quantité]]`.

- **Annulation** : `commande` porte l'état, les dates (acceptation, récupération, livraison, annulation), le motif,
  les frais de livraison (2,99 €) et la réduction. `remboursement`, `reversement_restaurant` et `utilisation_code`
  citent la commande par `commande_id` (sans clé étrangère).

Migrations : `Version20261211130814` (schéma initial) puis `Version20261217100000` (annulation, promotions, paiements,
notifications ; testée en montée et en descente, avec des commandes déjà enregistrées).

## 5. Flux principaux

### Validation d'une commande

```mermaid
sequenceDiagram
    participant C as CommandeController
    participant P as PasserCommande
    participant Pa as Panier
    participant Co as Commande (domaine)
    participant DB as Base
    C->>P: compte, adresse de livraison
    P->>Pa: restaurant(), lignes()
    P->>Co: Commande::passer(...)
    Note over Co: rôle, ouverture, adresse,<br/>produits, minimum
    Co-->>P: commande valide
    P->>DB: transaction : commande + livraison
    P->>Pa: vider()
    P-->>C: commande
```

`Commande` n'a qu'un constructeur privé et aucun setter : `Commande::passer()` est le seul moyen d'en
créer une, et elle ne change plus ensuite.

### Acceptation d'une livraison

`AccepterLivraison` ouvre une transaction, verrouille la ligne (`LockMode::PESSIMISTIC_WRITE`), la relit,
puis appelle `Livraison::accepter()`. Si deux livreurs cliquent en même temps, le second reçoit
« déjà prise ». Les tests vérifient le refus d'une seconde acceptation successive, pas la concurrence réelle.

## 6. Routes

| Méthode | Chemin | Accès | Action |
|---|---|---|---|
| GET | `/` | public | restaurants ouverts |
| GET | `/restaurants/{id}` | public | carte (404 si fermé) |
| GET, POST | `/inscription` | public | créer un compte utilisateur |
| GET, POST | `/connexion` | public | se connecter |
| GET | `/deconnexion` | public | se déconnecter |
| GET | `/apres-connexion` | connecté | redirection selon le rôle |
| GET | `/panier` | utilisateur | voir le panier |
| POST | `/panier/ajouter/{id}` | utilisateur | ajouter un produit |
| POST | `/panier/vider` | utilisateur | vider |
| POST | `/panier/valider` | utilisateur | passer la commande (adresse, code promo facultatif) |
| GET | `/mes-commandes`, `/mes-commandes/{id}` | utilisateur | historique (les siennes uniquement) |
| POST | `/mes-commandes/{id}/annuler` | utilisateur | annuler avec un motif (R32 à R46) |
| GET | `/restaurateur` | restaurateur | mon restaurant et ma carte |
| POST | `/restaurateur/ouverture` | restaurateur | ouvrir ou fermer |
| POST | `/restaurateur/minimum` | restaurateur | fixer le minimum |
| POST | `/restaurateur/produits` | restaurateur | ajouter un produit |
| POST | `/restaurateur/produits/{id}/prix` | restaurateur | changer le prix |
| POST | `/restaurateur/produits/{id}/visibilite` | restaurateur | masquer ou remettre |
| GET | `/restaurateur/commandes` | restaurateur | commandes de mon restaurant et annulations |
| POST | `/restaurateur/commandes/{id}/accepter` | restaurateur | accepter une commande |
| GET | `/livreur` | livreur | livraisons disponibles et acceptées |
| POST | `/livreur/livraisons/{id}/accepter` | livreur | accepter (commande déjà acceptée par le restaurant) |
| POST | `/livreur/livraisons/{id}/recuperer` | livreur | indiquer la récupération |
| POST | `/livreur/livraisons/{id}/livrer` | livreur | indiquer la livraison |
| GET | `/admin` | administrateur | restaurants et formulaires de création |
| POST | `/admin/restaurants` | administrateur | créer un restaurant |
| POST | `/admin/restaurants/{id}/restaurateur` | administrateur | créer son restaurateur |
| POST | `/admin/livreurs` | administrateur | créer un livreur |
| GET | `/admin/commandes` | administrateur | toutes les commandes |

La liste à jour s'obtient avec `php bin/console debug:router`.

Commandes console : `app:creer-admin`, `app:donnees-demo`, `app:annuler-commandes-sans-reponse` (à planifier chaque minute).

## 7. Sécurité

- Connexion par formulaire (`config/packages/security.yaml`), mots de passe hachés (algorithme `auto`).
- Accès par préfixe d'URL dans `access_control`. Il n'y a **pas de hiérarchie de rôles** :
  un administrateur n'a pas les droits d'un restaurateur ou d'un livreur.
- Le domaine et les cas d'usage revérifient le rôle ou l'appartenance (défense en profondeur).
- Aucune URL restaurateur ne contient d'identifiant de restaurant : il est déduit du compte connecté.
- Chaque formulaire POST porte un jeton CSRF, vérifié par `BaseController::verifierCsrf()`
  (la connexion est protégée par `form_login`).

## 8. Gestion des erreurs

Une règle métier violée lève `RegleMetierViolee(message, référence)`.
`BaseController::executer()` l'intercepte et la transforme en message à l'écran, par exemple :

> Commande de 11,00 € inférieure au minimum du restaurant (15,00 €). [Restaurateur R5]

Le message doit donc être rédigé en français et compréhensible par l'utilisateur.
Un cas d'usage appelé hors de `executer()` produit une erreur 500 si une règle est violée.

## 9. Tests

```bash
php bin/phpunit --testdox
```

| Fichier | Portée |
|---|---|
| `tests/Unit/DomaineTest.php` | règles du domaine, sans base |
| `tests/Functional/ParcoursTest.php` | cas d'usage et contrôle d'accès HTTP, sur SQLite |
| `tests/Functional/CriteresAcceptationTest.php` | critères d'acceptation des user stories (Notion), par formulaires HTTP |
| `tests/Functional/AnnulationTest.php` | annulation, remboursements, codes promo, indemnité, annulation automatique, reversement |
| `tests/Functional/FonctionnelTestCase.php` | base commune : schéma recréé avant chaque test, fabriques de comptes |

Les tests fonctionnels construisent le schéma depuis les entités, pas depuis les migrations :
une migration incorrecte ne les fait donc pas échouer. Vérifier une migration avec `php bin/console doctrine:migrations:migrate`
puis `doctrine:schema:validate` sur une base jetable.

Les lignes `[error] Uncaught PHP Exception …` affichées pendant l'exécution sont attendues : les tests
provoquent volontairement des refus 403 et 404.

## 10. Faire évoluer le projet

**Ajouter une règle métier**

1. Écrire le test dans `DomaineTest`, nommé comme la règle.
2. Placer le contrôle dans l'entité concernée et lever `RegleMetierViolee` avec sa référence.
3. Appeler l'action depuis un cas d'usage, puis depuis un contrôleur via `executer()`.
4. Ajouter la ligne dans le tableau « Règles → code → test » de `DOMAINE.md`.

**Modifier le modèle**

```bash
php bin/console doctrine:migrations:diff      # génère la migration (base MySQL démarrée)
php bin/console doctrine:migrations:migrate
```

Relire la migration générée avant de l'appliquer.

**Ajouter un contexte** : créer `src/<Contexte>/{Domain,Application,Infrastructure,UI}` et déclarer son
dossier `Domain` dans `config/packages/doctrine.yaml` (`auto_mapping` est désactivé).
