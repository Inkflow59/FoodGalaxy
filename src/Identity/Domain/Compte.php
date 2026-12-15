<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Infrastructure\CompteRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Compte d'accès à la plateforme. Un compte = un seul rôle (déduction, à valider). */
#[ORM\Entity(repositoryClass: CompteRepository::class)]
#[ORM\Table(name: 'compte')]
#[ORM\UniqueConstraint(name: 'uniq_compte_email', columns: ['email'])]
class Compte implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 100)]
    private string $nom;

    #[ORM\Column(length: 100)]
    private string $prenom;

    #[ORM\Column(name: 'mot_de_passe')]
    private string $motDePasse;

    #[ORM\Column(enumType: Role::class, length: 30)]
    private Role $role;

    /** @param string $motDePasseHache mot de passe déjà haché */
    public function __construct(string $email, string $nom, string $prenom, string $motDePasseHache, Role $role)
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierViolee('Adresse email invalide.');
        }
        if (trim($nom) === '' || trim($prenom) === '') {
            throw new RegleMetierViolee('Le nom et le prénom sont obligatoires.', 'Annexe A');
        }
        $this->email = $email;
        $this->nom = trim($nom);
        $this->prenom = trim($prenom);
        $this->motDePasse = $motDePasseHache;
        $this->role = $role;
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function getNom(): string { return $this->nom; }
    public function getPrenom(): string { return $this->prenom; }
    public function getRole(): Role { return $this->role; }
    public function aLeRole(Role $role): bool { return $this->role === $role; }
    public function getPassword(): string { return $this->motDePasse; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return [$this->role->value]; }
    public function eraseCredentials(): void {}
}
