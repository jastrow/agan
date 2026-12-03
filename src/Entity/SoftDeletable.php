<?php

declare(strict_types=1);

namespace App\Entity;

interface SoftDeletable
{
    public function isDeleted(): bool;

    public function getDeletedAt(): ?\DateTimeImmutable;

    public function markDeleted(\DateTimeImmutable $now): void;
}
