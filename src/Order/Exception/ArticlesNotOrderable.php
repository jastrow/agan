<?php

declare(strict_types=1);

namespace App\Order\Exception;

use App\Api\Problem\ProblemDetailsExtensionInterface;
use App\Api\Problem\ProblemType;
use App\Order\UnavailabilityReason;
use Symfony\Component\Uid\Uuid;

final class ArticlesNotOrderable extends \DomainException implements ProblemDetailsExtensionInterface
{
    /**
     * @param list<array{articleId: Uuid, reason: UnavailabilityReason}> $articles
     */
    public function __construct(private readonly array $articles)
    {
        parent::__construct(ProblemType::ArticlesNotOrderable->title());
    }

    /**
     * @return list<array{articleId: Uuid, reason: UnavailabilityReason}>
     */
    public function getArticles(): array
    {
        return $this->articles;
    }

    public function getProblemType(): ProblemType
    {
        return ProblemType::ArticlesNotOrderable;
    }

    public function getProblemExtensions(): array
    {
        return [
            'articles' => array_map(
                callback: static fn (array $article): array => [
                    'articleId' => $article['articleId']->toRfc4122(),
                    'reason' => $article['reason']->value,
                ],
                array: $this->articles,
            ),
        ];
    }
}
