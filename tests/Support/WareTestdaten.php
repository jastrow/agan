<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Eigenschaft;
use App\Entity\Version;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WarentypFactory;

/**
 * Testdaten für die Admin-Warenseiten: ein Smartphone mit Pflicht-Eigenschaft Speicher und optionalem Hinweis.
 */
final readonly class WareTestdaten
{
    public function __construct(
        public Version $version,
        public Eigenschaft $speicher,
        public Eigenschaft $hinweis,
    ) {
    }

    public static function smartphone(): self
    {
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $speicher = EigenschaftFactory::new()->pflicht()->ganzzahl('GB')
            ->create(['warentyp' => $warentyp, 'name' => 'Speicher']);
        $hinweis = EigenschaftFactory::createOne(['warentyp' => $warentyp, 'name' => 'Hinweis']);
        $modell = ModellFactory::createOne([
            'name' => 'Galaxy',
            'hersteller' => HerstellerFactory::createOne(['name' => 'Samsung']),
            'warentyp' => $warentyp,
        ]);
        $version = VersionFactory::createOne(['name' => 'S24', 'modell' => $modell]);

        return new self($version, $speicher, $hinweis);
    }
}
