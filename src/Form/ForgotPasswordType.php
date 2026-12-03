<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\ForgotPasswordFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ForgotPasswordFormData>
 */
final class ForgotPasswordType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `passwort_vergessen[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'passwort_vergessen';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(child: 'email', type: EmailType::class, options: [
            'label' => 'E-Mail',
            'attr' => ['autocomplete' => 'email'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ForgotPasswordFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
