<?php

declare(strict_types=1);

namespace App\Web\Admin;

use App\Article\Maintenance\ArticleInput;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/** Maps violations of the business logic (paths of the ArticleInput) to the fields of the article form. */
final readonly class ArticleFormErrors
{
    /** Violation path (input or entity `Article`) → form field (HTML name stays German until F16d). */
    private const array FIELDS = [
        'colorId' => 'farbeId',
        'condition' => 'zustand',
        'price' => 'preis',
        'description' => 'beschreibung',
    ];

    /**
     * @param FormInterface<ArticleFormData> $form
     */
    public function mapToForm(
        FormInterface $form,
        ConstraintViolationListInterface $violations,
        ArticleInput $input,
    ): void {
        foreach ($violations as $violation) {
            $target = $this->target(form: $form, path: $violation->getPropertyPath(), input: $input);
            $target->addError(new FormError((string) $violation->getMessage()));
        }
    }

    /**
     * @param FormInterface<mixed> $form
     * @return FormInterface<mixed>
     */
    private function target(FormInterface $form, string $path, ArticleInput $input): FormInterface
    {
        if ($path === 'productVersionId') {
            return $form->get('version');
        }
        if (isset(self::FIELDS[$path])) {
            return $form->get(self::FIELDS[$path]);
        }

        $values = $form->has('eigenschaftswerte') ? $form->get('eigenschaftswerte') : $form;
        $isAttributeValue = preg_match(
            pattern: '/^attributeValues\[(\d+)\]\.(?:value|productAttributeId)$/',
            subject: $path,
            matches: $matches,
        ) === 1;
        if ($isAttributeValue) {
            $entry = $input->attributeValues[(int) $matches[1]] ?? null;
            if ($entry !== null && $values->has($entry->productAttributeId)) {
                return $values->get($entry->productAttributeId);
            }

            return $values;
        }
        if (str_starts_with(haystack: $path, needle: 'attributeValues')) {
            return $values;
        }

        return $form;
    }
}
