<?php

declare(strict_types=1);

namespace App\Commande\Domain;

use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Commande\Infrastructure\CommandeRepository;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Shared\Domain\Argent;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commande validée : immuable (aucun setter). Porte une adresse de livraison saisie à la validation
 * (déduction à valider : l'inscription ne demande pas d'adresse, cf. Livreur P2).
 */
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\Table(name: 'commande')]
class Commande
{
    /** Frais de livraison forfaitaires : 2,99 € (R13). */
    public const FRAIS_LIVRAISON = 299;

    /** Sans réponse du restaurant au bout de ce délai, la commande est annulée par FoodGalaxy (R16b). */
    public const DELAI_REPONSE = 'PT3M';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Compte::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Compte $utilisateur;

    #[ORM\ManyToOne(targetEntity: Restaurant::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Restaurant $restaurant;

    #[ORM\Column(name: 'adresse_livraison', length: 255)]
    private string $adresseLivraison;

    #[ORM\Column(name: 'passee_le')]
    private \DateTimeImmutable $passeeLe;

    /** Somme des lignes, en centimes. */
    #[ORM\Column]
    private int $total;

    #[ORM\Column(name: 'frais_livraison')]
    private int $fraisLivraison = self::FRAIS_LIVRAISON;

    /** Réduction du code promo, en centimes, retirée des plats seulement (R14a à R14c). */
    #[ORM\Column]
    private int $reduction = 0;

    #[ORM\Column(name: 'code_promo', length: 20, nullable: true)]
    private ?string $codePromo = null;

    #[ORM\Column(length: 20, enumType: EtatCommande::class)]
    private EtatCommande $etat = EtatCommande::Passee;

    #[ORM\Column(name: 'acceptee_le', nullable: true)]
    private ?\DateTimeImmutable $accepteeLe = null;

    #[ORM\Column(name: 'recuperee_le', nullable: true)]
    private ?\DateTimeImmutable $recupereeLe = null;

    #[ORM\Column(name: 'livree_le', nullable: true)]
    private ?\DateTimeImmutable $livreeLe = null;

    #[ORM\Column(name: 'annulee_le', nullable: true)]
    private ?\DateTimeImmutable $annuleeLe = null;

    #[ORM\Column(name: 'motif_annulation', length: 30, nullable: true, enumType: MotifAnnulation::class)]
    private ?MotifAnnulation $motifAnnulation = null;

    /** @var Collection<int, LigneCommande> */
    #[ORM\OneToMany(targetEntity: LigneCommande::class, mappedBy: 'commande', cascade: ['persist'])]
    private Collection $lignes;

    private function __construct(Compte $utilisateur, Restaurant $restaurant, string $adresse, \DateTimeImmutable $date)
    {
        $this->utilisateur = $utilisateur;
        $this->restaurant = $restaurant;
        $this->adresseLivraison = $adresse;
        $this->passeeLe = $date;
        $this->lignes = new ArrayCollection();
        $this->total = 0;
    }

    /**
     * Valide un panier. Toutes les règles de validation sont ici.
     *
     * @param list<array{0: Produit, 1: int}> $demandes couples [produit, quantité]
     * @param int $reduction réduction du code promo (déjà vérifiée par le contexte Promotions), en centimes
     */
    public static function passer(Compte $utilisateur, Restaurant $restaurant, array $demandes, string $adresseLivraison, \DateTimeImmutable $date, int $reduction = 0, ?string $codePromo = null): self
    {
        if (!$utilisateur->aLeRole(Role::Utilisateur)) {
            throw new RegleMetierViolee('Seul un utilisateur connecté peut passer commande.', 'Utilisateur R7');
        }
        if (!$restaurant->estOuvert()) {
            throw new RegleMetierViolee('Ce restaurant est fermé : aucune commande possible.', 'Restaurateur R16');
        }
        if (trim($adresseLivraison) === '') {
            throw new RegleMetierViolee('L\'adresse de livraison est obligatoire (à valider).', 'Livreur P2');
        }
        if ($demandes === []) {
            throw new RegleMetierViolee('Une commande contient au moins une ligne.', 'Annexe D');
        }

        $commande = new self($utilisateur, $restaurant, trim($adresseLivraison), $date);
        foreach ($demandes as [$produit, $quantite]) {
            if ($produit->getRestaurant() !== $restaurant) {
                throw new RegleMetierViolee('Une commande ne porte que sur les produits d\'un seul restaurant.', 'Restaurateur R20');
            }
            if ($produit->estMasque()) {
                throw new RegleMetierViolee(sprintf('« %s » n\'est plus disponible.', $produit->getNom()), 'Restaurateur R14');
            }
            $ligne = new LigneCommande($commande, $produit, $quantite);
            $commande->lignes->add($ligne);
            $commande->total += $ligne->sousTotal();
        }

        // Minimum calculé sur le seul prix des produits (contrat C 4.3). Atteindre le minimum suffit (15 € → valide).
        if ($commande->total < $restaurant->getMinimumCommande()) {
            throw new RegleMetierViolee(sprintf(
                'Commande de %s inférieure au minimum du restaurant (%s).',
                Argent::format($commande->total),
                Argent::format($restaurant->getMinimumCommande())
            ), 'Restaurateur R5');
        }

        // R14c : la réduction ne rend jamais les plats négatifs ; R14b : elle ne touche pas la livraison.
        $commande->reduction = min(max(0, $reduction), $commande->total);
        $commande->codePromo = $commande->reduction > 0 ? $codePromo : null;

        return $commande;
    }

    // --- Cycle de vie : seule la commande change son état (atelier 3, exercice 3) --------------

    /** R16a : le restaurant de la commande l'accepte. */
    public function accepter(Compte $restaurateur, \DateTimeImmutable $quand): void
    {
        if (!self::memeCompte($this->restaurant->getRestaurateur(), $restaurateur)) {
            throw new RegleMetierViolee('Cette commande ne concerne pas votre restaurant.', 'Restaurateur R7');
        }
        if ($this->etat !== EtatCommande::Passee) {
            throw new RegleMetierViolee(sprintf('Cette commande ne peut plus être acceptée (%s).', mb_strtolower($this->etat->libelle())), 'R30');
        }
        $this->etat = EtatCommande::Acceptee;
        $this->accepteeLe = $quand;
    }

    /** R45 : le livreur indique qu'il a récupéré la commande. Seulement après l'acceptation (R20) et si elle n'est pas annulée (R24). */
    public function marquerRecuperee(\DateTimeImmutable $quand): void
    {
        if ($this->etat === EtatCommande::Annulee) {
            throw new RegleMetierViolee('Cette commande a été annulée : elle ne peut pas être récupérée.', 'R24');
        }
        if ($this->etat !== EtatCommande::Acceptee) {
            throw new RegleMetierViolee('Une commande ne peut être récupérée qu\'après son acceptation par le restaurant, et une seule fois.', 'R20');
        }
        $this->etat = EtatCommande::Recuperee;
        $this->recupereeLe = $quand;
    }

    /** R18 : le livreur l'indique, mais seule la commande enregistre « livrée ». R24 : refusé si annulée. R31 : refusé si déjà livrée. */
    public function marquerLivree(\DateTimeImmutable $quand): CommandeLivree
    {
        if ($this->etat === EtatCommande::Annulee) {
            throw new RegleMetierViolee('Cette commande a été annulée : elle ne peut pas être livrée.', 'R24');
        }
        if ($this->etat === EtatCommande::Livree) {
            throw new RegleMetierViolee('Cette commande est déjà livrée.', 'R31');
        }
        if ($this->etat !== EtatCommande::Recuperee) {
            throw new RegleMetierViolee('Une commande doit être récupérée avant d\'être livrée.', 'R45');
        }
        $this->etat = EtatCommande::Livree;
        $this->livreeLe = $quand;

        return new CommandeLivree((int) $this->id, (int) $this->restaurant->getId(), $this->total, $quand);
    }

    /**
     * R16b/R16c : FoodGalaxy annule seule la commande restée 3 minutes sans réponse du restaurant. R30 : une commande
     * déjà acceptée n'est pas annulée ainsi. R46 : pas de motif. Remboursée en entier, code rendu (avant l'acceptation).
     */
    public function annulerAutomatiquement(\DateTimeImmutable $maintenant): CommandeAnnuleeParLeClient
    {
        if ($this->etat === EtatCommande::Annulee) {
            throw new RegleMetierViolee('Cette commande est déjà annulée.', 'R44');
        }
        if ($this->etat !== EtatCommande::Passee) {
            throw new RegleMetierViolee('Le restaurant a répondu : la commande n\'est pas annulée automatiquement.', 'R30');
        }
        if ($maintenant < $this->passeeLe->add(new \DateInterval(self::DELAI_REPONSE))) {
            throw new RegleMetierViolee('Le restaurant a encore 3 minutes pour répondre.', 'R16b');
        }
        $this->etat = EtatCommande::Annulee;
        $this->annuleeLe = $maintenant;

        return $this->evenementAnnulation(null, false, $maintenant, true);
    }

    /**
     * Annulation par le client (R32 à R46). La première action enregistrée gagne : une commande déjà
     * récupérée, livrée ou annulée refuse. Retourne l'événement auquel les autres contextes réagissent.
     */
    public function annulerParLeClient(Compte $client, ?MotifAnnulation $motif, \DateTimeImmutable $quand): CommandeAnnuleeParLeClient
    {
        if (!self::memeCompte($this->utilisateur, $client)) {
            throw new RegleMetierViolee('Vous ne pouvez annuler que vos propres commandes.', 'Utilisateur R6');
        }
        if ($motif === null) {
            throw new RegleMetierViolee('Choisissez un motif pour annuler votre commande.', 'R39');
        }
        if ($this->etat === EtatCommande::Annulee) {
            throw new RegleMetierViolee('Cette commande est déjà annulée.', 'R44');
        }
        if ($this->etat === EtatCommande::Recuperee || $this->etat === EtatCommande::Livree) {
            throw new RegleMetierViolee('Cette commande a été récupérée par un livreur : elle ne peut plus être annulée.', 'R33');
        }

        $apresAcceptation = $this->etat === EtatCommande::Acceptee;
        $this->etat = EtatCommande::Annulee;
        $this->annuleeLe = $quand;
        $this->motifAnnulation = $motif;

        return $this->evenementAnnulation($motif, $apresAcceptation, $quand, false);
    }

    private function evenementAnnulation(?MotifAnnulation $motif, bool $apresAcceptation, \DateTimeImmutable $quand, bool $automatique): CommandeAnnuleeParLeClient
    {
        return new CommandeAnnuleeParLeClient(
            (int) $this->id,
            (int) $this->utilisateur->getId(),
            (int) $this->restaurant->getId(),
            $motif,
            $this->montantPaye(),
            $this->total,
            $this->fraisLivraison,
            $this->codePromo,
            $apresAcceptation,
            $quand,
            $automatique,
        );
    }

    private static function memeCompte(?Compte $a, Compte $b): bool
    {
        return $a !== null && ($a === $b || ($a->getId() !== null && $a->getId() === $b->getId()));
    }

    /** Ce que le client a réellement payé : plats après réduction, plus la livraison (point ouvert : remboursement intégral avec code promo). */
    public function montantPaye(): int
    {
        return $this->total - $this->reduction + $this->fraisLivraison;
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Compte { return $this->utilisateur; }
    public function getRestaurant(): Restaurant { return $this->restaurant; }
    public function getAdresseLivraison(): string { return $this->adresseLivraison; }
    public function getPasseeLe(): \DateTimeImmutable { return $this->passeeLe; }
    public function getTotal(): int { return $this->total; }
    public function getFraisLivraison(): int { return $this->fraisLivraison; }
    public function getReduction(): int { return $this->reduction; }
    public function getCodePromo(): ?string { return $this->codePromo; }
    public function getEtat(): EtatCommande { return $this->etat; }
    public function getAccepteeLe(): ?\DateTimeImmutable { return $this->accepteeLe; }
    public function getAnnuleeLe(): ?\DateTimeImmutable { return $this->annuleeLe; }
    public function getMotifAnnulation(): ?MotifAnnulation { return $this->motifAnnulation; }
    public function estAnnuleeAutomatiquement(): bool { return $this->etat === EtatCommande::Annulee && $this->motifAnnulation === null; }
    public function estAnnulee(): bool { return $this->etat === EtatCommande::Annulee; }

    /** R32/R33 : annulable tant qu'un livreur ne l'a pas récupérée. */
    public function estAnnulable(): bool { return $this->etat === EtatCommande::Passee || $this->etat === EtatCommande::Acceptee; }

    /** @return Collection<int, LigneCommande> */
    public function getLignes(): Collection { return $this->lignes; }
}
