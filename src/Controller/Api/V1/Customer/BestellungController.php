<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Api\OpenApi\ProblemResponse;
use App\Api\V1\ApiResponder;
use App\Api\V1\Response\Bestellung\BestellungResponse;
use App\Api\V1\SerializerGruppen;
use App\Bestellung\BestellDrosselung;
use App\Bestellung\CustomerBestellung;
use App\Entity\Customer;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Bestellung')]
#[Route('/api/v1/me/bestellungen', name: 'api_v1_me_bestellungen_')]
final readonly class BestellungController
{
    private const string UNAUTHORIZED = 'Access-Token fehlt oder ist ungültig (application/problem+json, type '
        . '/problems/authentication-required)';
    private const string TOO_MANY = 'Höchstens 5 Versuche pro Stunde (type /problems/too-many-requests, '
        . 'Header Retry-After); auch abgelehnte Versuche zählen';
    private const string NICHT_GEFUNDEN = 'Bestellung unbekannt oder gehört nicht zum eigenen Konto '
        . '(type /problems/bestellung-nicht-gefunden)';
    private const string WAREN_SCHEMA_REF = '#/components/schemas/WarenNichtBestellbarProblemDetails';

    public function __construct(
        private CustomerBestellung $bestellung,
        private BestellDrosselung $drosselung,
        private ApiResponder $responder,
    ) {
    }

    #[Route('', name: 'starten', methods: ['POST'])]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Bestellung aus dem eigenen Warenkorb starten und die Waren 60 Minuten sperren')]
    #[OA\Response(
        response: Response::HTTP_CREATED,
        description: 'Bestellung gestartet; alle Waren sind bis lockedUntil gesperrt (kein Location-Header)',
        content: new OA\JsonContent(
            ref: new Model(type: BestellungResponse::class, groups: [SerializerGruppen::BESTELLUNG]),
        ),
    )]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Warenkorb leer (type /problems/warenkorb-leer), Waren nicht bestellbar mit Liste waren '
        . '(type /problems/waren-nicht-bestellbar), Warenkorb voll (type /problems/warenkorb-voll) oder '
        . 'gleichzeitige Änderung (type /problems/bestellung-konflikt); es wird nichts gesperrt',
        self::WAREN_SCHEMA_REF,
    )]
    #[ProblemResponse(Response::HTTP_TOO_MANY_REQUESTS, self::TOO_MANY)]
    public function starten(#[CurrentUser] Customer $customer): Response
    {
        $this->drosselung->start(BestellDrosselung::schluesselFuerCustomer($customer));

        return $this->responder->json(
            BestellungResponse::fromEntity($this->bestellung->starten($customer)),
            Response::HTTP_CREATED,
            [SerializerGruppen::BESTELLUNG],
        );
    }

    #[Route(
        '/{id}/abschliessen',
        name: 'abschliessen',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[Security(name: 'Bearer')]
    #[OA\Post(summary: 'Laufende Bestellung abschließen; die Waren gelten als verkauft')]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Bestellung abgeschlossen (Status bestellt); bestellte Positionen sind aus dem Warenkorb entfernt',
        content: new OA\JsonContent(
            ref: new Model(type: BestellungResponse::class, groups: [SerializerGruppen::BESTELLUNG]),
        ),
    )]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, self::NICHT_GEFUNDEN)]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Bestellung abgelaufen (type /problems/bestellung-abgelaufen), abgebrochen '
        . '(type /problems/bestellung-abgebrochen), bereits abgeschlossen (type /problems/bestellung-abgeschlossen), '
        . 'Waren nicht mehr bestellbar mit Liste waren (type /problems/waren-nicht-bestellbar) oder '
        . 'gleichzeitige Änderung (type /problems/bestellung-konflikt)',
        self::WAREN_SCHEMA_REF,
    )]
    #[ProblemResponse(Response::HTTP_TOO_MANY_REQUESTS, self::TOO_MANY)]
    public function abschliessen(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        $this->drosselung->abschluss(BestellDrosselung::schluesselFuerCustomer($customer));

        return $this->responder->json(
            BestellungResponse::fromEntity($this->bestellung->abschliessen($customer, $id)),
            Response::HTTP_OK,
            [SerializerGruppen::BESTELLUNG],
        );
    }

    #[Route('/{id}', name: 'abbrechen', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    #[Security(name: 'Bearer')]
    #[OA\Delete(summary: 'Bestellung abbrechen und die Sperren freigeben (idempotent)')]
    #[OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Bestellung abgebrochen oder bereits abgebrochen')]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, self::UNAUTHORIZED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, self::NICHT_GEFUNDEN)]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Bestellung bereits abgeschlossen (type /problems/bestellung-abgeschlossen) oder gleichzeitige Änderung '
        . '(type /problems/bestellung-konflikt)',
    )]
    public function abbrechen(#[CurrentUser] Customer $customer, Uuid $id): Response
    {
        $this->bestellung->abbrechen($customer, $id);

        return $this->responder->noContent();
    }
}
