<?php

declare(strict_types=1);

namespace App\Promotions\Application;

use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Promotions\Domain\CodePromo;
use App\Promotions\Domain\Promotion;
use App\Promotions\Domain\UtilisationCode;
use App\Promotions\Infrastructure\PromotionRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\EntityManagerInterface;

final class GestionPromotions
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PromotionRepository $promotions,
    ) {
    }

    public function creer(Compte $admin, string $code, int $reduction): Promotion
    {
        if (!$admin->aLeRole(Role::Administrateur)) {
            throw new RegleMetierViolee('Seul un administrateur crée une promotion.', 'Promotions');
        }
        $promotion = new Promotion(CodePromo::depuis($code), $reduction);
        $this->em->persist($promotion);
        $this->em->flush();

        return $promotion;
    }

    /** Retrouve la promotion d'un code et vérifie que ce client peut l'utiliser (code inexistant ou déjà utilisé : règle de la promotion). */
    public function verifier(string $saisie, Compte $utilisateur): Promotion
    {
        $promotion = $this->promotions->parCode(CodePromo::depuis($saisie));
        if ($promotion === null) {
            throw new RegleMetierViolee('Ce code promo n\'existe pas.', 'Promotions');
        }
        $dejaUtilise = $this->em->getRepository(UtilisationCode::class)->findOneBy([
            'promotion' => $promotion, 'utilisateurId' => $utilisateur->getId(), 'rendue' => false,
        ]);
        if ($dejaUtilise !== null) {
            throw new RegleMetierViolee('Vous avez déjà utilisé ce code promo.', 'Promotions');
        }

        return $promotion;
    }

    /** Enregistre l'utilisation du code par une commande déjà persistée (R14d : un seul code par commande). */
    public function enregistrerUtilisation(Promotion $promotion, Compte $utilisateur, int $commandeId): void
    {
        $this->em->persist(new UtilisationCode($promotion, (int) $utilisateur->getId(), $commandeId));
    }
}
