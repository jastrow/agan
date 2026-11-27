<?php

declare(strict_types=1);

namespace App\Entity;

interface Loeschbar
{
    public function isGeloescht(): bool;

    public function getGeloeschtAm(): ?\DateTimeImmutable;

    public function loeschen(\DateTimeImmutable $jetzt): void;
}
