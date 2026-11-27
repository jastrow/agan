<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Eigenschaft;
use App\Entity\Warentyp;
use App\Ware\EigenschaftDatentyp;
use PHPUnit\Framework\TestCase;

final class EigenschaftTest extends TestCase
{
    public function testAendernSetztNameEinheitPflicht(): void
    {
        $eigenschaft = new Eigenschaft(new Warentyp('Smartphone'), 'Speicher', EigenschaftDatentyp::Ganzzahl);

        $eigenschaft->aendern('  Arbeitsspeicher ', '  GB ', true);

        self::assertSame('Arbeitsspeicher', $eigenschaft->getName());
        self::assertSame('GB', $eigenschaft->getEinheit());
        self::assertTrue($eigenschaft->isPflicht());
    }

    public function testAendernLeereEinheitWirdNull(): void
    {
        $eigenschaft = new Eigenschaft(new Warentyp('Smartphone'), 'Speicher', EigenschaftDatentyp::Ganzzahl, 'GB');

        $eigenschaft->aendern('Speicher', '   ', false);
        self::assertNull($eigenschaft->getEinheit());

        $eigenschaft->aendern('Speicher', 'GB', false);
        $eigenschaft->aendern('Speicher', null, false);
        self::assertNull($eigenschaft->getEinheit());
    }

    public function testAendereDatentyp(): void
    {
        $eigenschaft = new Eigenschaft(new Warentyp('Smartphone'), 'Speicher', EigenschaftDatentyp::Text);

        $eigenschaft->aendereDatentyp(EigenschaftDatentyp::Ganzzahl);

        self::assertSame(EigenschaftDatentyp::Ganzzahl, $eigenschaft->getDatentyp());
    }
}
