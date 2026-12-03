<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Entity\Order;
use App\Repository\ArticleRepository;
use App\Tests\Factory\ArticleFactory;
use App\Twig\LayoutFunctions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class LayoutFunctionsTest extends KernelTestCase
{
    public function testFlashMessagesWithoutSessionReturnsEmptyWithoutStartingSession(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());

        self::assertSame([], ($this->functions($stack))->flashMessages());
    }

    public function testFlashMessagesWithoutRequestReturnsEmpty(): void
    {
        self::assertSame([], ($this->functions(new RequestStack()))->flashMessages());
    }

    public function testFlashMessagesWithSessionReturnsContentAndClearsFlashBag(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('success', 'Gespeichert');
        $session->getFlashBag()->add('danger', 'Fehler');
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $functions = $this->functions($stack);

        self::assertSame(['success' => ['Gespeichert'], 'danger' => ['Fehler']], $functions->flashMessages());
        self::assertSame([], $functions->flashMessages());
    }

    public function testFlashMessagesIgnoresNonStringValues(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('info', 'Text');
        $session->getFlashBag()->add('order_confirmation', ['total' => 1]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertSame(['info' => ['Text']], ($this->functions($stack))->flashMessages());
    }

    public function testArticleReservedIsTrueUntilExpiryTime(): void
    {
        $clock = new MockClock('2026-06-15 10:00:00');
        $functions = new LayoutFunctions(new RequestStack(), $clock, $this->articleRepository());
        $article = ArticleFactory::createOne();
        $article->reserve(new Order(null, $clock->now()), new \DateTimeImmutable('2026-06-15 10:05:00'));

        self::assertTrue($functions->articleReserved($article));

        $clock->sleep(300);
        self::assertFalse($functions->articleReserved($article));
    }

    public function testArticleReservedIsFalseWithoutReservation(): void
    {
        $functions = $this->functions(new RequestStack());

        self::assertFalse($functions->articleReserved(ArticleFactory::createOne()));
    }

    public function testCartRejectionsReturnStructuredListAndLeaveFlashMessagesUntouched(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('info', 'Text');
        $session->getFlashBag()->add('cart_merge_rejected', [['articleId' => 'abc', 'reason' => 'verkauft']]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $functions = $this->functions($stack);

        // Order in the layout: messages first – the rejections must not get lost.
        self::assertSame(['info' => ['Text']], $functions->flashMessages());
        self::assertSame(
            [['articleId' => 'abc', 'reason' => 'verkauft', 'label' => 'Eine Ware']],
            $functions->cartRejections(),
        );
        self::assertSame([], $functions->cartRejections());
    }

    public function testCartRejectionsWithoutSessionReturnEmpty(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());

        self::assertSame([], ($this->functions($stack))->cartRejections());
    }

    public function testRejectionWithoutFoundArticleUsesFallbackText(): void
    {
        $unknown = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0000';
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('cart_merge_rejected', [
            ['articleId' => $unknown, 'reason' => 'nicht_gefunden'],
        ]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        $rejections = ($this->functions($stack))->cartRejections();

        self::assertSame(
            [['articleId' => $unknown, 'reason' => 'nicht_gefunden', 'label' => 'Eine Ware']],
            $rejections,
        );
    }

    public function testRejectionNamesManufacturerModelVersionOfArticle(): void
    {
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('cart_merge_rejected', [['articleId' => $id, 'reason' => 'verkauft']]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        $rejections = ($this->functions($stack))->cartRejections();

        $expected = $article->getManufacturer()->getName() . ' ' . $article->getProductModel()->getName()
            . ' ' . $article->getProductVersion()->getName();
        self::assertSame([['articleId' => $id, 'reason' => 'verkauft', 'label' => $expected]], $rejections);
    }

    private function functions(RequestStack $stack): LayoutFunctions
    {
        return new LayoutFunctions($stack, new MockClock(), self::getContainer()->get(ArticleRepository::class));
    }

    private function articleRepository(): ArticleRepository
    {
        return self::getContainer()->get(ArticleRepository::class);
    }
}
