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
    /** Violation path (input or entity `Article`) → form field (HTML name stays German). */
    private const array FIELDS = [
        'farbeId' => 'farbeId',
        'zustand' => 'zustand',
        'preis' => 'preis',
        'beschreibung' => 'beschreibung',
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
        if ($path === 'versionId') {
            return $form->get('version');
        }
        if (isset(self::FIELDS[$path])) {
            return $form->get(self::FIELDS[$path]);
        }

        $values = $form->has('eigenschaftswerte') ? $form->get('eigenschaftswerte') : $form;
        $isAttributeValue = preg_match(
            pattern: '/^eigenschaftswerte\[(\d+)\]\.(?:wert|eigenschaftId)$/',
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
        if (str_starts_with(haystack: $path, needle: 'eigenschaftswerte')) {
            return $values;
        }

        return $form;
    }
}
