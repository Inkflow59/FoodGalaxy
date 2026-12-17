<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Catalogue\Domain\Rubrique;
use App\Commande\Domain\Commande;
use App\Commande\Domain\EtatCommande;
use App\Commande\Domain\MotifAnnulation;
use App\Promotions\Domain\CodePromo;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Livraison\Domain\Livraison;
use App\Shared\Domain\Argent;
use App\Shared\Domain\RegleMetierViolee;
use PHPUnit\Framework\TestCase;

/** Tests du modèle de domaine, sans base de données. Les noms reprennent les tests des user stories. */
final class DomaineTest extends TestCase
{
    private \DateTimeImmutable $maintenant;

    protected function setUp(): void
    {
        $this->maintenant = new \DateTimeImmutable('2026-03-10 12:00:00');
    }

    private function compte(Role $role, string $email = 'a@test.fr'): Compte
    {
        return new Compte($email, 'Nom', 'Prenom', 'hash', $role);
    }

    private function restaurant(int $minimum = 1500, bool $ouvert = true): Restaurant
    {
        $r = new Restaurant('Chez Luigi', '1 rue A, Lyon', 'Pizzeria', $minimum);
        $ouvert ? $r->ouvrir() : $r->fermer();

        return $r;
    }

    // --- Restaurateur : minimum de commande -----------------------------------

    public function testUneCommandeSousLeMinimumDuRestaurantNePeutPasEtreValidee(): void
    {
        $r = $this->restaurant(1500);
        $p = $r->ajouterProduit('Pizza', 'Bonne', 1200, Rubrique::Plats);
        $this->expectException(RegleMetierViolee::class);
        Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 1]], '2 rue B', $this->maintenant);
    }

    public function testUneCommandeQuiAtteintLeMinimumDuRestaurantPeutEtreValidee(): void
    {
        $r = $this->restaurant(1500);
        $p = $r->ajouterProduit('Pizza', 'Bonne', 1500, Rubrique::Plats);
        $c = Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 1]], '2 rue B', $this->maintenant);
        self::assertSame(1500, $c->getTotal());
    }

    public function testLeMinimumDUnRestaurantNAffectePasLesAutres(): void
    {
        $a = $this->restaurant(1000);
        $b = $this->restaurant(2000);
        $a->fixerMinimumCommande(1800);
        self::assertSame(2000, $b->getMinimumCommande());
    }

    // --- Restaurateur : carte -------------------------------------------------

    public function testUnProduitIncompletNePeutPasEtreAjouteALaCarte(): void
    {
        $this->expectException(RegleMetierViolee::class);
        $this->restaurant()->ajouterProduit('', 'desc', 900, Rubrique::Plats);
    }

    public function testUnProduitNePeutPasAvoirUnPrixNulOuNegatif(): void
    {
        $r = $this->restaurant();
        foreach ([0, -100] as $prix) {
            try {
                $r->ajouterProduit('Pizza', 'desc', $prix, Rubrique::Plats);
                self::fail('Un prix <= 0 aurait dû être refusé.');
            } catch (RegleMetierViolee) {
                self::assertTrue(true);
            }
        }
    }

    public function testLePrixModifieDUnProduitDoitResterSuperieurAZero(): void
    {
        $p = $this->restaurant()->ajouterProduit('Pizza', 'desc', 900, Rubrique::Plats);
        try {
            $p->changerPrix(0);
            self::fail();
        } catch (RegleMetierViolee) {
            self::assertSame(900, $p->getPrix(), 'L\'ancien prix est conservé.');
        }
    }

    public function testUnProduitMasqueNApparaitPlusDansLaCarte(): void
    {
        $r = $this->restaurant();
        $p = $r->ajouterProduit('Pizza', 'desc', 900, Rubrique::Plats);
        $p->masquer();
        self::assertSame([], $r->produitsVisibles());
    }

    public function testUnProduitMasqueNePeutPasEtreCommande(): void
    {
        $r = $this->restaurant(0);
        $p = $r->ajouterProduit('Pizza', 'desc', 900, Rubrique::Plats);
        $p->masquer();
        $this->expectException(RegleMetierViolee::class);
        Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 1]], '2 rue B', $this->maintenant);
    }

    // --- Ouverture ------------------------------------------------------------

    public function testAucuneCommandeNePeutEtreRealiseeSiLeRestaurantEstFerme(): void
    {
        $r = $this->restaurant(0, ouvert: false);
        $p = $r->ajouterProduit('Pizza', 'desc', 900, Rubrique::Plats);
        $this->expectException(RegleMetierViolee::class);
        Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 1]], '2 rue B', $this->maintenant);
    }

    public function testUnNouveauRestaurantEstFermeJusquAuMomentOuLeRestaurateurLOuvre(): void
    {
        $r = new Restaurant('X', 'adresse', 'Cuisine', 1000);
        self::assertFalse($r->estOuvert());
        $r->ouvrir();
        self::assertTrue($r->estOuvert());
    }

    // --- Commande -------------------------------------------------------------

    public function testUneCommandeTransmiseAUnRestaurantNeContientQueSesProduits(): void
    {
        $a = $this->restaurant(0);
        $b = $this->restaurant(0);
        $pb = $b->ajouterProduit('Sushi', 'desc', 900, Rubrique::Plats);
        $this->expectException(RegleMetierViolee::class);
        Commande::passer($this->compte(Role::Utilisateur), $a, [[$pb, 1]], '2 rue B', $this->maintenant);
    }

    public function testUneCommandeSansLigneNExistePas(): void
    {
        $this->expectException(RegleMetierViolee::class);
        Commande::passer($this->compte(Role::Utilisateur), $this->restaurant(0), [], '2 rue B', $this->maintenant);
    }

    public function testLeTotalEstLaSommeDesLignesQuantiteFoisPrixUnitaire(): void
    {
        $r = $this->restaurant(0);
        $p1 = $r->ajouterProduit('Pizza', 'd', 1099, Rubrique::Plats);
        $p2 = $r->ajouterProduit('Eau', 'd', 250, Rubrique::Boissons);
        $c = Commande::passer($this->compte(Role::Utilisateur), $r, [[$p1, 2], [$p2, 3]], '2 rue B', $this->maintenant);
        self::assertSame(2 * 1099 + 3 * 250, $c->getTotal());
    }

    public function testUneModificationDePrixNAffectePasUneCommandeDejaValidee(): void
    {
        $r = $this->restaurant(0);
        $p = $r->ajouterProduit('Pizza', 'd', 1000, Rubrique::Plats);
        $c = Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 2]], '2 rue B', $this->maintenant);
        $p->changerPrix(1500);
        self::assertSame(2000, $c->getTotal());
        self::assertSame(1000, $c->getLignes()->first()->getPrixUnitaire());
    }

    public function testSeulUnUtilisateurPeutPasserCommande(): void
    {
        $r = $this->restaurant(0);
        $p = $r->ajouterProduit('Pizza', 'd', 1000, Rubrique::Plats);
        foreach ([Role::Livreur, Role::Restaurateur, Role::Administrateur] as $role) {
            try {
                Commande::passer($this->compte($role), $r, [[$p, 1]], '2 rue B', $this->maintenant);
                self::fail('Le rôle ' . $role->value . ' ne doit pas pouvoir commander.');
            } catch (RegleMetierViolee) {
                self::assertTrue(true);
            }
        }
    }

    // --- Livraison ------------------------------------------------------------

    private function livraison(): Livraison
    {
        $r = $this->restaurant(0);
        $p = $r->ajouterProduit('Pizza', 'd', 1000, Rubrique::Plats);
        $restaurateur = $this->compte(Role::Restaurateur, 'resto-l@test.fr');
        $this->definirId($restaurateur, 70);
        $r->rattacherRestaurateur($restaurateur);
        $commande = Commande::passer($this->compte(Role::Utilisateur), $r, [[$p, 1]], '2 rue B', $this->maintenant);
        $commande->accepter($restaurateur, $this->maintenant); // R20 : pas de livreur avant l'acceptation

        return new Livraison($commande);
    }

    public function testUnLivreurPeutAccepterUneLivraisonDisponible(): void
    {
        $l = $this->livraison();
        $livreur = $this->compte(Role::Livreur, 'l@test.fr');
        $l->accepter($livreur, $this->maintenant);
        self::assertSame($livreur, $l->getLivreur());
    }

    public function testUneLivraisonDejaAccepteeNePeutPasEtreAccepteeUneSecondeFois(): void
    {
        $l = $this->livraison();
        $premier = $this->compte(Role::Livreur, 'l1@test.fr');
        $l->accepter($premier, $this->maintenant);
        try {
            $l->accepter($this->compte(Role::Livreur, 'l2@test.fr'), $this->maintenant);
            self::fail();
        } catch (RegleMetierViolee) {
            self::assertSame($premier, $l->getLivreur(), 'Elle reste attribuée au premier livreur.');
        }
    }

    public function testAccepterUneLivraisonNeChangeRienALaCommande(): void
    {
        $l = $this->livraison();
        $total = $l->getCommande()->getTotal();
        $adresse = $l->getCommande()->getAdresseLivraison();
        $l->accepter($this->compte(Role::Livreur), $this->maintenant);
        self::assertSame($total, $l->getCommande()->getTotal());
        self::assertSame($adresse, $l->getCommande()->getAdresseLivraison());
    }

    public function testLeLivreurVoitLesAdressesDuRestaurantEtDeLaLivraison(): void
    {
        $l = $this->livraison();
        self::assertSame('1 rue A, Lyon', $l->adresseRestaurant());
        self::assertSame('2 rue B', $l->adresseLivraison());
    }

    public function testSeulUnLivreurPeutAccepterUneLivraison(): void
    {
        $this->expectException(RegleMetierViolee::class);
        $this->livraison()->accepter($this->compte(Role::Utilisateur), $this->maintenant);
    }

    // --- Divers ---------------------------------------------------------------

    public function testLesMontantsSontExactsAuCentime(): void
    {
        self::assertSame(1999, Argent::enCentimes('19,99'));
        self::assertSame(1500, Argent::enCentimes('15'));
        self::assertSame('15,00 €', Argent::format(1500));
        $this->expectException(RegleMetierViolee::class);
        Argent::enCentimes('abc');
    }

    // --- Annulation par le client (Miro, cas pratique : R32 à R46) -----------------------------

    /** @return array{0: Commande, 1: Compte, 2: Compte} commande de 11 € + 2,99 € de livraison, le client et le restaurateur */
    private function commandeAnnulable(int $reduction = 0): array
    {
        $r = $this->restaurant(0);
        $restaurateur = $this->compte(Role::Restaurateur, 'resto@test.fr');
        $this->definirId($restaurateur, 7);
        $r->rattacherRestaurateur($restaurateur);
        $client = $this->compte(Role::Utilisateur, 'client@test.fr');
        $this->definirId($client, 3);
        $p = $r->ajouterProduit('Pizza', 'Bonne', 1100, Rubrique::Plats);

        return [Commande::passer($client, $r, [[$p, 1]], '2 rue B', $this->maintenant, $reduction, $reduction > 0 ? 'PIZZA5' : null), $client, $restaurateur];
    }

    private function definirId(object $objet, int $id): void
    {
        $p = new \ReflectionProperty($objet, 'id');
        $p->setValue($objet, $id);
    }

    public function testUnClientPeutAnnulerUneCommandeNonRecuperee(): void
    {
        [$c, $client] = $this->commandeAnnulable();
        $c->annulerParLeClient($client, MotifAnnulation::AutreRaison, $this->maintenant);
        self::assertSame(EtatCommande::Annulee, $c->getEtat());
    }

    public function testUnClientNePeutPlusAnnulerUneCommandeRecuperee(): void
    {
        [$c, $client, $restaurateur] = $this->commandeAnnulable();
        $c->accepter($restaurateur, $this->maintenant);
        $c->marquerRecuperee($this->maintenant);
        $this->expectException(RegleMetierViolee::class);
        $this->expectExceptionMessageMatches('/récupérée/');
        $c->annulerParLeClient($client, MotifAnnulation::AutreRaison, $this->maintenant);
    }

    public function testUneCommandeDejaAnnuleeNePeutPasEtreAnnuleeUneSecondeFois(): void
    {
        [$c, $client] = $this->commandeAnnulable();
        $c->annulerParLeClient($client, MotifAnnulation::AutreRaison, $this->maintenant);
        $this->expectException(RegleMetierViolee::class);
        $c->annulerParLeClient($client, MotifAnnulation::AutreRaison, $this->maintenant);
    }

    public function testUnClientNAnnulePasLaCommandeDUnAutre(): void
    {
        [$c] = $this->commandeAnnulable();
        $autre = $this->compte(Role::Utilisateur, 'autre@test.fr');
        $this->definirId($autre, 99);
        $this->expectException(RegleMetierViolee::class);
        $c->annulerParLeClient($autre, MotifAnnulation::AutreRaison, $this->maintenant);
    }

    public function testUneAnnulationSansMotifEstRefusee(): void
    {
        [$c, $client] = $this->commandeAnnulable();
        $this->expectException(RegleMetierViolee::class);
        $c->annulerParLeClient($client, null, $this->maintenant);
    }

    public function testUnMotifHorsListeEstRefuse(): void
    {
        $this->expectException(RegleMetierViolee::class);
        MotifAnnulation::depuisSaisie('je-n-ai-plus-faim');
    }

    public function testChacunDesTroisMotifsEstAccepte(): void
    {
        foreach (['attente_trop_longue', 'erreur_dans_ma_commande', 'autre_raison'] as $saisie) {
            self::assertInstanceOf(MotifAnnulation::class, MotifAnnulation::depuisSaisie($saisie));
        }
    }

    public function testUneAnnulationAvantAcceptationRembourseToutCeQueLeClientAPaye(): void
    {
        [$c, $client] = $this->commandeAnnulable(500); // plats 11,00 − 5,00 + livraison 2,99
        $evenement = $c->annulerParLeClient($client, MotifAnnulation::AttenteTropLongue, $this->maintenant);
        self::assertFalse($evenement->apresAcceptation);
        self::assertSame(1100 - 500 + 299, $evenement->montantPaye);
    }

    public function testLaReductionNeRendJamaisLesPlatsNegatifsNiNeToucheLaLivraison(): void
    {
        [$c] = $this->commandeAnnulable(5000);
        self::assertSame(1100, $c->getReduction());
        self::assertSame(299, $c->montantPaye());
    }

    public function testUneAnnulationApresAcceptationSignaleLAcceptation(): void
    {
        [$c, $client, $restaurateur] = $this->commandeAnnulable();
        $c->accepter($restaurateur, $this->maintenant);
        $evenement = $c->annulerParLeClient($client, MotifAnnulation::ErreurDansMaCommande, $this->maintenant);
        self::assertTrue($evenement->apresAcceptation);
        self::assertSame(1100, $evenement->montantPlats);
        self::assertSame(299, $evenement->fraisLivraison);
    }

    public function testSeulLeRestaurateurDeLaCommandeLAccepte(): void
    {
        [$c] = $this->commandeAnnulable();
        $autre = $this->compte(Role::Restaurateur, 'autre@test.fr');
        $this->definirId($autre, 8);
        $this->expectException(RegleMetierViolee::class);
        $c->accepter($autre, $this->maintenant);
    }

    public function testUneCommandeAnnuleeNePeutPasEtreDeclareeLivree(): void
    {
        [$c, $client] = $this->commandeAnnulable();
        $c->annulerParLeClient($client, MotifAnnulation::AutreRaison, $this->maintenant);
        $this->expectException(RegleMetierViolee::class);
        $c->marquerLivree($this->maintenant);
    }

    public function testUneLivraisonAnnuleeAvecLivreurAttribueApresAcceptationDonneUneIndemniteDeDeuxEuros(): void
    {
        [$c, , $restaurateur] = $this->commandeAnnulable();
        $livreur = $this->compte(Role::Livreur, 'liv@test.fr');
        $c->accepter($restaurateur, $this->maintenant);
        $l = new Livraison($c);
        $l->accepter($livreur, $this->maintenant);
        $l->annulerAvecLaCommande(true);
        self::assertTrue($l->estAnnulee());
        self::assertTrue($l->livreurEstPrevenu());
        self::assertSame(200, $l->getIndemniteAnnulation());
        self::assertTrue($l->livreurEstLibere()); // R23
    }

    public function testAucuneIndemniteSansLivreurAttribue(): void
    {
        [$c] = $this->commandeAnnulable();
        $l = new Livraison($c);
        $l->annulerAvecLaCommande(true);
        self::assertSame(0, $l->getIndemniteAnnulation());
    }

    public function testUnLivreurNEstPasAttribueAvantLAcceptationDuRestaurant(): void
    {
        [$c] = $this->commandeAnnulable();
        $this->expectException(RegleMetierViolee::class);
        $this->expectExceptionMessageMatches('/pas encore accepté/');
        (new Livraison($c))->accepter($this->compte(Role::Livreur, 'liv@test.fr'), $this->maintenant);
    }

    public function testUneCommandeSansReponseDepuisTroisMinutesEstAnnuleeAutomatiquementEtRembourseeEnEntier(): void
    {
        [$c] = $this->commandeAnnulable(500);
        $evenement = $c->annulerAutomatiquement($this->maintenant->modify('+3 minutes'));
        self::assertTrue($c->estAnnulee());
        self::assertTrue($evenement->automatique);
        self::assertNull($evenement->motif); // R46
        self::assertFalse($evenement->apresAcceptation);
        self::assertSame(899, $evenement->montantPaye);
    }

    public function testUneCommandeNEstPasAnnuleeAutomatiquementAvantTroisMinutes(): void
    {
        [$c] = $this->commandeAnnulable();
        $this->expectException(RegleMetierViolee::class);
        $c->annulerAutomatiquement($this->maintenant->modify('+2 minutes 59 seconds'));
    }

    public function testUneCommandeDejaAccepteeNEstPasAnnuleeAuBoutDeTroisMinutes(): void
    {
        [$c, , $restaurateur] = $this->commandeAnnulable();
        $c->accepter($restaurateur, $this->maintenant->modify('+1 minute'));
        try {
            $c->annulerAutomatiquement($this->maintenant->modify('+10 minutes'));
            self::fail();
        } catch (RegleMetierViolee $e) {
            self::assertSame('R30', $e->regle);
            self::assertSame(EtatCommande::Acceptee, $c->getEtat());
        }
    }

    public function testUneCommandeLivreeNePeutPasEtreDeclareeLivreeUneSecondeFois(): void
    {
        [$c, , $restaurateur] = $this->commandeAnnulable();
        $c->accepter($restaurateur, $this->maintenant);
        $c->marquerRecuperee($this->maintenant);
        $evenement = $c->marquerLivree($this->maintenant);
        self::assertSame(1100, $evenement->montantPlats);
        $this->expectException(RegleMetierViolee::class);
        $c->marquerLivree($this->maintenant);
    }

    public function testUneLivraisonAnnuleeNePeutPlusEtreAcceptee(): void
    {
        [$c] = $this->commandeAnnulable();
        $l = new Livraison($c);
        $l->annulerAvecLaCommande(false);
        $this->expectException(RegleMetierViolee::class);
        $l->accepter($this->compte(Role::Livreur, 'liv@test.fr'), $this->maintenant);
    }

    public function testUnCodePromoEstRemisEnFormeEtRefuseSiInvalide(): void
    {
        self::assertSame('PIZZA5', CodePromo::depuis('  pizza5 ')->valeur);
        foreach (['', 'PIZ ZA', 'PIZZA-5', str_repeat('A', 21)] as $mauvais) {
            try {
                CodePromo::depuis($mauvais);
                self::fail($mauvais);
            } catch (RegleMetierViolee) {
                self::assertTrue(true);
            }
        }
    }
}
