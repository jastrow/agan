<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class WarenkorbGesperrtTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    private const string TEXT = 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.';

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    /** @return iterable<string, array{string}> */
    public static function aenderungen(): iterable
    {
        yield 'hinzufuegen' => ['hinzufuegen'];
        yield 'entfernen' => ['entfernen'];
        yield 'leeren' => ['leeren'];
        yield 'tauschen' => ['tauschen'];
    }

    #[DataProvider('aenderungen')]
    public function testAenderungWirdAbgelehntMitFlashUndRedirectAufUebersicht(string $aktion): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $im = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$im]);
        $token = $this->bestellungStarten($client);

        $this->aktion($client, $aktion, $im->getId()->toRfc4122(), $neu->getId()->toRfc4122(), $token);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', self::TEXT);
        self::assertSame([$im->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testTurboStreamHinzufuegenBeiSperreIstRedirect303(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $token = $this->bestellungStarten($client);
        $neu = WareFactory::createOne();

        $pfad = '/warenkorb/hinzufuegen/' . $neu->getId()->toRfc4122();
        $client->request('POST', $pfad, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
            'HTTP_REFERER' => 'http://localhost/',
        ]);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        self::assertCount(1, $this->gastWarenkorbWareIds($client));
    }

    public function testNachAbbrechenWiederAenderbar(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $token = $this->bestellungStarten($client);
        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
        $client->followRedirect();
        $neu = WareFactory::createOne();

        $this->aktion($client, 'hinzufuegen', $neu->getId()->toRfc4122(), $neu->getId()->toRfc4122(), $token);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertCount(2, $this->gastWarenkorbWareIds($client));
    }

    public function testNachAblaufWiederAenderbar(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $token = $this->bestellungStarten($client);
        $neu = WareFactory::createOne();

        self::mockTime('2026-06-15 11:00:00');
        $this->aktion($client, 'hinzufuegen', $neu->getId()->toRfc4122(), $neu->getId()->toRfc4122(), $token);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertCount(2, $this->gastWarenkorbWareIds($client));
    }

    public function testWarenkorbZeigtBeiSperreKeineAenderungsButtons(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->bestellungStarten($client);

        $client->request('GET', '/warenkorb');

        self::assertSelectorNotExists('form.entfernen');
        self::assertSelectorNotExists('form.leeren');
        self::assertSelectorNotExists('turbo-frame');
        self::assertSelectorExists('#warenkorb-inhalt a[href="/bestellung"]');
    }

    public function testAlternativenZeigenBeiSperreKeineTauschenButtons(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $im = WareFactory::createOne(['version' => $version]);
        WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$im]);
        $client->request('GET', '/warenkorb/alternativen/' . $im->getId()->toRfc4122());
        self::assertSelectorExists('form[action^="/warenkorb/tauschen/"]');
        $this->bestellungStarten($client);

        $client->request('GET', '/warenkorb/alternativen/' . $im->getId()->toRfc4122());

        self::assertSelectorNotExists('form[action^="/warenkorb/tauschen/"]');
    }

    public function testShopListeUndDetailZeigenBeiSperreDeaktivierteButtonMitHinweis(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->bestellungStarten($client);

        foreach (['/', '/waren/' . $ware->getId()->toRfc4122()] as $pfad) {
            $client->request('GET', $pfad);

            self::assertSelectorNotExists('form[action^="/warenkorb/hinzufuegen/"]');
            self::assertSelectorExists('button[disabled][aria-label^="In den Warenkorb"]');
            self::assertSelectorTextContains('main', 'gesperrt');
        }
    }

    public function testShopZeigtOhneSperreAktiveButtons(): void
    {
        $client = static::createClient();
        WareFactory::createOne();

        $client->request('GET', '/');

        self::assertSelectorExists('form[action^="/warenkorb/hinzufuegen/"]');
        self::assertSelectorNotExists('button[disabled]');
    }

    /** Startet die Bestellung und liefert ein CSRF-Token aus der Übersicht. */
    private function bestellungStarten(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $crawler = $client->request('GET', '/bestellung');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function aktion(KernelBrowser $client, string $aktion, string $ware, string $neu, string $token): void
    {
        $pfad = match ($aktion) {
            'hinzufuegen' => '/warenkorb/hinzufuegen/' . $neu,
            'entfernen' => '/warenkorb/entfernen/' . $ware,
            'leeren' => '/warenkorb/leeren',
            default => '/warenkorb/tauschen/' . $ware . '/' . $neu,
        };
        $client->request('POST', $pfad, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/',
        ]);
    }
}
