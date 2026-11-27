<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ware\Pflege;

use App\Api\Problem\Feldfehler;
use App\Entity\Hersteller;
use App\Repository\AktivFindbar;
use App\Ware\Pflege\Referenzen;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ReferenzenTest extends TestCase
{
    public function testAktiveReferenzWirdAufgeloest(): void
    {
        $hersteller = new Hersteller('Acme');
        $repository = $this->repository($hersteller);

        $fehler = new Feldfehler();
        $id = $hersteller->getId()->toRfc4122();
        $ergebnis = (new Referenzen())->aufloesen($repository, $id, 'herstellerId', $fehler);

        self::assertSame($hersteller, $ergebnis);
        $fehler->werfenFallsVorhanden();
    }

    public function testUnbekannteOderUngueltigeIdErgibtFeldfehler(): void
    {
        $fehler = new Feldfehler();
        $referenzen = new Referenzen();
        $repository = $this->repository(null);

        self::assertNull($referenzen->aufloesen($repository, Uuid::v7()->toRfc4122(), 'herstellerId', $fehler));
        self::assertNull($referenzen->aufloesen($repository, 'kein-uuid', 'farbeId', $fehler));

        try {
            $fehler->werfenFallsVorhanden();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Unbekannt oder gelöscht.', $exception->getViolations()->get(0)->getMessage());
            self::assertSame('farbeId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }

    public function testZuordnungPruefenMeldetNurAbweichungen(): void
    {
        $erwartet = Uuid::v7();
        $fehler = new Feldfehler();
        $referenzen = new Referenzen();

        $referenzen->zuordnungPruefen($erwartet->toRfc4122(), $erwartet, 'herstellerId', $fehler);
        $fehler->werfenFallsVorhanden();

        $referenzen->zuordnungPruefen(Uuid::v7()->toRfc4122(), $erwartet, 'herstellerId', $fehler);
        $referenzen->zuordnungPruefen('kein-uuid', $erwartet, 'warentypId', $fehler);

        try {
            $fehler->werfenFallsVorhanden();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(2, $exception->getViolations());
            self::assertSame(
                'Die Zuordnung kann nicht geändert werden.',
                $exception->getViolations()->get(0)->getMessage(),
            );
            self::assertSame('warentypId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }

    /**
     * @return AktivFindbar<Hersteller>
     */
    private function repository(?Hersteller $ergebnis): AktivFindbar
    {
        /** @var AktivFindbar<Hersteller>&Stub $repository */
        $repository = $this->createStub(AktivFindbar::class);
        $repository->method('findAktiv')->willReturn($ergebnis);

        return $repository;
    }
}
