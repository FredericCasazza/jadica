<?php

declare(strict_types=1);

// Donne à PHPStan l'accès aux métadonnées Doctrine pour analyser les entités et les requêtes.

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

(new Dotenv())->bootEnv(__DIR__.'/../.env');

$noyau = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$noyau->boot();

return $noyau->getContainer()->get('doctrine')->getManager();
