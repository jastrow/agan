<?php

declare(strict_types=1);

namespace App\Form;

use App\Customer\Salutation;
use App\Web\Customer\RegistrationFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Registration of a customer on the web.
 *
 * @extends AbstractType<RegistrationFormData>
 */
final class RegistrationType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `registrierung[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'registrierung';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(child: 'email', type: EmailType::class, options: [
                'label' => 'E-Mail',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add(child: 'password', type: RepeatedType::class, options: [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Passwort', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'Passwort wiederholen', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'Die Passwörter stimmen nicht überein.',
            ])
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
            'data_class' => RegistrationFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
