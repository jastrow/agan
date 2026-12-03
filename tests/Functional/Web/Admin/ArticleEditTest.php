<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Support\AdminWebLoginTrait;
use App\Tests\Support\ArticleTestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\save;

final class ArticleEditTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testEditKeepsVersionAndSavesChanges(): void
    {
        $client = $this->admin();
        $data = ArticleTestData::smartphone();
        $blue = ColorFactory::createOne(['name' => 'Blau']);
        $article = ArticleFactory::new(['productVersion' => $data->productVersion, 'price' => 1000])
            ->withAttributeValue($data->storage, 64)
            ->create();
        $storage = 'article[attributeValues][' . $data->storage->getId()->toRfc4122() . ']';

        $crawler = $client->request('GET', $this->url($article));

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('select[name="article[productVersion]"][disabled]');
        self::assertSelectorTextContains('select[name="article[productVersion]"]', 'Samsung Galaxy S24');
        $form = $crawler->selectButton('Speichern')->form();
        $values = $form->getValues();
        self::assertSame('64', $values[$storage]);
        self::assertSame('10.00', $values['article[price]']);

        $client->submit($form, [
            'article[colorId]' => $blue->getId()->toRfc4122(),
            'article[price]' => '12.50',
            $storage => '256',
        ]);

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Ware gespeichert.');
        $this->entityManager()->clear();
        $reloaded = $this->entityManager()->find(Article::class, $article->getId());
        self::assertNotNull($reloaded);
        self::assertSame(1250, $reloaded->getPrice());
        self::assertSame('Blau', $reloaded->getColor()->getName());
        self::assertSame(
            $data->productVersion->getId()->toRfc4122(),
            $reloaded->getProductVersion()->getId()->toRfc4122(),
        );
        $attributeValue = $reloaded->getAttributeValues()->first();
        self::assertNotFalse($attributeValue);
        self::assertSame(256, $attributeValue->getValue());
    }

    public function testDeletedColorRemainsSelectable(): void
    {
        $client = $this->admin();
        $color = ColorFactory::createOne(['name' => 'Alt']);
        $article = ArticleFactory::createOne(['color' => $color]);
        $color->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($color);

        $crawler = $client->request('GET', $this->url($article));

        self::assertSelectorTextContains('select[name="article[colorId]"]', 'Alt');
        $client->submit($crawler->selectButton('Speichern')->form(['article[description]' => 'Geändert']));
        self::assertResponseRedirects('/admin/articles', 303);
    }

    public function testReservedArticlePriceChangeRejected422(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $article = ArticleFactory::new(['price' => 1000])
            ->reserved(null, new \DateTimeImmutable('2026-06-15 10:30:00'))
            ->create();

        $crawler = $client->request('GET', $this->url($article));
        $client->submit($crawler->selectButton('Speichern')->form(['article[price]' => '20.00']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'reserviert');
        self::assertSelectorTextContains('.invalid-feedback', '15.06.2026 10:30');
        $this->entityManager()->clear();
        self::assertSame(1000, $this->entityManager()->find(Article::class, $article->getId())?->getPrice());
    }

    public function testReservedArticleDescriptionChangeableWithSamePrice(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $article = ArticleFactory::new(['price' => 1000])
            ->reserved(null, new \DateTimeImmutable('2026-06-15 10:30:00'))
            ->create();

        $crawler = $client->request('GET', $this->url($article));
        $client->submit($crawler->selectButton('Speichern')->form(['article[description]' => 'Neu']));

        self::assertResponseRedirects('/admin/articles', 303);
    }

    public function testSoldArticleNotChangeable(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::new()->sold()->create();

        $client->request('GET', $this->url($article));

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-messages .alert-warning',
            'Verkaufte Waren können nicht geändert werden.',
        );
    }

    public function testRevisionConflictMessageNoOverwrite(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::new(['description' => 'Original'])->create();

        $crawler = $client->request('GET', $this->url($article));
        $form = $crawler->selectButton('Speichern')->form(['article[description]' => 'Meine Änderung']);
        // Meanwhile change by someone else.
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE article SET revision = revision + 1, description = :b WHERE id = :id',
            ['b' => 'Fremde Änderung', 'id' => $article->getId()->toRfc4122()],
        );
        $this->entityManager()->clear();
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Die Ware wurde zwischenzeitlich geändert.');
        self::assertSelectorExists('main a[href="' . $this->url($article) . '"]');
        $this->entityManager()->clear();
        $current = $this->entityManager()->find(Article::class, $article->getId());
        self::assertSame('Fremde Änderung', $current?->getDescription());
    }

    public function testDeletedArticle404(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::new()->deleted()->create();

        $client->request('GET', $this->url($article));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownIdAndInvalidIdReturn404(): void
    {
        $client = $this->admin();

        $client->request('GET', '/admin/articles/0198a000-0000-7000-8000-000000000001/edit');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/admin/articles/keine-uuid/edit');
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidInputReturns422AndKeepsValues(): void
    {
        $client = $this->admin();
        $article = ArticleFactory::createOne();

        $crawler = $client->request('GET', $this->url($article));
        $client->submit($crawler->selectButton('Speichern')->form([
            'article[description]' => '',
            'article[price]' => '2000000',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Beschreibung fehlt');
        self::assertSelectorTextContains('main', 'Der Preis darf höchstens 1.000.000 € betragen.');
        self::assertSelectorExists('input[name="article[revision]"]');
    }

    private function url(Article $article): string
    {
        return '/admin/articles/' . $article->getId()->toRfc4122() . '/edit';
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
