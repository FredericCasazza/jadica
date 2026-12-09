<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Les tests tournent sans debug (phpunit.dist.xml) : Symfony ne recompile plus son cache quand le code change. Il est
// donc vidé au début de chaque exécution, et reconstruit au premier démarrage du noyau.
(new Filesystem())->remove(dirname(__DIR__).'/var/cache/test');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
