<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Maintenance;

use App\Article\FieldErrors;
use App\Article\Maintenance\ReferenceResolver;
use App\Entity\Manufacturer;
use App\Repository\ActiveFindable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ReferenceResolverTest extends TestCase
{
    public function testActiveReferenceIsResolved(): void
    {
        $manufacturer = new Manufacturer('Acme');
        $repository = $this->repository($manufacturer);

        $errors = new FieldErrors();
        $id = $manufacturer->getId()->toRfc4122();
        $result = (new ReferenceResolver())->resolve($repository, $id, 'manufacturerId', $errors);

        self::assertSame($manufacturer, $result);
        $errors->throwIfAny();
    }

    public function testUnknownOrInvalidIdYieldsFieldError(): void
    {
        $errors = new FieldErrors();
        $references = new ReferenceResolver();
        $repository = $this->repository(null);

        self::assertNull($references->resolve($repository, Uuid::v7()->toRfc4122(), 'manufacturerId', $errors));
        self::assertNull($references->resolve($repository, 'kein-uuid', 'colorId', $errors));

        try {
            $errors->throwIfAny();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Unbekannt oder gelöscht.', $exception->getViolations()->get(0)->getMessage());
            self::assertSame('colorId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }

    public function testCheckAssignmentReportsOnlyMismatches(): void
    {
        $expected = Uuid::v7();
        $errors = new FieldErrors();
        $references = new ReferenceResolver();

        $references->assertAssignmentUnchanged($expected->toRfc4122(), $expected, 'manufacturerId', $errors);
        $errors->throwIfAny();

        $references->assertAssignmentUnchanged(Uuid::v7()->toRfc4122(), $expected, 'manufacturerId', $errors);
        $references->assertAssignmentUnchanged('kein-uuid', $expected, 'productTypeId', $errors);

        try {
            $errors->throwIfAny();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(2, $exception->getViolations());
            self::assertSame(
                'Die Zuordnung kann nicht geändert werden.',
                $exception->getViolations()->get(0)->getMessage(),
            );
            self::assertSame('productTypeId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }

    /**
     * @return ActiveFindable<Manufacturer>
     */
    private function repository(?Manufacturer $result): ActiveFindable
    {
        /** @var ActiveFindable<Manufacturer>&Stub $repository */
        $repository = $this->createStub(ActiveFindable::class);
        $repository->method('findActive')->willReturn($result);

        return $repository;
    }
}
