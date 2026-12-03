<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Repository\ArticleRepository;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminWebLoginTrait;
use App\Tests\Support\ArticleTestData;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\save;

final class ArticleCreateTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use Factories;

    public function testWithoutVersionOnlyVersionSelection(): void
    {
        $client = $this->admin();
        ArticleTestData::smartphone();

        $client->request('GET', '/admin/articles/new');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('form[method="get"] select[name="productVersion"]');
        self::assertSelectorTextContains('select[name="productVersion"]', 'Samsung Galaxy S24');
        self::assertSelectorNotExists('textarea');
        self::assertSelectorExists('label[for="productVersion"]');
        self::assertSelectorExists('select#productVersion[name="productVersion"]');
    }

    public function testUnknownVersionShowsNoticeAndVersionSelection(): void
    {
        $client = $this->admin();

        $client->request('GET', '/admin/articles/new?productVersion=0198a000-0000-7000-8000-000000000001');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Version unbekannt oder gelöscht.');
        self::assertSelectorExists('select[name="productVersion"]');
    }

    public function testWithVersionShowsAttributeFields(): void
    {
        $client = $this->admin();
        $data = ArticleTestData::smartphone();
        $otherAttribute = ProductAttributeFactory::createOne(['name' => 'Fremd']);
        $gone = ProductAttributeFactory::new()->deleted()->create([
            'productType' => $data->productVersion->getProductModel()->getProductType(),
            'name' => 'Weg',
        ]);

        $crawler = $client->request('GET', $this->newUrl($data));

        self::assertResponseStatusCodeSame(200);
        $storage = 'article[attributeValues][' . $data->storage->getId()->toRfc4122() . ']';
        self::assertSelectorExists(sprintf('input[name="%s"]', $storage));
        $storageId = $data->storage->getId()->toRfc4122();
        self::assertSelectorTextContains('label[for="article_attributeValues_' . $storageId . '"]', 'Speicher (GB)');
        self::assertSelectorExists('select[name="article[colorId]"]');
        self::assertSelectorExists('select[name="article[condition]"]');
        self::assertSelectorExists('input[name="article[price]"]');
        self::assertSelectorExists('textarea[name="article[description]"]');
        self::assertCount(0, $crawler->filter('input[name*="' . $otherAttribute->getId()->toRfc4122() . '"]'));
        self::assertCount(0, $crawler->filter('input[name*="' . $gone->getId()->toRfc4122() . '"]'));
        $noticeId = $data->note->getId()->toRfc4122();
        self::assertSelectorExists('input[name="article[attributeValues][' . $noticeId . ']"]');
        self::assertSelectorExists('select[name="article[productVersion]"][disabled]');
        self::assertSelectorNotExists('input[name="article[revision]"]');
    }

    public function testCreateStoresPriceInCents(): void
    {
        $client = $this->admin();
        $data = ArticleTestData::smartphone();
        $color = ColorFactory::createOne(['name' => 'Schwarz']);

        $crawler = $client->request('GET', $this->newUrl($data));
        $form = $crawler->selectButton('Speichern')->form([
            'article[colorId]' => $color->getId()->toRfc4122(),
            'article[condition]' => 'new',
            'article[price]' => '19.99',
            'article[description]' => '  Neu im Karton  ',
            'article[attributeValues][' . $data->storage->getId()->toRfc4122() . ']' => '128',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/articles', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages .alert-success', 'Ware angelegt.');
        $article = $this->repository()->findPage(1, 20, false, null)->items[0];
        self::assertSame(1999, $article->getPrice());
        self::assertSame(
            $data->productVersion->getId()->toRfc4122(),
            $article->getProductVersion()->getId()->toRfc4122(),
        );
        $attributeValue = $article->getAttributeValues()->first();
        self::assertNotFalse($attributeValue);
        self::assertSame(128, $attributeValue->getValue());
    }

    public function testMissingRequiredAttributeReturns422AtField(): void
    {
        $client = $this->admin();
        $data = ArticleTestData::smartphone();
        $color = ColorFactory::createOne();

        $crawler = $client->request('GET', $this->newUrl($data));
        $client->submit($crawler->selectButton('Speichern')->form([
            'article[colorId]' => $color->getId()->toRfc4122(),
            'article[condition]' => 'good',
            'article[price]' => '10',
            'article[description]' => 'Text',
        ]));

        self::assertResponseStatusCodeSame(422);
        $field = 'article_attributeValues_' . $data->storage->getId()->toRfc4122();
        self::assertSelectorExists('#' . $field . '.is-invalid');
        self::assertSelectorTextContains('.invalid-feedback', 'Wert fehlt');
        self::assertSame(0, $this->repository()->findPage(1, 20, false, null)->total);
    }

    public function testInvalidInputReturns422(): void
    {
        $client = $this->admin();
        $data = ArticleTestData::smartphone();

        $crawler = $client->request('GET', $this->newUrl($data));
        $values = $crawler->selectButton('Speichern')->form()->getPhpValues();
        $values['article']['price'] = '-5';
        $values['article']['description'] = '   ';
        $values['article']['attributeValues'][$data->storage->getId()->toRfc4122()] = '128';
        $client->request('POST', $this->newUrl($data), $values, server: [
            'HTTP_REFERER' => 'http://localhost/admin/articles/new',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback');
        self::assertSelectorTextContains('main', 'Farbe fehlt');
        self::assertSelectorTextContains('main', 'Zustand fehlt');
        self::assertSelectorTextContains('main', 'Der Preis darf nicht negativ sein.');
        self::assertSelectorTextContains('main', 'Beschreibung fehlt');
        self::assertSame(0, $this->repository()->findPage(1, 20, false, null)->total);
    }

    public function testNewWithoutLoginRedirectsToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/articles/new');

        self::assertResponseRedirects('/admin/login');
    }

    public function testDeletedVersionIsTreatedAsUnknown(): void
    {
        $client = $this->admin();
        $productVersion = ProductVersionFactory::createOne();
        $productVersion->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($productVersion);

        $client->request('GET', '/admin/articles/new?productVersion=' . $productVersion->getId()->toRfc4122());

        self::assertSelectorTextContains('main', 'Version unbekannt oder gelöscht.');
    }

    private function newUrl(ArticleTestData $data): string
    {
        return '/admin/articles/new?productVersion=' . $data->productVersion->getId()->toRfc4122();
    }

    private function repository(): ArticleRepository
    {
        $repository = self::getContainer()->get(ArticleRepository::class);
        self::assertInstanceOf(ArticleRepository::class, $repository);

        return $repository;
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminLogin($client);

        return $client;
    }
}
