<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelTest extends KernelTestCase
{
    public function testLApplicationTravailleALHeureDeParisQuelQueSoitLeServeur(): void
    {
        date_default_timezone_set('UTC');

        self::bootKernel();

        self::assertSame('Europe/Paris', date_default_timezone_get());
    }
}
