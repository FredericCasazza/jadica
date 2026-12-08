<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

/** Thème de formulaires de la charte (templates/formulaires/theme.html.twig). */
final class ThemeFormulairesTest extends KernelTestCase
{
    public function testUnChampEnErreurEstSignaleAuxTechnologiesDAssistance(): void
    {
        $formulaire = self::getContainer()->get(FormFactoryInterface::class)
            ->createNamedBuilder('demo', options: ['csrf_protection' => false])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'help' => 'Votre adresse professionnelle', 'attr' => ['placeholder' => 'prenom.nom@exemple.fr']])
            ->add('accord', CheckboxType::class, ['label' => 'J\'accepte', 'required' => false])
            ->getForm();
        $formulaire->submit(['email' => 'x']);
        $formulaire->get('email')->addError(new FormError('Saisissez une adresse e-mail valide.'));

        $html = self::getContainer()->get(Environment::class)
            ->createTemplate('{{ form(formulaire) }}')
            ->render(['formulaire' => $formulaire->createView()]);

        self::assertStringContainsString('<div class="field">', $html);
        self::assertStringContainsString('<span class="req" aria-hidden="true">*</span>', $html);
        self::assertMatchesRegularExpression('#<input type="email"[^>]*aria-invalid="true"[^>]*aria-describedby="demo_email_erreurs"#', $html);
        self::assertStringContainsString('placeholder="prenom.nom@exemple.fr"', $html);
        self::assertStringContainsString('<ul class="form-err" id="demo_email_erreurs">', $html);
        self::assertStringContainsString('<label class="check" for="demo_accord">', $html);
    }
}
