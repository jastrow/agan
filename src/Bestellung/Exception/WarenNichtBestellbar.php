<?php

declare(strict_types=1);

namespace App\Bestellung\Exception;

use App\Api\Problem\ProblemDetailsErweiterungInterface;
use App\Api\Problem\ProblemType;
use App\Bestellung\Sperrgrund;
use Symfony\Component\Uid\Uuid;

final class WarenNichtBestellbar extends \DomainException implements ProblemDetailsErweiterungInterface
{
    /**
     * @param list<array{wareId: Uuid, grund: Sperrgrund}> $waren
     */
    public function __construct(private readonly array $waren)
    {
        parent::__construct(ProblemType::WarenNichtBestellbar->title());
    }

    /**
     * @return list<array{wareId: Uuid, grund: Sperrgrund}>
     */
    public function getWaren(): array
    {
        return $this->waren;
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::WarenNichtBestellbar;
    }

    public function getProblemErweiterungen(): array
    {
        return [
            'waren' => array_map(
                callback: static fn (array $ware): array => [
                    'wareId' => $ware['wareId']->toRfc4122(),
                    'grund' => $ware['grund']->value,
                ],
                array: $this->waren,
            ),
        ];
    }
}
