<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class VersionApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PFAD = '/api/v1/admin/versionen';

    public function testCrud(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::createOne(['name' => 'iPhone 15']);
        $modellId = $modell->getId()->toRfc4122();

        $angelegt = $this->anfrage($client, 'POST', self::PFAD, ['name' => ' 128 GB ', 'modellId' => $modellId]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $angelegt['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PFAD . '/' . $id);
        $erwartet = [
            'id' => $id,
            'name' => '128 GB',
            'modell' => ['id' => $modellId, 'name' => 'iPhone 15'],
            'geloeschtAm' => null,
        ];
        self::assertSame($erwartet, $angelegt);
        self::assertSame($erwartet, $this->anfrage($client, 'GET', self::PFAD . '/' . $id));

        $liste = $this->anfrage($client, 'GET', self::PFAD);
        self::assertSame(1, $liste['total']);
        self::assertSame([$erwartet], $liste['items']);

        $geaendert = $this->anfrage(
            $client,
            'PUT',
            self::PFAD . '/' . $id,
            ['name' => '256 GB', 'modellId' => $modellId],
        );
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('256 GB', $geaendert['name']);

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testAnlegenMitGeloeschtemModellLiefert422(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::new()->geloescht()->create();

        $this->anfrage($client, 'POST', self::PFAD, ['name' => 'X', 'modellId' => $modell->getId()->toRfc4122()]);

        $meldungen = $this->assertValidationProblemForField($client, 'modellId');
        self::assertSame(['Unbekannt oder gelöscht.'], $meldungen['modellId']);
    }

    public function testAendernModellwechselLiefert422(): void
    {
        $client = self::createClient();
        $version = VersionFactory::createOne(['name' => '128 GB']);
        $anderes = ModellFactory::createOne();

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $version->getId()->toRfc4122(), [
            'name' => '128 GB',
            'modellId' => $anderes->getId()->toRfc4122(),
        ]);

        $meldungen = $this->assertValidationProblemForField($client, 'modellId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $meldungen['modellId']);
    }
}
