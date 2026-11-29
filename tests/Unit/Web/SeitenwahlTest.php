<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web;

use App\Web\Seitenwahl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SeitenwahlTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function seiten(): iterable
    {
        yield 'ohne Angabe' => [[], 1];
        yield 'normal' => [['page' => '3'], 3];
        yield 'null wird eins' => [['page' => '0'], 1];
        yield 'negativ wird eins' => [['page' => '-4'], 1];
        yield 'zu gross wird begrenzt' => [['page' => '99999'], Seitenwahl::MAX_SEITE];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('seiten')]
    public function testAusRequestBegrenztSeite(array $query, int $erwartet): void
    {
        $wahl = Seitenwahl::ausRequest(new Request($query));

        self::assertSame($erwartet, $wahl->seite);
        self::assertSame(Seitenwahl::LIMIT, $wahl->limit);
    }

    public function testSeitenAnzahlRundetAufUndHatMindestensEineSeite(): void
    {
        $wahl = new Seitenwahl(1);

        self::assertSame(1, $wahl->seitenAnzahl(0));
        self::assertSame(1, $wahl->seitenAnzahl(20));
        self::assertSame(2, $wahl->seitenAnzahl(21));
        self::assertSame(3, $wahl->seitenAnzahl(41));
    }
}
