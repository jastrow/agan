<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Admin;

use App\Web\Admin\WareFormFehler;
use App\Ware\Pflege\EigenschaftswertEingabe;
use App\Ware\Pflege\WareEingabe;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final class WareFormFehlerTest extends TestCase
{
    private const string E1 = '0198a000-0000-7000-8000-000000000001';
    private const string E2 = '0198a000-0000-7000-8000-000000000002';

    public function testOrdnetFeldfehlerDenFormularfeldernZu(): void
    {
        $form = $this->formular();
        $eingabe = $this->eingabe();
        $violations = $this->violations([
            'versionId' => 'Version weg',
            'farbeId' => 'Farbe weg',
            'zustand' => 'Zustand weg',
            'preis' => 'Preis weg',
            'beschreibung' => 'Text weg',
            'eigenschaftswerte[1].wert' => 'Wert falsch',
            'eigenschaftswerte[0].eigenschaftId' => 'Eigenschaft falsch',
        ]);

        new WareFormFehler()->zuordnen($form, $violations, $eingabe);

        self::assertSame('Version weg', $this->meldung($form->get('version')));
        self::assertSame('Farbe weg', $this->meldung($form->get('farbeId')));
        self::assertSame('Zustand weg', $this->meldung($form->get('zustand')));
        self::assertSame('Preis weg', $this->meldung($form->get('preis')));
        self::assertSame('Text weg', $this->meldung($form->get('beschreibung')));
        self::assertSame('Wert falsch', $this->meldung($form->get('eigenschaftswerte')->get(self::E2)));
        self::assertSame('Eigenschaft falsch', $this->meldung($form->get('eigenschaftswerte')->get(self::E1)));
        self::assertCount(0, $form->getErrors());
    }

    public function testSonstigeEigenschaftswerteFehlerGehenAnDenCompound(): void
    {
        $form = $this->formular();

        $violations = $this->violations(['eigenschaftswerte' => 'Sammelfehler']);
        new WareFormFehler()->zuordnen($form, $violations, $this->eingabe());

        self::assertSame('Sammelfehler', $this->meldung($form->get('eigenschaftswerte')));
    }

    public function testUnbekannterPfadGehtAnDieWurzel(): void
    {
        $form = $this->formular();

        new WareFormFehler()->zuordnen($form, $this->violations(['irgendwas' => 'Allgemein']), $this->eingabe());

        self::assertCount(1, $form->getErrors());
        self::assertSame('Allgemein', $form->getErrors()[0]->getMessage());
    }

    public function testUnbekannterIndexGehtAnDenEigenschaftswerteCompound(): void
    {
        $form = $this->formular();

        $violations = $this->violations(['eigenschaftswerte[7].wert' => 'Fern']);
        new WareFormFehler()->zuordnen($form, $violations, $this->eingabe());

        self::assertSame('Fern', $this->meldung($form->get('eigenschaftswerte')));
    }

    private function eingabe(): WareEingabe
    {
        return new WareEingabe('v', 'f', Zustand::Gut, 100, 'b', [
            new EigenschaftswertEingabe(self::E1, 1),
            new EigenschaftswertEingabe(self::E2, 'x'),
        ]);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function formular(): FormInterface
    {
        $builder = Forms::createFormFactory()->createBuilder(FormType::class);
        foreach (['version', 'farbeId', 'zustand', 'preis', 'beschreibung'] as $feld) {
            $builder->add($feld, TextType::class);
        }
        $werte = $builder->create('eigenschaftswerte', FormType::class, [
            'compound' => true,
            'error_bubbling' => false,
        ]);
        $werte->add(self::E1, TextType::class);
        $werte->add(self::E2, TextType::class);
        $builder->add($werte);

        return $builder->getForm();
    }

    /**
     * @param array<string, string> $fehler
     */
    private function violations(array $fehler): ConstraintViolationList
    {
        $liste = new ConstraintViolationList();
        foreach ($fehler as $pfad => $meldung) {
            $liste->add(new ConstraintViolation($meldung, $meldung, [], null, $pfad, null));
        }

        return $liste;
    }

    /**
     * @param FormInterface<mixed> $feld
     */
    private function meldung(FormInterface $feld): string
    {
        self::assertCount(1, $feld->getErrors());

        return $feld->getErrors()[0]->getMessage();
    }
}
