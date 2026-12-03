<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ArticleCondition;
use App\Article\ArticleReserved;
use App\Article\ArticleSold;
use App\Article\Maintenance\ArticleInput;
use App\Article\Maintenance\ArticleMaintenance;
use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class ArticleMaintenanceReservationTest extends KernelTestCase
{
    use Factories;
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';

    public function testReservedArticleWithChangedPriceThrowsArticleReservedAndStaysUnchanged(): void
    {
        $article = $this->reservedArticle(1000, '+30 minutes');

        try {
            $this->maintenance()->update($article, $this->request($article, 2000), $article->getRevision());
            self::fail('ArticleReserved erwartet.');
        } catch (ArticleReserved) {
            self::assertSame(1000, $article->getPrice());
            self::assertSame(1, $article->getRevision());
        }
    }

    public function testReservedArticleWithSamePriceIsChangeable(): void
    {
        $article = $this->reservedArticle(1000, '+30 minutes');

        $this->maintenance()->update(
            $article,
            $this->request($article, 1000, 'Neue Beschreibung'),
            $article->getRevision(),
        );

        self::assertSame('Neue Beschreibung', $article->getDescription());
    }

    public function testReservedArticleIsNotDeletable(): void
    {
        $article = $this->reservedArticle(1000, '+30 minutes');

        $this->expectException(ArticleReserved::class);
        $this->maintenance()->delete($article);
    }

    public function testExpiredReservationAllowsPriceChangeAndDeletion(): void
    {
        $article = $this->reservedArticle(1000, '-1 second');

        $this->maintenance()->update($article, $this->request($article, 2000), $article->getRevision());
        self::assertSame(2000, $article->getPrice());

        $this->maintenance()->delete($article);
        self::assertNotNull($article->getDeletedAt());
    }

    public function testReservationExactlyAtLockedUntilIsFree(): void
    {
        $article = $this->reservedArticle(1000, '+0 seconds');

        $this->maintenance()->update($article, $this->request($article, 2000), $article->getRevision());

        self::assertSame(2000, $article->getPrice());
    }

    public function testSoldReservedArticleThrowsArticleSoldBeforeArticleReserved(): void
    {
        $article = ArticleFactory::new(['price' => 1000])->sold()->create();
        // The model prevents this state; the check order is therefore verified with a forced reservation.
        $reservedUntil = new \DateTimeImmutable('2026-06-15 11:00:00');
        new \ReflectionProperty(Article::class, 'reservedUntil')->setValue($article, $reservedUntil);
        self::mockTime(self::NOW);

        try {
            $this->maintenance()->update($article, $this->request($article, 2000), $article->getRevision());
            self::fail('ArticleSold erwartet.');
        } catch (ArticleSold) {
        }

        $this->expectException(ArticleSold::class);
        $this->maintenance()->delete($article);
    }

    private function reservedArticle(int $price, string $untilRelative): Article
    {
        self::mockTime(self::NOW);
        $until = new \DateTimeImmutable(self::NOW . ' ' . $untilRelative);

        return ArticleFactory::new(['price' => $price])->reserved(null, $until)->create();
    }

    private function request(Article $article, int $price, string $description = 'Beschreibung'): ArticleInput
    {
        return new ArticleInput(
            productVersionId: $article->getProductVersion()->getId()->toRfc4122(),
            colorId: $article->getColor()->getId()->toRfc4122(),
            condition: ArticleCondition::from('good'),
            price: $price,
            description: $description,
        );
    }

    private function maintenance(): ArticleMaintenance
    {
        return self::getContainer()->get(ArticleMaintenance::class);
    }
}
