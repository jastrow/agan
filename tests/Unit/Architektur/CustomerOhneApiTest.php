<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architektur;

use PHPUnit\Framework\TestCase;

/**
 * Die Kundenlogik darf nicht von der API-Schicht abhängen, damit Web und API sie gemeinsam nutzen.
 */
final class CustomerOhneApiTest extends TestCase
{
    public function testKeineDateiInSrcCustomerReferenziertAppApi(): void
    {
        $treffer = [];
        foreach ($this->dateien() as $datei) {
            $quelltext = (string) file_get_contents($datei);
            if (preg_match('/App\\\\Api\\\\|Symfony\\\\Component\\\\HttpKernel\\\\Exception\\\\/', $quelltext) === 1) {
                $treffer[] = $datei;
            }
        }

        self::assertSame([], $treffer);
    }

    public function testKeineKlasseImplementiertApiInterface(): void
    {
        $verstoesse = [];
        foreach ($this->dateien() as $datei) {
            $relativ = substr($datei, \strlen(__DIR__ . '/../../../src/'));
            $klasse = 'App\\' . str_replace(['/', '.php'], ['\\', ''], $relativ);
            if (!class_exists($klasse) && !interface_exists($klasse) && !enum_exists($klasse)) {
                continue;
            }
            $typen = [...class_implements($klasse), ...class_parents($klasse)];
            foreach ($typen as $typ) {
                if (str_starts_with($typ, 'App\\Api\\')) {
                    $verstoesse[] = $klasse . ' → ' . $typ;
                }
            }
        }

        self::assertSame([], $verstoesse);
    }

    /**
     * @return list<string>
     */
    private function dateien(): array
    {
        $dateien = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(__DIR__ . '/../../../src/Customer', \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $datei) {
            if ($datei instanceof \SplFileInfo && $datei->getExtension() === 'php') {
                $dateien[] = $datei->getPathname();
            }
        }
        sort($dateien);

        return $dateien;
    }
}
