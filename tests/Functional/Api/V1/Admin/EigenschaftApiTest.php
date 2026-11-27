<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class EigenschaftApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PFAD = '/api/v1/admin/eigenschaften';

    public function testCrud(): void
    {
        $client = self::createClient();
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $warentypId = $warentyp->getId()->toRfc4122();

        $angelegt = $this->anfrage($client, 'POST', self::PFAD, [
            'name' => ' Speicher ',
            'warentypId' => $warentypId,
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $angelegt['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PFAD . '/' . $id);
        $erwartet = [
            'id' => $id,
            'name' => 'Speicher',
            'warentyp' => ['id' => $warentypId, 'name' => 'Smartphone'],
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
            'geloeschtAm' => null,
        ];
        self::assertSame($erwartet, $angelegt);
        self::assertSame($erwartet, $this->anfrage($client, 'GET', self::PFAD . '/' . $id));
        self::assertSame([$erwartet], $this->anfrage($client, 'GET', self::PFAD)['items']);

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $geloescht = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);
        self::assertIsString($geloescht['geloeschtAm']);
    }

    public function testUngueltigerDatentypLiefert422(): void
    {
        $client = self::createClient();
        $warentyp = WarentypFactory::createOne();

        $this->anfrage($client, 'POST', self::PFAD, [
            'name' => 'X',
            'warentypId' => $warentyp->getId()->toRfc4122(),
            'datentyp' => 'dezimal',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $this->assertValidationProblemForField($client, 'datentyp');
    }

    public function testEinheitUndPflichtAenderbar(): void
    {
        $client = self::createClient();
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher', 'einheit' => 'GB']);
        $url = self::PFAD . '/' . $eigenschaft->getId()->toRfc4122();

        $body = $this->anfrage($client, 'PUT', $url, [
            'name' => 'Arbeitsspeicher',
            'warentypId' => $eigenschaft->getWarentyp()->getId()->toRfc4122(),
            'datentyp' => 'text',
            'einheit' => '  ',
            'pflicht' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Arbeitsspeicher', $body['name']);
        self::assertNull($body['einheit']);
        self::assertTrue($body['pflicht']);
    }

    public function testDatentypAendernOhneWerteLiefert200(): void
    {
        $client = self::createClient();
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher']);

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $eigenschaft->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $eigenschaft->getWarentyp()->getId()->toRfc4122(),
            'datentyp' => 'ganzzahl',
            'einheit' => null,
            'pflicht' => false,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('ganzzahl', $body['datentyp']);
    }

    public function testDatentypAendernMitWertenLiefert409(): void
    {
        $client = self::createClient();
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher']);
        // Wert nur an einer gelöschten Ware sperrt den Datentyp ebenfalls.
        WareFactory::new()->geloescht()->mitEigenschaftswert($eigenschaft, 'abc')->create();

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $eigenschaft->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $eigenschaft->getWarentyp()->getId()->toRfc4122(),
            'datentyp' => 'ganzzahl',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/eigenschaft-datentyp-gesperrt');
    }

    public function testWarentypwechselLiefert422(): void
    {
        $client = self::createClient();
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher']);
        $anderer = WarentypFactory::createOne();

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $eigenschaft->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $anderer->getId()->toRfc4122(),
            'datentyp' => 'text',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $meldungen = $this->assertValidationProblemForField($client, 'warentypId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $meldungen['warentypId']);
    }
}
