<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\ResetPasswordFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ResetPasswordFormData>
 */
final class ResetPasswordType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `neues_passwort[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'neues_passwort';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(child: 'password', type: RepeatedType::class, options: [
            'type' => PasswordType::class,
            'first_options' => ['label' => 'Neues Passwort', 'attr' => ['autocomplete' => 'new-password']],
            'second_options' => ['label' => 'Passwort wiederholen', 'attr' => ['autocomplete' => 'new-password']],
            'invalid_message' => 'Die Passwörter stimmen nicht überein.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ResetPasswordFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
