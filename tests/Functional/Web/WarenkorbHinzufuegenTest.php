<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Ware;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Uid\Uuid;

final class WarenkorbHinzufuegenTest extends WebTestCase
{
    use GastWarenkorbTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    public function testHinzufuegenOhneTurboRedirectMitFlashUndBadge(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();

        $this->hinzufuegenUeberListe($client, $ware);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSame([$ware->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testHinzufuegenMitTurboStreamErsetztBadgeUndFlash(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();

        $this->hinzufuegenUeberListe($client, $ware, self::TURBO);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(
            'text/vnd.turbo-stream.html',
            (string) $client->getResponse()->headers->get('Content-Type'),
        );
        $inhalt = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="warenkorb-badge">', $inhalt);
        self::assertStringContainsString('<turbo-stream action="replace" target="flash-meldungen">', $inhalt);
        self::assertStringContainsString('id="warenkorb-badge"', $inhalt);
        self::assertStringContainsString('Die Ware liegt jetzt im Warenkorb.', $inhalt);
        self::assertStringNotContainsString('warenkorb-inhalt', $inhalt);

        // Meldung wurde nicht zusätzlich als Flash gemerkt
        $client->request('GET', '/');
        self::assertSelectorNotExists('#flash-meldungen .alert');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
    }

    public function testDoppeltesHinzufuegenMeldetBereitsVorhanden(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $this->hinzufuegenUeberListe($client, $ware);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Die Ware liegt bereits im Warenkorb.');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertCount(1, $this->gastWarenkorbWareIds($client));
    }

    public function testVerkaufteWareMeldetNichtVerfuegbar(): void
    {
        $client = static::createClient();
        $token = $this->tokenAusListe($client);
        $ware = WareFactory::new()->verkauft()->create();

        $client->request('POST', $this->url($ware), ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }

    public function testUnbekannteWareMeldetNichtVerfuegbar(): void
    {
        $client = static::createClient();
        $token = $this->tokenAusListe($client);

        $url = '/warenkorb/hinzufuegen/' . Uuid::v7()->toRfc4122();
        $client->request('POST', $url, ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
    }

    public function testVollerWarenkorbMeldetVollOhneZuAendern(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, WareFactory::createMany(50));
        $neue = WareFactory::createOne();

        $this->hinzufuegenUeberListe($client, $neue);

        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Der Warenkorb ist voll (maximal 50 Positionen).',
        );
        self::assertSelectorTextSame('#warenkorb-badge .badge', '50');
        self::assertCount(50, $this->gastWarenkorbWareIds($client));
    }

    public function testOhneCsrfTokenIst403UndWareNichtImWarenkorb(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $vorhanden = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$vorhanden]);
        $client->request('GET', '/');

        $client->request('POST', $this->url($ware));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$vorhanden->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testUngueltigesTokenIst403(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $vorhanden = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$vorhanden]);
        $client->request('GET', '/');

        $client->request('POST', $this->url($ware), ['_csrf_token' => 'falsch']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$vorhanden->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testFremdeOriginIst403(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $vorhanden = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$vorhanden]);
        $token = $this->tokenAusListe($client);

        $client->request('POST', $this->url($ware), ['_csrf_token' => $token], server: [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_REFERER' => 'https://evil.example/',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$vorhanden->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testFremderRefererFuehrtZurueckZumShop(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $token = $this->tokenAusListe($client);

        $client->request('POST', $this->url($ware), ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'https://evil.example/seite',
        ]);

        self::assertResponseRedirects('http://localhost/', 303);
    }

    public function testGleicherRefererFuehrtZurueckZurDetailseite(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $url = '/waren/' . $ware->getId()->toRfc4122();
        $crawler = $client->request('GET', $url);

        $client->submit($crawler->filter('#ware-detail form')->form());

        self::assertResponseRedirects('http://localhost' . $url, 303);
    }

    public function testGetAufHinzufuegenIstNichtErlaubt(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();

        $client->request('GET', $this->url($ware));

        self::assertResponseStatusCodeSame(405);
    }

    private function hinzufuegenUeberListe(KernelBrowser $client, Ware $ware, ?string $accept = null): void
    {
        $crawler = $client->request('GET', '/');
        $server = $accept === null ? [] : ['HTTP_ACCEPT' => $accept];
        $client->submit($this->formular($crawler, $ware), [], $server);
    }

    private function formular(Crawler $crawler, Ware $ware): Form
    {
        return $crawler->filter(sprintf('#ware-%s form', $ware->getId()->toRfc4122()))->form();
    }

    private function tokenAusListe(KernelBrowser $client): string
    {
        WareFactory::createOne();
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    private function url(Ware $ware): string
    {
        return '/warenkorb/hinzufuegen/' . $ware->getId()->toRfc4122();
    }
}
