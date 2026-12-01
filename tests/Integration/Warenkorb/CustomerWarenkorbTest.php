<?php

declare(strict_types=1);

namespace App\Tests\Integration\Warenkorb;

use App\Tests\Factory\BestellungFactory;
use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use App\Ware\WareVerkauft;
use App\Warenkorb\CustomerWarenkorb;
use App\Warenkorb\Exception\WareNichtGefunden;
use App\Warenkorb\Exception\WarenkorbVoll;
use App\Warenkorb\Hinzufuegeergebnis;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

final class CustomerWarenkorbTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function testErstesHinzufuegenLegtWarenkorbMitSnapshotAn(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne(['preis' => 12345]);

        $ergebnis = $this->service()->hinzufuegen($customer, $ware->getId());

        self::assertSame(Hinzufuegeergebnis::Neu, $ergebnis);
        $zeile = $this->connection()->fetchAssociative(
            'SELECT p.preis_snapshot, p.hinzugefuegt_am FROM warenkorbposition p '
            . 'JOIN warenkorb k ON k.id = p.warenkorb_id WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);
        self::assertSame(12345, $zeile['preis_snapshot']);
        self::assertSame('2026-06-15 10:00:00', $zeile['hinzugefuegt_am']);
    }

    public function testHinzufuegenSetztKeineSperreAufDieWare(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();

        $this->service()->hinzufuegen($customer, $ware->getId());

        $zeile = $this->connection()->fetchAssociative(
            'SELECT locked_by, locked_until FROM ware WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
        self::assertSame(['locked_by' => null, 'locked_until' => null], $zeile);
    }

    public function testErneutesHinzufuegenIstBereitsVorhandenOhneDuplikat(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $this->service()->hinzufuegen($customer, $ware->getId());

        $ergebnis = $this->service()->hinzufuegen($customer, $ware->getId());

        self::assertSame(Hinzufuegeergebnis::BereitsVorhanden, $ergebnis);
        self::assertSame(1, $this->anzahlPositionen($customer));
    }

    public function testBereitsEnthalteneInzwischenVerkaufteWareIstBereitsVorhanden(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->create();
        $ware->verkaufen(BestellungFactory::new()->bestellt()->create(), new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();

        $ergebnis = $this->service()->hinzufuegen($customer, $ware->getId());

        self::assertSame(Hinzufuegeergebnis::BereitsVorhanden, $ergebnis);
    }

    public function testVerkaufteWareWirdAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::new()->verkauft()->create();

        $this->expectException(WareVerkauft::class);

        $this->service()->hinzufuegen($customer, $ware->getId());
    }

    public function testGeloeschteWareWirdAbgelehnt(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::new()->geloescht()->create();

        $this->expectException(WareNichtGefunden::class);

        $this->service()->hinzufuegen($customer, $ware->getId());
    }

    public function testUnbekannteWareWirdAbgelehnt(): void
    {
        $this->expectException(WareNichtGefunden::class);

        $this->service()->hinzufuegen(CustomerFactory::createOne(), Uuid::v7());
    }

    public function testEinundfuenfzigsteWareFuehrtZuWarenkorbVollOhneAenderung(): void
    {
        $customer = CustomerFactory::createOne();
        $waren = WareFactory::createMany(50);
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...$waren)->create();
        $weitere = WareFactory::createOne();

        try {
            $this->service()->hinzufuegen($customer, $weitere->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (WarenkorbVoll) {
            self::assertSame(50, $this->anzahlPositionen($customer));
        }
    }

    public function testPreisaenderungAendertSnapshotNichtUndWirdAngezeigt(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne(['preis' => 1000]);
        $this->service()->hinzufuegen($customer, $ware->getId());
        $this->connection()->executeStatement(
            'UPDATE ware SET preis = 1500 WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
        $this->em()->clear();

        $ansicht = $this->service()->anzeigen($customer);

        self::assertSame(1000, $ansicht->positionen[0]->preisSnapshot);
        self::assertSame(1500, $ansicht->positionen[0]->aktuellerPreis);
        self::assertTrue($ansicht->positionen[0]->preisAbweichung);
        self::assertSame(1000, $ansicht->summe);
    }

    public function testAnsichtZeigtVerkaufteWareNichtVerfuegbarUndNichtInSumme(): void
    {
        $customer = CustomerFactory::createOne();
        $frei = WareFactory::createOne(['preis' => 1000]);
        $weg = WareFactory::createOne(['preis' => 2000]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($frei, $weg)->create();
        $weg->verkaufen(BestellungFactory::new()->bestellt()->create(), new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();
        $this->em()->clear();

        $ansicht = $this->service()->anzeigen($customer);

        self::assertSame(2, $ansicht->anzahl);
        self::assertSame(1000, $ansicht->summe);
        self::assertCount(1, array_filter($ansicht->positionen, static fn ($p): bool => !$p->verfuegbar));
    }

    public function testAnsichtMarkiertFremdUndEigenGesperrteWare(): void
    {
        $customer = CustomerFactory::createOne();
        $fremd = WareFactory::new()->gesperrt()->create();
        $eigeneBestellung = BestellungFactory::new()->fuer($customer)->laufend()->create();
        $eigen = WareFactory::new()->gesperrt($eigeneBestellung)->create();
        $frei = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($fremd, $eigen, $frei)->create();
        $this->em()->clear();

        $nachWare = [];
        foreach ($this->service()->anzeigen($customer)->positionen as $position) {
            $nachWare[$position->wareId->toRfc4122()] = $position;
        }

        self::assertTrue($nachWare[$fremd->getId()->toRfc4122()]->gesperrt);
        self::assertFalse($nachWare[$fremd->getId()->toRfc4122()]->inEigenerBestellung);
        self::assertFalse($nachWare[$eigen->getId()->toRfc4122()]->gesperrt);
        self::assertTrue($nachWare[$eigen->getId()->toRfc4122()]->inEigenerBestellung);
        self::assertFalse($nachWare[$frei->getId()->toRfc4122()]->gesperrt);
        self::assertFalse($nachWare[$frei->getId()->toRfc4122()]->inEigenerBestellung);
    }

    public function testAbgelehnteHinzufuegungSchliesstEntityManagerNicht(): void
    {
        $customer = CustomerFactory::createOne();
        $verkauft = WareFactory::new()->verkauft()->create();
        $frei = WareFactory::createOne();

        foreach ([$verkauft->getId(), Uuid::v7()] as $wareId) {
            try {
                $this->service()->hinzufuegen($customer, $wareId);
                self::fail('Ablehnung erwartet.');
            } catch (WareVerkauft | WareNichtGefunden) {
                self::assertTrue($this->em()->isOpen());
            }
        }

        self::assertSame(Hinzufuegeergebnis::Neu, $this->service()->hinzufuegen($customer, $frei->getId()));
        self::assertSame(1, $this->anzahlPositionen($customer));
    }

    public function testVollerWarenkorbSchliesstEntityManagerNicht(): void
    {
        $customer = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...WareFactory::createMany(50))->create();

        try {
            $this->service()->hinzufuegen($customer, WareFactory::createOne()->getId());
            self::fail('WarenkorbVoll erwartet.');
        } catch (WarenkorbVoll) {
            self::assertTrue($this->em()->isOpen());
        }
    }

    public function testAnsichtZeigtGeloeschteWareNichtVerfuegbarUndNichtInSumme(): void
    {
        $customer = CustomerFactory::createOne();
        $frei = WareFactory::createOne(['preis' => 1000]);
        $weg = WareFactory::createOne(['preis' => 2000]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($frei, $weg)->create();
        $weg->loeschen(new \DateTimeImmutable('2026-01-02'));
        $this->em()->flush();
        $this->em()->clear();

        $ansicht = $this->service()->anzeigen($customer);

        self::assertSame(2, $ansicht->anzahl);
        self::assertSame(1000, $ansicht->summe);
        self::assertCount(1, array_filter($ansicht->positionen, static fn ($p): bool => !$p->verfuegbar));
    }

    public function testEntfernenFremderPositionLiefertFalse(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $korb = WarenkorbFactory::new()->fuer($fremder)->mitWaren(WareFactory::createOne())->create();
        $position = $korb->getPositionen()->first();
        self::assertNotFalse($position);
        $positionId = $position->getId();

        self::assertFalse($this->service()->entfernen($meiner, $positionId));
        self::assertSame(1, $this->anzahlPositionen($fremder));
    }

    public function testEntfernenEigenerPositionLiefertTrue(): void
    {
        $customer = CustomerFactory::createOne();
        $korb = WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $position = $korb->getPositionen()->first();
        self::assertNotFalse($position);
        $positionId = $position->getId();

        self::assertTrue($this->service()->entfernen($customer, $positionId));
        self::assertSame(0, $this->anzahlPositionen($customer));
    }

    public function testLeerenOhneWarenkorbIstOk(): void
    {
        $customer = CustomerFactory::createOne();

        $this->service()->leeren($customer);

        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testLeerenEntferntPositionen(): void
    {
        $customer = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();

        $this->service()->leeren($customer);

        self::assertSame(0, $this->anzahlPositionen($customer));
    }

    public function testAnzeigenOhneWarenkorbLegtNichtsAn(): void
    {
        $ansicht = $this->service()->anzeigen(CustomerFactory::createOne());

        self::assertSame([], $ansicht->positionen);
        self::assertSame(0, $ansicht->summe);
        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testAnzeigeLaedtKurzinfoOhneNachladen(): void
    {
        $customer = CustomerFactory::createOne();
        $waren = WareFactory::createMany(5);
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...$waren)->create();
        $this->em()->clear();

        $ansicht = $this->service()->anzeigen($customer);

        self::assertCount(5, $ansicht->positionen);
        $uow = $this->em()->getUnitOfWork();
        foreach ($ansicht->positionen as $position) {
            $ware = $position->ware;
            self::assertNotNull($ware);
            $objekte = [$ware, $ware->getVersion(), $ware->getModell(), $ware->getHersteller(), $ware->getFarbe()];
            foreach ($objekte as $objekt) {
                self::assertFalse($uow->isUninitializedObject($objekt), 'Kurzinfo muss ohne Nachladen verfügbar sein.');
            }
        }
    }

    public function testEigenerOhneWarenkorbIstNullUndLegtNichtsAn(): void
    {
        self::assertNull($this->service()->eigener(CustomerFactory::createOne()));
        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testEigenerLiefertIdUndAnsicht(): void
    {
        $customer = CustomerFactory::createOne();
        $korb = WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne(['preis' => 1000]))->create();
        $this->em()->clear();

        $eigener = $this->service()->eigener($customer);

        self::assertNotNull($eigener);
        self::assertTrue($korb->getId()->equals($eigener->id));
        self::assertCount(1, $eigener->ansicht->positionen);
        self::assertSame(1000, $eigener->ansicht->summe);
    }

    public function testEigenerMitIdFremdeOderUnbekannteIdIstNull(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $meinKorb = WarenkorbFactory::new()->fuer($meiner)->create();
        $fremderKorb = WarenkorbFactory::new()->fuer($fremder)->create();

        self::assertNull($this->service()->eigenerMitId($meiner, $fremderKorb->getId()));
        self::assertNull($this->service()->eigenerMitId($meiner, Uuid::v7()));
        $eigener = $this->service()->eigenerMitId($meiner, $meinKorb->getId());
        self::assertNotNull($eigener);
        self::assertTrue($meinKorb->getId()->equals($eigener->id));
    }

    public function testAnlegenNeuTrueDannFalseGleicheId(): void
    {
        $customer = CustomerFactory::createOne();

        self::assertTrue($this->service()->anlegen($customer));
        $erste = $this->service()->eigener($customer);
        self::assertFalse($this->service()->anlegen($customer));
        $zweite = $this->service()->eigener($customer);

        self::assertNotNull($erste);
        self::assertNotNull($zweite);
        self::assertTrue($erste->id->equals($zweite->id));
        self::assertTrue($this->service()->gehoertCustomer($customer, $erste->id));
        self::assertSame(1, $this->anzahlWarenkoerbe());
    }

    public function testAnzahlZaehltPositionenOhneWarenkorbAnzulegen(): void
    {
        $customer = CustomerFactory::createOne();
        self::assertSame(0, $this->service()->anzahl($customer));
        self::assertSame(0, $this->anzahlWarenkoerbe());

        WarenkorbFactory::new()->fuer($customer)
            ->mitWaren(WareFactory::createOne(), WareFactory::createOne())
            ->create();
        WarenkorbFactory::new()->fuer(CustomerFactory::createOne())->mitWaren(WareFactory::createOne())->create();

        self::assertSame(2, $this->service()->anzahl($customer));
    }

    public function testAnzahlIstNullOhneWarenkorb(): void
    {
        self::assertSame(0, $this->service()->anzahl(CustomerFactory::createOne()));
    }

    public function testWareIdsLiefertIdsInReihenfolge(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($a, $b)->create();
        $this->em()->clear();

        $ids = $this->service()->wareIds($customer);

        self::assertCount(2, $ids);
        self::assertTrue($ids[0]->equals($a->getId()));
        self::assertTrue($ids[1]->equals($b->getId()));
        self::assertSame([], $this->service()->wareIds(CustomerFactory::createOne()));
    }

    public function testEntferneWareEntferntPositionDerWare(): void
    {
        $customer = CustomerFactory::createOne();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($a, $b)->create();
        $this->em()->clear();

        self::assertTrue($this->service()->entferneWare($customer, $a->getId()));

        $this->em()->clear();
        $ids = $this->service()->wareIds($customer);
        self::assertCount(1, $ids);
        self::assertTrue($ids[0]->equals($b->getId()));
        self::assertSame(1, $this->anzahlPositionen($customer));
    }

    public function testEntferneWareLiefertFalseFuerWareAusFremdemWarenkorb(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $eigene = WareFactory::createOne();
        $fremdeWare = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($meiner)->mitWaren($eigene)->create();
        WarenkorbFactory::new()->fuer($fremder)->mitWaren($fremdeWare)->create();
        $this->em()->clear();

        self::assertFalse($this->service()->entferneWare($meiner, $fremdeWare->getId()));
        self::assertFalse($this->service()->entferneWare(CustomerFactory::createOne(), $eigene->getId()));

        self::assertSame(1, $this->anzahlPositionen($fremder));
        self::assertSame(1, $this->anzahlPositionen($meiner));
    }

    private function service(): CustomerWarenkorb
    {
        return self::getContainer()->get(CustomerWarenkorb::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function anzahlPositionen(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
    }

    private function anzahlWarenkoerbe(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM warenkorb');
    }
}
