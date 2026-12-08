<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'jadica:utilisateur:creer', description: 'Crée un compte utilisateur (le mot de passe est demandé de façon masquée)')]
final readonly class CreerUtilisateurCommand
{
    public function __construct(
        private UtilisateurRepository $depot,
        private UserPasswordHasherInterface $hacheur,
        private ValidatorInterface $validateur,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse e-mail, qui sert d\'identifiant')] string $email,
        #[Argument('Prénom')] string $prenom,
        #[Argument('Nom')] string $nom,
        #[Option('Rôle à attribuer : client, chef ou admin', shortcut: 'r')] ?string $role = null,
    ): int {
        $roles = [
            'client' => Utilisateur::ROLE_CLIENT,
            'chef' => Utilisateur::ROLE_CHEF,
            'admin' => Utilisateur::ROLE_ADMIN,
        ];

        if (null !== $role && !\array_key_exists($role, $roles)) {
            $io->error('Rôle inconnu. Valeurs possibles : client, chef, admin.');

            return Command::INVALID;
        }

        $motDePasse = $io->askHidden('Mot de passe');
        if (!\is_string($motDePasse) || mb_strlen($motDePasse) < 8) {
            $io->error('Le mot de passe doit contenir au moins 8 caractères.');

            return Command::INVALID;
        }

        $utilisateur = (new Utilisateur())
            ->setEmail($email)
            ->setPrenom($prenom)
            ->setNom($nom)
            ->setRoles(null === $role ? [] : [$roles[$role]]);
        $utilisateur->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse));

        $erreurs = $this->validateur->validate($utilisateur);
        if (\count($erreurs) > 0) {
            foreach ($erreurs as $erreur) {
                $io->error($erreur->getPropertyPath().' : '.$erreur->getMessage());
            }

            return Command::FAILURE;
        }

        $this->depot->enregistrer($utilisateur);
        $io->success(\sprintf('Compte créé pour %s.', $utilisateur->getEmail()));

        return Command::SUCCESS;
    }
}
