<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Article;
use App\Entity\Color;
use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class ArticleApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PATH = '/api/v1/admin/waren';
    private const string NOW = '2026-06-15T10:00:00+00:00';
    private const string UNKNOWN_MESSAGE = 'Unbekannt oder gelöscht.';

    /** @var list<string> */
    private const array DETAIL_KEYS = [
        'id',
        'version',
        'modell',
        'hersteller',
        'warentyp',
        'farbe',
        'zustand',
        'preis',
        'beschreibung',
        'eigenschaftswerte',
        'eingestelltAm',
        'geaendertAm',
        'revision',
        'locked',
        'lockedUntil',
        'lockedBestellungId',
        'verkauft',
        'verkauftAm',
        'bestellungId',
        'geloeschtAm',
    ];

    public function testSampleArticleCanBeCreatedCompletelyViaApiAndDetailContainsAllFields(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $productType = $this->create($client, 'warentypen', ['name' => 'Smartphone']);
        $manufacturer = $this->create($client, 'hersteller', ['name' => 'Apple']);
        $productModel = $this->create($client, 'modelle', [
            'name' => 'iPhone',
            'herstellerId' => $manufacturer,
            'warentypId' => $productType,
        ]);
        $productVersion = $this->create($client, 'versionen', ['name' => '13 pro max', 'modellId' => $productModel]);
        $color = $this->create($client, 'farben', ['name' => 'Obsidian']);
        $storage = $this->create($client, 'eigenschaften', [
            'name' => 'Speicher',
            'warentypId' => $productType,
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
        ]);

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'versionId' => $productVersion,
            'farbeId' => $color,
            'zustand' => 'sehr_gut',
            'preis' => 79900,
            'beschreibung' => 'Kaum benutzt, mit Originalverpackung.',
            'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => 256]],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::DETAIL_KEYS, array_keys($detail));
        self::assertSame($detail, $created);
        self::assertSame([
            'id' => $id,
            'version' => ['id' => $productVersion, 'name' => '13 pro max'],
            'modell' => ['id' => $productModel, 'name' => 'iPhone'],
            'hersteller' => ['id' => $manufacturer, 'name' => 'Apple'],
            'warentyp' => ['id' => $productType, 'name' => 'Smartphone'],
            'farbe' => ['id' => $color, 'name' => 'Obsidian'],
            'zustand' => 'sehr_gut',
            'preis' => 79900,
            'beschreibung' => 'Kaum benutzt, mit Originalverpackung.',
            'eigenschaftswerte' => [
                ['eigenschaftId' => $storage, 'name' => 'Speicher', 'wert' => 256, 'einheit' => 'GB'],
            ],
            'eingestelltAm' => self::NOW,
            'geaendertAm' => self::NOW,
            'revision' => 1,
            'locked' => false,
            'lockedUntil' => null,
            'lockedBestellungId' => null,
            'verkauft' => false,
            'verkauftAm' => null,
            'bestellungId' => null,
            'geloeschtAm' => null,
        ], $detail);
    }

    public function testSecondProductTypeWithOwnAttributesCanBeCreated(): void
    {
        $client = self::createClient();

        $productType = $this->create($client, 'warentypen', ['name' => 'Laptop']);
        $manufacturer = $this->create($client, 'hersteller', ['name' => 'Lenovo']);
        $productModel = $this->create($client, 'modelle', [
            'name' => 'ThinkPad',
            'herstellerId' => $manufacturer,
            'warentypId' => $productType,
        ]);
        $productVersion = $this->create($client, 'versionen', ['name' => 'X1 Carbon', 'modellId' => $productModel]);
        $color = $this->create($client, 'farben', ['name' => 'Schwarz']);
        $inch = $this->create($client, 'eigenschaften', [
            'name' => 'Bildschirmdiagonale',
            'warentypId' => $productType,
            'datentyp' => 'ganzzahl',
            'einheit' => 'Zoll',
            'pflicht' => true,
        ]);
        $processor = $this->create($client, 'eigenschaften', [
            'name' => 'Prozessor',
            'warentypId' => $productType,
            'datentyp' => 'text',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $body = $this->adminApiRequest($client, 'POST', self::PATH, [
            'versionId' => $productVersion,
            'farbeId' => $color,
            'zustand' => 'gut',
            'preis' => 120000,
            'beschreibung' => 'Business-Laptop',
            'eigenschaftswerte' => [
                ['eigenschaftId' => $processor, 'wert' => 'Intel Core i7'],
                ['eigenschaftId' => $inch, 'wert' => 14],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(
            [
                ['eigenschaftId' => $inch, 'name' => 'Bildschirmdiagonale', 'wert' => 14, 'einheit' => 'Zoll'],
                ['eigenschaftId' => $processor, 'name' => 'Prozessor', 'wert' => 'Intel Core i7', 'einheit' => null],
            ],
            $body['eigenschaftswerte'],
        );
        self::assertSame(['id' => $productType, 'name' => 'Laptop'], $body['warentyp']);
    }

    public function testListSortsAndSoldFilterWorks(): void
    {
        $client = self::createClient();
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-03-01')]);
        $sold = ArticleFactory::new(['listedAt' => new \DateTimeImmutable('2026-02-01')])
            ->sold()
            ->create();
        ArticleFactory::new()->deleted()->create();

        $all = $this->adminApiRequest($client, 'GET', self::PATH);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $sold->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($all),
        );
        self::assertSame(3, $all['total']);
        self::assertSame(1, $all['page']);
        self::assertSame(20, $all['limit']);

        self::assertSame(
            [$sold->getId()->toRfc4122()],
            $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?verkauft=true')),
        );
        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?verkauft=false')),
        );
        self::assertCount(1, $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?geloescht=true')));

        $page = $this->adminApiRequest($client, 'GET', self::PATH . '?page=2&limit=2');
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->ids($page));
        self::assertSame(3, $page['total']);
    }

    public function testListWithInvalidPaginationReturns422(): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'GET', self::PATH . '?limit=101');

        $this->assertValidationProblemForField($client, 'limit');
    }

    public function testSoldArticleInListAndDetailWithOrderIdWithoutCustomerData(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::createOne();
        $order = OrderFactory::new()->forCustomer($customer)->completed()->create();
        $article = ArticleFactory::new()->sold($order, new \DateTimeImmutable('2026-05-05 12:00:00'))->create();
        $id = $article->getId()->toRfc4122();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        $raw = (string) $client->getResponse()->getContent();

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($detail['verkauft']);
        self::assertSame('2026-05-05T12:00:00+00:00', $detail['verkauftAm']);
        self::assertSame($order->getId()->toRfc4122(), $detail['bestellungId']);
        self::assertArrayNotHasKey('kaeufer', $detail);
        self::assertStringNotContainsString($customer->getEmail(), $raw);
        self::assertStringNotContainsString($customer->getId()->toRfc4122(), $raw);

        $listResponse = $this->adminApiRequest($client, 'GET', self::PATH . '?verkauft=true');
        self::assertIsArray($listResponse['items']);
        $item = $listResponse['items'][0];
        self::assertIsArray($item);
        self::assertTrue($item['verkauft']);
        self::assertSame($order->getId()->toRfc4122(), $item['bestellungId']);
        self::assertStringNotContainsString($customer->getEmail(), (string) $client->getResponse()->getContent());
    }

    public function testDetailShowsActiveReservationWithLockedUntilAndLockedOrderId(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $order = OrderFactory::new()->create();
        $article = ArticleFactory::new()->reserved($order)->create();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $article->getId()->toRfc4122());

        self::assertTrue($detail['locked']);
        self::assertSame('2026-06-15T11:00:00+00:00', $detail['lockedUntil']);
        self::assertSame($order->getId()->toRfc4122(), $detail['lockedBestellungId']);
        self::assertNull($detail['bestellungId']);
    }

    public function testExpiredReservationIsNotLockedAndHasNoReservationData(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 09:59:59'))->create();
        $id = $article->getId()->toRfc4122();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        self::assertFalse($detail['locked']);
        self::assertNull($detail['lockedUntil']);
        self::assertNull($detail['lockedBestellungId']);

        $listResponse = $this->adminApiRequest($client, 'GET', self::PATH);
        self::assertIsArray($listResponse['items']);
        self::assertIsArray($listResponse['items'][0]);
        self::assertFalse($listResponse['items'][0]['locked']);
        self::assertNull($listResponse['items'][0]['lockedBestellungId']);
    }

    public function testReservationEndsExactlyAtLockedUntilTime(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:00:00'))->create();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $article->getId()->toRfc4122());

        self::assertFalse($detail['locked']);
        self::assertNull($detail['lockedBestellungId']);
    }

    public function testDetailUnknownArticleReturns404(): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'GET', self::PATH . '/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /** @return iterable<string, array{string, string, string|null}> case, field with error, expected message */
    public static function invalidInputs(): iterable
    {
        yield 'Version missing' => ['versionId fehlt', 'versionId', null];
        yield 'Color missing' => ['farbeId fehlt', 'farbeId', null];
        yield 'Condition missing' => ['zustand fehlt', 'zustand', null];
        yield 'Price missing' => ['preis fehlt', 'preis', null];
        yield 'Description empty' => ['beschreibung leer', 'beschreibung', null];
        yield 'Price negative' => ['preis negativ', 'preis', null];
        yield 'Price above maximum' => ['preis über Maximum', 'preis', null];
        yield 'Condition invalid' => ['zustand ungültig', 'zustand', null];
        yield 'Attribute of other product type' => [
            'eigenschaft fremder warentyp',
            'eigenschaftswerte[1].eigenschaftId',
            null,
        ];
        yield 'Text for integer' => ['text bei ganzzahl', 'eigenschaftswerte[0].wert', null];
        yield 'Required attribute missing' => ['pflicht fehlt', 'eigenschaftswerte', null];
        yield 'Empty text' => ['leerer text', 'eigenschaftswerte[1].wert', null];
        yield 'Value above Int32' => ['wert über int32', 'eigenschaftswerte[0].wert', null];
        yield 'Value below Int32' => ['wert unter int32', 'eigenschaftswerte[0].wert', null];
        yield 'Attribute unknown' => [
            'eigenschaft unbekannt',
            'eigenschaftswerte[1].eigenschaftId',
            self::UNKNOWN_MESSAGE,
        ];
        yield 'Attribute deleted' => [
            'eigenschaft gelöscht',
            'eigenschaftswerte[1].eigenschaftId',
            self::UNKNOWN_MESSAGE,
        ];
        yield 'Attribute duplicate' => ['eigenschaft doppelt', 'eigenschaftswerte[1].eigenschaftId', null];
        yield 'Color deleted' => ['farbe gelöscht', 'farbeId', self::UNKNOWN_MESSAGE];
        yield 'Color unknown' => ['farbe unbekannt', 'farbeId', self::UNKNOWN_MESSAGE];
        yield 'Version deleted' => ['version gelöscht', 'versionId', self::UNKNOWN_MESSAGE];
        yield 'Model of version deleted' => ['modell gelöscht', 'versionId', self::UNKNOWN_MESSAGE];
        yield 'revision on create' => ['revision bei post', 'revision', null];
        yield 'unknown field' => ['unbekanntes feld', 'foo', null];
    }

    #[DataProvider('invalidInputs')]
    public function testCreateInvalidInputReturns422AtField(string $scenario, string $field, ?string $message): void
    {
        $client = self::createClient();
        $context = $this->context();

        $this->adminApiRequest($client, 'POST', self::PATH, $this->payloadFor($scenario, $context));

        $messages = $this->assertValidationProblemForField($client, $field);
        if ($message !== null) {
            self::assertSame([$message], $messages[$field]);
        }
        self::assertSame(0, $this->articleCount());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function forbiddenFields(): iterable
    {
        yield 'locked' => ['locked', true];
        yield 'verkauft' => ['verkauft', true];
        yield 'verkauftAm' => ['verkauftAm', '2026-01-01T00:00:00+00:00'];
        yield 'lockedUntil' => ['lockedUntil', '2030-01-01T00:00:00+00:00'];
        yield 'lockedBestellungId' => ['lockedBestellungId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'bestellungId' => ['bestellungId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'kaeufer' => ['kaeufer', '0190a0a0-0000-7000-8000-000000000001'];
    }

    #[DataProvider('forbiddenFields')]
    public function testForbiddenFieldsReturn422AndArticleUnchanged(string $field, mixed $value): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['preis'] = 5;
        $payload[$field] = $value;
        $before = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $messages = $this->assertValidationProblemForField($client, $field);
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages[$field]);
        self::assertSame($before, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
    }

    public function testForbiddenFieldsOnCreateReturn422(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $payload = $this->payloadFor('gültig', $context);
        $payload['locked'] = true;

        $this->adminApiRequest($client, 'POST', self::PATH, $payload);

        $this->assertValidationProblemForField($client, 'locked');
        self::assertSame(0, $this->articleCount());
    }

    public function testUnknownFieldInNestedAttributeValueOnCreateReturns422WithWireFieldPath(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $payload = $this->payloadFor('gültig', $context);
        $payload['eigenschaftswerte'] = [
            ['eigenschaftId' => $this->idOf($context['storage']), 'wert' => '1', 'bogus' => 1],
        ];

        $this->adminApiRequest($client, 'POST', self::PATH, $payload);

        $messages = $this->assertValidationProblemForField($client, 'eigenschaftswerte[0].bogus');
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages['eigenschaftswerte[0].bogus']);
        self::assertSame(0, $this->articleCount());
    }

    public function testUnknownFieldInNestedAttributeValueOnUpdateReturns422WithWireFieldPath(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['eigenschaftswerte'] = [['eigenschaftId' => Uuid::v7()->toRfc4122(), 'wert' => '1', 'bogus' => 1]];

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        $this->assertValidationProblemForField($client, 'eigenschaftswerte[0].bogus');
    }

    public function testEnglishPropertyNameOnCreateIsRejectedAsUnknownField(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $payload = $this->payloadFor('gültig', $context);
        $payload['productVersionId'] = $this->idOf($context['version']);

        $this->adminApiRequest($client, 'POST', self::PATH, $payload);

        $messages = $this->assertValidationProblemForField($client, 'productVersionId');
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages['productVersionId']);
    }

    public function testUpdateReplacesFieldsAndAttributeValuesCompletely(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::new([
            'productVersion' => $context['version'],
            'color' => $context['color'],
            'price' => 1000,
            'description' => 'alt',
            'listedAt' => new \DateTimeImmutable('2026-01-01'),
        ])
            ->withAttributeValue($context['storage'], 128)
            ->withAttributeValue($context['code'], 'abc')
            ->create();
        $newColor = ColorFactory::createOne(['name' => 'Silber']);
        $newVersion = ProductVersionFactory::createOne([
            'name' => 'Neu',
            'productModel' => ProductModelFactory::createOne([
                'manufacturer' => $context['version']->getProductModel()->getManufacturer(),
                'productType' => $context['productType'],
            ]),
        ]);
        $id = $article->getId()->toRfc4122();

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, [
            'versionId' => $newVersion->getId()->toRfc4122(),
            'farbeId' => $newColor->getId()->toRfc4122(),
            'zustand' => 'defekt',
            'preis' => 0,
            'beschreibung' => 'neu beschrieben',
            'eigenschaftswerte' => [['eigenschaftId' => $context['storage']->getId()->toRfc4122(), 'wert' => 512]],
            'revision' => 1,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
        self::assertSame(self::NOW, $body['geaendertAm']);
        self::assertSame('2026-01-01T00:00:00+00:00', $body['eingestelltAm']);
        self::assertSame('defekt', $body['zustand']);
        self::assertSame(0, $body['preis']);
        self::assertSame('neu beschrieben', $body['beschreibung']);
        self::assertSame('Neu', $this->field($body['version'], 'name'));
        self::assertSame('Silber', $this->field($body['farbe'], 'name'));
        self::assertSame(
            [[
                'eigenschaftId' => $context['storage']->getId()->toRfc4122(),
                'name' => 'Speicher',
                'wert' => 512,
                'einheit' => 'GB',
            ]],
            $body['eigenschaftswerte'],
        );
        self::assertSame($body, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
    }

    public function testUpdateWithUnchangedDeletedColorAndVersionIsAllowed(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::createOne(['productVersion' => $context['version'], 'color' => $context['color']]);
        $context['color']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $context['version']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($context['version'], $context['color'], 1);
        $payload['eigenschaftswerte'] = [['eigenschaftId' => $context['storage']->getId()->toRfc4122(), 'wert' => 64]];

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
    }

    public function testUpdateKeepsValueOfDeletedAttribute(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::new(['productVersion' => $context['version'], 'color' => $context['color']])
            ->withAttributeValue($context['storage'], 64)
            ->withAttributeValue($context['code'], 'abc')
            ->create();
        $context['code']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($context['version'], $context['color'], 1);
        $payload['eigenschaftswerte'] = [
            ['eigenschaftId' => $context['storage']->getId()->toRfc4122(), 'wert' => 64],
            ['eigenschaftId' => $context['code']->getId()->toRfc4122(), 'wert' => 'xyz'],
        ];

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertIsArray($body['eigenschaftswerte']);
        self::assertCount(2, $body['eigenschaftswerte']);
    }

    public function testUpdateWithoutRevisionReturns422(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), null);

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        $this->assertValidationProblemForField($client, 'revision');
    }

    public function testUpdateWithOutdatedRevisionReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['preis'] = 2000;
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        // Second writer with the meanwhile stale revision 1.
        $payload['preis'] = 3000;
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/revision-conflict');
        self::assertSame(2000, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['preis']);
    }

    public function testUpdateSoldArticleReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new(['price' => 1000])->sold()->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['preis'] = 5;

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
        self::assertSame(1000, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['preis']);
    }

    public function testDeletingSoldArticleReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new()->sold()->create();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
        self::assertNull($this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['geloeschtAm']);
    }

    public function testReservedArticleWithChangedPriceReturns409AndRemainsUnchanged(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['preis'] = 2000;

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-gesperrt');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('Preis', $problem['detail']);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertSame(1000, $detail['preis']);
        self::assertSame(1, $detail['revision']);
    }

    public function testReservedArticleWithSamePriceAndOtherFieldsReturns200(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['beschreibung'] = 'Geänderte Beschreibung';

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($body['locked']);
        self::assertSame('Geänderte Beschreibung', $body['beschreibung']);
    }

    public function testDeletingReservedArticleReturns409AndArticleRemains(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new()->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-gesperrt');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        self::assertNull($this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['geloeschtAm']);
    }

    public function testExpiredReservationAllowsPriceChangeAndDeletion(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:00:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['preis'] = 2000;

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2000, $body['preis']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testDeleteReturns204AndDetailShowsDeletedAt(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::NOW, $detail['geloeschtAm']);
        self::assertSame([], $this->ids($this->adminApiRequest($client, 'GET', self::PATH)));
        self::assertSame([$id], $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?geloescht=true')));
    }

    public function testPutAndDeleteOnDeletedOrUnknownArticleReturn404(): void
    {
        $client = self::createClient();
        $deleted = ArticleFactory::new()->deleted()->create();
        $payload = $this->putPayload($deleted->getProductVersion(), $deleted->getColor(), 1);

        foreach ([$deleted->getId()->toRfc4122(), Uuid::v7()->toRfc4122()] as $id) {
            $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

            $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function create(KernelBrowser $client, string $resource, array $payload): string
    {
        $body = $this->adminApiRequest($client, 'POST', '/api/v1/admin/' . $resource, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertIsString($body['id']);

        return $body['id'];
    }

    /**
     * Smartphone context: storage (integer, required), code (text), foreign product type with its own attribute.
     *
     * @return array{
     *     productType: \App\Entity\ProductType,
     *     version: ProductVersion,
     *     color: Color,
     *     storage: ProductAttribute,
     *     code: ProductAttribute,
     *     other: ProductAttribute,
     *     deleted: ProductAttribute,
     *     deletedColor: Color,
     *     deletedVersion: ProductVersion,
     *     versionOfDeletedModel: ProductVersion
     * }
     */
    private function context(): array
    {
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $manufacturer = ManufacturerFactory::createOne();
        $productModel = ProductModelFactory::createOne([
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);

        return [
            'productType' => $productType,
            'version' => ProductVersionFactory::createOne(['name' => '13', 'productModel' => $productModel]),
            'color' => ColorFactory::createOne(),
            'storage' => ProductAttributeFactory::new(['name' => 'Speicher', 'productType' => $productType])
                ->integer('GB')->required()->create(),
            'code' => ProductAttributeFactory::createOne(['name' => 'Code', 'productType' => $productType]),
            'other' => ProductAttributeFactory::createOne(['name' => 'Fremd']),
            'deleted' => ProductAttributeFactory::new(['name' => 'Alt', 'productType' => $productType])
                ->deleted()->create(),
            'deletedColor' => ColorFactory::new()->deleted()->create(),
            'deletedVersion' => ProductVersionFactory::new(['productModel' => $productModel])->deleted()->create(),
            'versionOfDeletedModel' => ProductVersionFactory::createOne([
                'productModel' => ProductModelFactory::createOne([
                    'manufacturer' => $manufacturer,
                    'productType' => $productType,
                ]),
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function payloadFor(string $scenario, array $k): array
    {
        $storage = $this->idOf($k['storage']);
        $code = $this->idOf($k['code']);
        $payload = [
            'versionId' => $this->idOf($k['version']),
            'farbeId' => $this->idOf($k['color']),
            'zustand' => 'gut',
            'preis' => 1000,
            'beschreibung' => 'Beschreibung',
            'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => 64]],
        ];
        $withSecond = static fn (array $second): array => [
            ...$payload,
            'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => 64], $second],
        ];

        return match ($scenario) {
            'gültig' => $payload,
            'versionId fehlt' => array_diff_key($payload, ['versionId' => 1]),
            'farbeId fehlt' => array_diff_key($payload, ['farbeId' => 1]),
            'zustand fehlt' => array_diff_key($payload, ['zustand' => 1]),
            'preis fehlt' => array_diff_key($payload, ['preis' => 1]),
            'beschreibung leer' => [...$payload, 'beschreibung' => '   '],
            'preis negativ' => [...$payload, 'preis' => -1],
            'preis über Maximum' => [...$payload, 'preis' => 100_000_001],
            'zustand ungültig' => [...$payload, 'zustand' => 'kaputt'],
            'eigenschaft fremder warentyp' => $withSecond(
                ['eigenschaftId' => $this->idOf($k['other']), 'wert' => 'x'],
            ),
            'text bei ganzzahl' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => '256']],
            ],
            'pflicht fehlt' => [...$payload, 'eigenschaftswerte' => [['eigenschaftId' => $code, 'wert' => 'x']]],
            'leerer text' => $withSecond(['eigenschaftId' => $code, 'wert' => '   ']),
            'wert über int32' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => 2147483648]],
            ],
            'wert unter int32' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $storage, 'wert' => -2147483649]],
            ],
            'eigenschaft unbekannt' => $withSecond(['eigenschaftId' => Uuid::v7()->toRfc4122(), 'wert' => 'x']),
            'eigenschaft gelöscht' => $withSecond(['eigenschaftId' => $this->idOf($k['deleted']), 'wert' => 'x']),
            'eigenschaft doppelt' => $withSecond(['eigenschaftId' => $storage, 'wert' => 128]),
            'farbe gelöscht' => [...$payload, 'farbeId' => $this->idOf($k['deletedColor'])],
            'farbe unbekannt' => [...$payload, 'farbeId' => Uuid::v7()->toRfc4122()],
            'version gelöscht' => [...$payload, 'versionId' => $this->idOf($k['deletedVersion'])],
            'modell gelöscht' => $this->withDeletedModel($payload, $k),
            'revision bei post' => [...$payload, 'revision' => 1],
            'unbekanntes feld' => [...$payload, 'foo' => 'bar'],
            default => throw new \InvalidArgumentException('Unbekannter Fall: ' . $scenario),
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function withDeletedModel(array $payload, array $k): array
    {
        $productVersion = $k['versionOfDeletedModel'];
        self::assertInstanceOf(ProductVersion::class, $productVersion);
        $productVersion->getProductModel()->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();

        return [...$payload, 'versionId' => $productVersion->getId()->toRfc4122()];
    }

    private function idOf(mixed $entity): string
    {
        self::assertIsObject($entity);
        self::assertTrue(method_exists($entity, 'getId'));
        $id = $entity->getId();
        self::assertInstanceOf(Uuid::class, $id);

        return $id->toRfc4122();
    }

    /**
     * @return array<string, mixed>
     */
    private function putPayload(ProductVersion $productVersion, Color $color, ?int $revision): array
    {
        $payload = [
            'versionId' => $productVersion->getId()->toRfc4122(),
            'farbeId' => $color->getId()->toRfc4122(),
            'zustand' => 'gut',
            'preis' => 1000,
            'beschreibung' => 'Beschreibung',
            'eigenschaftswerte' => [],
        ];
        if ($revision !== null) {
            $payload['revision'] = $revision;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $page
     *
     * @return list<string>
     */
    private function ids(array $page): array
    {
        self::assertIsArray($page['items']);
        $ids = [];
        foreach ($page['items'] as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['id']);
            $ids[] = $item['id'];
        }

        return $ids;
    }

    private function field(mixed $object, string $name): mixed
    {
        self::assertIsArray($object);

        return $object[$name];
    }

    private function articleCount(): int
    {
        return $this->entityManager()->getRepository(Article::class)->count([]);
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
