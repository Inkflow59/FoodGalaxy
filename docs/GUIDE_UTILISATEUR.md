# Guide d'utilisation de FoodGalaxy

FoodGalaxy permet de commander un repas auprès d'un restaurant et de le faire livrer.
Il existe quatre types de compte. Chaque compte n'a qu'un seul rôle.

| Rôle | Compte créé par | Page d'accueil |
|---|---|---|
| Utilisateur | lui-même, à l'inscription | `/` |
| Restaurateur | l'administrateur | `/restaurateur` |
| Livreur | l'administrateur | `/livreur` |
| Administrateur | la console (`app:creer-admin`) | `/admin` |

Lorsqu'une action est refusée, un message rouge en donne la raison, souvent suivie de la référence
de la règle entre crochets.

## Utilisateur

### Créer un compte et se connecter

1. Cliquer sur **Inscription**.
2. Saisir nom, prénom, email et mot de passe (8 caractères au minimum).
3. Se connecter avec l'email et le mot de passe.

### Commander

1. La page d'accueil liste les **restaurants ouverts** et leur **minimum de commande**.
2. Ouvrir un restaurant pour voir sa carte : Entrées, Plats, Desserts, Boissons.
3. Choisir une quantité puis **Ajouter**. Sans être connecté, la connexion est demandée
   et il faut ensuite refaire l'ajout.
4. Ouvrir le **Panier**, saisir l'adresse de livraison et **Valider la commande**.

À savoir :

- Un panier ne contient les produits que d'**un seul restaurant**. Pour changer de restaurant, vider le panier.
- On ne peut pas retirer un seul article : il faut **vider le panier** et recommencer.
- Le total des produits doit **atteindre** le minimum du restaurant.
- La validation est refusée si le restaurant a fermé ou si un produit a été retiré de la carte entre-temps.
- **Aucun paiement n'est demandé** : la commande validée est considérée comme payée.
- Une commande validée ne peut plus être modifiée ni annulée.

### Retrouver ses commandes

**Mes commandes** liste l'historique. Cliquer sur un numéro affiche le détail, avec les prix
payés au moment de la commande.

## Restaurateur

L'administrateur vous transmet votre email et votre mot de passe.

### Ouvrir et fermer

Sur **Mon restaurant**, le bouton **Ouvrir / Fermer mon restaurant** change le statut.
Un restaurant neuf est **fermé** : il n'apparaît pas aux utilisateurs tant que vous ne l'ouvrez pas.
Il n'y a pas d'horaires automatiques.

### Minimum de commande

Saisir le montant (par exemple `15` ou `15,50`) puis **Enregistrer**. `0` supprime le minimum.

### Gérer la carte

- **Ajouter un produit** : nom, rubrique, prix TTC supérieur à 0 € et description, tous obligatoires.
- **Changer** un prix : ne s'applique qu'aux commandes futures.
- **Masquer (rupture)** : le produit disparaît de la carte. **Masqué : remettre** le propose à nouveau.

Le nom, la description et la rubrique d'un produit ne sont pas modifiables, et un produit ne peut pas être
supprimé : le masquer et en créer un autre.

### Suivre les commandes

L'onglet **Commandes** affiche les commandes de votre restaurant, de la plus récente à la plus ancienne.

## Livreur

La page **Livraisons** contient :

- **Disponibles** : adresse du restaurant et adresse de livraison. **Accepter** vous attribue la livraison.
- **Mes livraisons acceptées** : les mêmes adresses et la date d'acceptation.

La première acceptation l'emporte. Une acceptation ne peut pas être annulée. Le contenu de la commande
et l'identité du destinataire ne sont pas affichés.

## Administrateur

Sur la page **Administration** :

1. **Créer un restaurant** : nom, adresse, type de cuisine, minimum de commande.
2. Sur la ligne du restaurant, **créer le compte** de son restaurateur, puis lui transmettre ses accès.
   Un restaurant a un seul restaurateur.
3. **Créer un compte livreur**.

L'onglet **Toutes les commandes** est en lecture seule.

L'administrateur ne peut modifier ni une carte, ni une commande, ni un restaurant déjà créé.

## Ce que l'application ne permet pas

- changer ou réinitialiser un mot de passe ;
- modifier ou supprimer un compte ;
- suivre l'état d'une commande (préparation, livraison) ;
- gérer des quantités en stock.
