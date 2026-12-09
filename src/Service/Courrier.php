<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoi des e-mails de l'application (§9) : synchrone, sujet traduit et préfixé « [2CA] », version HTML et version
 * texte tirées de templates/emails/<modele>.html.twig et .txt.twig. L'expéditeur est fixé par la configuration
 * (MAILER_EXPEDITEUR, mailer.yaml).
 */
final readonly class Courrier
{
    public const string PREFIXE_SUJET = '[2CA] ';

    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $traducteur,
    ) {
    }

    /**
     * @param string               $sujet    clé de traduction du sujet
     * @param array<string, mixed> $contexte variables des gabarits ; « sujet » y est ajouté
     *
     * @throws \Symfony\Component\Mailer\Exception\TransportExceptionInterface si le serveur SMTP refuse l'envoi
     */
    public function envoyer(Address $destinataire, string $sujet, string $modele, array $contexte = []): void
    {
        $sujetTraduit = self::PREFIXE_SUJET.$this->traducteur->trans($sujet);

        $this->mailer->send((new TemplatedEmail())
            ->to($destinataire)
            ->subject($sujetTraduit)
            ->htmlTemplate('emails/'.$modele.'.html.twig')
            ->textTemplate('emails/'.$modele.'.txt.twig')
            ->context(['sujet' => $sujetTraduit] + $contexte));
    }
}
