<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GastWarenkorbTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class WarenkorbUebernahmeLoginTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testLoginUebernimmtGastWarenkorbInDenDatenbankWarenkorb(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $this->customerEinloggen($client, 'max@example.com');

        self::assertSame([], $this->gastWarenkorbWareIds($client));
        $anzahl = self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery(
                'SELECT COUNT(p) FROM App\Entity\Warenkorbposition p JOIN p.warenkorb k WHERE k.customer = :c',
            )
            ->setParameter('c', $customer->getId())
            ->getSingleScalarResult();
        self::assertSame(1, (int) $anzahl);
        $client->followRedirect();
        self::assertSelectorNotExists('.alert-warning');
    }

    public function testAbgelehnteWareErscheintAlsHinweisNachLogin(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $ok = WareFactory::createOne();
        $geloescht = WareFactory::new()->geloescht()->create();
        $this->gastWarenkorbFuellen($client, [$ok, $geloescht]);

        $this->customerEinloggen($client, 'max@example.com');
        $client->followRedirect();

        self::assertSelectorCount(1, '#flash-meldungen .alert-warning');
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'nicht mehr verfügbar');
        self::assertSelectorTextNotContains('#flash-meldungen', 'nicht_gefunden');
        self::assertSelectorTextNotContains('#flash-meldungen', 'wareId');
    }

    public function testAbgelehnteWareWirdMitBezeichnungGenannt(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $geloescht = WareFactory::new()->geloescht()->create();
        $this->gastWarenkorbFuellen($client, [$geloescht]);

        $this->customerEinloggen($client, 'max@example.com');
        $client->followRedirect();

        $bezeichnung = $geloescht->getHersteller()->getName() . ' ' . $geloescht->getModell()->getName()
            . ' ' . $geloescht->getVersion()->getName();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', $bezeichnung);
        self::assertSelectorTextNotContains('#flash-meldungen .alert-warning', 'Eine Ware');
    }

    public function testNachLoginZeigtWarenkorbSeiteUebernommeneWare(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $this->customerEinloggen($client, 'max@example.com');
        $client->request('GET', '/warenkorb');

        self::assertSelectorCount(1, '#position-' . $ware->getId()->toRfc4122());
    }

    public function testNachLoginZaehltBadgeDatenbankPositionen(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne(), WareFactory::createOne()]);

        $this->customerEinloggen($client, 'max@example.com');
        $client->request('GET', '/');

        self::assertSelectorTextSame('#warenkorb-badge .badge', '2');
    }

    public function testNachLogoutIstWarenkorbWiederLeererGastWarenkorb(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->customerEinloggen($client, 'max@example.com');

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Abmelden')->form());
        $client->request('GET', '/');

        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }
}
