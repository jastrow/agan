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
use App\Tests\Factory\WareFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Warenkorb\CustomerWarenkorb;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Aktionen auf fremde Daten bleiben wirkungslos (kein Voter: Daten werden nur über den Käufer der Session geladen).
 */
final class CustomerFremdeDatenWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;

    private const array ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerSiehtFremdenWarenkorbNicht(): void
    {
        [$client] = $this->angemeldet();
        $fremder = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $this->dbFuellen($fremder, [$ware]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#position-' . $ware->getId()->toRfc4122());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }

    public function testCustomerEntfernenWirktNichtAufFremdenWarenkorb(): void
    {
        [$client] = $this->angemeldet();
        $fremder = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $this->dbFuellen($fremder, [$ware]);
        $token = $this->token($client);

        $client->request(
            'POST',
            '/warenkorb/entfernen/' . $ware->getId()->toRfc4122(),
            ['_csrf_token' => $token],
            server: self::ORIGIN,
        );

        self::assertResponseRedirects('http://localhost/', 303); // zurück zur Seite des Tokens (Referer)
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertSame([$ware->getId()->toRfc4122()], $this->dbIds($fremder));
    }

    public function testCustomerAbbrechenTrifftFremdeLaufendeBestellungNicht(): void
    {
        [$client] = $this->angemeldet();
        [$fremder, $ware] = $this->fremdeLaufendeBestellung();
        $token = $this->token($client);

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(Bestellstatus::InBestellung, $this->bestellungen()[0]->getStatus());
        self::assertNotNull($this->lockedBy($ware));
        self::assertSame([$ware->getId()->toRfc4122()], $this->dbIds($fremder));
    }

    public function testCustomerAbschliessenTrifftFremdeBestellungNicht(): void
    {
        [$client] = $this->angemeldet();
        [, $ware] = $this->fremdeLaufendeBestellung();
        $token = $this->token($client);

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
        self::assertSame(Bestellstatus::InBestellung, $this->bestellungen()[0]->getStatus());
        self::assertFalse((bool) $this->wareZeile($ware)['verkauft']);
    }

    public function testGastSiehtLaufendeCustomerBestellungNicht(): void
    {
        $client = self::createClient();
        [, $ware] = $this->fremdeLaufendeBestellung();

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);

        $crawler = $client->request('GET', '/');
        self::assertSelectorTextNotContains('main', 'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: self::ORIGIN);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        self::assertSame(Bestellstatus::InBestellung, $this->bestellungen()[0]->getStatus());
        self::assertNotNull($this->lockedBy($ware));
    }

    public function testCustomerUebersichtZeigtKeineGastBestellungDerSession(): void
    {
        [$client] = $this->angemeldet();
        BestellungFactory::new()->create();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    /** @return array{0: KernelBrowser, 1: Customer} */
    private function angemeldet(): array
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        return [$client, $customer];
    }

    /** @return array{0: Customer, 1: Ware} fremder Customer mit laufender Bestellung und gesperrter Ware */
    private function fremdeLaufendeBestellung(): array
    {
        $fremder = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $this->dbFuellen($fremder, [$ware]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $aktuell = $em->find(Customer::class, $fremder->getId());
        self::assertNotNull($aktuell);
        self::getContainer()->get(CustomerBestellung::class)->starten($aktuell);

        return [$fremder, $ware];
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

    private function token(KernelBrowser $client): string
    {
        WareFactory::createOne();
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    /** @return list<Bestellung> */
    private function bestellungen(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Bestellung::class)->findAll();
    }

    private function lockedBy(Ware $ware): mixed
    {
        return $this->wareZeile($ware)['locked_by'];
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
}
