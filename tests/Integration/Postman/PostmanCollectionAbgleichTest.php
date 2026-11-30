<?php

declare(strict_types=1);

namespace App\Tests\Integration\Postman;

use App\Tests\Support\DemoZugaenge;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class PostmanCollectionAbgleichTest extends KernelTestCase
{
    private const string COLLECTION = __DIR__ . '/../../../postman/agan.postman_collection.json';
    private const string ENVIRONMENT = __DIR__ . '/../../../postman/agan-local.postman_environment.json';
    private const string API_PRAEFIX = '/api/v1';

    public function testJedeApiV1RouteIstInDerCollection(): void
    {
        $fehlend = array_values(array_diff($this->routenSchluessel(), $this->collectionSchluessel()));

        self::assertSame([], $fehlend, "In der Collection fehlen:\n" . implode("\n", $fehlend));
    }

    public function testCollectionEnthaeltNurExistierendeRouten(): void
    {
        $unbekannt = array_values(array_diff($this->collectionSchluessel(), $this->routenSchluessel()));

        self::assertSame([], $unbekannt, "Ohne Route in der Collection:\n" . implode("\n", $unbekannt));
    }

    public function testOrdnerEntsprechenDenBereichen(): void
    {
        $namen = array_map(
            static fn (array $ordner): mixed => $ordner['name'] ?? null,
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
            $namen,
        );
    }

    public function testJederRequestPrueftDenStatusCode(): void
    {
        $ohnePruefung = [];
        foreach ($this->requests($this->collection()['item']) as $item) {
            $code = '';
            foreach ($this->liste($item['event'] ?? []) as $event) {
                $event = $this->assoc($event);
                if (($event['listen'] ?? null) === 'test') {
                    $script = $this->assoc($event['script'] ?? []);
                    $code .= implode("\n", array_map(strval(...), $this->liste($script['exec'] ?? [])));
                }
            }
            $prueftStatus = str_contains($code, 'pm.response.to.have.status(')
                || str_contains($code, 'pm.expect(pm.response.code)');
            if (!$prueftStatus) {
                $ohnePruefung[] = $this->requestName($item);
            }
        }

        self::assertSame([], $ohnePruefung, 'Requests ohne Status-Prüfung: ' . implode(', ', $ohnePruefung));
    }

    public function testCollectionIstPostmanV21(): void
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

    public function testEnvironmentEnthaeltDemoWerteUndLeereTokens(): void
    {
        $env = $this->json(self::ENVIRONMENT);
        self::assertSame('agan local', $env['name'] ?? null);
        self::assertSame('environment', $env['_postman_variable_scope'] ?? null);

        $werte = [];
        foreach ($this->liste($env['values'] ?? []) as $eintrag) {
            $eintrag = $this->assoc($eintrag);
            $key = $eintrag['key'] ?? null;
            self::assertIsString($key);
            $werte[$key] = $eintrag;
        }

        $erwartet = [
            'baseUrl' => 'http://localhost:8080',
            'customerEmail' => DemoZugaenge::CUSTOMER_EMAIL,
            'customerPassword' => DemoZugaenge::CUSTOMER_PASSWORD,
            'adminUsername' => DemoZugaenge::ADMIN_USERNAME,
            'adminPassword' => DemoZugaenge::ADMIN_PASSWORD,
        ];
        foreach ($erwartet as $key => $wert) {
            self::assertArrayHasKey($key, $werte);
            self::assertSame($wert, $werte[$key]['value'] ?? null, $key);
        }
        self::assertSame('secret', $werte['customerPassword']['type'] ?? null);
        self::assertSame('secret', $werte['adminPassword']['type'] ?? null);

        $leer = [
            'customerToken', 'customerRefreshToken', 'adminToken', 'adminRefreshToken',
            'warentypId', 'eigenschaftId', 'herstellerId', 'modellId', 'versionId', 'farbeId',
            'wareId', 'wareRevision', 'customerId', 'warenkorbId', 'positionId', 'bestellungId',
            'verifyId', 'verifyPurpose', 'verifyNonce', 'verifyExpires', 'verifyToken', 'verifySignature',
            'resetToken',
        ];
        foreach ($leer as $key) {
            self::assertArrayHasKey($key, $werte);
            self::assertSame('', $werte[$key]['value'] ?? null, $key);
        }
    }

    /**
     * @return list<string>
     */
    private function routenSchluessel(): array
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $schluessel = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $pfad = $route->getPath();
            if (!str_starts_with($pfad, self::API_PRAEFIX)) {
                continue;
            }
            $methoden = $route->getMethods();
            self::assertNotSame([], $methoden, \sprintf('Route %s hat keine Methoden', $name));
            foreach ($methoden as $methode) {
                $schluessel[] = $methode . ' ' . preg_replace('/\{[^}]*\}/', '{}', $pfad);
            }
        }
        sort($schluessel);

        return array_values(array_unique($schluessel));
    }

    /**
     * @return list<string>
     */
    private function collectionSchluessel(): array
    {
        $schluessel = [];
        foreach ($this->requests($this->collection()['item']) as $item) {
            $request = $this->assoc($item['request'] ?? null);
            $url = $this->assoc($request['url'] ?? null);
            $raw = \is_string($url['raw'] ?? null) ? $url['raw'] : '';
            $raw = str_replace('{{baseUrl}}', '', $raw);
            $raw = explode('?', $raw, 2)[0];
            $raw = (string) preg_replace('/\{\{[^}]*\}\}/', '{}', $raw);
            $raw = rtrim($raw, '/');
            $methode = \is_string($request['method'] ?? null) ? $request['method'] : '';
            $schluessel[] = $methode . ' ' . $raw;
        }
        sort($schluessel);

        return array_values(array_unique($schluessel));
    }

    /**
     * @param mixed $items
     *
     * @return list<array<string, mixed>>
     */
    private function requests(mixed $items): array
    {
        $ergebnis = [];
        foreach ($this->liste($items) as $item) {
            $item = $this->assoc($item);
            if (isset($item['item'])) {
                array_push($ergebnis, ...$this->requests($item['item']));
            } elseif (isset($item['request'])) {
                $ergebnis[] = $item;
            }
        }

        return $ergebnis;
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
    private function json(string $datei): array
    {
        self::assertFileExists($datei);
        $inhalt = file_get_contents($datei);
        self::assertIsString($inhalt);

        return $this->assoc(json_decode($inhalt, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function assoc(mixed $wert): array
    {
        self::assertIsArray($wert);
        /** @var array<string, mixed> $wert */

        return $wert;
    }

    /**
     * @return list<mixed>
     */
    private function liste(mixed $wert): array
    {
        self::assertIsArray($wert);

        return array_values($wert);
    }
}
