<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalogue\Application\GestionCatalogue;
use App\Catalogue\Domain\NotificationRestaurant;
use App\Commande\Application\AnnulerCommande;
use App\Commande\Application\AnnulerCommandesSansReponse;
use App\Commande\Application\Panier;
use App\Commande\Application\PasserCommande;
use App\Commande\Application\SuiviCommande;
use App\Commande\Domain\Commande;
use App\Commande\Domain\EtatCommande;
use App\Commande\Domain\NotificationClient;
use App\Identity\Domain\Compte;
use App\Livraison\Application\AccepterLivraison;
use App\Livraison\Application\SuiviLivraison;
use App\Livraison\Domain\Livraison;
use App\Paiement\Domain\NatureRemboursement;
use App\Paiement\Domain\Remboursement;
use App\Paiement\Domain\ReversementRestaurant;
use App\Promotions\Application\GestionPromotions;
use App\Promotions\Domain\UtilisationCode;
use App\Shared\Domain\RegleMetierViolee;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** Cas pratique Miro : annulation d'une commande par le client (R32 à R46), de bout en bout avec la base. */
final class AnnulationTest extends FonctionnelTestCase
{
    private Compte $admin;
    private Compte $restaurateur;
    private Compte $jean;
    private Compte $livreur;

    private function installer(): void
    {
        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        static::getContainer()->get('request_stack')->push($requete);
        $this->admin = $this->admin();
        [, $this->restaurateur] = $this->restaurantOuvert($this->admin, 'Luigi', 0, 'l@t.fr');
        $this->jean = $this->utilisateur();
        $this->livreur = $this->livreur($this->admin);
        $this->service(GestionPromotions::class)->creer($this->admin, 'PIZZA5', 500);
    }

    private function commander(?string $code = null): Commande
    {
        $pizza = $this->service(GestionCatalogue::class)->ajouterProduit($this->restaurateur, 'Pizza', 'd', 1100, 'plats');
        $this->service(Panier::class)->ajouter($pizza);

        return $this->service(PasserCommande::class)($this->jean, '3 rue du Client', $code);
    }

    private function annuler(Commande $c, string $motif = 'autre_raison'): void
    {
        $this->service(AnnulerCommande::class)($this->jean, (int) $c->getId(), $motif);
        $this->em->clear();
    }

    public function testUneAnnulationAvantAcceptationRembourseToutEtRendLeCodePromo(): void
    {
        $this->installer();
        $c = $this->commander('pizza5');
        $id = (int) $c->getId();
        self::assertSame(1100 - 500 + 299, $c->montantPaye());

        $this->annuler($c, 'attente_trop_longue');

        $r = $this->em->getRepository(Remboursement::class)->findOneBy(['commandeId' => $id]);
        self::assertSame(NatureRemboursement::Integral, $r->getNature());
        self::assertSame(899, $r->getMontant());
        self::assertTrue($this->em->getRepository(UtilisationCode::class)->findOneBy(['commandeId' => $id])->estRendue());
        self::assertNull($this->em->getRepository(ReversementRestaurant::class)->findOneBy(['commandeId' => $id]));
        self::assertCount(1, $this->em->getRepository(NotificationRestaurant::class)->findAll());
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        self::assertTrue($livraison->estAnnulee());
        self::assertSame(0, $livraison->getIndemniteAnnulation());
    }

    public function testUnCodeRenduPeutServirDeNouveauMaisPasUnCodeConserve(): void
    {
        $this->installer();
        $c = $this->commander('PIZZA5');
        try {
            $this->service(Panier::class)->ajouter($this->em->getRepository(\App\Catalogue\Domain\Produit::class)->findAll()[0]);
            $this->service(PasserCommande::class)($this->jean, '3 rue du Client', 'PIZZA5');
            self::fail('Le code déjà utilisé doit être refusé.');
        } catch (RegleMetierViolee) {
            self::assertTrue(true);
        }
        $this->annuler($c);
        $this->jean = $this->em->getRepository(Compte::class)->findOneBy(['email' => 'jean@t.fr']);
        $this->service(Panier::class)->ajouter($this->em->getRepository(\App\Catalogue\Domain\Produit::class)->findAll()[0]);
        $deuxieme = $this->service(PasserCommande::class)($this->jean, '3 rue du Client', 'PIZZA5');
        self::assertSame(500, $deuxieme->getReduction());
    }

    public function testUneAnnulationApresAcceptationNeRembourseQueLaLivraisonPayeLeRestaurantEtGardeLeCode(): void
    {
        $this->installer();
        $c = $this->commander('PIZZA5');
        $id = (int) $c->getId();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        $this->service(AccepterLivraison::class)($this->livreur, (int) $livraison->getId());

        $this->annuler($c);

        $r = $this->em->getRepository(Remboursement::class)->findOneBy(['commandeId' => $id]);
        self::assertSame(NatureRemboursement::FraisDeLivraison, $r->getNature());
        self::assertSame(299, $r->getMontant());
        self::assertSame(1100, $this->em->getRepository(ReversementRestaurant::class)->findOneBy(['commandeId' => $id])->getMontant());
        self::assertFalse($this->em->getRepository(UtilisationCode::class)->findOneBy(['commandeId' => $id])->estRendue());
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        self::assertTrue($livraison->estAnnulee());
        self::assertTrue($livraison->livreurEstPrevenu());
        self::assertSame(200, $livraison->getIndemniteAnnulation());
    }

    public function testAucunLivreurNEstAttribueAvantLAcceptationEtLeClientRecoitLeMessageApres(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        try {
            $this->service(AccepterLivraison::class)($this->livreur, (int) $livraison->getId());
            self::fail();
        } catch (RegleMetierViolee $e) {
            self::assertSame('R20', $e->regle);
        }
        $this->reinitialiserEntityManager();
        $this->restaurateur = $this->compteParEmail('l@t.fr');
        $this->livreur = $this->compteParEmail('liv@t.fr');
        self::assertCount(0, $this->em->getRepository(NotificationClient::class)->findAll(), 'R21 : pas de message sans acceptation');

        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $this->service(AccepterLivraison::class)($this->livreur, (int) $livraison->getId());
        $messages = $this->em->getRepository(NotificationClient::class)->findAll();
        self::assertCount(1, $messages);
        self::assertSame('Votre livreur arrive.', $messages[0]->getMessage());
    }

    public function testUneCommandeSansReponseEstAnnuleeAutomatiquementParLaCommandeConsole(): void
    {
        $this->installer();
        $c = $this->commander('PIZZA5');
        $id = (int) $c->getId();
        $acceptee = $this->commander();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, (int) $acceptee->getId());
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE commande SET passee_le = :d', ['d' => (new \DateTimeImmutable('-4 minutes'))->format('Y-m-d H:i:s')]);
        $this->em->clear();

        self::assertSame(1, ($this->service(AnnulerCommandesSansReponse::class))()); // R30 : l'acceptée reste

        $r = $this->em->getRepository(Remboursement::class)->findOneBy(['commandeId' => $id]);
        self::assertSame(NatureRemboursement::Integral, $r->getNature());
        self::assertSame(899, $r->getMontant());
        self::assertTrue($this->em->getRepository(UtilisationCode::class)->findOneBy(['commandeId' => $id])->estRendue());
        self::assertTrue($this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id])->estAnnulee());
        self::assertStringContainsString('annulée automatiquement', $this->em->getRepository(NotificationRestaurant::class)->findAll()[0]->getMessage());
        self::assertTrue($this->em->getRepository(Commande::class)->find($id)->estAnnuleeAutomatiquement());
        self::assertSame(EtatCommande::Acceptee, $this->em->getRepository(Commande::class)->find($acceptee->getId())->getEtat());
    }

    public function testLeRestaurantEstPayeDeSesPlatsQuandLaCommandeEstLivree(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        $idLivraison = (int) $livraison->getId();
        $this->service(AccepterLivraison::class)($this->livreur, $idLivraison);
        $this->service(SuiviLivraison::class)->recuperer($this->livreur, $idLivraison);
        self::assertNull($this->em->getRepository(ReversementRestaurant::class)->findOneBy(['commandeId' => $id]), 'R27 : pas payé avant la livraison');
        $this->service(SuiviLivraison::class)->livrer($this->livreur, $idLivraison);
        $this->em->clear();
        self::assertSame(1100, $this->em->getRepository(ReversementRestaurant::class)->findOneBy(['commandeId' => $id])->getMontant());
    }

    public function testLeLivreurEstLibereQuandLeClientAnnule(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        $this->service(AccepterLivraison::class)($this->livreur, (int) $livraison->getId());
        $this->annuler($c);
        self::assertTrue($this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id])->livreurEstLibere());
    }

    public function testLaPremiereActionGagneLeLivreurAyantRecupereLaCommandeLAnnulationEstRefusee(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        $this->service(AccepterLivraison::class)($this->livreur, (int) $livraison->getId());
        $this->service(SuiviLivraison::class)->recuperer($this->livreur, (int) $livraison->getId());
        try {
            $this->service(AnnulerCommande::class)($this->jean, $id, 'autre_raison');
            self::fail();
        } catch (RegleMetierViolee $e) {
            self::assertSame('R33', $e->regle);
        }
        self::assertCount(0, $this->em->getRepository(Remboursement::class)->findAll());
    }

    public function testUnLivreurNePeutPasRecupererUneCommandeAnnulee(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $this->service(SuiviCommande::class)->accepter($this->restaurateur, $id);
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $id]);
        $idLivraison = (int) $livraison->getId();
        $this->service(AccepterLivraison::class)($this->livreur, $idLivraison);
        $this->annuler($c);
        $this->livreur = $this->em->getRepository(Compte::class)->findOneBy(['email' => 'liv@t.fr']);
        $this->expectException(RegleMetierViolee::class);
        $this->service(SuiviLivraison::class)->recuperer($this->livreur, $idLivraison);
    }

    public function testLeMotifEstObligatoireEtEnregistreParLeFormulaire(): void
    {
        $this->installer();
        $c = $this->commander();
        $id = (int) $c->getId();
        $this->em->clear();
        $jean = $this->em->getRepository(Compte::class)->findOneBy(['email' => 'jean@t.fr']);

        $this->navigateur()->loginUser($jean);
        $page = $this->navigateur()->request('GET', '/mes-commandes/' . $id);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name=motif]');

        $this->navigateur()->submitForm('Annuler ma commande', ['motif' => '']);
        $this->navigateur()->followRedirect();
        self::assertSelectorTextContains('.erreur, .alerte, body', 'motif');
        self::assertFalse($this->em->getRepository(Commande::class)->find($id)->estAnnulee());

        $this->navigateur()->request('GET', '/mes-commandes/' . $id);
        $this->navigateur()->submitForm('Annuler ma commande', ['motif' => 'erreur_dans_ma_commande']);
        $this->navigateur()->followRedirect();
        self::assertSelectorTextContains('body', 'Annulée');
        $this->em->clear();
        self::assertSame('Erreur dans ma commande', $this->em->getRepository(Commande::class)->find($id)->getMotifAnnulation()->libelle());
    }

    private function navigateur(): \Symfony\Bundle\FrameworkBundle\KernelBrowser
    {
        return $this->client;
    }
}
