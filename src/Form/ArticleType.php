<?php

declare(strict_types=1);

namespace App\Form;

use App\Article\ArticleCondition;
use App\Article\ProductAttributeDataType;
use App\Entity\ProductAttribute;
use App\Web\Admin\ArticleFormData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form for creating and changing an article; the version is display-only, the attributes depend on the product type.
 *
 * @extends AbstractType<ArticleFormData>
 */
final class ArticleType extends AbstractType
{
    /** HTML names and IDs of the fields (e.g. `ware[email]`) stay stable. */
    public function getBlockPrefix(): string
    {
        return 'ware';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var string $versionLabel */
        $versionLabel = $options['version_label'];
        /** @var string $versionId */
        $versionId = $options['version_id'];
        /** @var array<string, string> $colors */
        $colors = $options['colors'];
        /** @var list<ProductAttribute> $productAttributes */
        $productAttributes = $options['attributes'];

        $builder
            ->add(child: 'version', type: ChoiceType::class, options: [
                'label' => 'Version',
                'mapped' => false,
                'disabled' => true,
                'choices' => [$versionLabel => $versionId],
                'data' => $versionId,
            ])
            ->add(child: 'farbeId', type: ChoiceType::class, options: [
                'property_path' => 'colorId',
                'label' => 'Farbe',
                'choices' => $colors,
                'placeholder' => 'Bitte wählen',
                'invalid_message' => 'Bitte eine gültige Farbe wählen.',
            ])
            ->add(child: 'zustand', type: EnumType::class, options: [
                'property_path' => 'condition',
                'label' => 'Zustand',
                'class' => ArticleCondition::class,
                'choice_label' => static fn (ArticleCondition $condition): string => $condition->label(),
                'placeholder' => 'Bitte wählen',
                'invalid_message' => 'Bitte einen gültigen Zustand wählen.',
            ])
            ->add(child: 'preis', type: MoneyType::class, options: [
                'property_path' => 'price',
                'label' => 'Preis',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'html5' => true,
                'invalid_message' => 'Bitte einen gültigen Betrag eingeben, z. B. 12.50.',
            ])
            ->add(child: 'beschreibung', type: TextareaType::class, options: [
                'property_path' => 'description',
                'label' => 'Beschreibung',
                'empty_data' => '',
                'attr' => ['rows' => 5],
            ])
            ->add($this->attributeValues(builder: $builder, productAttributes: $productAttributes));

        if ($options['with_revision'] === true) {
            $builder->add(child: 'revision', type: HiddenType::class);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ArticleFormData::class,
            'csrf_message' => 'Das Formular ist abgelaufen oder ungültig. Bitte erneut absenden.',
            'version_label' => '',
            'version_id' => '',
            'colors' => [],
            'attributes' => [],
            'with_revision' => false,
        ]);
        $resolver->setAllowedTypes(option: 'version_label', allowedTypes: 'string');
        $resolver->setAllowedTypes(option: 'version_id', allowedTypes: 'string');
        $resolver->setAllowedTypes(option: 'colors', allowedTypes: 'array');
        $resolver->setAllowedTypes(option: 'attributes', allowedTypes: 'array');
        $resolver->setAllowedTypes(option: 'with_revision', allowedTypes: 'bool');
    }

    /**
     * @param FormBuilderInterface<ArticleFormData|null> $builder
     * @param list<ProductAttribute> $productAttributes
     * @return FormBuilderInterface<mixed>
     */
    private function attributeValues(FormBuilderInterface $builder, array $productAttributes): FormBuilderInterface
    {
        $values = $builder->create(name: 'eigenschaftswerte', type: FormType::class, options: [
            'property_path' => 'attributeValues',
            'compound' => true,
            'data_class' => null,
            'error_bubbling' => false,
            'label' => false,
        ]);

        foreach ($productAttributes as $productAttribute) {
            $required = $productAttribute->isRequired() && !$productAttribute->isDeleted();
            $unit = $productAttribute->getUnit();
            $label = $productAttribute->getName() . ($unit !== null ? ' (' . $unit . ')' : '');
            $constraints = $required ? [new Assert\NotBlank(message: 'Wert fehlt', normalizer: 'trim')] : [];

            if ($productAttribute->getDataType() === ProductAttributeDataType::Integer) {
                $values->add(child: $productAttribute->getId()->toRfc4122(), type: IntegerType::class, options: [
                    'label' => $label,
                    'required' => $required,
                    'invalid_message' => 'Bitte eine ganze Zahl eingeben.',
                    'constraints' => [
                        ...$constraints,
                        new Assert\Range(
                            min: ProductAttributeDataType::INTEGER_MIN,
                            max: ProductAttributeDataType::INTEGER_MAX,
                        ),
                    ],
                ]);
            } else {
                $values->add(child: $productAttribute->getId()->toRfc4122(), type: TextType::class, options: [
                    'label' => $label,
                    'required' => $required,
                    'constraints' => [...$constraints, new Assert\Length(max: 255)],
                ]);
            }
        }

        return $values;
    }
}
