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
    public static function ungueltigeAbfragen(): iterable
    {
        yield 'limit zu gross' => ['limit=101', 'limit'];
        yield 'limit null' => ['limit=0', 'limit'];
        yield 'page null' => ['page=0', 'page'];
        yield 'page keine Zahl' => ['page=abc', 'page'];
        yield 'page 1001' => ['page=1001', 'page'];
        yield 'page PHP_INT_MAX' => ['page=9223372036854775807', 'page'];
        yield 'page ueber PHP_INT_MAX' => ['page=99999999999999999999', 'page'];
    }

    #[DataProvider('ungueltigeAbfragen')]
    public function testUngueltigePaginationLiefert422(string $query, string $feld): void
    {
        $client = self::createClient();

        $server = $this->bearerHeader($this->adminAccessToken());
        $client->request('GET', '/api/v1/admin/hersteller?' . $query, server: $server);

        $this->assertValidationProblemForField($client, $feld);
    }
}
