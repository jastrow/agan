<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Bestellung\Bestellstatus;
use App\Bestellung\CustomerBestellung;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Warenkorb\CustomerWarenkorb;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerBestellungWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerStartetBestellungWarenGesperrtLockedUntilInSechzigMinuten(): void
    {
        [$client, $customer] = $this->angemeldet();
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $this->dbFuellen($customer, [$a, $b]);

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $bestellungen = $this->bestellungen();
        self::assertCount(1, $bestellungen);
        self::assertSame($customer->getId()->toRfc4122(), $bestellungen[0]->getCustomer()?->getId()->toRfc4122());
        foreach ([$a, $b] as $ware) {
            $zeile = $this->wareZeile($ware->getId()->toRfc4122());
            self::assertSame($bestellungen[0]->getId()->toRfc4122(), $zeile['locked_by']);
            self::assertSame('2026-06-15 11:00:00', substr((string) $zeile['locked_until'], 0, 19));
        }
    }

    public function testCustomerStartMitLeeremWarenkorbZeigtMeldungNichtsGesperrt(): void
    {
        [$client] = $this->angemeldet();

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist leer.');
        self::assertCount(0, $this->bestellungen());
    }

    public function testCustomerStartMitVerkaufterWareNenntWareUndGrund(): void
    {
        [$client, $customer] = $this->angemeldet();
        $frei = WareFactory::createOne();
        $verkauft = WareFactory::createOne();
        $this->dbFuellen($customer, [$frei, $verkauft]);
        $name = $verkauft->getHersteller()->getName() . ' ' . $verkauft->getModell()->getName() . ' '
            . $verkauft->getVersion()->getName();
        $this->verkaufen($verkauft);

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Nicht bestellbar: ' . $name . ' (verkauft)',
        );
        self::assertNull($this->wareZeile($frei->getId()->toRfc4122())['locked_by']);
        self::assertCount(0, $this->bestellungen());
    }

    public function testCustomerStartBeiLaufenderBestellungLeitetAufUebersichtOhneNeueBestellung(): void
    {
        [$client, $customer] = $this->angemeldet();
        $this->dbFuellen($customer, [WareFactory::createOne()]);
        $this->starten($client);
        $erste = $this->bestellungen()[0]->getId()->toRfc4122();

        $this->tokenHolen($client);
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $bestellungen = $this->bestellungen();
        self::assertCount(1, $bestellungen);
        self::assertSame($erste, $bestellungen[0]->getId()->toRfc4122());
    }

    public function testCustomerUebersichtZeigtPositionenSummeUndGesperrtBis(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();
        $this->dbFuellen($customer, [$ware]);
        $this->starten($client);

        $client->request('GET', '/bestellung');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#bestellung-gesperrt-bis', '15.06.2026 13:00');
        self::assertSelectorCount(1, '#position-' . $ware->getId()->toRfc4122());
        self::assertSelectorExists('#bestellung-summe');
    }

    public function testCustomerSchliesstAbBestaetigungUndPositionenAusWarenkorbEntfernt(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();
        $this->dbFuellen($customer, [$ware]);
        $this->starten($client);
        $this->tokenHolen($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/bestellung/bestaetigung', 303);
        self::assertSame(Bestellstatus::Bestellt, $this->bestellungen()[0]->getStatus());
        self::assertTrue((bool) $this->wareZeile($ware->getId()->toRfc4122())['verkauft']);
        self::assertSame([], $this->dbIds($customer));
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Bestellung abgeschlossen');
        self::assertSelectorTextContains('main', $ware->getModell()->getName());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }

    public function testCustomerBrichtAbSperrenFreiUndWarenkorbWiederAenderbar(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();
        $this->dbFuellen($customer, [$ware]);
        $this->starten($client);
        $this->tokenHolen($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Bestellung wurde abgebrochen.');
        self::assertSame(Bestellstatus::Abgebrochen, $this->bestellungen()[0]->getStatus());
        self::assertNull($this->wareZeile($ware->getId()->toRfc4122())['locked_by']);
        self::assertSelectorExists('form.entfernen');
        self::assertSame([$ware->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerAbschliessenNachAblaufMeldetAbgelaufen(): void
    {
        [$client, $customer] = $this->angemeldet();
        $this->dbFuellen($customer, [WareFactory::createOne()]);
        $this->starten($client);
        $this->tokenHolen($client);

        self::mockTime('2026-06-15 11:00:00');
        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $this->token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
        );
        self::assertNotSame(Bestellstatus::Bestellt, $this->bestellungen()[0]->getStatus());
    }

    public function testCustomerWarenkorbGesperrtBeiLaufenderBestellungHinzufuegenEntfernenLeerenTauschen(): void
    {
        [$client, $customer] = $this->angemeldet();
        $version = VersionFactory::createOne();
        $im = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->dbFuellen($customer, [$im]);
        $this->starten($client);
        $this->tokenHolen($client);
        $a = $im->getId()->toRfc4122();
        $n = $neu->getId()->toRfc4122();

        foreach (
            [
            '/warenkorb/hinzufuegen/' . $n,
            '/warenkorb/entfernen/' . $a,
            '/warenkorb/leeren',
            '/warenkorb/tauschen/' . $a . '/' . $n,
            ] as $pfad
        ) {
            $client->request('POST', $pfad, ['_csrf_token' => $this->token], server: self::ORIGIN);

            self::assertResponseRedirects('http://localhost/bestellung', 303, $pfad);
            $client->followRedirect();
            self::assertSelectorTextContains(
                '#flash-meldungen .alert-warning',
                'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
            );
            self::assertSame([$a], $this->dbIds($customer), $pfad);
        }
    }

    public function testShopZeigtGesperrtenButtonBeiLaufenderCustomerBestellung(): void
    {
        [$client, $customer] = $this->angemeldet();
        $this->dbFuellen($customer, [WareFactory::createOne()]);
        $andere = WareFactory::createOne();
        $this->starten($client);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.');
        self::assertSelectorNotExists('form[action$="/warenkorb/hinzufuegen/' . $andere->getId()->toRfc4122() . '"]');
    }

    public function testBestellungLaeuftInApiGestartetWirdImWebAngezeigt(): void
    {
        [$client, $customer] = $this->angemeldet();
        $ware = WareFactory::createOne();
        $this->dbFuellen($customer, [$ware]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $aktuell = $em->find(Customer::class, $customer->getId());
        self::assertNotNull($aktuell);
        self::getContainer()->get(CustomerBestellung::class)->starten($aktuell);

        $client->request('GET', '/bestellung');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#position-' . $ware->getId()->toRfc4122());
    }

    public function testCustomerUebersichtOhneBestellungLeitetAufWarenkorb(): void
    {
        [$client] = $this->angemeldet();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testCustomerSechsterStartLiefert429MitRetryAfter(): void
    {
        [$client] = $this->angemeldet();
        $client->disableReboot();
        for ($i = 0; $i < 5; ++$i) {
            $this->starten($client);
            self::assertResponseRedirects('http://localhost/warenkorb', 303);
        }

        $this->starten($client);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testCustomerDrosselungUnabhaengigVonGastIpLimit(): void
    {
        [$client, $customer] = $this->angemeldet();
        $client->disableReboot();
        $limiter = self::getContainer()->get('limiter.bestellung_start');
        $limiter->create('ip:127.0.0.1')->consume(5);
        $this->dbFuellen($customer, [WareFactory::createOne()]);

        $this->starten($client);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }

    public function testCustomerUndApiTeilenStartLimit(): void
    {
        [$client, $customer] = $this->angemeldet();
        $client->disableReboot();
        $limiter = self::getContainer()->get('limiter.bestellung_start');
        $limiter->create('customer:' . $customer->getId()->toRfc4122())->consume(5);

        $this->starten($client);

        self::assertResponseStatusCodeSame(429);
    }

    public function testFremdeLaufendeBestellungWirdImWebNichtAngezeigt(): void
    {
        [$client] = $this->angemeldet();
        BestellungFactory::new()->fuer(CustomerFactory::createOne())->create();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    private const array ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    private string $token = '';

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

    private function tokenHolen(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/bestellung');
        $this->token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    /** Startet über das Formular im Warenkorb. */
    private function starten(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $form = $crawler->filter('form.bestellen');
        if ($form->count() > 0) {
            $client->submit($form->form());

            return;
        }

        // Leerer Warenkorb: das Formular fehlt, das Token kommt aus dem Shop (CSRF-Token ist je Session stabil).
        WareFactory::createOne();
        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: self::ORIGIN);
    }

    private function verkaufen(Ware $ware): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement(
            'UPDATE ware SET verkauft = true WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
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
