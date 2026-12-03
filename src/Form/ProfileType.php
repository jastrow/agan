<?php

declare(strict_types=1);

namespace App\Form;

use App\Customer\Salutation;
use App\Web\Customer\ProfileFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Change the profile (salutation, name, birthday) of the logged-in customer.
 *
 * @extends AbstractType<ProfileFormData>
 */
final class ProfileType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `profil[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'profil';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'salutation', type: EnumType::class, options: [
                'label' => 'Anrede',
                'class' => Salutation::class,
                'choice_label' => static fn (Salutation $salutation): string => $salutation->label(),
                'placeholder' => 'Bitte wählen',
                'invalid_message' => 'Bitte eine gültige Anrede wählen.',
            ])
            ->add(child: 'firstName', type: TextType::class, options: [
                'label' => 'Vorname',
                'attr' => ['autocomplete' => 'given-name'],
            ])
            ->add(child: 'lastName', type: TextType::class, options: [
                'label' => 'Nachname',
                'attr' => ['autocomplete' => 'family-name'],
            ])
            ->add(child: 'birthday', type: DateType::class, options: [
                'label' => 'Geburtstag',
                'widget' => 'single_text',
                'input' => 'string',
                'invalid_message' => 'Bitte ein gültiges Datum eingeben.',
                'attr' => ['autocomplete' => 'bday'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProfileFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
