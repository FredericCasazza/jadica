<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Les tests tournent sans debug (phpunit.dist.xml) : Symfony ne recompile plus son cache quand le code change. Il est
// donc vidé au début de chaque exécution, puis reconstruit aussitôt.
// Avec ParaTest (composer tests), ce fichier est lu par le processus principal puis par chaque processus de test
// (TEST_TOKEN défini, une base de test chacun) : seul le principal reconstruit le cache, que les autres partagent.
if (false === getenv('TEST_TOKEN')) {
    (new Filesystem())->remove(dirname(__DIR__).'/var/cache/test');
    $noyau = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
    $noyau->boot();
    $noyau->shutdown();
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
