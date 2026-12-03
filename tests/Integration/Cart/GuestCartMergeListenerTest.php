<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cart;

use App\Cart\CartMerger;
use App\Cart\CartMergeResult;
use App\Cart\CartMergerInterface;
use App\Entity\Customer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\ConnectionLost;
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

final class GuestCartMergeListenerTest extends KernelTestCase
{
    private Session $session;

    public function testWebLoginMergesSessionCartIntoDatabaseAndClearsSession(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $this->putIntoSession($article->getId(), 1000);

        $this->login($customer, 'main');

        self::assertSame(1, $this->itemCount($customer));
        self::assertSame([], $this->session->get('cart', []));
        self::assertSame([], $this->session->getFlashBag()->peek('cart_merge_rejected'));
    }

    public function testRejectedArticlesComeAsFlashWithReason(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $ok = ArticleFactory::createOne();
        $deleted = ArticleFactory::new()->deleted()->create();
        $this->putIntoSession($ok->getId(), 1000);
        $this->putIntoSession($deleted->getId(), 500);

        $this->login($customer, 'main');

        self::assertSame(1, $this->itemCount($customer));
        self::assertSame(
            [[['articleId' => $deleted->getId()->toRfc4122(), 'reason' => 'nicht_gefunden']]],
            $this->session->getFlashBag()->get('cart_merge_rejected'),
        );
        self::assertSame([], $this->session->get('cart', []));
    }

    public function testOtherFirewallLeavesSessionUntouched(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $this->putIntoSession($article->getId(), 1000);

        $this->login($customer, 'api_login');

        self::assertCount(1, $this->session->get('cart'));
        self::assertSame(0, $this->cartCount());
    }

    public function testRequestWithoutSessionIsNoOp(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main', withSession: false);

        self::assertSame(0, $this->cartCount());
    }

    public function testEmptySessionCartCreatesNoDbCart(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main');

        self::assertSame(0, $this->cartCount());
    }

    public function testDatabaseErrorDoesNotAbortLoginAndKeepsSessionCart(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $this->putIntoSession($article->getId(), 1000);
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->levels[] = (string) $level;
            }
        };
        self::getContainer()->set(LoggerInterface::class, $logger);
        self::getContainer()->set(CartMergerInterface::class, new class implements CartMergerInterface {
            public function merge(Customer $customer, array $items): CartMergeResult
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

        self::assertCount(1, $this->session->get('cart'));
        self::assertContains('error', $logger->levels);
    }

    public function testAliasResolvesToMerger(): void
    {
        self::assertInstanceOf(CartMerger::class, self::getContainer()->get(CartMergerInterface::class));
    }

    private function login(Customer $customer, string $firewall, bool $withSession = true): void
    {
        $request = Request::create('/login', 'POST');
        if ($withSession) {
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

    private function putIntoSession(Uuid $articleId, int $price): void
    {
        $entries = $this->session()->get('cart', []);
        $entries[] = [
            'articleId' => $articleId->toRfc4122(),
            'priceSnapshot' => $price,
            'addedAt' => '2026-03-01T12:00:00+00:00',
        ];
        $this->session()->set('cart', $entries);
    }

    private function connection(): Connection
    {
        $c = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $c);

        return $c;
    }

    private function cartCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cart');
    }

    private function itemCount(Customer $customer): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM cart_item p JOIN cart k ON k.id = p.cart_id '
            . 'WHERE k.customer_id = ?',
            [$customer->getId()->toRfc4122()],
        );
    }
}
