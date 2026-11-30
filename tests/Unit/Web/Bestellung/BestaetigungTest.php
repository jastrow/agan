<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Bestellung;

use App\Web\Bestellung\Bestaetigung;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BestaetigungTest extends TestCase
{
    public function testGueltigeDatenWerdenZurueckGelesen(): void
    {
        $daten = [
            'summe' => 350,
            'positionen' => [
                ['bezeichnung' => 'Apple iPhone 15', 'details' => 'Schwarz, Gut', 'preis' => 350],
            ],
        ];

        $bestaetigung = Bestaetigung::ausArray($daten);

        self::assertNotNull($bestaetigung);
        self::assertSame(350, $bestaetigung->summe);
        self::assertSame($daten['positionen'], $bestaetigung->positionen);
        self::assertSame($daten, $bestaetigung->alsArray());
    }

    /** @return iterable<string, array{mixed}> */
    public static function kaputteDaten(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['text'];
        yield 'ohne summe' => [['positionen' => []]];
        yield 'summe string' => [['summe' => '5', 'positionen' => []]];
        yield 'ohne positionen' => [['summe' => 5]];
        yield 'position kein array' => [['summe' => 5, 'positionen' => ['x']]];
        yield 'position preis string' => [['summe' => 5, 'positionen' => [
            ['bezeichnung' => 'a', 'details' => 'b', 'preis' => 'c'],
        ]]];
        yield 'position ohne details' => [['summe' => 5, 'positionen' => [
            ['bezeichnung' => 'a', 'preis' => 5],
        ]]];
    }

    #[DataProvider('kaputteDaten')]
    public function testKaputteDatenErgebenNull(mixed $daten): void
    {
        self::assertNull(Bestaetigung::ausArray($daten));
    }
}
