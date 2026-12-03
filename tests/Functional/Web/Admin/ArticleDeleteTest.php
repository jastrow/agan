<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Support\AdminWebLoginTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class ArticleDeleteTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testDeleteWithCsrfSoftDelete(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();

        $this->deleteViaList($client, $article);

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Ware gelöscht.');
        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Article::class, $article->getId())?->getDeletedAt());
    }

    public function testDeleteWithoutTokenRejected403(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();
        $client->request('GET', '/admin/articles');

        $client->request('POST', $this->url($article));

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->deletedAt($article));
    }

    public function testDeleteWithInvalidTokenRejected403(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();
        $client->request('GET', '/admin/articles');

        $client->request('POST', $this->url($article), ['_csrf_token' => 'falsch']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->deletedAt($article));
    }

    public function testDeletionForeignOrigin403(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();
        $token = $this->tokenFromList($client);

        $client->request('POST', $this->url($article), ['_csrf_token' => $token], server: [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_REFERER' => 'https://evil.example/',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->deletedAt($article));
    }

    public function testGetOnDeleteIsNotAllowed(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();

        $client->request('GET', $this->url($article));

        self::assertResponseStatusCodeSame(405);
    }

    public function testReservedArticleNotDeletable(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();

        $this->deleteViaList($client, $article);

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-danger', 'reserviert');
        self::assertSelectorTextContains('#flash-messages .alert-danger', '15.06.2026 10:30');
        self::assertNull($this->deletedAt($article));
    }

    public function testSoldNotDeletable(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::new()->sold()->create();
        $token = $this->tokenFromList($client);

        $client->request('POST', $this->url($article), ['_csrf_token' => $token]);

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages .alert-danger',
            'Verkaufte Waren können nicht gelöscht werden.',
        );
        self::assertNull($this->deletedAt($article));
    }

    public function testDeletedArticle404(): void
    {
        $client = $this->admin();
        $token = $this->tokenFromList($client);
        $gone = ArticleFactory::new()->deleted()->create();

        $client->request('POST', $this->url($gone), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(404);
    }

    /** Creates a free article so that the list contains a delete form (and thus a token). */
    private function tokenFromList(KernelBrowser $client): string
    {
        ArticleFactory::createOne();
        $crawler = $client->request('GET', '/admin/articles');

        return (string) $crawler->filter('.modal input[name="_csrf_token"]')->first()->attr('value');
    }

    private function deleteViaList(KernelBrowser $client, Article $article): void
    {
        $crawler = $client->request('GET', '/admin/articles');
        $form = $crawler->filter(sprintf('#delete-%s form', $article->getId()->toRfc4122()))->form();
        $client->submit($form);
    }

    private function url(Article $article): string
    {
        return '/admin/articles/' . $article->getId()->toRfc4122() . '/delete';
    }

    private function deletedAt(Article $article): ?\DateTimeImmutable
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Article::class, $article->getId())?->getDeletedAt();
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminLogin($client);

        return $client;
    }
}
