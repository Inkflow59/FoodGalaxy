<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Identity\Infrastructure\CompteRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CreerCompte
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CompteRepository $comptes,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    /** Inscription libre : uniquement pour un utilisateur (Miro Utilisateur R1 ; Restaurateur R6 ; Livreur RL8). */
    public function inscrireUtilisateur(string $nom, string $prenom, string $email, string $motDePasse): Compte
    {
        return $this->creer($nom, $prenom, $email, $motDePasse, Role::Utilisateur);
    }

    /** Création par l'administrateur : restaurateur (Admin R3), livreur (déduit, à valider : RL P6) ou administrateur. */
    public function creerParAdministrateur(Compte $admin, string $nom, string $prenom, string $email, string $motDePasse, Role $role): Compte
    {
        if (!$admin->aLeRole(Role::Administrateur)) {
            throw new RegleMetierViolee('Seul un administrateur peut créer ce compte.', 'Restaurateur R6');
        }

        return $this->creer($nom, $prenom, $email, $motDePasse, $role);
    }

    /** Pour la ligne de commande de création du premier administrateur. */
    public function creerAdministrateurInitial(string $nom, string $prenom, string $email, string $motDePasse): Compte
    {
        return $this->creer($nom, $prenom, $email, $motDePasse, Role::Administrateur);
    }

    private function creer(string $nom, string $prenom, string $email, string $motDePasse, Role $role): Compte
    {
        if (mb_strlen($motDePasse) < 8) {
            throw new RegleMetierViolee('Le mot de passe doit contenir au moins 8 caractères (à valider).');
        }
        if ($this->comptes->findOneBy(['email' => mb_strtolower(trim($email))]) !== null) {
            throw new RegleMetierViolee('Un compte existe déjà avec cet email.');
        }
        $compte = new Compte($email, $nom, $prenom, '', $role);
        $compte = new Compte($email, $nom, $prenom, $this->hasher->hashPassword($compte, $motDePasse), $role);
        $this->em->persist($compte);
        $this->em->flush();

        return $compte;
    }
}
