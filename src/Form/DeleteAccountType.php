<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\DeleteAccountFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<DeleteAccountFormData>
 */
final class DeleteAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'currentPassword', type: PasswordType::class, options: [
                'label' => 'Aktuelles Passwort',
                'attr' => ['autocomplete' => 'current-password'],
            ])
            ->add(child: 'confirmed', type: CheckboxType::class, options: [
                'label' => 'Ich will mein Konto löschen',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DeleteAccountFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
