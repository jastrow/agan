<?php

declare(strict_types=1);

namespace App\Tests\Integration\Story;

use App\Entity\Eigenschaftswert;
use App\Entity\Ware;
use App\Story\WarenStory;
use App\Ware\Zustand;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class WarenStoryTest extends KernelTestCase
{
    use Factories;

    public function testWarenStoryLegtBeispielwareAn(): void
    {
        self::bootKernel();
        WarenStory::load();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $waren = $em->getRepository(Ware::class)->findAll();

        self::assertCount(1, $waren);
        $ware = $waren[0];
        self::assertSame('Smartphone', $ware->getWarentyp()->getName());
        self::assertSame('Apple', $ware->getHersteller()->getName());
        self::assertSame('iPhone', $ware->getModell()->getName());
        self::assertSame('13 pro max', $ware->getVersion()->getName());
        self::assertSame('Obsidian', $ware->getFarbe()->getName());
        self::assertSame(Zustand::SehrGut, $ware->getZustand());
        self::assertSame(64900, $ware->getPreis());
        self::assertNotSame('', $ware->getBeschreibung());
        $wert = $ware->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $wert);
        self::assertSame('Speicher', $wert->getEigenschaft()->getName());
        self::assertSame(256, $wert->getWert());
    }
}
