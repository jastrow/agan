<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Admin;

use App\Article\ArticleCondition;
use App\Article\Maintenance\ArticleInput;
use App\Article\Maintenance\ProductAttributeValueInput;
use App\Web\Admin\ArticleFormErrors;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final class ArticleFormErrorsTest extends TestCase
{
    private const string E1 = '0198a000-0000-7000-8000-000000000001';
    private const string E2 = '0198a000-0000-7000-8000-000000000002';

    public function testAssignsFieldErrorsToFormFields(): void
    {
        $form = $this->formData();
        $input = $this->input();
        $violations = $this->violations([
            'productVersionId' => 'Version weg',
            'colorId' => 'Farbe weg',
            'condition' => 'Zustand weg',
            'price' => 'Preis weg',
            'description' => 'Text weg',
            'attributeValues[1].value' => 'Wert falsch',
            'attributeValues[0].productAttributeId' => 'Eigenschaft falsch',
        ]);

        new ArticleFormErrors()->mapToForm($form, $violations, $input);

        self::assertSame('Version weg', $this->message($form->get('productVersion')));
        self::assertSame('Farbe weg', $this->message($form->get('colorId')));
        self::assertSame('Zustand weg', $this->message($form->get('condition')));
        self::assertSame('Preis weg', $this->message($form->get('price')));
        self::assertSame('Text weg', $this->message($form->get('description')));
        self::assertSame('Wert falsch', $this->message($form->get('attributeValues')->get(self::E2)));
        self::assertSame('Eigenschaft falsch', $this->message($form->get('attributeValues')->get(self::E1)));
        self::assertCount(0, $form->getErrors());
    }

    public function testOtherAttributeValueErrorsGoToTheCompound(): void
    {
        $form = $this->formData();

        $violations = $this->violations(['attributeValues' => 'Sammelfehler']);
        new ArticleFormErrors()->mapToForm($form, $violations, $this->input());

        self::assertSame('Sammelfehler', $this->message($form->get('attributeValues')));
    }

    public function testUnknownPathGoesToRoot(): void
    {
        $form = $this->formData();

        new ArticleFormErrors()->mapToForm($form, $this->violations(['irgendwas' => 'Allgemein']), $this->input());

        self::assertCount(1, $form->getErrors());
        self::assertSame('Allgemein', $form->getErrors()[0]->getMessage());
    }

    public function testUnknownIndexGoesToTheAttributeValuesCompound(): void
    {
        $form = $this->formData();

        $violations = $this->violations(['attributeValues[7].value' => 'Fern']);
        new ArticleFormErrors()->mapToForm($form, $violations, $this->input());

        self::assertSame('Fern', $this->message($form->get('attributeValues')));
    }

    private function input(): ArticleInput
    {
        return new ArticleInput('v', 'f', ArticleCondition::Good, 100, 'b', [
            new ProductAttributeValueInput(self::E1, 1),
            new ProductAttributeValueInput(self::E2, 'x'),
        ]);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function formData(): FormInterface
    {
        $builder = Forms::createFormFactory()->createBuilder(FormType::class);
        foreach (['productVersion', 'colorId', 'condition', 'price', 'description'] as $field) {
            $builder->add($field, TextType::class);
        }
        $values = $builder->create('attributeValues', FormType::class, [
            'compound' => true,
            'error_bubbling' => false,
        ]);
        $values->add(self::E1, TextType::class);
        $values->add(self::E2, TextType::class);
        $builder->add($values);

        return $builder->getForm();
    }

    /**
     * @param array<string, string> $error
     */
    private function violations(array $error): ConstraintViolationList
    {
        $list = new ConstraintViolationList();
        foreach ($error as $path => $message) {
            $list->add(new ConstraintViolation($message, $message, [], null, $path, null));
        }

        return $list;
    }

    /**
     * @param FormInterface<mixed> $field
     */
    private function message(FormInterface $field): string
    {
        self::assertCount(1, $field->getErrors());

        return $field->getErrors()[0]->getMessage();
    }
}
