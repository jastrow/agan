<?php

declare(strict_types=1);

namespace App\Tests\Integration\Warenkorb;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Warenkorb\Uebernahme;
use App\Warenkorb\UebernahmeInterface;
use App\Warenkorb\Uebernahmeergebnis;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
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
use Symfony\Component\Uid\Uuid;

final class WarenkorbUebernahmeBeimLoginTest extends KernelTestCase
{
    private Session $session;

    public function testWebLoginUebernimmtSessionWarenkorbInDatenbankUndLeertSession(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $this->legeInSession($ware->getId(), 1000);

        $this->login($customer, 'main');

        self::assertSame(1, $this->anzahlPositionen($customer));
        self::assertSame([], $this->session->get('warenkorb', []));
        self::assertSame([], $this->session->getFlashBag()->peek('warenkorb_uebernahme_abgelehnt'));
    }

    public function testAbgelehnteWarenKommenAlsFlashMitGrund(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ok = WareFactory::createOne();
        $geloescht = WareFactory::new()->geloescht()->create();
        $this->legeInSession($ok->getId(), 1000);
        $this->legeInSession($geloescht->getId(), 500);

        $this->login($customer, 'main');

        self::assertSame(1, $this->anzahlPositionen($customer));
        self::assertSame(
            [[['wareId' => $geloescht->getId()->toRfc4122(), 'grund' => 'nicht_gefunden']]],
            $this->session->getFlashBag()->get('warenkorb_uebernahme_abgelehnt'),
        );
        self::assertSame([], $this->session->get('warenkorb', []));
    }

    public function testAndereFirewallBeruehrtSessionNicht(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $this->legeInSession($ware->getId(), 1000);

        $this->login($customer, 'api_login');

        self::assertCount(1, $this->session->get('warenkorb'));
        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testRequestOhneSessionIstNoOp(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main', mitSession: false);

        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testLeererSessionWarenkorbLegtKeinenDbWarenkorbAn(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main');

        self::assertSame(0, $this->anzahlWarenkoerbe());
    }

    public function testDatenbankFehlerBrichtLoginNichtAbUndBehaeltSessionWarenkorb(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        $this->legeInSession($ware->getId(), 1000);
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->levels[] = (string) $level;
            }
        };
        self::getContainer()->set(LoggerInterface::class, $logger);
        self::getContainer()->set(UebernahmeInterface::class, new class implements UebernahmeInterface {
            public function uebernehmen(Customer $customer, array $positionen): Uebernahmeergebnis
            {
                throw new ConnectionLost(new class ('DB weg') extends \Exception implements DriverException {
                    public function getSQLState(): ?string
                    {
                        return null;
                    }
                }, null);
            }
        });

        $this->login($customer, 'main');

        self::assertCount(1, $this->session->get('warenkorb'));
        self::assertContains('error', $logger->levels);
    }

    public function testAliasLoestAufUebernahmeAuf(): void
    {
        self::assertInstanceOf(Uebernahme::class, self::getContainer()->get(UebernahmeInterface::class));
    }

    private function login(Customer $customer, string $firewall, bool $mitSession = true): void
    {
        $request = Request::create('/login', 'POST');
        if ($mitSession) {
            $request->setSession($this->session());
        }
        $stack = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push($request);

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

    private function session(): Session
    {
        return $this->session ??= new Session(new MockArraySessionStorage());
    }

    private function legeInSession(Uuid $wareId, int $preis): void
    {
        $eintraege = $this->session()->get('warenkorb', []);
        $eintraege[] = [
            'wareId' => $wareId->toRfc4122(),
            'preisSnapshot' => $preis,
            'hinzugefuegtAm' => '2026-03-01T12:00:00+00:00',
        ];
        $this->session()->set('warenkorb', $eintraege);
    }

    private function connection(): Connection
    {
        $c = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $c);

        return $c;
    }

    private function anzahlWarenkoerbe(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM warenkorb');
    }

    private function anzahlPositionen(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
    }
}
