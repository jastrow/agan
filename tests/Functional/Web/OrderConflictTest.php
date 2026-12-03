<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\FlushConflict;
use App\Tests\Support\GuestCartTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Parallel conflict (OptimisticLockException on flush) becomes a message, not a 500. */
final class OrderConflictTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testConflictOnStartReportsErrorAndReservesNothing(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $conflict = FlushConflict::register(self::getContainer()->get(EntityManagerInterface::class));
        $conflict->arm();

        $client->request('POST', '/bestellung/starten', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        self::assertNull($this->articleRow($article)['reserved_by_id']);
        self::assertSame(0, $this->orderCount());
    }

    public function testConflictOnCompleteReportsErrorAndSellsNothing(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        $token = (string) $client->request('GET', '/bestellung')
            ->filter('form[action="/bestellung/abschliessen"] input[name="_csrf_token"]')->attr('value');
        $conflict = FlushConflict::register(self::getContainer()->get(EntityManagerInterface::class));
        $conflict->arm();

        $client->request('POST', '/bestellung/abschliessen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        $row = $this->articleRow($article);
        self::assertFalse((bool) $row['sold']);
        self::assertNotNull($row['reserved_by_id']);
    }

    public function testConflictOnCancelReportsErrorAndKeepsReservations(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        $token = (string) $client->request('GET', '/bestellung')
            ->filter('form[action="/bestellung/abbrechen"] input[name="_csrf_token"]')->attr('value');
        $conflict = FlushConflict::register(self::getContainer()->get(EntityManagerInterface::class));
        $conflict->arm();

        $client->request('POST', '/bestellung/abbrechen', ['_csrf_token' => $token], server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('http://localhost/bestellung', 303);
        $client->enableReboot();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Parallel bestellt, bitte erneut versuchen.',
        );
        self::assertNotNull($this->articleRow($article)['reserved_by_id']);
    }

    /** @return array<string, mixed> */
    private function articleRow(Article $article): array
    {
        $row = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
            'SELECT * FROM article WHERE id = ?',
            [$article->getId()->toRfc4122()],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function orderCount(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT COUNT(*) FROM orders');
    }
}
