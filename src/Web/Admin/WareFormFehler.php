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

    public function zuordnen(
        FormInterface $form,
        ConstraintViolationListInterface $violations,
        WareEingabe $eingabe,
    ): void {
        foreach ($violations as $violation) {
            $ziel = $this->ziel($form, $violation->getPropertyPath(), $eingabe);
            $ziel->addError(new FormError((string) $violation->getMessage()));
        }
    }

    private function ziel(FormInterface $form, string $pfad, WareEingabe $eingabe): FormInterface
    {
        if ($pfad === 'versionId') {
            return $form->get('version');
        }
        if (\in_array($pfad, self::FELDER, true)) {
            return $form->get($pfad);
        }

        $werte = $form->has('eigenschaftswerte') ? $form->get('eigenschaftswerte') : $form;
        if (preg_match('/^eigenschaftswerte\[(\d+)\]\.(?:wert|eigenschaftId)$/', $pfad, $treffer) === 1) {
            $eintrag = $eingabe->eigenschaftswerte[(int) $treffer[1]] ?? null;
            if ($eintrag !== null && $werte->has($eintrag->eigenschaftId)) {
                return $werte->get($eintrag->eigenschaftId);
            }

            return $werte;
        }
        if (str_starts_with($pfad, 'eigenschaftswerte')) {
            return $werte;
        }

        return $form;
    }
}
