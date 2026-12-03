<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Cart\SessionCart;
use App\Entity\Article;
use App\Entity\Customer;
use App\Entity\Order;
use App\Order\GuestOrderFlow;
use App\Order\OrderStatus;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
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

final class GuestOrderCancelListenerTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testWebLoginCancelsInProgressGuestOrderAndReleasesArticles(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $order = $this->startGuestOrder($article);

        $this->login($customer, 'main');

        self::assertSame(OrderStatus::Canceled, $this->statusOf($order));
        self::assertNull($this->lockedBy($article));
        self::assertNull($this->session->get('order'));
    }

    public function testMergeTakesArticleOfCanceledGuestOrderIntoCart(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $this->startGuestOrder($article);

        $this->login($customer, 'main');

        self::assertSame(
            [$article->getId()->toRfc4122()],
            $this->connection()->fetchFirstColumn(
                'SELECT p.article_id FROM cart_item p JOIN cart k ON k.id = p.cart_id '
                . 'WHERE k.customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
        self::assertSame([], $this->session->getFlashBag()->peek('cart_merge_rejected'));
        self::assertSame([], $this->session->get(SessionCart::SESSION_KEY, []));
    }

    public function testOtherFirewallLeavesGuestOrderUntouched(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        $order = $this->startGuestOrder($article);

        $this->login($customer, 'api_login');

        self::assertSame(OrderStatus::InProgress, $this->statusOf($order));
        self::assertNotNull($this->lockedBy($article));
        self::assertNotNull($this->session->get('order'));
    }

    public function testWithoutInProgressGuestOrderNothingHappens(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->login($customer, 'main');

        self::assertSame(0, $this->orderCount());
    }

    public function testUnknownOrderIdInSessionIsForgotten(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $this->pushRequest();
        $this->session->set('order', '01890a5d-ac96-7ab2-80e2-4536629c90de');

        $this->login($customer, 'main');

        self::assertNull($this->session->get('order'));
    }

    private function startGuestOrder(Article $article): Order
    {
        $this->pushRequest();
        $cart = self::getContainer()->get(SessionCart::class);
        $cart->add($article->getId());

        return self::getContainer()->get(GuestOrderFlow::class)->start();
    }

    private function pushRequest(): Request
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
        $request = self::getContainer()->get(RequestStack::class)->getCurrentRequest() ?? $this->pushRequest();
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

    private function statusOf(Order $order): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $newArticle = $em->find(Order::class, $order->getId());
        self::assertNotNull($newArticle);

        return $newArticle->getStatus();
    }

    private function lockedBy(Article $article): mixed
    {
        return $this->connection()->fetchOne(
            'SELECT reserved_by_id FROM article WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
    }

    private function orderCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    private function connection(): Connection
    {
        $c = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $c);

        return $c;
    }
}
