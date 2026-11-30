<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Bestellung;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class BestellungStartenTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testStartSperrtAlleWarenFuerSechzigMinutenUndLeitetAufUebersicht(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$a, $b]);

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $bestellung = $this->bestellungen()[0];
        foreach ([$a, $b] as $ware) {
            $zeile = $this->wareZeile($ware->getId()->toRfc4122());
            self::assertSame($bestellung->getId()->toRfc4122(), $zeile['locked_by']);
            self::assertSame('2026-06-15 11:00:00', substr((string) $zeile['locked_until'], 0, 19));
        }
    }

    public function testLeererWarenkorbZeigtMeldung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, []);

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist leer.');
        self::assertCount(0, $this->bestellungen());
    }

    public function testVerkaufteWareNenntGrundUndSperrtNichts(): void
    {
        $client = static::createClient();
        $frei = WareFactory::createOne();
        $verkauft = WareFactory::new()->verkauft()->create();
        $this->gastWarenkorbFuellen($client, [$frei, $verkauft]);
        $name = $verkauft->getHersteller()->getName() . ' ' . $verkauft->getModell()->getName() . ' '
            . $verkauft->getVersion()->getName();

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Nicht bestellbar: ' . $name . ' (verkauft)',
        );
        self::assertNull($this->wareZeile($frei->getId()->toRfc4122())['locked_by']);
        self::assertCount(2, $this->gastWarenkorbWareIds($client));
    }

    public function testFremdGesperrteWareIstReserviert(): void
    {
        $client = static::createClient();
        $gesperrt = WareFactory::new()->gesperrt()->create();
        $this->gastWarenkorbFuellen($client, [$gesperrt]);

        $this->starten($client);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', '(reserviert)');
    }

    public function testStartBeiLaufenderBestellungLegtKeineNeueAn(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);
        $erste = $this->bestellungen()[0]->getId()->toRfc4122();

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $alle = $this->bestellungen();
        self::assertCount(1, $alle);
        self::assertSame($erste, $alle[0]->getId()->toRfc4122());
    }

    public function testOhneCsrfTokenIst403(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $client->request('POST', '/bestellung/starten', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->bestellungen());
    }

    public function testSechsterStartInEinerStundeIst429(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->gastWarenkorbFuellen($client, []);
        for ($i = 0; $i < 5; ++$i) {
            $this->starten($client);
            self::assertResponseRedirects('http://localhost/warenkorb', 303);
        }

        $this->starten($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSelectorTextContains('main', 'Zu viele Versuche');
        self::assertSelectorTextContains('main', 'Minuten');
    }

    private function starten(KernelBrowser $client): void
    {
        WareFactory::createOne();
        $crawler = $client->request('GET', '/');
        if ($crawler->filter('input[name="_csrf_token"]')->count() === 0) {
            // Bei laufender Bestellung sind die Shop-Formulare gesperrt; die Übersicht liefert ein Token.
            $crawler = $client->request('GET', '/bestellung');
        }
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
    }

    /** @return list<Bestellung> */
    private function bestellungen(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Bestellung::class)->findAll();
    }

    /** @return array{locked_by: ?string, locked_until: ?string} */
    private function wareZeile(string $id): array
    {
        $zeile = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT locked_by, locked_until FROM ware WHERE id = ?',
            [$id],
        );
        self::assertIsArray($zeile);

        return ['locked_by' => $zeile['locked_by'], 'locked_until' => $zeile['locked_until']];
    }
}
