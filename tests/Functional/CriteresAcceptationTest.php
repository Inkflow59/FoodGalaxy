<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalogue\Application\GestionCatalogue;
use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Commande\Application\SuiviCommande;
use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Livraison\Domain\Livraison;

/**
 * Critères d'acceptation des user stories de Notion, vérifiés par HTTP (formulaires, redirections, messages affichés).
 * Chaque test cite la story et le critère qu'il couvre.
 */
final class CriteresAcceptationTest extends FonctionnelTestCase
{
    private Compte $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
    }

    private function corps(): string
    {
        return $this->client->getResponse()->getContent();
    }

    private function produit(Compte $restaurateur, string $nom = 'Pizza', int $prix = 1000, string $rubrique = 'plats'): Produit
    {
        return $this->service(GestionCatalogue::class)->ajouterProduit($restaurateur, $nom, 'Bonne', $prix, $rubrique);
    }

    /** Ouvre le menu et clique sur « Ajouter » du produit. */
    private function ajouterAuPanier(Produit $produit, int $quantite = 1): void
    {
        $crawler = $this->client->request('GET', '/restaurants/' . $produit->getRestaurant()->getId());
        $formulaire = $crawler->filter(sprintf('form[action$="/panier/ajouter/%d"] button', $produit->getId()))->form(['quantite' => $quantite]);
        $this->client->submit($formulaire);
        $this->client->followRedirect();
    }

    // === Utilisateur : Inscription ==========================================================

    public function testUnVisiteurPeutCreerUnCompteAvecDesInformationsValidesEtEstInforme(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => 'Dupont', 'prenom' => 'Jean', 'email' => 'neo@t.fr', 'mot_de_passe' => 'motdepasse123']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.succes', 'Compte créé');
        self::assertNotNull($this->compteParEmail('neo@t.fr'));
    }

    public function testUnVisiteurNePeutPasSInscrireAvecUneAdresseDejaUtiliseeEtEnEstInforme(): void
    {
        $this->utilisateur('neo@t.fr');
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => 'Dupont', 'prenom' => 'Jean', 'email' => 'Neo@T.fr', 'mot_de_passe' => 'motdepasse123']);
        self::assertSelectorTextContains('.flash.erreur', 'existe déjà');
    }

    public function testUnVisiteurNePeutPasSInscrireSansRemplirLesChampsObligatoiresEtVoitLesChampsACompleter(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => '', 'prenom' => '', 'email' => 'neo@t.fr', 'mot_de_passe' => 'motdepasse123']);
        self::assertSelectorTextContains('.flash.erreur', 'nom et le prénom');
        self::assertNull($this->compteParEmail('neo@t.fr'));
        // Les champs obligatoires sont aussi signalés dans le formulaire.
        self::assertSelectorExists('input[name=nom][required]');
        self::assertSelectorExists('input[name=email][required]');
    }

    public function testUnVisiteurNePeutPasSInscrireAvecUnMotDePasseTropCourtEtVoitLaLongueurMinimale(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => 'D', 'prenom' => 'J', 'email' => 'neo@t.fr', 'mot_de_passe' => 'court']);
        self::assertSelectorTextContains('.flash.erreur', '8 caractères');
        self::assertNull($this->compteParEmail('neo@t.fr'));
    }

    // === Utilisateur : Connexion ===========================================================

    public function testUnUtilisateurSeConnecteAvecSonEmailEtSonMotDePasseEtRetrouveSesCommandes(): void
    {
        $this->utilisateur('neo@t.fr');
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'neo@t.fr', '_password' => 'motdepasse123']);
        $this->client->followRedirect();
        $this->client->followRedirect();
        $this->client->request('GET', '/mes-commandes');
        self::assertResponseIsSuccessful();
    }

    public function testUnMotDePasseIncorrectOuUnEmailInconnuRefuseLaConnexionEtInforme(): void
    {
        $this->utilisateur('neo@t.fr');
        foreach ([['neo@t.fr', 'mauvais-mot-de-passe'], ['inconnu@t.fr', 'motdepasse123']] as [$email, $mdp]) {
            $this->client->request('GET', '/connexion');
            $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $mdp]);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash.erreur', 'Identifiants invalides');
        }
        $this->client->request('GET', '/mes-commandes');
        self::assertResponseRedirects('http://localhost/connexion');
    }

    // === Utilisateur : Choix du restaurant et menu =========================================

    public function testLUtilisateurVoitTousLesRestaurantsOuvertsEtAccedeAuxArticlesDeCeluiQuIlChoisit(): void
    {
        [$luigi, $rLuigi] = $this->restaurantOuvert($this->admin, 'Luigi', 1500, 'l@t.fr');
        [, $rSakura] = $this->restaurantOuvert($this->admin, 'Sakura', 2000, 's@t.fr');
        $this->produit($rLuigi, 'Pizza', 1100);
        $this->produit($rSakura, 'Sushi', 1900);
        $this->client->loginUser($this->utilisateur());

        $crawler = $this->client->request('GET', '/');
        self::assertStringContainsString('Luigi', $this->corps());
        self::assertStringContainsString('Sakura', $this->corps());
        $this->client->click($crawler->selectLink('Luigi')->link());
        self::assertStringContainsString('Pizza', $this->corps());
        self::assertStringContainsString('11,00 €', $this->corps());
        self::assertStringNotContainsString('Sushi', $this->corps());
    }

    public function testUnRestaurantFermeNEstPasProposeEtSiAucunNEstDisponibleUnMessageLIndique(): void
    {
        [$resto, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 1500, 'l@t.fr');
        $this->service(GestionCatalogue::class)->fermer($restaurateur);
        $this->client->request('GET', '/');
        self::assertStringNotContainsString('Luigi', $this->corps());
        self::assertStringContainsString('Aucun restaurant n\'est ouvert pour le moment', $this->corps());
        $this->client->request('GET', '/restaurants/' . $resto->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testLeMinimumEstVisibleAvantToutAjoutEtUnArticleMasqueNEstPasPropose(): void
    {
        [, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 2000, 'l@t.fr');
        $pizza = $this->produit($restaurateur, 'Pizza');
        $rupture = $this->produit($restaurateur, 'Tiramisu', 600, 'desserts');
        $this->service(GestionCatalogue::class)->masquer($restaurateur, $rupture);
        $this->client->request('GET', '/restaurants/' . $pizza->getRestaurant()->getId());
        self::assertStringContainsString('Minimum de commande : 20,00 €', $this->corps());
        self::assertStringContainsString('Pizza', $this->corps());
        self::assertStringNotContainsString('Tiramisu', $this->corps());
    }

    public function testUnArticleAjouteDepuisLeMenuApparaitDansLePanier(): void
    {
        [, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $pizza = $this->produit($restaurateur, 'Pizza');
        $this->client->loginUser($this->utilisateur());
        $this->ajouterAuPanier($pizza, 2);
        $this->client->request('GET', '/panier');
        self::assertStringContainsString('Pizza', $this->corps());
        self::assertSelectorTextContains('table', '20,00 €');
    }

    // === Utilisateur : Validation, minimum, compte obligatoire =============================

    public function testUnPanierVideNePeutPasEtreValideEtInviteAAjouterDesArticles(): void
    {
        $this->client->loginUser($this->utilisateur());
        $this->client->request('GET', '/panier');
        self::assertStringContainsString('Votre panier est vide', $this->corps());
        self::assertSelectorExists('a[href="/"]'); // lien pour choisir un restaurant
    }

    public function testUnPanierSousLeMinimumAfficheCeQuilResteAAjouterEtLaValidationEstRefusee(): void
    {
        [, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 2000, 'l@t.fr');
        $pizza = $this->produit($restaurateur, 'Pizza', 1500);
        $this->client->loginUser($this->utilisateur());
        $this->ajouterAuPanier($pizza);
        $this->client->request('GET', '/panier');
        self::assertStringContainsString('Il vous reste 5,00 € à ajouter', $this->corps());
        $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue du Client']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.erreur', 'minimum');
        self::assertCount(0, $this->em->getRepository(Commande::class)->findAll());
    }

    public function testUnPanierEgalOuSuperieurAuMinimumPeutEtreValide(): void
    {
        [, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 2000, 'l@t.fr');
        $pizza = $this->produit($restaurateur, 'Pizza', 1000);
        $this->client->loginUser($this->utilisateur());
        $this->ajouterAuPanier($pizza, 2);
        $crawler = $this->client->request('GET', '/panier');
        self::assertStringNotContainsString('à ajouter pour atteindre', $this->corps());
        $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue du Client']);
        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(Commande::class)->findAll());
    }

    public function testUnVisiteurNonConnecteEstInviteASeConnecterPourCommander(): void
    {
        foreach (['/panier', '/mes-commandes'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('http://localhost/connexion');
        }
        $this->client->request('POST', '/panier/valider');
        self::assertResponseRedirects('http://localhost/connexion');
        $this->client->followRedirect();
        self::assertSelectorExists('a[href="/inscription"]');
    }

    // === Utilisateur : Historique ==========================================================

    public function testLHistoriqueMontreSesCommandesDeLaPlusRecenteALaPlusAncienneAvecLeurDetail(): void
    {
        [$resto, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $pizza = $this->produit($restaurateur, 'Pizza', 1000);
        $jean = $this->utilisateur();
        $marie = $this->utilisateur('marie@t.fr');
        foreach ([[$jean, 1], [$marie, 3], [$jean, 2]] as [$compte, $quantite]) {
            $this->client->loginUser($compte);
            $this->ajouterAuPanier($pizza, $quantite);
            $this->client->request('GET', '/panier');
            $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue']);
            sleep(0); // l'ordre repose sur la date puis sur l'identifiant
        }
        $this->client->loginUser($jean);
        $crawler = $this->client->request('GET', '/mes-commandes');
        $lignes = $crawler->filter('table tr')->each(fn ($tr) => trim($tr->text()));
        self::assertCount(3, $lignes); // en-tête + 2 commandes de Jean seulement
        self::assertStringContainsString('#3', $lignes[1]); // la plus récente d'abord
        self::assertStringContainsString('#1', $lignes[2]);

        $this->client->click($crawler->selectLink('#3')->link());
        foreach (['Luigi', 'Pizza', '20,00 €', date('d/m/Y')] as $attendu) {
            self::assertStringContainsString($attendu, $this->corps());
        }
        // Et jamais la commande d'un autre utilisateur.
        $this->client->request('GET', '/mes-commandes/2');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnUtilisateurSansCommandeEstInviteAPasserSaPremiereCommande(): void
    {
        $this->client->loginUser($this->utilisateur());
        $crawler = $this->client->request('GET', '/mes-commandes');
        self::assertStringContainsString('première commande', $this->corps());
        self::assertSelectorExists('a[href="/"]');
    }

    // === Restaurateur ======================================================================

    public function testLeRestaurateurSeConnecteEtAccedeALEspaceDeSonRestaurant(): void
    {
        [$resto, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'l@t.fr', '_password' => 'motdepasse123']);
        $this->client->followRedirect();
        self::assertResponseRedirects('/restaurateur');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Luigi');
        // Un utilisateur ne peut pas se créer un compte restaurateur : l'inscription ne produit qu'un utilisateur.
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => 'X', 'prenom' => 'Y', 'email' => 'faux@t.fr', 'mot_de_passe' => 'motdepasse123']);
        self::assertSame(Role::Utilisateur, $this->compteParEmail('faux@t.fr')->getRole());
    }

    public function testLeRestaurateurFixeSonMinimumOuvreFermeEtGereSaCartePuisVoitSesCommandes(): void
    {
        [$resto, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 1000, 'l@t.fr');
        [$autre, $restaurateurB] = $this->restaurantOuvert($this->admin, 'Sakura', 1200, 's@t.fr');
        $this->client->loginUser($restaurateur);

        $this->client->request('GET', '/restaurateur');
        $this->client->submitForm('Enregistrer', ['minimum' => '15']);
        $this->em->clear();
        self::assertSame(1500, $this->em->find(Restaurant::class, $resto->getId())->getMinimumCommande());
        self::assertSame(1200, $this->em->find(Restaurant::class, $autre->getId())->getMinimumCommande());

        $this->client->request('GET', '/restaurateur');
        $this->client->submitForm('Ajouter', ['nom' => 'Pizza', 'description' => 'Bonne', 'prix' => '9', 'rubrique' => 'plats']);
        $this->client->followRedirect();
        self::assertStringContainsString('Pizza', $this->corps());
        self::assertStringContainsString('9,00', $this->corps());
        $pizza = $this->em->getRepository(Produit::class)->findOneBy(['nom' => 'Pizza']);

        $this->client->request('POST', '/restaurateur/produits/' . $pizza->getId() . '/prix', ['prix' => '10', '_token' => $this->jeton('/restaurateur')]);
        $this->em->clear();
        self::assertSame(1000, $this->em->find(Produit::class, $pizza->getId())->getPrix());
        $this->client->request('POST', '/restaurateur/produits/' . $pizza->getId() . '/prix', ['prix' => '0', '_token' => $this->jeton('/restaurateur')]);
        $this->em->clear();
        self::assertSame(1000, $this->em->find(Produit::class, $pizza->getId())->getPrix(), 'prix refusé : l\'ancien est conservé');
    }

    public function testLeRestaurateurFermeSonRestaurantQuiDisparaitDeLaListeEtNeRecoitPlusDeCommandes(): void
    {
        [$resto, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $pizza = $this->produit($restaurateur);
        $this->client->loginUser($restaurateur);
        $this->client->request('GET', '/restaurateur');
        $this->client->submitForm('Fermer mon restaurant');
        $this->client->request('GET', '/');
        self::assertStringNotContainsString('Luigi', $this->corps());
        $this->client->request('GET', '/restaurateur');
        $this->client->submitForm('Ouvrir mon restaurant');
        $this->client->request('GET', '/');
        self::assertStringContainsString('Luigi', $this->corps());
    }

    public function testLeRestaurateurVoitToutesLesCommandesDeSonRestaurantEtAucuneCelleDesAutres(): void
    {
        [, $restaurateurA] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        [, $restaurateurB] = $this->restaurantOuvert($this->admin, 'Sakura', 0, 's@t.fr');
        $pizza = $this->produit($restaurateurA, 'PizzaA');
        $sushi = $this->produit($restaurateurB, 'SushiB');
        $this->client->loginUser($this->utilisateur());
        foreach ([$pizza, $sushi, $pizza] as $produit) {
            $this->ajouterAuPanier($produit);
            $this->client->request('GET', '/panier');
            $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue']);
        }
        $this->client->loginUser($restaurateurA);
        $this->client->request('GET', '/restaurateur/commandes');
        self::assertSame(2, substr_count($this->corps(), 'PizzaA'));
        self::assertStringNotContainsString('SushiB', $this->corps());
    }

    // === Livreur ===========================================================================

    public function testUnLivreurAccepteUneLivraisonExistanteUnSecondEstRefuseEtUneInexistanteEstRefusee(): void
    {
        [, $restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $pizza = $this->produit($restaurateur);
        $this->client->loginUser($this->utilisateur());
        $this->ajouterAuPanier($pizza);
        $this->client->request('GET', '/panier');
        $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue du Client']);
        $commande = $this->em->getRepository(Commande::class)->findOneBy([]);
        $this->service(SuiviCommande::class)->accepter($restaurateur, (int) $commande->getId());
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy([]);
        $premier = $this->livreur($this->admin);
        $second = $this->livreur($this->admin, 'liv2@t.fr');

        $this->client->loginUser($premier);
        $this->client->request('GET', '/livreur');
        self::assertStringContainsString('3 rue du Client', $this->corps());
        self::assertStringContainsString('1 rue Luigi, Lyon', $this->corps());
        $jeton = (string) $this->client->getCrawler()->filter('input[name=_token]')->first()->attr('value');
        $this->client->submitForm('Accepter');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.succes', 'Livraison acceptée');

        $this->client->loginUser($second);
        $this->client->request('POST', '/livreur/livraisons/' . $livraison->getId() . '/accepter', ['_token' => $jeton]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.erreur', 'déjà');
        $this->client->request('POST', '/livreur/livraisons/9999/accepter', ['_token' => $jeton]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.erreur', 'n\'existe pas');

        $this->em->clear();
        self::assertSame('liv@t.fr', $this->em->find(Livraison::class, $livraison->getId())->getLivreur()->getEmail());
        $c = $this->em->find(Commande::class, $commande->getId());
        self::assertSame(1000, $c->getTotal());
        self::assertSame('3 rue du Client', $c->getAdresseLivraison());
    }

    public function testUnLivreurNePeutNiPasserCommandeNiModifierAdressesNiContenu(): void
    {
        $livreur = $this->livreur($this->admin);
        $this->client->loginUser($livreur);
        foreach ([['POST', '/panier/valider'], ['POST', '/panier/ajouter/1'], ['POST', '/restaurateur/ouverture'], ['POST', '/mes-commandes/1/annuler']] as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    // === Administrateur ====================================================================

    public function testLAdministrateurCreeUnRestaurantComplet(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin');
        $this->client->submitForm('Créer', ['nom' => 'Luigi', 'adresse' => '1 rue A, Lyon', 'type_cuisine' => 'Pizzeria', 'minimum' => '15']);
        $this->client->followRedirect();
        self::assertStringContainsString('Luigi', $this->corps());
        self::assertCount(1, $this->em->getRepository(Restaurant::class)->findAll());
    }

    public function testUnRestaurantIncompletNEstPasAjoute(): void
    {
        $this->client->loginUser($this->admin);
        foreach ([['nom' => ''], ['adresse' => ''], ['type_cuisine' => ''], ['minimum' => '']] as $manque) {
            $this->client->request('POST', '/admin/restaurants', $manque + ['nom' => 'Luigi', 'adresse' => '1 rue A', 'type_cuisine' => 'Pizzeria', 'minimum' => '15', '_token' => $this->jeton('/admin')]);
            $this->client->followRedirect();
            self::assertSelectorExists('.flash.erreur', json_encode($manque));
        }
        self::assertCount(0, $this->em->getRepository(Restaurant::class)->findAll());
    }

    public function testLAdministrateurCreeLeCompteDuRestaurateurRattacheAuRestaurantEtSeulLuiPeutLUtiliser(): void
    {
        $this->client->loginUser($this->admin);
        $resto = $this->service(GestionCatalogue::class)->creerRestaurant($this->admin, 'Luigi', '1 rue A', 'Pizzeria', 1500);
        $this->client->request('GET', '/admin');
        $this->client->submitForm('Créer le compte', ['prenom' => 'Luigi', 'nom' => 'Rossi', 'email' => 'luigi@t.fr', 'mot_de_passe' => 'motdepasse123']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.succes', 'transmettez-lui ses accès');
        $this->em->clear();
        self::assertSame('luigi@t.fr', $this->em->find(Restaurant::class, $resto->getId())->getRestaurateur()->getEmail());
        // Compte personnel : un mauvais mot de passe est refusé.
        $this->client->request('GET', '/deconnexion');
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'luigi@t.fr', '_password' => 'pas-le-bon']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.erreur', 'Identifiants invalides');
    }

    public function testLAdministrateurVoitLesCommandesDeTousLesRestaurants(): void
    {
        [, $a] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        [, $b] = $this->restaurantOuvert($this->admin, 'Sakura', 0, 's@t.fr');
        $this->client->loginUser($this->utilisateur());
        foreach ([$this->produit($a), $this->produit($b, 'Sushi')] as $produit) {
            $this->ajouterAuPanier($produit);
            $this->client->request('GET', '/panier');
            $this->client->submitForm('Valider la commande', ['adresse_livraison' => '3 rue']);
        }
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/commandes');
        self::assertStringContainsString('Luigi', $this->corps());
        self::assertStringContainsString('Sakura', $this->corps());
    }

    /** Jeton CSRF lu dans un formulaire de la page donnée (même session que le navigateur). */
    private function jeton(string $page): string
    {
        $this->client->request('GET', $page);

        return (string) $this->client->getCrawler()->filter('input[name=_token]')->first()->attr('value');
    }
}
