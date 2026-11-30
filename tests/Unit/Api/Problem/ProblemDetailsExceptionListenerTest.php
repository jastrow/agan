<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\CustomerProblemMapper;
use App\Api\Problem\ProblemDetailsErweiterungInterface;
use App\Api\Problem\ProblemDetailsExceptionInterface;
use App\Api\Problem\ProblemDetailsExceptionListener;
use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Ware\GeloeschtesStammdatum;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ProblemDetailsExceptionListenerTest extends TestCase
{
    public function testValidationFailedExceptionBecomes422WithViolations(): void
    {
        $event = $this->dispatch('/api/v1/customers', $this->validationFailed());

        $body = $this->assertProblemResponse($event, Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('/problems/validation-failed', $body['type']);
        self::assertSame(422, $body['status']);
        self::assertSame(
            [
                ['field' => 'email', 'message' => 'E-Mail ungültig'],
                ['field' => 'firstName', 'message' => 'Vorname fehlt'],
            ],
            $body['violations'],
        );
    }

    public function testValidationFailedAsPreviousOfHttpExceptionBecomes422WithViolations(): void
    {
        $httpException = new HttpException(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Validation',
            $this->validationFailed(),
        );

        $event = $this->dispatch('/api/v1/customers', $httpException);

        $body = $this->assertProblemResponse($event, Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('/problems/validation-failed', $body['type']);
        self::assertIsArray($body['violations']);
        self::assertContains(['field' => 'email', 'message' => 'E-Mail ungültig'], $body['violations']);
    }

    public function testProblemDetailsExceptionUsesItsOwnType(): void
    {
        $problemType = ProblemType::from('/problems/verification-link-invalid');
        $exception = new class ($problemType) extends \RuntimeException implements ProblemDetailsExceptionInterface {
            public function __construct(private readonly ProblemType $problemType)
            {
                parent::__construct('interner Grund');
            }

            public function getProblemType(): ProblemType
            {
                return $this->problemType;
            }
        };

        $event = $this->dispatch('/api/v1/customers/verify-email', $exception);

        $body = $this->assertProblemResponse($event, $problemType->status());
        self::assertSame(Response::HTTP_BAD_REQUEST, $problemType->status());
        self::assertSame('/problems/verification-link-invalid', $body['type']);
        self::assertSame($problemType->title(), $body['title']);
        self::assertSame(Response::HTTP_BAD_REQUEST, $body['status']);
        self::assertArrayNotHasKey('violations', $body);
    }

    public function testProblemDetailsErweiterungWirdInDieAntwortUebernommen(): void
    {
        $exception = new class extends \RuntimeException implements ProblemDetailsErweiterungInterface {
            public function getProblemType(): ProblemType
            {
                return ProblemType::WarenkorbVoll;
            }

            public function getProblemErweiterungen(): array
            {
                return ['waren' => [['wareId' => 'abc', 'grund' => 'verkauft']]];
            }
        };

        $event = $this->dispatch('/api/v1/customer/bestellung', $exception);

        $body = $this->assertProblemResponse($event, Response::HTTP_CONFLICT);
        self::assertSame('/problems/warenkorb-voll', $body['type']);
        self::assertSame([['wareId' => 'abc', 'grund' => 'verkauft']], $body['waren']);
    }

    public function testUnexpectedExceptionBecomes500WithoutInternalDetails(): void
    {
        $secret = 'SQLSTATE[08006] password=geheim host=database';

        $event = $this->dispatch('/api/v1/customers', new \RuntimeException($secret));

        $body = $this->assertProblemResponse($event, Response::HTTP_INTERNAL_SERVER_ERROR);
        self::assertSame('about:blank', $body['type']);
        self::assertSame('Internal Server Error', $body['title']);
        self::assertSame(500, $body['status']);
        self::assertArrayNotHasKey('violations', $body);
        self::assertArrayNotHasKey('trace', $body);
        self::assertStringNotContainsString('geheim', (string) $event->getResponse()?->getContent());
        self::assertStringNotContainsString('SQLSTATE', (string) $event->getResponse()?->getContent());
    }

    public function testExceptionOutsideApiIsLeftUntouched(): void
    {
        $event = $this->dispatch('/registrierung/bestaetigen', new \RuntimeException('Fehler'));

        self::assertNull($event->getResponse());
    }

    public function testOptimisticLockExceptionReturns409RevisionConflict(): void
    {
        $event = $this->dispatch(
            '/api/v1/admin/waren/x',
            OptimisticLockException::lockFailedVersionMismatch(new Hersteller('A'), 1, 2),
        );

        $body = $this->assertProblemResponse($event, Response::HTTP_CONFLICT);
        self::assertSame('/problems/revision-conflict', $body['type']);
        self::assertSame(409, $body['status']);
    }

    public function testUniqueConstraintViolationReturns409ConcurrentModification(): void
    {
        $driverException = PdoDriverException::new(new \PDOException('duplicate key value violates unique'));
        $exception = new UniqueConstraintViolationException($driverException, null);

        $event = $this->dispatch('/api/v1/admin/hersteller', $exception);

        $body = $this->assertProblemResponse($event, Response::HTTP_CONFLICT);
        self::assertSame('/problems/concurrent-modification', $body['type']);
        self::assertStringNotContainsString('duplicate key', (string) $event->getResponse()?->getContent());
    }

    public function testGeloeschtesStammdatumReturns422WithReferenceField(): void
    {
        $farbe = new Farbe('Rot');
        $farbe->loeschen(new \DateTimeImmutable('2026-01-01'));

        $event = $this->dispatch('/api/v1/admin/waren', new GeloeschtesStammdatum($farbe));

        $body = $this->assertProblemResponse($event, Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('/problems/validation-failed', $body['type']);
        self::assertSame([['field' => 'farbeId', 'message' => 'Unbekannt oder gelöscht.']], $body['violations']);
    }

    public function testWareVerkauftWird409WareVerkauft(): void
    {
        $event = $this->dispatch('/api/v1/customer/warenkorb/positionen', new WareVerkauft());

        $body = $this->assertProblemResponse($event, Response::HTTP_CONFLICT);
        self::assertSame(
            ['type' => '/problems/ware-verkauft', 'title' => 'Ware bereits verkauft', 'status' => 409],
            $body,
        );
        self::assertSame(['type', 'title', 'status'], array_keys($body));
    }

    public function testWareGesperrtWird409MitDetail(): void
    {
        $exception = WareGesperrt::fuerPreisaenderung(new \DateTimeImmutable('2026-06-15T11:00:00+00:00'));

        $event = $this->dispatch('/api/v1/admin/waren/x', $exception);

        $body = $this->assertProblemResponse($event, Response::HTTP_CONFLICT);
        self::assertSame(['type', 'title', 'status', 'detail'], array_keys($body));
        self::assertSame('/problems/ware-gesperrt', $body['type']);
        self::assertSame('Ware gesperrt', $body['title']);
        self::assertSame(
            'Der Preis kann nicht geändert werden, solange die Ware gesperrt ist '
            . '(lockedUntil: 2026-06-15T11:00:00+00:00).',
            $body['detail'],
        );
    }

    private function validationFailed(): ValidationFailedException
    {
        return new ValidationFailedException(null, new ConstraintViolationList([
            new ConstraintViolation('E-Mail ungültig', null, [], null, 'email', 'kein-email'),
            new ConstraintViolation('Vorname fehlt', null, [], null, 'firstName', ''),
        ]));
    }

    private function dispatch(string $path, \Throwable $exception): ExceptionEvent
    {
        $event = new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create($path, 'POST'),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );

        $factory = new ProblemDetailsResponseFactory();
        (new ProblemDetailsExceptionListener($factory, new CustomerProblemMapper($factory)))($event);

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    private function assertProblemResponse(ExceptionEvent $event, int $expectedStatus): array
    {
        $response = $event->getResponse();
        self::assertInstanceOf(Response::class, $response);
        self::assertSame($expectedStatus, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertArrayHasKey('type', $body);
        self::assertArrayHasKey('title', $body);
        self::assertArrayHasKey('status', $body);

        /** @var array<string, mixed> $body */
        return $body;
    }
}
