<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellung;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GastWarenkorbTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class GastBestellungLoginAbbruchTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testLoginBrichtGastBestellungAbWarenFreiUndCustomerKannBestellen(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
        self::assertNotNull($this->lockedBy($ware->getId()->toRfc4122()));

        $this->customerEinloggen($client, 'max@example.com');

        $bestellungen = $this->bestellungen();
        self::assertCount(1, $bestellungen);
        self::assertSame(Bestellstatus::Abgebrochen, $bestellungen[0]->getStatus());
        self::assertNull($this->lockedBy($ware->getId()->toRfc4122()));

        $client->request('GET', '/bestellung');
        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $crawler = $client->followRedirect();
        self::assertSelectorExists('#position-' . $ware->getId()->toRfc4122());
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSelectorNotExists('.alert-warning');

        $client->submit($crawler->filter('form.bestellen')->form());

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $bestellungen = $this->bestellungen();
        self::assertCount(2, $bestellungen);
        $neue = array_values(array_filter(
            $bestellungen,
            static fn (Bestellung $b): bool => $b->getStatus() === Bestellstatus::InBestellung,
        ));
        self::assertCount(1, $neue);
        self::assertSame($customer->getId()->toRfc4122(), $neue[0]->getCustomer()?->getId()->toRfc4122());
        self::assertSame($neue[0]->getId()->toRfc4122(), $this->lockedBy($ware->getId()->toRfc4122()));
    }

    /** @return list<Bestellung> */
    private function bestellungen(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Bestellung::class)->findAll();
    }

    private function lockedBy(string $wareId): ?string
    {
        $wert = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT locked_by FROM ware WHERE id = ?', [$wareId]);

        return \is_string($wert) ? $wert : null;
    }
}
