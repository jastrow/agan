<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WarenkorbEntfernenTest extends WebTestCase
{
    use GastWarenkorbTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    public function testEntfernenOhneTurboRedirectMitFlash(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne(['preis' => 10000]);
        $b = WareFactory::createOne(['preis' => 20000]);
        $this->gastWarenkorbFuellen($client, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-success',
            'Die Ware wurde aus dem Warenkorb entfernt.',
        );
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSame([$b->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testEntfernenMitTurboStreamErsetztInhaltBadgeUndFlash(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne(['preis' => 10000]);
        $b = WareFactory::createOne(['preis' => 20000]);
        $this->gastWarenkorbFuellen($client, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit(
            $crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form(),
            [],
            ['HTTP_ACCEPT' => self::TURBO],
        );

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(
            'text/vnd.turbo-stream.html',
            (string) $client->getResponse()->headers->get('Content-Type'),
        );
        $inhalt = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="warenkorb-badge">', $inhalt);
        self::assertStringContainsString('<turbo-stream action="replace" target="flash-meldungen">', $inhalt);
        self::assertStringContainsString('<turbo-stream action="replace" target="warenkorb-inhalt">', $inhalt);
        self::assertStringContainsString('id="warenkorb-summe"', $inhalt);
        self::assertStringContainsString('200,00', $inhalt);
        self::assertStringNotContainsString('id="position-' . $a->getId()->toRfc4122() . '"', $inhalt);
        self::assertStringContainsString('id="position-' . $b->getId()->toRfc4122() . '"', $inhalt);
    }

    public function testEntfernenOhneCsrfIst403UndAendertNichts(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $client->request('POST', '/warenkorb/entfernen/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$ware->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testEntfernenNichtEnthalteneWareMeldetHinweis(): void
    {
        $client = static::createClient();
        $enthalten = WareFactory::createOne();
        $fremd = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$enthalten]);
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request('POST', '/warenkorb/entfernen/' . $fremd->getId()->toRfc4122(), ['_csrf_token' => $token]);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
    }

    public function testLeerenMitCsrf(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, WareFactory::createMany(2));
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('form.leeren')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Der Warenkorb wurde geleert.');
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Der Warenkorb ist leer.');
        self::assertSame([], $this->gastWarenkorbWareIds($client));
    }

    public function testLeerenOhneCsrfIst403(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $client->request('POST', '/warenkorb/leeren');

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->gastWarenkorbWareIds($client));
    }
}
