<?php

declare(strict_types=1);

namespace App\Twig\Composants;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;
use Symfony\UX\TwigComponent\Attribute\PostMount;

/**
 * Pictogramme au trait (maquette, docs/maquette/js/ui.js), décoratif : <twig:Icone nom="cal" taille="16" />.
 */
#[AsTwigComponent('Icone')]
final class Icone
{
    public const array CHEMINS = [
        'home' => 'M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1z',
        'cal' => 'M5 6h14a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Zm-1 4h16M8 3v4m8-4v4',
        'bag' => 'M5 8h14l-1 12H6zm4 0V6a3 3 0 0 1 6 0v2',
        'list' => 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0',
        'users' => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-6 9a6 6 0 0 1 12 0m1-9a3 3 0 1 0 0-6m2 15h3a5.5 5.5 0 0 0-4-5.3',
        'left' => 'm15 5-7 7 7 7',
        'right' => 'm9 5 7 7-7 7',
        'down' => 'm6 9 6 6 6-6',
        'up' => 'm6 15 6-6 6 6',
        'check' => 'm5 12.5 4.5 4.5L19 7.5',
        'x' => 'M6 6l12 12M18 6 6 18',
        'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13v4.5l3 2',
        'alert' => 'M12 4 2.8 19.5h18.4zm0 6v4m0 3h.01',
        'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-10v5m0-8h.01',
        'bell' => 'M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15zm4 4h4',
        'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm9 2-4-4',
        'plus' => 'M12 5v14M5 12h14',
        'minus' => 'M5 12h14',
        'filter' => 'M4 5h16l-6 7.5V19l-4 1.5v-8z',
        'download' => 'M12 4v11m-4.5-4.5L12 15l4.5-4.5M5 20h14',
        'printer' => 'M7 9V4h10v5M7 17H5v-7a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v7h-2M7 14h10v6H7z',
        'building' => 'M4 21V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v16m0-11h4a1 1 0 0 1 1 1v10M3 21h18M8 8h3m-3 4h3m-3 4h3',
        'plate' => 'M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm0-4a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
        'chart' => 'M4 20h16M7 16v-5m5 5V7m5 9v-8',
        'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14.5 3h-4l-.4 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2l.4 2.6h4l.4-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z',
        'leaf' => 'M5 19c0-8 5-13 14-14-1 9-6 14-14 14Zm0 0 7-7',
        'edit' => 'M4 20h4L19 9l-4-4L4 16zm9-13 4 4',
        'trash' => 'M5 7h14m-9 0V4h4v3m-7 0 1 13h8l1-13',
        'copy' => 'M9 9h10v11H9zM5 15V4h10',
        'eye' => 'M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Zm9.5 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'menu' => 'M4 7h16M4 12h16M4 17h16',
        'logout' => 'M10 5H5v14h5m4-11 4 4-4 4m4-4H9',
        'star' => 'm12 4 2.4 5 5.4.6-4 3.7 1.1 5.4L12 16l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6z',
        'send' => 'M4 12 20 4l-6 16-3-7z',
        'swap' => 'M7 7h12l-3-3m3 13H5l3 3',
        'ticket' => 'M4 7h16v3a2 2 0 0 0 0 4v3H4v-3a2 2 0 0 0 0-4zm10 0v10',
        'pin' => 'M12 21s-7-6.5-7-12a7 7 0 0 1 14 0c0 5.5-7 12-7 12Zm0-9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z',
        'mail' => 'M4 6h16v12H4zm0 0 8 7 8-7',
        'doc' => 'M6 3h8l4 4v14H6zm8 0v4h4M9 12h6m-6 4h6',
        'grid' => 'M4 4h7v7H4zm9 0h7v7h-7zM4 13h7v7H4zm9 0h7v7h-7z',
        'rows' => 'M4 5h16v4H4zm0 5h16v4H4zm0 5h16v4H4z',
        'history' => 'M4 12a8 8 0 1 0 2.3-5.6L4 8.7M4 4v4.7h4.7M12 8v4l3 2',
        'lock' => 'M6 11h12v9H6zm2 0V8a4 4 0 0 1 8 0v3',
    ];

    public string $nom;

    public int $taille = 18;

    #[PostMount]
    public function verifier(): void
    {
        if (!\array_key_exists($this->nom, self::CHEMINS)) {
            throw new \InvalidArgumentException(\sprintf('Icône inconnue : "%s".', $this->nom));
        }
    }

    public function getChemin(): string
    {
        return self::CHEMINS[$this->nom];
    }
}
