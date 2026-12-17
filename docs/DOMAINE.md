# Modèle de domaine FoodGalaxy – règles, décisions, contradictions

Sources : annexes A à F et projet fil rouge (FR), tableau Miro (« Utilisateur », « Administrateur », « Restaurateur », « Livreur »),
fichiers `Regles metier - Livreur.md` et `User stories - Restaurateur et Livreur.md`.
Dans le code, les références « Restaurateur R5 », « Livreur R6 », « Admin R2 », « Utilisateur R7 » désignent la numérotation **du tableau Miro** ;
« P2, P3 » renvoient aux points à trancher de `Regles metier - Livreur.md`.

## Contextes (langage omniprésent)

| Contexte | Contenu | Racines d'agrégat |
|---|---|---|
| Identity | Compte (email, nom, prénom, mot de passe, un rôle) | Compte |
| Catalogue | Restaurant (nom, adresse, type de cuisine, minimum, ouvert/fermé), Produit (nom, description, prix, rubrique, masqué) | Restaurant |
| Commande | Panier (session), Commande (adresse de livraison, date, total), Ligne (produit, quantité, prix unitaire figé) | Commande |
| Livraison | Livraison (1 commande, 0 ou 1 livreur, indemnité d'annulation) | Livraison |
| Paiement | Remboursement, Reversement au restaurant (cités par l'identifiant de la commande) | Remboursement, Reversement |
| Promotions | Promotion (code, réduction), Utilisation du code (une par commande, rendue ou conservée) | Promotion |

Vocabulaire : « utilisateur » = la personne qui commande ; « client » = restaurant, pour la compta (annexe D). « Adresse du restaurateur » (Miro) = adresse du restaurant.

## Règles → code → test

| Règle (Miro) | Où | Test |
|---|---|---|
| Utilisateur R1/R7 s'inscrire, compte obligatoire pour commander | `SecurityController::inscription`, `Commande::passer` (rôle), `access_control /panier` | `testInscriptionEtConnexion…`, `testSeulUnUtilisateurPeutPasserCommande` |
| Utilisateur R2/R3/R9 choisir un restaurant, voir le menu, voir le minimum | `RestaurantController`, `catalogue/*.twig` | `testLaListeNeMontreQueLesRestaurantsOuverts` |
| Utilisateur R4/R5 panier, validation ; un panier = un restaurant (A) | `Panier`, `PasserCommande` | `testUnPanierNeMelangePasDeuxRestaurants` |
| Utilisateur R6 retrouver ses commandes | `/mes-commandes` | – |
| Admin R1–R4 créer restaurant (nom, adresse, cuisine, minimum), compte restaurateur, remise des accès | `GestionCatalogue`, `AdminController` | `testUnRestaurateurNeGereQuUnSeulRestaurant` |
| Admin R6 voit toutes les commandes ; R7/R8 ne modifie ni commande ni carte | `/admin/commandes` (lecture), pas de route de modification | `testLAdministrateurNeModifieNiCommandeNiCarte` |
| Restaurateur R1 un seul restaurant | contrainte unique `restaurant.restaurateur_id` + contrôle | idem |
| Restaurateur R2, R7, R18, R19 accès à son seul restaurant | pas d'id restaurant dans les URL ; `exigerProduitDe` | `testUnRestaurateurNeModifiePasLesProduitsDUnAutreRestaurant` |
| Restaurateur R3/R4/R5 minimum propre à chaque restaurant, commande sous le minimum refusée | `Restaurant::fixerMinimumCommande`, `Commande::passer` | `testUneCommandeSousLeMinimum…`, `…QuiAtteintLeMinimum…` |
| Restaurateur R6 compte créé par l'administrateur | `CreerCompte::creerParAdministrateur` | `testSeulUnAdministrateurCree…` |
| Restaurateur R8–R12 produit complet, rubrique parmi 4, prix > 0 | `Produit`, `Rubrique`, `GestionCatalogue::ajouterProduit` | `testUnProduitIncomplet…`, `testUneRubrique…`, `testUnProduitNePeutPasAvoirUnPrixNul…` |
| Restaurateur R13/R14 masquer un produit, non commandable | `Produit::masquer`, `Commande::passer`, `Panier::ajouter` | `testUnProduitMasque…` |
| Restaurateur R15–R17 ouvrir/fermer, fermé = aucune commande, non listé | `Restaurant`, `RestaurantRepository::ouverts` | `testAucuneCommandeNePeutEtreRealiseeSiLeRestaurantEstFerme` |
| Restaurateur R20 commande = produits d'un seul restaurant | `Commande::passer` | `testUneCommandeTransmiseAUnRestaurant…` |
| Contrat C 3.2, annexe D : prix figé, total = Σ quantité × prix unitaire, pas de ligne vide | `LigneCommande` (copie du prix), `Commande` | `testUneModificationDePrix…`, `testLeTotalEstLaSomme…` |
| Livreur R1, R4–R8 accepter, 1 commande/livraison, 1 seul livreur, existence, commande inchangée | `Livraison::accepter`, `AccepterLivraison` (verrou pessimiste) | `testUnLivreurPeutAccepter…`, `testUneLivraisonDejaAcceptee…`, `testParcoursCommandeLivraison` |
| Livreur R2/R3/R9 lit les deux adresses, rien d'autre | `livreur/accueil.html.twig` | `testLeLivreurNeVoitQueLesDeuxAdresses` |
| Livreur R10–R13 ne crée ni ne modifie rien | aucune route d'écriture ; `access_control` | `testLeLivreurNePeutRienCreerNiModifierParHttp` |

## Annulation par le client (cas pratique Miro : R32 à R46)

Source : cadres du Miro « Les règles de l'annulation », « Les mots et les contradictions », « La vie d'une annulation »,
« Le modèle : contextes et agrégats », « Les user stories », « Les points ouverts », « Questions du fondateur », plus les ateliers 3 à 5
(valeur ou entité, ce qu'une valeur a le droit de valoir, ce qui passe par la commande).

**Principe** : `Commande::annulerParLeClient()` est la seule porte d'entrée. Elle vérifie ses règles, change son état et retourne l'événement
`CommandeAnnuleeParLeClient`. `AnnulerCommande` le diffuse dans la même transaction ; chaque contexte réagit (`QuandCommandeAnnulee`)
et ne connaît la commande que par son identifiant.

| Règle (Miro) | Où | Test |
|---|---|---|
| R32/R33 annulable tant qu'un livreur ne l'a pas récupérée | `Commande::annulerParLeClient`, `estAnnulable` | `testUnClientPeutAnnulerUneCommandeNonRecuperee`, `testUnClientNePeutPlusAnnulerUneCommandeRecuperee` |
| R34 avant acceptation : remboursement intégral | `Remboursement::pour` (nature « intégral »), `Commande::montantPaye` | `testUneAnnulationAvantAcceptationRembourseTout…` |
| R35 avant acceptation : code rendu ; R38 après : conservé | `Promotions\QuandCommandeAnnulee`, `UtilisationCode::rendre` | `testUnCodeRenduPeutServirDeNouveau…`, `testUneAnnulationApresAcceptation…` |
| R36 après acceptation : frais de livraison remboursés | `Remboursement::pour` (nature « frais de livraison ») | `testUneAnnulationApresAcceptation…` |
| R37 (précise R27) restaurant payé de ses plats | `ReversementRestaurant::pour` | idem |
| R39/R40 motif obligatoire, 3 valeurs | `MotifAnnulation::depuisSaisie` | `testUneAnnulationSansMotifEstRefusee`, `testUnMotifHorsListeEstRefuse`, `testChacunDesTroisMotifsEstAccepte` |
| R41 restaurant prévenu | `Catalogue\QuandCommandeAnnulee` → `NotificationRestaurant` | `testUneAnnulationAvantAcceptation…` |
| R42/R43 livreur attribué prévenu, indemnité de 2 € ; R28 livraison annulée | `Livraison::annulerAvecLaCommande` | `testUneLivraisonAnnulee…IndemniteDeDeuxEuros`, `testAucuneIndemniteSansLivreurAttribue` |
| R44 pas de seconde annulation | `Commande::annulerParLeClient` | `testUneCommandeDejaAnnulee…` |
| R45 le livreur déclare la récupération (la commande l'enregistre) | `Livraison::recuperer` → `Commande::marquerRecuperee` | `testLaPremiereActionGagne…` |
| R24/R31 une commande annulée ne peut pas être livrée, ni livrée deux fois | `Commande::marquerLivree` | `testUneCommandeAnnuleeNePeutPasEtreDeclareeLivree` |
| R16b/R16c/R30/R46 annulation automatique après 3 minutes sans réponse (sans motif, remboursement intégral, code rendu, restaurant prévenu) | `Commande::annulerAutomatiquement`, `AnnulerCommandesSansReponse`, console `app:annuler-commandes-sans-reponse` (à planifier chaque minute) | `testUneCommandeSansReponseDepuisTroisMinutes…`, `testUneCommandeDejaAccepteeNEstPasAnnulee…`, `testUneCommandeSansReponseEstAnnuleeAutomatiquementParLaCommandeConsole` |
| R20 (précise R17) un livreur n'est attribué qu'à une commande acceptée | `Livraison::accepter`, `LivraisonRepository::disponibles` | `testUnLivreurNEstPasAttribueAvantLAcceptationDuRestaurant`, `testAucunLivreurNEstAttribue…` |
| R21 « votre livreur arrive » seulement pour une commande acceptée | `AccepterLivraison` → `NotificationClient` | `testAucunLivreurNEstAttribueAvantLAcceptationEtLeClientRecoitLeMessageApres` |
| R23 le livreur d'une commande annulée est libéré ; R26 pas de prise en charge d'une commande annulée | `Livraison::annulerAvecLaCommande`, `accepter` | `testLeLivreurEstLibereQuandLeClientAnnule`, `testUneLivraisonAnnuleeNePeutPlusEtreAcceptee` |
| R27 le restaurant est payé d'une commande livrée | `Commande::marquerLivree` → `CommandeLivree` → `ReversementRestaurant::pourLivraison` | `testLeRestaurantEstPayeDeSesPlatsQuandLaCommandeEstLivree` |
| User story Minimum : « il reste X à ajouter » | `commande/panier.html.twig` | – |
| Atelier 3 ex. 2 : code promo remis en forme (majuscules, sans espaces) | `CodePromo` | `testUnCodePromoEstRemisEnFormeEtRefuseSiInvalide` |

Hypothèses retenues pour les points ouverts du Miro (à faire valider) :
- Remboursement intégral avec code promo = ce que le client a réellement payé (plats après réduction + 2,99 € de livraison).
- « Livreur sur place sans avoir cliqué » : la première action enregistrée gagne (verrou sur la commande), la seconde est refusée.
- L'indemnité de 2 € est enregistrée sur la livraison ; son paiement (reversement du lundi) n'est pas implémenté.
- Le motif est enregistré, sans effet sur le remboursement ni sur l'indemnité.
- Un client ne peut utiliser un même code qu'une fois tant qu'il ne lui a pas été rendu.
- Pas d'annulation après la livraison (réclamation, autre fonctionnalité).
- Non implémenté : un vrai module de paiement, la commission et le reversement du lundi (note T6 : à ne pas coder).

## Contradictions entre documents et décisions prises

| N° | Contradiction | Décision appliquée | Statut |
|---|---|---|---|
| C1 | Miro Utilisateur R8 : « minimum de **20 €** » ; annexe A : « disons **15 €** » ; annexe B, contrat C 4.3 et Miro Restaurateur R3/R4 : minimum **propre à chaque restaurant** (10 à 20 €). | Pas de minimum global : chaque restaurant a le sien (Miro Admin R2 : fixé à la création ; modifiable par le restaurateur). 15 € / 20 € ne servent que d'exemples (données de démo). | À valider |
| C2 | Miro (description Restaurateur) : « gérer ses **stocks**, définir les **horaires d'ouverture** » ; annexe B et règles R13/R15 : masquer un produit en rupture, ouvrir/fermer à la main. | Seuls masquer/afficher et ouvrir/fermer sont implémentés. Quantités en stock et horaires **non** implémentés. | À valider |
| C3 | Miro Administrateur : « ne peut rien modifier » mais il crée restaurants et comptes. Annexe E : le fondateur évoquerait de modifier la carte « si le resto le demande », le responsable des opérations refuse. | L'admin crée et consulte uniquement ; aucune modification de commande, de carte, ni de restaurant après création (le minimum est géré par le restaurateur). | À valider (modifier l'adresse/le nom d'un restaurant n'est écrit nulle part) |
| C4 | Miro Utilisateur R6 : retrouver ses commandes « **après paiement** » ; annexe A : paiement « plus tard, faites comme si c'était payé ». | Une commande validée est considérée payée ; pas de module de paiement. | Décidé par A |
| C5 | Fil rouge : « les livreurs n'existent pas encore » ; Miro : acteur Livreur. | Livreur intégré (demande postérieure). | Décidé (Livreur P1) |
| C6 | Livreur R2 (Miro, US-L2 CA1) : le livreur lit l'adresse de livraison, sans condition ; `Regles metier - Livreur.md` P4 propose de ne la révéler qu'**après acceptation**. | Les deux adresses sont visibles dans la liste des livraisons disponibles et acceptées (suit Miro/US : « une règle = une condition »). Restreindre est une ligne dans `livreur/accueil.html.twig`. | **À valider** (donnée personnelle de l'utilisateur) |
| C7 | Numérotation : les règles Livreur du Miro (R1–R13) diffèrent de celles de `Regles metier - Livreur.md` (RL1–RL19). | Le code cite la numérotation Miro. | Information |
| C8 | Le cadre « Contradictions » du Miro ne contient qu'un texte de remplissage (« Contradiction 1 : sfdhsv… »). | Ignoré. | Information |
| C11 | R25 : code rendu pour toute commande annulée. Direction 3 : pas rendu après l'acceptation. | R25 ne vaut qu'avant l'acceptation ; R35 et R38 la remplacent pour le client. | À valider (marketing) |
| C12 | R27 : restaurant payé seulement si livrée. Direction 3 : payé de ses plats même annulée. | Payé si livrée, ou annulée par le client après l'acceptation (R37). | À valider (compta, partenariats) |
| C13 | R20 : livreur attribué après l'acceptation. Direction 5 : « si un livreur était déjà attribué ». | Indemnité seulement si le livreur est attribué et le restaurant a accepté. | Déduit |
| C14 | R28 annule la livraison, R43 verse quand même 2 €. | Deux faits distincts, les deux s'appliquent. | Déduit |

## Déductions à valider (rien n'est écrit dans les sources)

1. Adresse de livraison saisie par l'utilisateur à la validation, portée par la commande (Livreur P2).
2. La livraison est créée automatiquement à la validation de la commande (Livreur P3).
3. Le responsable des opérations (admin) crée aussi les comptes livreurs (Livreur P6). Le tout premier admin vient de la console `app:creer-admin`.
4. Un nouveau restaurant est **fermé** jusqu'à ce que son restaurateur l'ouvre.
5. Un produit masqué peut être remis à la carte par le restaurateur.
6. Un compte a un seul rôle ; mot de passe d'au moins 8 caractères.
7. Un livreur peut accepter plusieurs livraisons ; pas d'annulation d'acceptation (Livreur P5, non tranché).
8. Pas de statut de commande (préparation, livrée…) : non demandé.
9. Minimum de commande ≥ 0 €, sans bornes (10–20 € cités par B à titre d'information).
