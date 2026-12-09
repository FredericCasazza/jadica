<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Pose une question au gestionnaire de décisions de Symfony (hiérarchie des rôles et Voters de l'application),
 * pour un utilisateur connecté ou un visiteur anonyme (null). Les objets ne sont pas enregistrés en base.
 */
trait DecisionsTrait
{
    private function accorde(?Utilisateur $utilisateur, string $attribut, mixed $sujet = null): bool
    {
        $jeton = null === $utilisateur ? new NullToken() : new UsernamePasswordToken($utilisateur, 'principal', $utilisateur->getRoles());

        /** @var AccessDecisionManagerInterface $decideur */
        $decideur = self::getContainer()->get('security.access.decision_manager');

        return $decideur->decide($jeton, [$attribut], $sujet);
    }

    /**
     * Les profils de §5, avec les cas limites : sans établissement, établissement désactivé, compte désactivé.
     *
     * @return array<string, Utilisateur|null>
     */
    private static function profils(Etablissement $etablissement): array
    {
        $etablissementFerme = (new Etablissement())->setLibelle('Fermé')->setActif(false);

        return [
            'anonyme' => null,
            'utilisateur' => self::compte([]),
            'client' => self::compte([Utilisateur::ROLE_CLIENT], $etablissement),
            'client sans établissement' => self::compte([Utilisateur::ROLE_CLIENT]),
            'client d\'un établissement désactivé' => self::compte([Utilisateur::ROLE_CLIENT], $etablissementFerme),
            'client désactivé' => self::compte([Utilisateur::ROLE_CLIENT], $etablissement, false),
            'chef' => self::compte([Utilisateur::ROLE_CHEF], $etablissement),
            'chef sans établissement' => self::compte([Utilisateur::ROLE_CHEF]),
            'chef désactivé' => self::compte([Utilisateur::ROLE_CHEF], $etablissement, false),
            'administrateur' => self::compte([Utilisateur::ROLE_ADMIN], $etablissement),
            'administrateur sans établissement' => self::compte([Utilisateur::ROLE_ADMIN]),
            'administrateur désactivé' => self::compte([Utilisateur::ROLE_ADMIN], $etablissement, false),
        ];
    }

    /** @param list<string> $roles */
    private static function compte(array $roles, ?Etablissement $rattachement = null, bool $actif = true): Utilisateur
    {
        return (new Utilisateur())->setEmail(uniqid('compte', true).'@exemple.fr')->setRoles($roles)
            ->setEtablissement($rattachement)->setActif($actif);
    }
}
