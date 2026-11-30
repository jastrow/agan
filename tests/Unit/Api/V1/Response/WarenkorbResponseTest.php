<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\V1\Response;

use App\Api\V1\Response\Warenkorb\WarenkorbResponse;
use App\Warenkorb\Ansicht\EigenerWarenkorb;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class WarenkorbResponseTest extends TestCase
{
    public function testFromEigenemUebernimmtId(): void
    {
        $id = Uuid::v7();

        $response = WarenkorbResponse::fromEigenem(new EigenerWarenkorb($id, new WarenkorbAnsicht([], 0, 0)));

        self::assertSame($id->toRfc4122(), $response->id);
        self::assertSame([], $response->positionen);
        self::assertSame(0, $response->summe);
        self::assertSame(0, $response->anzahl);
    }
}
