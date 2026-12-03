<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use App\Article\ArticleReserved;
use App\Article\ArticleSold;
use App\Article\FieldErrors;
use App\Article\Maintenance\ArticleInput;
use App\Article\Maintenance\ArticleMaintenance;
use App\Article\Maintenance\ProductAttributeValueInput;
use App\Article\Maintenance\ReferenceResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Article maintenance must not depend on the API layer so that web and API can share it. */
final class ArticleMaintenanceWithoutApiTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function classes(): iterable
    {
        foreach (
            [
            ArticleMaintenance::class,
            ReferenceResolver::class,
            ArticleInput::class,
            ProductAttributeValueInput::class,
            FieldErrors::class,
            ArticleReserved::class,
            ArticleSold::class,
            ] as $class
        ) {
            yield $class => [$class];
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('classes')]
    public function testSourceDoesNotReferenceAppApi(string $class): void
    {
        $file = (new \ReflectionClass($class))->getFileName();
        self::assertIsString($file);

        self::assertDoesNotMatchRegularExpression('/App\\\\Api\\\\/', (string) file_get_contents($file));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('classes')]
    public function testImplementsNoApiInterfaceAndDoesNotExtendFromApi(string $class): void
    {
        $types = [...class_implements($class), ...class_parents($class)];

        $apiTypes = array_filter($types, static fn (string $type): bool => str_starts_with($type, 'App\\Api\\'));

        self::assertSame([], array_values($apiTypes));
    }
}
