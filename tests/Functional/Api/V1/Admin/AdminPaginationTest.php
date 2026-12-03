<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminPaginationTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'limit too large' => ['limit=101', 'limit'];
        yield 'limit zero' => ['limit=0', 'limit'];
        yield 'page zero' => ['page=0', 'page'];
        yield 'page not a number' => ['page=abc', 'page'];
        yield 'page 1001' => ['page=1001', 'page'];
        yield 'page PHP_INT_MAX' => ['page=9223372036854775807', 'page'];
        yield 'page above PHP_INT_MAX' => ['page=99999999999999999999', 'page'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidPaginationReturns422(string $query, string $field): void
    {
        $client = self::createClient();

        $server = $this->bearerHeader($this->adminAccessToken());
        $client->request('GET', '/api/v1/admin/manufacturers?' . $query, server: $server);

        $this->assertValidationProblemForField($client, $field);
    }
}
