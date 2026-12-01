<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\Bestellstatus;
use App\Bestellung\SessionBestellung;
use App\Entity\Bestellung;
use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Warenkorb\SessionWarenkorb;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class GastBestellungBeimLoginAbbrechenTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testWebLoginBrichtLaufendeGastBestellungAbUndGibtWarenFrei(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $bestellung = $this->gastBestellungStarten($ware);

        $this->login($customer, 'main');

        self::assertSame(Bestellstatus::Abgebrochen, $this->statusVon($bestellung));
        self::assertNull($this->lockedBy($ware));
        self::assertNull($this->session->get('bestellung'));
    }

    public function testUebernahmeNimmtWareEinerAbgebrochenenGastBestellungInDenWarenkorb(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $this->gastBestellungStarten($ware);

        $this->login($customer, 'main');

        self::assertSame(
            [$ware->getId()->toRfc4122()],
            $this->connection()->fetchFirstColumn(
                'SELECT p.ware_id FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
                . 'WHERE k.customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
        self::assertSame([], $this->session->getFlashBag()->peek('warenkorb_uebernahme_abgelehnt'));
        self::assertSame([], $this->session->get(SessionWarenkorb::SESSION_KEY, []));
    }

    public function testAndereFirewallLaesstGastBestellungUnberuehrt(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $bestellung = $this->gastBestellungStarten($ware);

        $this->login($customer, 'api_login');

        self::assertSame(Bestellstatus::InBestellung, $this->statusVon($bestellung));
        self::assertNotNull($this->lockedBy($ware));
        self::assertNotNull($this->session->get('bestellung'));
    }

    public function testOhneLaufendeGastBestellungPassiertNichts(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main');

        self::assertSame(0, $this->anzahlBestellungen());
    }

    public function testUnbekannteBestellIdInDerSessionWirdVergessen(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $this->requestPushen();
        $this->session->set('bestellung', '01890a5d-ac96-7ab2-80e2-4536629c90de');

        $this->login($customer, 'main');

        self::assertNull($this->session->get('bestellung'));
    }

    private function gastBestellungStarten(Ware $ware): Bestellung
    {
        $this->requestPushen();
        $korb = self::getContainer()->get(SessionWarenkorb::class);
        $korb->hinzufuegen($ware->getId());

        return self::getContainer()->get(SessionBestellung::class)->starten();
    }

    private function requestPushen(): Request
    {
        self::bootKernel();
        $request = Request::create('/login', 'POST');
        $request->setSession($this->session);
        $stack = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push($request);

        return $request;
    }

    private function login(Customer $customer, string $firewall): void
    {
        $request = self::getContainer()->get(RequestStack::class)->getCurrentRequest() ?? $this->requestPushen();
        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge($customer->getUserIdentifier(), static fn () => $customer)),
            new UsernamePasswordToken($customer, $firewall, []),
            $request,
            null,
            $firewall,
        ));
    }

    private function statusVon(Bestellung $bestellung): Bestellstatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $neu = $em->find(Bestellung::class, $bestellung->getId());
        self::assertNotNull($neu);

        return $neu->getStatus();
    }

    private function lockedBy(Ware $ware): mixed
    {
        return $this->connection()->fetchOne('SELECT locked_by FROM ware WHERE id = ?', [$ware->getId()->toRfc4122()]);
    }

    private function anzahlBestellungen(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM bestellung');
    }

    private function connection(): Connection
    {
        $c = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $c);

        return $c;
    }
}
