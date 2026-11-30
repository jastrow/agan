<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellung;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class BestellungAbschliessenTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    private ?string $token = null;

    protected function setUp(): void
    {
        $this->token = null;
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testAbschlussVerkauftWarenLeertPositionenUndVergisstBestellung(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $c = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$a, $b, $c]);
        $this->starten($client);

        $this->abschliessen($client);

        self::assertResponseRedirects('http://localhost/bestellung/bestaetigung', 303);
        self::assertEmailCount(0);
        self::assertSame(Bestellstatus::Bestellt, $this->bestellungen()[0]->getStatus());
        foreach ([$a, $b, $c] as $ware) {
            $zeile = $this->wareZeile($ware->getId()->toRfc4122());
            self::assertTrue((bool) $zeile['verkauft']);
            self::assertNotNull($zeile['verkauft_am']);
            self::assertNull($zeile['locked_by']);
            self::assertNotNull($zeile['bestellung_id']);
        }
        self::assertSame([], $this->gastWarenkorbWareIds($client));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    public function testBestaetigungZeigtSummePositionenEinmalig(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);
        $this->abschliessen($client);

        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bestellung abgeschlossen');
        self::assertSelectorTextContains('main', 'keine Zahlung');
        self::assertSelectorTextContains('main', $ware->getModell()->getName());
        self::assertSelectorExists('#bestellung-summe');
        self::assertSelectorNotExists('#flash-meldungen .alert');

        $client->request('GET', '/bestellung/bestaetigung');
        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testBestaetigungOhneAbschlussLeitetAufShop(): void
    {
        $client = static::createClient();

        $client->request('GET', '/bestellung/bestaetigung');

        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testAbgelaufeneBestellungWirdNichtVerkauft(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);
        $this->token = $this->csrfToken($client);

        self::mockTime('2026-06-15 11:01:00');
        $this->abschliessen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Bestellung ist abgelaufen.');
        self::assertFalse((bool) $this->wareZeile($ware->getId()->toRfc4122())['verkauft']);
        self::assertSame(Bestellstatus::InBestellung, $this->bestellungen()[0]->getStatus());
    }

    public function testAbgebrocheneBestellungMeldetOhneFehler(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);
        $crawler = $client->request('GET', '/bestellung');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $bestellung = $em->getRepository(Bestellung::class)->findAll()[0];
        $jetzt = self::getContainer()->get(ClockInterface::class)->now();
        $bestellung->abbrechen(\DateTimeImmutable::createFromInterface($jetzt));
        $em->flush();

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert', 'Die Bestellung wurde abgebrochen.');
        self::assertFalse((bool) $this->wareZeile($ware->getId()->toRfc4122())['verkauft']);
    }

    public function testZweimaligesAbschliessenMeldetKeineBestellung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);
        $this->abschliessen($client);

        $this->abschliessen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testUebersichtEnthaeltAbschlussFormular(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);

        $client->request('GET', '/bestellung');

        self::assertSelectorExists('form[action="/bestellung/abschliessen"] button[type="submit"]');
        self::assertSelectorTextContains('form[action="/bestellung/abschliessen"]', 'Verbindlich bestellen');
    }

    public function testOhneCsrfTokenIst403(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse((bool) $this->wareZeile($ware->getId()->toRfc4122())['verkauft']);
    }

    public function testSechsterAbschlussIst429UndStartLimitBleibtGetrennt(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);
        for ($i = 0; $i < 5; ++$i) {
            $this->abschliessen($client);
            self::assertNotSame(429, $client->getResponse()->getStatusCode());
        }

        $this->abschliessen($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSelectorTextContains('main', 'Zu viele Versuche');

        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);
        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    private function csrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/bestellung');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function starten(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
    }

    private function abschliessen(KernelBrowser $client): void
    {
        // Die Übersicht gibt es nur bei laufender Bestellung; das Token ist je Session stabil.
        $this->token ??= $this->csrfToken($client);
        $token = $this->token;
        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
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

    /** @return array<string, mixed> */
    private function wareZeile(string $id): array
    {
        $zeile = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT * FROM ware WHERE id = ?',
            [$id],
        );
        self::assertIsArray($zeile);

        return $zeile;
    }
}
