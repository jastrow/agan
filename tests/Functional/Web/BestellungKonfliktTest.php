<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Ware;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\FlushKonflikt;
use App\Tests\Support\GastWarenkorbTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Paralleler Konflikt (OptimisticLockException im Flush) wird zu einer Meldung, nicht zu einem 500.
 */
final class BestellungKonfliktTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testKonfliktBeimStartMeldetFehlerUndSperrtNichts(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $konflikt = FlushKonflikt::registrieren(self::getContainer()->get(EntityManagerInterface::class));
        $konflikt->scharfSchalten();

        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        self::assertNull($this->wareZeile($ware)['locked_by']);
        self::assertSame(0, $this->bestellungenAnzahl());
    }

    public function testKonfliktBeimAbschlussMeldetFehlerUndVerkauftNichts(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        $token = (string) $client->request('GET', '/bestellung')
            ->filter('form[action="/bestellung/abschliessen"] input[name="_csrf_token"]')->attr('value');
        $konflikt = FlushKonflikt::registrieren(self::getContainer()->get(EntityManagerInterface::class));
        $konflikt->scharfSchalten();

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        $zeile = $this->wareZeile($ware);
        self::assertFalse((bool) $zeile['verkauft']);
        self::assertNotNull($zeile['locked_by']);
    }

    public function testKonfliktBeimAbbrechenMeldetFehlerUndBehaeltSperren(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        $token = (string) $client->request('GET', '/bestellung')
            ->filter('form[action="/bestellung/abbrechen"] input[name="_csrf_token"]')->attr('value');
        $konflikt = FlushKonflikt::registrieren(self::getContainer()->get(EntityManagerInterface::class));
        $konflikt->scharfSchalten();

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        self::assertNotNull($this->wareZeile($ware)['locked_by']);
    }

    /** @return array<string, mixed> */
    private function wareZeile(Ware $ware): array
    {
        $zeile = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT * FROM ware WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);

        return $zeile;
    }

    private function bestellungenAnzahl(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT COUNT(*) FROM bestellung');
    }
}
