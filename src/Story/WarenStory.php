<?php

declare(strict_types=1);

namespace App\Story;

use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Ware\Zustand;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

#[AsFixture(name: 'waren')]
final class WarenStory extends Story
{
    public function build(): void
    {
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $speicher = EigenschaftFactory::new()->ganzzahl('GB')->pflicht()
            ->create(['warentyp' => $warentyp, 'name' => 'Speicher']);
        $modell = ModellFactory::createOne([
            'warentyp' => $warentyp,
            'hersteller' => HerstellerFactory::createOne(['name' => 'Apple']),
            'name' => 'iPhone',
        ]);

        WareFactory::new()
            ->mitEigenschaftswert(eigenschaft: $speicher, wert: 256)
            ->create([
                'version' => VersionFactory::createOne(['modell' => $modell, 'name' => '13 pro max']),
                'farbe' => FarbeFactory::createOne(['name' => 'Obsidian']),
                'zustand' => Zustand::SehrGut,
                'preis' => 64900,
                'beschreibung' => 'Gepflegtes Gerät ohne Gebrauchsspuren, inklusive Ladekabel.',
            ]);
    }
}
