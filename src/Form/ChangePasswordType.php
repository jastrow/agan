<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\ChangePasswordFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ChangePasswordFormData>
 */
final class ChangePasswordType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `passwort_aendern[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'passwort_aendern';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'currentPassword', type: PasswordType::class, options: [
                'label' => 'Aktuelles Passwort',
                'attr' => ['autocomplete' => 'current-password'],
            ])
            ->add(child: 'newPassword', type: RepeatedType::class, options: [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Neues Passwort', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => [
                    'label' => 'Neues Passwort wiederholen',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'invalid_message' => 'Die Passwörter stimmen nicht überein.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ChangePasswordFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
