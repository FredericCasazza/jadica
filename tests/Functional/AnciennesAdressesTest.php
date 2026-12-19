<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Factory\UtilisateurFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Anciennes adresses (F6.6, décision 3) : les favoris des convives vers l'ancienne application mènent, par une
 * redirection permanente, à la page équivalente, qui applique ensuite ses propres droits.
 */
final class AnciennesAdressesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    /** @return iterable<string, array{string, string}> */
    public static function adresses(): iterable
    {
        yield 'connexion' => ['/login', '/connexion'];
        yield 'inscription' => ['/registration', '/inscription'];
        yield 'réservation' => ['/booking', '/menus'];
        yield 'menus d\'une date' => ['/booking/meals/2026-01-05', '/menus'];
        yield 'composition d\'un repas' => ['/booking/meal/1234', '/menus'];
        yield 'profil' => ['/profile', '/mon-compte'];
        yield 'mot de passe oublié' => ['/reinitialization/start', '/mot-de-passe-oublie'];
    }

    #[DataProvider('adresses')]
    public function testUneAncienneAdresseEstRedirigeeDefinitivementSansSessionNiParametre(string $ancienne, string $nouvelle): void
    {
        $this->navigateur->request('GET', $ancienne.'?_locale=en&selectedDate=2026-01-05');

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects('http://localhost'.$nouvelle);
        self::assertSame([], $this->navigateur->getResponse()->headers->getCookies(), 'Une redirection n\'ouvre pas de session.');
    }

    public function testUnVisiteurArriveSurLaConnexionEtUnClientSurSesMenus(): void
    {
        $this->navigateur->followRedirects();
        $this->navigateur->request('GET', '/booking/meals/2026-01-05');
        self::assertRouteSame('connexion', message: 'Les menus demandent une connexion.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');
        $this->navigateur->request('GET', '/booking/meals/2026-01-05');
        self::assertResponseIsSuccessful();
        self::assertRouteSame('client_menus');
    }

    public function testLesAutresAnciennesAdressesRestentIntrouvables(): void
    {
        // Seules les entrées des favoris sont reprises : les actions de l'ancienne application n'ont pas d'équivalent.
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');

        foreach (['/admin/meal', '/order/12/view', '/reinitialization/password/jeton'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(404, $adresse);
        }
    }

    public function testUnEnvoiDeFormulaireVersLAncienneConnexionNEstPasRedirige(): void
    {
        $this->navigateur->request('POST', '/login', ['_username' => 'convive@exemple.fr']);

        self::assertResponseStatusCodeSame(405);
    }
}
