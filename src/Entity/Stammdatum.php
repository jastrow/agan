<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Component\Uid\Uuid;

/**
 * Löschbare Stammdaten mit Namen (Warentyp, Hersteller, Modell, Version, Farbe, Eigenschaft).
 */
interface Stammdatum extends Loeschbar
{
    public function getId(): Uuid;

    public function getName(): string;

    public function umbenennen(string $name): void;
}
