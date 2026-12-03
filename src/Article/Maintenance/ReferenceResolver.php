<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Article\FieldErrors;
use App\Article\MasterDataDeleted;
use App\Repository\ActiveFindable;
use Symfony\Component\Uid\Uuid;

/** Resolves references from requests. Unknown and deleted are not distinguished towards the outside. */
final readonly class ReferenceResolver
{
    public const string ASSIGNMENT_FIXED = 'Die Zuordnung kann nicht geändert werden.';

    /**
     * @template T of object
     *
     * @param ActiveFindable<T> $repository
     *
     * @return T|null
     */
    public function resolve(ActiveFindable $repository, string $id, string $field, FieldErrors $errors): ?object
    {
        $reference = Uuid::isValid($id) ? $repository->findActive(Uuid::fromString($id)) : null;
        if ($reference === null) {
            $errors->add(field: $field, message: MasterDataDeleted::MESSAGE);
        }

        return $reference;
    }

    /** Assignments are immutable: the given value must match the existing reference. */
    public function assertAssignmentUnchanged(string $id, Uuid $expected, string $field, FieldErrors $errors): void
    {
        if (!Uuid::isValid($id) || !Uuid::fromString($id)->equals($expected)) {
            $errors->add(field: $field, message: self::ASSIGNMENT_FIXED);
        }
    }
}
