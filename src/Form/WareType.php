<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Eigenschaft;
use App\Ware\EigenschaftDatentyp;
use App\Ware\Zustand;
use App\Web\Admin\WareFormular;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formular zum Anlegen und Ändern einer Ware; die Version ist nur Anzeige, die Eigenschaften hängen vom Warentyp ab.
 */
final class WareType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var string $versionLabel */
        $versionLabel = $options['version_label'];
        /** @var string $versionId */
        $versionId = $options['version_id'];
        /** @var array<string, string> $farben */
        $farben = $options['farben'];
        /** @var list<Eigenschaft> $eigenschaften */
        $eigenschaften = $options['eigenschaften'];

        $builder
            ->add('version', ChoiceType::class, [
                'label' => 'Version',
                'mapped' => false,
                'disabled' => true,
                'choices' => [$versionLabel => $versionId],
                'data' => $versionId,
            ])
            ->add('farbeId', ChoiceType::class, [
                'label' => 'Farbe',
                'choices' => $farben,
                'placeholder' => 'Bitte wählen',
                'invalid_message' => 'Bitte eine gültige Farbe wählen.',
            ])
            ->add('zustand', EnumType::class, [
                'label' => 'Zustand',
                'class' => Zustand::class,
                'choice_label' => static fn (Zustand $zustand): string => $zustand->label(),
                'placeholder' => 'Bitte wählen',
                'invalid_message' => 'Bitte einen gültigen Zustand wählen.',
            ])
            ->add('preis', MoneyType::class, [
                'label' => 'Preis',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'html5' => true,
                'invalid_message' => 'Bitte einen gültigen Betrag eingeben, z. B. 12.50.',
            ])
            ->add('beschreibung', TextareaType::class, [
                'label' => 'Beschreibung',
                'empty_data' => '',
                'attr' => ['rows' => 5],
            ])
            ->add($this->eigenschaftswerte($builder, $eigenschaften));

        if ($options['mit_revision'] === true) {
            $builder->add('revision', HiddenType::class);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => WareFormular::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
            'version_label' => '',
            'version_id' => '',
            'farben' => [],
            'eigenschaften' => [],
            'mit_revision' => false,
        ]);
        $resolver->setAllowedTypes('version_label', 'string');
        $resolver->setAllowedTypes('version_id', 'string');
        $resolver->setAllowedTypes('farben', 'array');
        $resolver->setAllowedTypes('eigenschaften', 'array');
        $resolver->setAllowedTypes('mit_revision', 'bool');
    }

    /**
     * @param list<Eigenschaft> $eigenschaften
     */
    private function eigenschaftswerte(FormBuilderInterface $builder, array $eigenschaften): FormBuilderInterface
    {
        $werte = $builder->create('eigenschaftswerte', FormType::class, [
            'compound' => true,
            'data_class' => null,
            'error_bubbling' => false,
            'label' => false,
        ]);

        foreach ($eigenschaften as $eigenschaft) {
            $pflicht = $eigenschaft->isPflicht() && !$eigenschaft->isGeloescht();
            $einheit = $eigenschaft->getEinheit();
            $label = $eigenschaft->getName() . ($einheit !== null ? ' (' . $einheit . ')' : '');
            $constraints = $pflicht ? [new Assert\NotBlank(message: 'Wert fehlt', normalizer: 'trim')] : [];

            if ($eigenschaft->getDatentyp() === EigenschaftDatentyp::Ganzzahl) {
                $werte->add($eigenschaft->getId()->toRfc4122(), IntegerType::class, [
                    'label' => $label,
                    'required' => $pflicht,
                    'invalid_message' => 'Bitte eine ganze Zahl eingeben.',
                    'constraints' => [
                        ...$constraints,
                        new Assert\Range(
                            min: EigenschaftDatentyp::GANZZAHL_MIN,
                            max: EigenschaftDatentyp::GANZZAHL_MAX,
                        ),
                    ],
                ]);
            } else {
                $werte->add($eigenschaft->getId()->toRfc4122(), TextType::class, [
                    'label' => $label,
                    'required' => $pflicht,
                    'constraints' => [...$constraints, new Assert\Length(max: 255)],
                ]);
            }
        }

        return $werte;
    }
}
