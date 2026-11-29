<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\V1\Request\Admin;

use App\Api\V1\Request\Admin\EigenschaftswertRequest;
use App\Api\V1\Request\Admin\WareRequest;
use App\Ware\Pflege\EigenschaftswertEingabe;
use App\Ware\Zustand;
use PHPUnit\Framework\TestCase;

final class WareRequestTest extends TestCase
{
    public function testZuEingabeUebernimmtFelderUndReihenfolgeDerEigenschaftswerte(): void
    {
        $request = new WareRequest(
            versionId: '11111111-1111-4111-8111-111111111111',
            farbeId: '22222222-2222-4222-8222-222222222222',
            zustand: 'gut',
            preis: 1999,
            beschreibung: 'Text',
            eigenschaftswerte: [
                new EigenschaftswertRequest('33333333-3333-4333-8333-333333333333', 16),
                new EigenschaftswertRequest('44444444-4444-4444-8444-444444444444', 'Silber'),
            ],
            revision: 3,
        );

        $eingabe = $request->zuEingabe();

        self::assertSame('11111111-1111-4111-8111-111111111111', $eingabe->versionId);
        self::assertSame('22222222-2222-4222-8222-222222222222', $eingabe->farbeId);
        self::assertSame(Zustand::from('gut'), $eingabe->zustand);
        self::assertSame(1999, $eingabe->preis);
        self::assertSame('Text', $eingabe->beschreibung);
        self::assertEquals(
            [
                new EigenschaftswertEingabe('33333333-3333-4333-8333-333333333333', 16),
                new EigenschaftswertEingabe('44444444-4444-4444-8444-444444444444', 'Silber'),
            ],
            $eingabe->eigenschaftswerte,
        );
    }
}
