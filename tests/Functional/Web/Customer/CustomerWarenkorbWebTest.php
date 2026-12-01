<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GastWarenkorbTrait;
use App\Warenkorb\CustomerWarenkorb;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerWarenkorbWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GastWarenkorbTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerLegtWareInDatenbankWarenkorbUndBadgeZeigtEins(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();

        $crawler = $client->request('GET', '/');
        $selektor = 'form[action$="/warenkorb/hinzufuegen/' . $ware->getId()->toRfc4122() . '"]';
        $client->submit($crawler->filter($selektor)->form());

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSame([$ware->getId()->toRfc4122()], $this->dbIds($customer));
        self::assertSame([], $this->gastWarenkorbWareIds($client));
    }

    public function testCustomerSiehtGenauEinenWarenkorbOhneListenUi(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();
        $this->dbFuellen($customer, [$ware]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#position-' . $ware->getId()->toRfc4122());
        self::assertSelectorCount(1, '[id^="position-"]');
        self::assertSelectorNotExists('select[name="warenkorb"]');
        self::assertSelectorNotExists('a[href*="/warenkoerbe"]');
    }

    public function testCustomerEntferntWareAusDatenbankWarenkorb(): void
    {
        [$client, $customer] = $this->angemeldet();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->dbFuellen($customer, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-success',
            'Die Ware wurde aus dem Warenkorb entfernt.',
        );
        self::assertSame([$b->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerEntferntFremdeWareErhaeltHinweisNichtImWarenkorb(): void
    {
        [$client, $customer] = $this->angemeldet();
        $a = WareFactory::createOne();
        $fremd = WareFactory::createOne();
        $this->dbFuellen($customer, [$a]);
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request('POST', '/warenkorb/entfernen/' . $fremd->getId()->toRfc4122(), ['_csrf_token' => $token]);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertSame([$a->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerLeertDatenbankWarenkorb(): void
    {
        [$client, $customer] = $this->angemeldet();
        $this->dbFuellen($customer, [WareFactory::createOne(), WareFactory::createOne()]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('form[action$="/warenkorb/leeren"]')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        self::assertSame([], $this->dbIds($customer));
    }

    public function testCustomerTauschtWareGegenVarianteDerselbenVersion(): void
    {
        [$client, $customer] = $this->angemeldet();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->dbFuellen($customer, [$alt]);

        $this->tauschen($client, $alt, $neu);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware wurde getauscht.');
        self::assertSame([$neu->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerTauschenGegenFremdeVersionAbgelehnt(): void
    {
        [$client, $customer] = $this->angemeldet();
        $alt = WareFactory::createOne();
        $neu = WareFactory::createOne();
        $this->dbFuellen($customer, [$alt]);

        $this->tauschen($client, $alt, $neu);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', 'derselben Version');
        self::assertSame([$alt->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerAlternativenZeigenNurNichtEnthalteneVarianten(): void
    {
        [$client, $customer] = $this->angemeldet();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $enthalten = WareFactory::createOne(['version' => $version]);
        $frei = WareFactory::createOne(['version' => $version]);
        $this->dbFuellen($customer, [$alt, $enthalten]);

        $client->request('GET', '/warenkorb/alternativen/' . $alt->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#alternative-' . $frei->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $enthalten->getId()->toRfc4122());
    }

    public function testTurboStreamAntwortAktualisiertBadgeMitDatenbankAnzahl(): void
    {
        [$client, $customer] = $this->angemeldet();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->dbFuellen($customer, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit(
            $crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form(),
            [],
            ['HTTP_ACCEPT' => self::TURBO],
        );

        self::assertResponseStatusCodeSame(200);
        $inhalt = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="warenkorb-badge">', $inhalt);
        self::assertMatchesRegularExpression('/id="warenkorb-badge".*?badge[^>]*>\s*1\s*</s', $inhalt);
    }

    public function testHinzufuegenBeiVollemWarenkorbMeldetVoll(): void
    {
        [$client, $customer] = $this->angemeldet();
        $this->dbFuellen($customer, WareFactory::createMany(50));
        $neue = WareFactory::createOne();
        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request(
            'POST',
            '/warenkorb/hinzufuegen/' . $neue->getId()->toRfc4122(),
            ['_csrf_token' => $token],
            server: ['HTTP_ORIGIN' => 'http://localhost'],
        );

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist voll');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '50');
        self::assertCount(50, $this->dbIds($customer));
    }

    /** @return array{0: KernelBrowser, 1: Customer} */
    private function angemeldet(): array
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        return [$client, $customer];
    }

    /** @param list<Ware> $waren */
    private function dbFuellen(Customer $customer, array $waren): void
    {
        $service = self::getContainer()->get(CustomerWarenkorb::class);
        foreach ($waren as $ware) {
            $service->hinzufuegen($customer, $ware->getId());
        }
    }

    /** @return list<string> */
    private function dbIds(Customer $customer): array
    {
        $service = self::getContainer()->get(CustomerWarenkorb::class);

        return array_map(static fn ($id): string => $id->toRfc4122(), $service->wareIds($customer));
    }

    private function tauschen(KernelBrowser $client, Ware $alt, Ware $neu): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request(
            'POST',
            '/warenkorb/tauschen/' . $alt->getId()->toRfc4122() . '/' . $neu->getId()->toRfc4122(),
            ['_csrf_token' => $token],
        );
    }
}
