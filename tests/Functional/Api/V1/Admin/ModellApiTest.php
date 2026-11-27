<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Ware;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class ModellApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PFAD = '/api/v1/admin/modelle';

    public function testCrud(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne(['name' => 'Apple']);
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $herstellerId = $hersteller->getId()->toRfc4122();
        $warentypId = $warentyp->getId()->toRfc4122();

        $angelegt = $this->anfrage($client, 'POST', self::PFAD, [
            'name' => '  iPhone 15 ',
            'herstellerId' => $herstellerId,
            'warentypId' => $warentypId,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $angelegt['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PFAD . '/' . $id);
        $erwartet = [
            'id' => $id,
            'name' => 'iPhone 15',
            'hersteller' => ['id' => $herstellerId, 'name' => 'Apple'],
            'warentyp' => ['id' => $warentypId, 'name' => 'Smartphone'],
            'geloeschtAm' => null,
        ];
        self::assertSame($erwartet, $angelegt);

        self::assertSame($erwartet, $this->anfrage($client, 'GET', self::PFAD . '/' . $id));

        $geaendert = $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, [
            'name' => 'iPhone 16',
            'herstellerId' => $herstellerId,
            'warentypId' => $warentypId,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('iPhone 16', $geaendert['name']);

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $geloescht = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);
        self::assertIsString($geloescht['geloeschtAm']);
    }

    public function testListeEnthaeltHerstellerUndWarentypIdUndName(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne(['name' => 'Apple']);
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        ModellFactory::createOne(['name' => 'iPhone', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);

        $body = $this->anfrage($client, 'GET', self::PFAD);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(1, $body['total']);
        self::assertIsArray($body['items']);
        $item = $body['items'][0];
        self::assertIsArray($item);
        self::assertSame(['id', 'name', 'hersteller', 'warentyp', 'geloeschtAm'], array_keys($item));
        self::assertSame(
            ['id' => $hersteller->getId()->toRfc4122(), 'name' => 'Apple'],
            $item['hersteller'],
        );
        self::assertSame(
            ['id' => $warentyp->getId()->toRfc4122(), 'name' => 'Smartphone'],
            $item['warentyp'],
        );
    }

    public function testAnlegenMitGeloeschtemHerstellerLiefert422(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::new()->geloescht()->create();
        $warentyp = WarentypFactory::createOne();

        $this->anfrage($client, 'POST', self::PFAD, [
            'name' => 'X',
            'herstellerId' => $hersteller->getId()->toRfc4122(),
            'warentypId' => $warentyp->getId()->toRfc4122(),
        ]);

        $meldungen = $this->assertValidationProblemForField($client, 'herstellerId');
        self::assertSame(['Unbekannt oder gelöscht.'], $meldungen['herstellerId']);
    }

    public function testAnlegenMitUnbekanntemWarentypLiefert422(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::new()->geloescht()->create();

        $this->anfrage($client, 'POST', self::PFAD, [
            'name' => 'X',
            'herstellerId' => $hersteller->getId()->toRfc4122(),
            'warentypId' => Uuid::v7()->toRfc4122(),
        ]);

        $meldungen = $this->assertValidationProblemForField($client, 'warentypId');
        self::assertSame(['Unbekannt oder gelöscht.'], $meldungen['warentypId']);
        // Mehrere Referenzfehler werden gemeinsam gemeldet.
        self::assertArrayHasKey('herstellerId', $meldungen);
    }

    public function testDoppelterNameImKontextLiefert422(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne();
        $warentyp = WarentypFactory::createOne();
        ModellFactory::createOne(['name' => 'Doppelt', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);
        $body = [
            'name' => 'Doppelt',
            'herstellerId' => $hersteller->getId()->toRfc4122(),
            'warentypId' => $warentyp->getId()->toRfc4122(),
        ];

        $this->anfrage($client, 'POST', self::PFAD, $body);
        $meldungen = $this->assertValidationProblemForField($client, 'name');
        self::assertSame(['Dieser Name ist bereits vergeben.'], $meldungen['name']);

        // Anderer Kontext (anderer Hersteller): derselbe Name ist erlaubt.
        $body['herstellerId'] = HerstellerFactory::createOne()->getId()->toRfc4122();
        $this->anfrage($client, 'POST', self::PFAD, $body);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testAendernHerstellerwechselLiefert422(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::createOne(['name' => 'Alt']);
        $anderer = HerstellerFactory::createOne();

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $modell->getId()->toRfc4122(), [
            'name' => 'Alt',
            'herstellerId' => $anderer->getId()->toRfc4122(),
            'warentypId' => $modell->getWarentyp()->getId()->toRfc4122(),
        ]);

        $meldungen = $this->assertValidationProblemForField($client, 'herstellerId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $meldungen['herstellerId']);

        $andererTyp = WarentypFactory::createOne();
        $this->anfrage($client, 'PUT', self::PFAD . '/' . $modell->getId()->toRfc4122(), [
            'name' => 'Alt',
            'herstellerId' => $modell->getHersteller()->getId()->toRfc4122(),
            'warentypId' => $andererTyp->getId()->toRfc4122(),
        ]);
        $this->assertValidationProblemForField($client, 'warentypId');
    }

    public function testLoeschenMitBestehenderWareErlaubtWareBleibtLesbar(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::createOne(['name' => 'iPhone']);
        $version = VersionFactory::createOne(['modell' => $modell]);
        $ware = WareFactory::createOne(['version' => $version]);

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $modell->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->anfrage($client, 'GET', self::PFAD . '/' . $modell->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
        $geladen = $em->find(Ware::class, $ware->getId());
        self::assertInstanceOf(Ware::class, $geladen);
        self::assertSame('iPhone', $geladen->getModell()->getName());
        self::assertTrue($geladen->getModell()->isGeloescht());
    }
}
