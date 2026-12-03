<?php

declare(strict_types=1);

namespace App\Tests\Integration\Postman;

use App\Tests\Support\DemoAccessList;
use App\Article\ArticleSorting;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\RouterInterface;

final class PostmanCollectionMatchesRoutesTest extends KernelTestCase
{
    private const string COLLECTION = __DIR__ . '/../../../postman/agan.postman_collection.json';
    private const string ENVIRONMENT = __DIR__ . '/../../../postman/agan-local.postman_environment.json';
    private const string API_PREFIX = '/api/v1';

    public function testEveryApiV1RouteIsInCollection(): void
    {
        $missing = array_values(array_diff($this->routeKeys(), $this->collectionKeys()));

        self::assertSame([], $missing, "In der Collection fehlen:\n" . implode("\n", $missing));
    }

    public function testCollectionContainsOnlyExistingRoutes(): void
    {
        $unknown = array_values(array_diff($this->collectionKeys(), $this->routeKeys()));

        self::assertSame([], $unknown, "Ohne Route in der Collection:\n" . implode("\n", $unknown));
    }

    public function testFoldersMatchTheAreas(): void
    {
        $names = array_map(
            static fn (array $directory): mixed => $directory['name'] ?? null,
            $this->collection()['item'],
        );

        self::assertSame(
            [
                'Auth',
                'Customer',
                'Admin',
                'Katalog',
                'Waren-Pflege',
                'Admin-Customer-Verwaltung',
                'Warenkorb',
                'Bestellung',
            ],
            $names,
        );
    }

    public function testEveryRequestChecksStatusCode(): void
    {
        $withoutStatusCheck = [];
        foreach ($this->requests($this->collection()['item']) as $item) {
            $code = '';
            foreach ($this->asList($item['event'] ?? []) as $event) {
                $event = $this->assoc($event);
                if (($event['listen'] ?? null) === 'test') {
                    $script = $this->assoc($event['script'] ?? []);
                    $code .= implode("\n", array_map(strval(...), $this->asList($script['exec'] ?? [])));
                }
            }
            $checksStatus = str_contains($code, 'pm.response.to.have.status(')
                || str_contains($code, 'pm.expect(pm.response.code)');
            if (!$checksStatus) {
                $withoutStatusCheck[] = $this->requestName($item);
            }
        }

        self::assertSame(
            [],
            $withoutStatusCheck,
            'Requests ohne Status-Prüfung: ' . implode(', ', $withoutStatusCheck),
        );
    }

    public function testCollectionIsPostmanV21(): void
    {
        $collection = $this->collection();
        $info = $this->assoc($collection['info'] ?? null);

        self::assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $info['schema'] ?? null,
        );
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            \is_string($info['_postman_id'] ?? null) ? $info['_postman_id'] : '',
        );
        self::assertNotSame('', $info['name'] ?? '');
        self::assertSame('noauth', $this->assoc($collection['auth'] ?? null)['type'] ?? null);
        self::assertArrayNotHasKey('variable', $collection);
        self::assertNotEmpty($collection['item']);
    }

    public function testEnvironmentContainsDemoValuesAndEmptyTokens(): void
    {
        $env = $this->json(self::ENVIRONMENT);
        self::assertSame('agan local', $env['name'] ?? null);
        self::assertSame('environment', $env['_postman_variable_scope'] ?? null);

        $values = [];
        foreach ($this->asList($env['values'] ?? []) as $entry) {
            $entry = $this->assoc($entry);
            $key = $entry['key'] ?? null;
            self::assertIsString($key);
            $values[$key] = $entry;
        }

        $expected = [
            'baseUrl' => 'http://localhost:8080',
            'customerEmail' => DemoAccessList::CUSTOMER_EMAIL,
            'customerPassword' => DemoAccessList::CUSTOMER_PASSWORD,
            'adminUsername' => DemoAccessList::ADMIN_USERNAME,
            'adminPassword' => DemoAccessList::ADMIN_PASSWORD,
        ];
        foreach ($expected as $key => $value) {
            self::assertArrayHasKey($key, $values);
            self::assertSame($value, $values[$key]['value'] ?? null, $key);
        }
        self::assertSame('secret', $values['customerPassword']['type'] ?? null);
        self::assertSame('secret', $values['adminPassword']['type'] ?? null);

        $blank = [
            'customerToken', 'customerRefreshToken', 'adminToken', 'adminRefreshToken',
            'productTypeId', 'productAttributeId', 'manufacturerId', 'productModelId', 'productVersionId', 'colorId',
            'articleId', 'articleRevision', 'customerId', 'cartId', 'itemId', 'orderId',
            'verifyId', 'verifyPurpose', 'verifyNonce', 'verifyExpires', 'verifyToken', 'verifySignature',
            'resetToken',
        ];
        foreach ($blank as $key) {
            self::assertArrayHasKey($key, $values);
            self::assertSame('', $values[$key]['value'] ?? null, $key);
        }
    }

    public function testQueryKeysAndEnumValuesMatchTheBoundQueryDtos(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $allowedByRoute = [];
        foreach ($router->getRouteCollection() as $route) {
            $path = $route->getPath();
            $controller = $route->getDefault('_controller');
            if (!str_starts_with($path, self::API_PREFIX) || !\is_string($controller)) {
                continue;
            }
            $key = preg_replace('/\{[^}]*\}/', '{}', $path);
            foreach ($route->getMethods() as $method) {
                $allowedByRoute[$method . ' ' . $key] = $this->queryProperties($controller);
            }
        }

        $violations = [];
        foreach ($this->requests($this->collection()['item']) as $item) {
            $request = $this->assoc($item['request'] ?? null);
            $url = $this->assoc($request['url'] ?? null);
            $query = $url['query'] ?? [];
            if ($query === []) {
                continue;
            }
            $raw = \is_string($url['raw'] ?? null) ? $url['raw'] : '';
            $withoutHost = explode('?', str_replace('{{baseUrl}}', '', $raw), 2)[0];
            $path = rtrim((string) preg_replace('/\{\{[^}]*\}\}/', '{}', $withoutHost), '/');
            $method = \is_string($request['method'] ?? null) ? $request['method'] : '';
            $allowed = $allowedByRoute[$method . ' ' . $path] ?? [];
            foreach ($this->asList($query) as $entry) {
                $entry = $this->assoc($entry);
                $name = \is_string($entry['key'] ?? null) ? $entry['key'] : '';
                if (!\in_array($name, $allowed, true)) {
                    $violations[] = \sprintf('%s: unbekannter Query-Key "%s"', $this->requestName($item), $name);
                }
                $value = \is_string($entry['value'] ?? null) ? $entry['value'] : '';
                if ($name === 'sort' && ArticleSorting::tryFrom($value) === null) {
                    $violations[] = \sprintf('%s: ungültiger sort-Wert "%s"', $this->requestName($item), $value);
                }
            }
        }

        self::assertSame([], $violations, implode("\n", $violations));
    }

    /**
     * @return list<string> Properties of all DTOs bound via #[MapQueryString]
     */
    private function queryProperties(string $controller): array
    {
        [$class, $method] = explode('::', $controller) + [1 => '__invoke'];
        if (!class_exists($class) || !method_exists($class, $method)) {
            return [];
        }
        $names = [];
        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($parameter->getAttributes(MapQueryString::class) === [] || !$type instanceof \ReflectionNamedType) {
                continue;
            }
            $dto = $type->getName();
            if (!class_exists($dto)) {
                continue;
            }
            foreach ((new \ReflectionClass($dto))->getProperties() as $property) {
                $names[] = $property->getName();
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function routeKeys(): array
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $keys = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            if (!str_starts_with($path, self::API_PREFIX)) {
                continue;
            }
            $methods = $route->getMethods();
            self::assertNotSame([], $methods, \sprintf('Route %s hat keine Methoden', $name));
            foreach ($methods as $method) {
                $keys[] = $method . ' ' . preg_replace('/\{[^}]*\}/', '{}', $path);
            }
        }
        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * @return list<string>
     */
    private function collectionKeys(): array
    {
        $keys = [];
        foreach ($this->requests($this->collection()['item']) as $item) {
            $request = $this->assoc($item['request'] ?? null);
            $url = $this->assoc($request['url'] ?? null);
            $raw = \is_string($url['raw'] ?? null) ? $url['raw'] : '';
            $raw = str_replace('{{baseUrl}}', '', $raw);
            $raw = explode('?', $raw, 2)[0];
            $raw = (string) preg_replace('/\{\{[^}]*\}\}/', '{}', $raw);
            $raw = rtrim($raw, '/');
            $method = \is_string($request['method'] ?? null) ? $request['method'] : '';
            $keys[] = $method . ' ' . $raw;
        }
        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * @param mixed $items
     *
     * @return list<array<string, mixed>>
     */
    private function requests(mixed $items): array
    {
        $result = [];
        foreach ($this->asList($items) as $item) {
            $item = $this->assoc($item);
            if (isset($item['item'])) {
                array_push($result, ...$this->requests($item['item']));
            } elseif (isset($item['request'])) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function requestName(array $item): string
    {
        return \is_string($item['name'] ?? null) ? $item['name'] : '?';
    }

    /**
     * @return array<string, mixed>
     */
    private function collection(): array
    {
        return $this->json(self::COLLECTION);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $file): array
    {
        self::assertFileExists($file);
        $content = file_get_contents($file);
        self::assertIsString($content);

        return $this->assoc(json_decode($content, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function assoc(mixed $value): array
    {
        self::assertIsArray($value);
        /** @var array<string, mixed> $value */

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function asList(mixed $value): array
    {
        self::assertIsArray($value);

        return array_values($value);
    }
}
