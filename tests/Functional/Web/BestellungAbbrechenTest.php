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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class BestellungAbbrechenTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testAbbrechenGibtSperrenFreiLaesstWarenkorbUnveraendertUndBeendetBestellung(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$a, $b]);
        $this->starten($client);

        $this->abbrechen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        foreach ([$a, $b] as $ware) {
            self::assertNull($this->lockedBy($ware->getId()->toRfc4122()));
        }
        self::assertSame(Bestellstatus::Abgebrochen, $this->bestellungen()[0]->getStatus());
        self::assertCount(2, $this->gastWarenkorbWareIds($client));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    public function testZweimaligesAbbrechenIstIdempotentMitMeldung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);
        $this->abbrechen($client);

        $this->abbrechen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(Bestellstatus::Abgebrochen, $this->bestellungen()[0]->getStatus());
    }

    public function testAbgelaufeneBestellungLaesstSichOhneFehlerAbbrechen(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);

        self::mockTime('2026-06-15 11:01:00');
        $this->abbrechen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        self::assertSame(Bestellstatus::Abgebrochen, $this->bestellungen()[0]->getStatus());
        self::assertNull($this->lockedBy($ware->getId()->toRfc4122()));
    }

    public function testOhneLaufendeBestellungMeldetKeineBestellung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $this->abbrechen($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testUebersichtEnthaeltAbbrechenFormularMitBestaetigung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);

        $client->request('GET', '/bestellung');

        self::assertSelectorExists('form[action="/bestellung/abbrechen"][data-turbo-confirm]');
    }

    public function testOhneCsrfTokenIst403(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->starten($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => 'falsch'], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(Bestellstatus::InBestellung, $this->bestellungen()[0]->getStatus());
    }

    private function starten(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    private function abbrechen(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        if ($crawler->filter('input[name="_csrf_token"]')->count() === 0) {
            // Bei laufender Bestellung hat der Warenkorb keine Formulare mehr; die Übersicht liefert das Token.
            $crawler = $client->request('GET', '/bestellung');
        }
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: [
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

    private function lockedBy(string $id): ?string
    {
        $wert = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne(
            'SELECT locked_by FROM ware WHERE id = ?',
            [$id],
        );

        return $wert === false ? null : $wert;
    }
}
