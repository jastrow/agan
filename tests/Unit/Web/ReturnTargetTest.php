<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web;

use App\Web\ReturnTarget;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ReturnTargetTest extends TestCase
{
    public function testRefererOfSameOriginIsAccepted(): void
    {
        $request = $this->request('http://localhost/waren/abc?x=1');

        self::assertSame('http://localhost/waren/abc?x=1', ReturnTarget::target($request, 'http://localhost/'));
    }

    public function testRefererWithPortOfSameOriginIsAccepted(): void
    {
        $request = $this->request('http://localhost:8080/?page=2', 'http://localhost:8080');

        self::assertSame('http://localhost:8080/?page=2', ReturnTarget::target($request, 'http://localhost:8080/'));
    }

    public function testForeignOriginLeadsToFallback(): void
    {
        $request = $this->request('https://evil.example/seite');

        self::assertSame('http://localhost/', ReturnTarget::target($request, 'http://localhost/'));
    }

    public function testWithoutRefererLeadsToFallback(): void
    {
        $request = $this->request(null);

        self::assertSame('http://localhost/', ReturnTarget::target($request, 'http://localhost/'));
    }

    public function testHostPrefixAsForeignDomainLeadsToFallback(): void
    {
        $request = $this->request('http://localhost.evil/seite');

        self::assertSame('http://localhost/', ReturnTarget::target($request, 'http://localhost/'));
    }

    private function request(?string $referer, string $host = 'http://localhost'): Request
    {
        $port = parse_url($host, \PHP_URL_PORT);
        $server = ['HTTP_HOST' => parse_url($host, \PHP_URL_HOST) . ($port ? ':' . $port : '')];
        if ($referer !== null) {
            $server['HTTP_REFERER'] = $referer;
        }

        return Request::create($host . '/warenkorb/hinzufuegen/x', 'POST', server: $server);
    }
}
