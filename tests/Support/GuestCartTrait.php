<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Cart\SessionCart;
use App\Entity\Article;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\Uid\Uuid;

/** Fills the session cart of a guest directly in the session of the test browser and reads it back. */
trait GuestCartTrait
{
    /**
     * @param list<Article> $articles
     * @param array<string, int> $snapshots price snapshot per article ID (RFC 4122); default: current price
     */
    private function fillGuestCart(KernelBrowser $client, array $articles, array $snapshots = []): void
    {
        $session = $this->sessionFactory()->createSession();
        $entries = [];
        foreach ($articles as $article) {
            $id = $article->getId()->toRfc4122();
            $entries[] = [
                'articleId' => $id,
                'priceSnapshot' => $snapshots[$id] ?? $article->getPrice(),
                'addedAt' => (new \DateTimeImmutable('2026-06-15 10:00:00'))->format(\DATE_ATOM),
            ];
        }
        $session->set(SessionCart::SESSION_KEY, $entries);
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /** Appends an item for a (possibly unknown) article to the existing session cart. */
    private function addUnknownArticleToGuestCart(KernelBrowser $client, Uuid $id): void
    {
        $session = $this->sessionFactory()->createSession();
        $cookie = $client->getCookieJar()->get($session->getName());
        self::assertNotNull($cookie);
        $session->setId($cookie->getValue());
        $session->start();
        $cart = $session->get(SessionCart::SESSION_KEY, []);
        self::assertIsArray($cart);
        $cart[] = [
            'articleId' => $id->toRfc4122(),
            'priceSnapshot' => 100,
            'addedAt' => (new \DateTimeImmutable('2026-06-15 10:00:00'))->format(\DATE_ATOM),
        ];
        $session->set(SessionCart::SESSION_KEY, $cart);
        $session->save();
    }

    /** @return list<string> article IDs (RFC 4122) in order */
    private function guestCartArticleIds(KernelBrowser $client): array
    {
        $session = $this->sessionFactory()->createSession();
        $name = $session->getName();
        $cookie = $client->getCookieJar()->get($name);
        if ($cookie === null) {
            return [];
        }
        $session->setId($cookie->getValue());
        $session->start();
        $raw = $session->get(SessionCart::SESSION_KEY, []);
        $ids = [];
        foreach (\is_array($raw) ? $raw : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['articleId'] ?? null)) {
                $ids[] = $entry['articleId'];
            }
        }

        return $ids;
    }

    private function sessionFactory(): SessionFactoryInterface
    {
        $factory = self::getContainer()->get('session.factory');
        self::assertInstanceOf(SessionFactoryInterface::class, $factory);

        return $factory;
    }
}
