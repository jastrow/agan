<?php

declare(strict_types=1);

namespace App\Form;

use App\Web\Customer\ResendVerificationFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ResendVerificationFormData>
 */
final class ResendVerificationType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `bestaetigung_erneut_senden[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'bestaetigung_erneut_senden';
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
            'data_class' => ResendVerificationFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
        ]);
    }
}
