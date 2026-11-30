<?php

declare(strict_types=1);

namespace App\Web\Admin;

use App\Ware\Pflege\WareEingabe;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Ordnet Verstöße der Fachlogik (Pfade der WareEingabe) den Feldern des Warenformulars zu.
 */
final readonly class WareFormFehler
{
    private const array FELDER = ['farbeId', 'zustand', 'preis', 'beschreibung'];

    /**
     * @param FormInterface<WareFormular> $form
     */
    public function zuordnen(
        FormInterface $form,
        ConstraintViolationListInterface $violations,
        WareEingabe $eingabe,
    ): void {
        foreach ($violations as $violation) {
            $ziel = $this->ziel(form: $form, pfad: $violation->getPropertyPath(), eingabe: $eingabe);
            $ziel->addError(new FormError((string) $violation->getMessage()));
        }
    }

    /**
     * @param FormInterface<mixed> $form
     * @return FormInterface<mixed>
     */
    private function ziel(FormInterface $form, string $pfad, WareEingabe $eingabe): FormInterface
    {
        if ($pfad === 'versionId') {
            return $form->get('version');
        }
        if (\in_array(needle: $pfad, haystack: self::FELDER, strict: true)) {
            return $form->get($pfad);
        }

        $werte = $form->has('eigenschaftswerte') ? $form->get('eigenschaftswerte') : $form;
        $istEigenschaftswert = preg_match(
            pattern: '/^eigenschaftswerte\[(\d+)\]\.(?:wert|eigenschaftId)$/',
            subject: $pfad,
            matches: $treffer,
        ) === 1;
        if ($istEigenschaftswert) {
            $eintrag = $eingabe->eigenschaftswerte[(int) $treffer[1]] ?? null;
            if ($eintrag !== null && $werte->has($eintrag->eigenschaftId)) {
                return $werte->get($eintrag->eigenschaftId);
            }

            return $werte;
        }
        if (str_starts_with(haystack: $pfad, needle: 'eigenschaftswerte')) {
            return $werte;
        }

        return $form;
    }
}
