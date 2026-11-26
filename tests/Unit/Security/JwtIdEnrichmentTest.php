<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\JwtIdEnrichment;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Uid\Uuid;

final class JwtIdEnrichmentTest extends TestCase
{
    public function testAddsJti(): void
    {
        $payload = ['username' => 'x'];

        (new JwtIdEnrichment())->enrich(new InMemoryUser('x', null), $payload);

        self::assertIsString($payload['jti'] ?? null);
        self::assertTrue(Uuid::isValid($payload['jti']));
        self::assertSame('x', $payload['username']);
    }

    public function testJtiDiffersPerCall(): void
    {
        $enrichment = new JwtIdEnrichment();
        $user = new InMemoryUser('x', null);
        $first = [];
        $second = [];

        $enrichment->enrich($user, $first);
        $enrichment->enrich($user, $second);

        self::assertNotSame($first['jti'], $second['jti']);
    }
}
