<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalogue\Application\GestionCatalogue;
use App\Commande\Application\Panier;
use App\Commande\Application\PasserCommande;
use App\Identity\Application\CreerCompte;
use App\Identity\Domain\Role;
use App\Livraison\Application\AccepterLivraison;
use App\Livraison\Domain\Livraison;
use App\Shared\Domain\RegleMetierViolee;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** Parcours complets avec base de données : cas d'usage et contrôle d'accès HTTP. */
final class ParcoursTest extends FonctionnelTestCase
{
    private function avecSession(): void
    {
        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        static::getContainer()->get('request_stack')->push($requete);
    }

    public function testParcoursCommandeLivraison(): void
    {
        $this->avecSession();
        $admin = $this->admin();
        [$resto, $restaurateur] = $this->restaurantOuvert($admin, 'Luigi', 1500, 'luigi@t.fr');
        $catalogue = $this->service(GestionCatalogue::class);
        $pizza = $catalogue->ajouterProduit($restaurateur, 'Pizza', 'Bonne', 1100, 'plats');
        $jean = $this->utilisateur();
        $livreur = $this->livreur($admin);

        $panier = $this->service(Panier::class);
        $passer = $this->service(PasserCommande::class);

        $panier->ajouter($pizza, 1);
        try {
            $passer($jean, '3 rue du Client');
            self::fail('1 100 € < minimum 15 € : la validation doit être refusée.');
        } catch (RegleMetierViolee) {
        }
        $panier->ajouter($pizza, 1);
        $commande = $passer($jean, '3 rue du Client');
        self::assertSame(2200, $commande->getTotal());

        // La livraison existe mais n'est proposée qu'après l'acceptation du restaurant (R20) ; le livreur l'accepte, le second échoue.
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy([]);
        self::assertNotNull($livraison);
        $accepter = $this->service(AccepterLivraison::class);
        self::assertCount(0, $this->em->getRepository(Livraison::class)->disponibles());
        try {
            $accepter($livreur, $livraison->getId());
            self::fail('Le restaurant n\'a pas accepté : aucun livreur attribué.');
        } catch (RegleMetierViolee $e) {
            self::assertSame('R20', $e->regle);
        }
        $this->reinitialiserEntityManager();
        $restaurateur = $this->compteParEmail('luigi@t.fr');
        $livreur = $this->compteParEmail('liv@t.fr');
        $admin = $this->compteParEmail('admin@t.fr');
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy([]);
        $accepter = $this->service(AccepterLivraison::class);
        $this->service(\App\Commande\Application\SuiviCommande::class)->accepter($restaurateur, (int) $commande->getId());
        self::assertCount(1, $this->em->getRepository(Livraison::class)->disponibles());
        $accepter($livreur, $livraison->getId());
        $livreur2 = $this->livreur($admin, 'liv2@t.fr');
        try {
            $accepter($livreur2, $livraison->getId());
            self::fail();
        } catch (RegleMetierViolee) {
        }
        self::assertSame('liv@t.fr', $livraison->getLivreur()->getEmail());

        // Une livraison inexistante est refusée, rien n'est créé.
        try {
            $accepter($livreur, 9999);
            self::fail();
        } catch (RegleMetierViolee) {
        }
        self::assertCount(1, $this->em->getRepository(Livraison::class)->findAll());
    }

    public function testUnPanierNeMelangePasDeuxRestaurants(): void
    {
        $this->avecSession();
        $admin = $this->admin();
        [, $r1] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        [, $r2] = $this->restaurantOuvert($admin, 'Sakura', 0, 's@t.fr');
        $catalogue = $this->service(GestionCatalogue::class);
        $pizza = $catalogue->ajouterProduit($r1, 'Pizza', 'd', 1000, 'plats');
        $sushi = $catalogue->ajouterProduit($r2, 'Sushi', 'd', 1000, 'plats');
        $panier = $this->service(Panier::class);
        $panier->ajouter($pizza);
        $this->expectException(RegleMetierViolee::class);
        $panier->ajouter($sushi);
    }

    public function testUnRestaurateurNeModifiePasLesProduitsDUnAutreRestaurant(): void
    {
        $admin = $this->admin();
        [, $r1] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        [, $r2] = $this->restaurantOuvert($admin, 'Sakura', 0, 's@t.fr');
        $catalogue = $this->service(GestionCatalogue::class);
        $sushi = $catalogue->ajouterProduit($r2, 'Sushi', 'd', 1000, 'plats');
        try {
            $catalogue->changerPrix($r1, $sushi, 1);
            self::fail();
        } catch (RegleMetierViolee) {
            self::assertSame(1000, $sushi->getPrix());
        }
    }

    public function testUneRubriqueHorsDesQuatreAutoriseesEstRefusee(): void
    {
        $admin = $this->admin();
        [, $r1] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        $this->expectException(RegleMetierViolee::class);
        $this->service(GestionCatalogue::class)->ajouterProduit($r1, 'Glace', 'd', 300, 'snacks');
    }

    public function testUnRestaurateurNeGereQuUnSeulRestaurant(): void
    {
        $admin = $this->admin();
        [$resto, ] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        $this->expectException(RegleMetierViolee::class);
        $this->service(GestionCatalogue::class)->creerCompteRestaurateur($admin, $resto, 'X', 'Y', 'autre@t.fr', 'motdepasse123');
    }

    public function testSeulUnAdministrateurCreeUnCompteRestaurateurOuLivreur(): void
    {
        $jean = $this->utilisateur();
        foreach ([Role::Restaurateur, Role::Livreur, Role::Administrateur] as $role) {
            try {
                $this->service(CreerCompte::class)->creerParAdministrateur($jean, 'A', 'B', "$role->name@t.fr", 'motdepasse123', $role);
                self::fail('Création de ' . $role->name . ' par un utilisateur : doit être refusée.');
            } catch (RegleMetierViolee) {
                self::assertTrue(true);
            }
        }
    }

    // --- Contrôle d'accès HTTP ---------------------------------------------------

    public function testLaListeNeMontreQueLesRestaurantsOuverts(): void
    {
        $admin = $this->admin();
        $this->restaurantOuvert($admin, 'Ouvert', 1500, 'o@t.fr');
        $this->service(GestionCatalogue::class)->creerRestaurant($admin, 'Ferme', 'adresse', 'Cuisine', 1000);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('body', 'Ouvert');
        self::assertSelectorTextNotContains('body', 'Ferme');
        self::assertSelectorTextContains('body', '15,00 €'); // minimum visible (Miro Utilisateur R9)
        $this->client->request('GET', '/restaurants/2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testLesEspacesSontReservesAuxBonsRoles(): void
    {
        $admin = $this->admin();
        [, $restaurateur] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        $livreur = $this->livreur($admin);
        $jean = $this->utilisateur();

        $this->client->request('GET', '/livreur');
        self::assertResponseRedirects('http://localhost/connexion');

        $cas = [
            [$jean, '/admin', 403], [$jean, '/livreur', 403], [$jean, '/restaurateur', 403],
            [$livreur, '/admin', 403], [$livreur, '/restaurateur', 403], [$livreur, '/panier', 403], [$livreur, '/livreur', 200],
            [$restaurateur, '/admin', 403], [$restaurateur, '/livreur', 403], [$restaurateur, '/panier', 403], [$restaurateur, '/restaurateur', 200],
            [$admin, '/restaurateur', 403], [$admin, '/livreur', 403], [$admin, '/admin', 200], [$admin, '/admin/commandes', 200],
        ];
        foreach ($cas as [$compte, $url, $attendu]) {
            $this->client->loginUser($compte);
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame($attendu, sprintf('%s sur %s', $compte->getEmail(), $url));
        }
    }

    public function testLeLivreurNeVoitQueLesDeuxAdresses(): void
    {
        $this->avecSession();
        $admin = $this->admin();
        [, $restaurateur] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        $pizza = $this->service(GestionCatalogue::class)->ajouterProduit($restaurateur, 'PizzaSecrete', 'd', 1234, 'plats');
        $jean = $this->utilisateur();
        $livreur = $this->livreur($admin);
        $this->service(Panier::class)->ajouter($pizza);
        $commande = $this->service(PasserCommande::class)($jean, '3 rue du Client');
        $this->service(\App\Commande\Application\SuiviCommande::class)->accepter($restaurateur, (int) $commande->getId());

        $this->client->loginUser($livreur);
        $this->client->request('GET', '/livreur');
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('1 rue Luigi, Lyon', $html);
        self::assertStringContainsString('3 rue du Client', $html);
        foreach (['PizzaSecrete', '12,34', 'jean@t.fr', 'Dupont'] as $interdit) {
            self::assertStringNotContainsString($interdit, $html);
        }
    }

    public function testLeLivreurNePeutRienCreerNiModifierParHttp(): void
    {
        $admin = $this->admin();
        $livreur = $this->livreur($admin);
        $this->client->loginUser($livreur);
        foreach (['/panier/valider', '/restaurateur/produits', '/admin/restaurants', '/admin/livreurs'] as $url) {
            $this->client->request('POST', $url);
            self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404, 405], $url);
        }
        // Il n'existe aucune route livreur de création / modification.
        $this->client->request('POST', '/livreur/livraisons');
        self::assertResponseStatusCodeSame(404);
    }

    public function testLAdministrateurNeModifieNiCommandeNiCarte(): void
    {
        $admin = $this->admin();
        [, $restaurateur] = $this->restaurantOuvert($admin, 'Luigi', 0, 'l@t.fr');
        $produit = $this->service(GestionCatalogue::class)->ajouterProduit($restaurateur, 'Pizza', 'd', 1000, 'plats');
        $this->client->loginUser($admin);
        $this->client->request('POST', '/restaurateur/produits/' . $produit->getId() . '/prix');
        self::assertResponseStatusCodeSame(403);
        $this->expectException(RegleMetierViolee::class);
        $this->service(GestionCatalogue::class)->changerPrix($admin, $produit, 1);
    }

    public function testInscriptionEtConnexionDUnUtilisateurParLeFormulaire(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', ['nom' => 'Dupont', 'prenom' => 'Jean', 'email' => 'neo@t.fr', 'mot_de_passe' => 'motdepasse123']);
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', ['_username' => 'neo@t.fr', '_password' => 'motdepasse123']);
        self::assertResponseRedirects();
        $this->client->followRedirect(); // /apres-connexion
        $this->client->followRedirect(); // /
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('header', 'neo@t.fr');
    }
}
