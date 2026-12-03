<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\ChangeEmailFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Request a new email address for the logged-in customer (confirmation by mail).
 *
 * @extends AbstractType<ChangeEmailFormData>
 */
final class ChangeEmailType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `email_aendern[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'email_aendern';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'email', type: EmailType::class, options: [
                'label' => 'Neue E-Mail-Adresse',
                // Limit corresponds to `email_change` in config/packages/rate_limiter.yaml.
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
            'data_class' => ChangeEmailFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
