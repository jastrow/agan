<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\EmailAendernFormular;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Neue E-Mail-Adresse des angemeldeten Customers anfordern (Bestätigung per Mail).
 *
 * @extends AbstractType<EmailAendernFormular>
 */
final class EmailAendernType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'email', type: EmailType::class, options: [
                'label' => 'Neue E-Mail-Adresse',
                // Limit entspricht `email_change` in config/packages/rate_limiter.yaml.
                'help' => 'Höchstens 3 Änderungen pro Stunde.',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add(child: 'currentPassword', type: PasswordType::class, options: [
                'label' => 'Aktuelles Passwort',
                'attr' => ['autocomplete' => 'current-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EmailAendernFormular::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
