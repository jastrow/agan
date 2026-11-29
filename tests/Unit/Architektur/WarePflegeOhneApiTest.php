<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architektur;

use App\Ware\Feldfehler;
use App\Ware\Pflege\EigenschaftswertEingabe;
use App\Ware\Pflege\Referenzen;
use App\Ware\Pflege\WareEingabe;
use App\Ware\Pflege\WarePflege;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Warenpflege darf nicht von der API-Schicht abhängen, damit Web und API sie gemeinsam nutzen.
 */
final class WarePflegeOhneApiTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function klassen(): iterable
    {
        foreach (
            [
            WarePflege::class,
            Referenzen::class,
            WareEingabe::class,
            EigenschaftswertEingabe::class,
            Feldfehler::class,
            WareGesperrt::class,
            WareVerkauft::class,
            ] as $klasse
        ) {
            yield $klasse => [$klasse];
        }
    }

    /**
     * @param class-string $klasse
     */
    #[DataProvider('klassen')]
    public function testQuelltextReferenziertKeinAppApi(string $klasse): void
    {
        $datei = (new \ReflectionClass($klasse))->getFileName();
        self::assertIsString($datei);

        self::assertDoesNotMatchRegularExpression('/App\\\\Api\\\\/', (string) file_get_contents($datei));
    }

    /**
     * @param class-string $klasse
     */
    #[DataProvider('klassen')]
    public function testImplementiertKeinApiInterfaceUndErbtNichtAusApi(string $klasse): void
    {
        $typen = [...class_implements($klasse), ...class_parents($klasse)];

        $apiTypen = array_filter($typen, static fn (string $typ): bool => str_starts_with($typ, 'App\\Api\\'));

        self::assertSame([], array_values($apiTypen));
    }
}
