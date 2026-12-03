<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Api\Problem\ProblemType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ApiAccessTest extends WebTestCase
{
    private const string PROBLEM_SCHEMA_REF = '#/components/schemas/ProblemDetails';
    private const string VALIDATION_PROBLEM_SCHEMA_REF = '#/components/schemas/ValidationProblemDetails';

    /**
     * All customer routes (design E1-F2, section routes): [method, path, bearer required].
     *
     * @var list<array{string, string, bool}>
     */
    private const array CUSTOMER_OPERATIONS = [
        ['post', '/api/v1/customers', false],
        ['post', '/api/v1/customers/verify-email', false],
        ['post', '/api/v1/customers/verify-email/resend', false],
        ['post', '/api/v1/auth/login', false],
        ['post', '/api/v1/auth/token/refresh', false],
        ['post', '/api/v1/auth/logout', true],
        ['post', '/api/v1/auth/password-reset', false],
        ['post', '/api/v1/auth/password-reset/confirm', false],
        ['get', '/api/v1/me', true],
        ['patch', '/api/v1/me', true],
        ['put', '/api/v1/me/password', true],
        ['delete', '/api/v1/me', true],
    ];

    /**
     * @var list<array{string, string, bool, list<string>}>
     */
    private const array ADMIN_OPERATIONS = [
        ['post', '/api/v1/admin/login', false, ['200', '401', '429']],
        ['post', '/api/v1/admin/token/refresh', false, ['200', '401']],
        ['post', '/api/v1/admin/logout', true, ['204', '401', '422']],
        ['get', '/api/v1/admin/me', true, ['200', '401']],
        ['get', '/api/v1/admin/manufacturers', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/manufacturers/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/manufacturers', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/manufacturers/{id}', true, ['200', '401', '404', '422']],
        ['delete', '/api/v1/admin/manufacturers/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/product-types', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/product-types/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/product-types', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/product-types/{id}', true, ['200', '401', '404', '422']],
        ['delete', '/api/v1/admin/product-types/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/colors', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/colors/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/colors', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/colors/{id}', true, ['200', '401', '404', '422']],
        ['delete', '/api/v1/admin/colors/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/product-models', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/product-models/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/product-models', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/product-models/{id}', true, ['200', '401', '404', '422']],
        ['delete', '/api/v1/admin/product-models/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/product-versions', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/product-versions/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/product-versions', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/product-versions/{id}', true, ['200', '401', '404', '422']],
        ['delete', '/api/v1/admin/product-versions/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/product-attributes', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/product-attributes/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/product-attributes', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/product-attributes/{id}', true, ['200', '401', '404', '409', '422']],
        ['delete', '/api/v1/admin/product-attributes/{id}', true, ['204', '401', '404']],
        ['get', '/api/v1/admin/articles', true, ['200', '401', '422']],
        ['get', '/api/v1/admin/articles/{id}', true, ['200', '401', '404']],
        ['post', '/api/v1/admin/articles', true, ['201', '401', '422']],
        ['put', '/api/v1/admin/articles/{id}', true, ['200', '401', '404', '409', '422']],
        ['delete', '/api/v1/admin/articles/{id}', true, ['204', '401', '404', '409']],
    ];

    /**
     * @var list<array{string, string, list<string>}>
     */
    private const array CATALOG_OPERATIONS = [
        ['get', '/api/v1/articles', ['200', '422']],
        ['get', '/api/v1/articles/{id}', ['200', '404']],
        ['get', '/api/v1/product-types', ['200', '422']],
        ['get', '/api/v1/product-types/{id}', ['200', '404']],
        ['get', '/api/v1/manufacturers', ['200', '422']],
        ['get', '/api/v1/manufacturers/{id}', ['200', '404']],
        ['get', '/api/v1/product-models', ['200', '422']],
        ['get', '/api/v1/product-models/{id}', ['200', '404']],
        ['get', '/api/v1/product-versions', ['200', '422']],
        ['get', '/api/v1/product-versions/{id}', ['200', '404']],
        ['get', '/api/v1/colors', ['200', '422']],
        ['get', '/api/v1/colors/{id}', ['200', '404']],
    ];

    /**
     * @var list<array{string, string, list<string>}>
     */
    private const array CART_OPERATIONS = [
        ['get', '/api/v1/me/carts', ['200', '401']],
        ['post', '/api/v1/me/carts', ['200', '201', '401']],
        ['get', '/api/v1/me/carts/{id}', ['200', '401', '404']],
        ['delete', '/api/v1/me/carts/{id}', ['204', '401', '404']],
        ['post', '/api/v1/me/carts/{id}/items', ['200', '201', '401', '404', '409', '422']],
        ['delete', '/api/v1/me/carts/{id}/items/{itemId}', ['204', '401', '404']],
    ];

    /**
     * @var list<array{string, string, list<string>}>
     */
    private const array ORDER_OPERATIONS = [
        ['post', '/api/v1/me/orders', ['201', '401', '409', '429']],
        ['post', '/api/v1/me/orders/{id}/complete', ['200', '401', '404', '409', '429']],
        ['delete', '/api/v1/me/orders/{id}', ['204', '401', '404', '409']],
    ];

    private const string ARTICLES_NOT_ORDERABLE_SCHEMA_REF = '#/components/schemas/ArticlesNotOrderableProblemDetails';

    private const array CATALOG_FILTERS = [
        '/api/v1/articles' => ['productType', 'manufacturer', 'productModel', 'productVersion', 'sort'],
        '/api/v1/product-models' => ['manufacturer', 'productType'],
        '/api/v1/product-versions' => ['productModel'],
    ];

    private const array INTERNAL_FIELDS = [
        'kaeufer',
        'orderId',
        'reservedUntil',
        'reservedByOrderId',
        'soldAt',
        'revision',
        'updatedAt',
        'deletedAt',
    ];

    public function testApiDocIsPublicAndReturnsOpenApi(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/doc.json');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $spec = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);
        self::assertArrayHasKey('openapi', $spec);
        self::assertArrayHasKey('/api/v1/health', $spec['paths']);
        self::assertArrayNotHasKey('/api/doc.json', $spec['paths']);
        self::assertArrayNotHasKey('/api/doc', $spec['paths']);
    }

    public function testSwaggerUiIsPublicAndReturnsHtml(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/doc');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertStringContainsString('text/html', (string) $client->getResponse()->headers->get('Content-Type'));
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('swagger-ui', $html);
        // Assets locally via AssetMapper, no loading from foreign hosts
        self::assertStringContainsString('/assets/bundles/nelmioapidoc/', $html);
        self::assertStringNotContainsString('cdn.jsdelivr.net', $html);
    }

    public function testOpenApiDocumentsAllCustomerRoutesAndProblemSchemas(): void
    {
        $spec = $this->fetchOpenApiSpec();

        $bearerScheme = $spec['components']['securitySchemes']['Bearer'] ?? [];
        self::assertSame(
            ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
            $this->sortedByKeys($bearerScheme, ['type', 'scheme', 'bearerFormat']),
        );

        foreach (self::CUSTOMER_OPERATIONS as [$method, $path, $requiresBearer]) {
            $operation = $spec['paths'][$path][$method] ?? null;
            self::assertIsArray($operation, sprintf('Operation %s %s fehlt in OpenAPI.', strtoupper($method), $path));

            $security = $operation['security'] ?? $spec['security'] ?? [];
            self::assertIsArray($security);
            $bearerRequired = in_array(['Bearer' => []], $security, true);
            self::assertSame(
                $requiresBearer,
                $bearerRequired,
                sprintf('%s %s: Bearer-Anforderung falsch dokumentiert.', strtoupper($method), $path),
            );
        }

        $schemas = $spec['components']['schemas'] ?? [];
        self::assertIsArray($schemas);
        self::assertArrayHasKey('ProblemDetails', $schemas);
        self::assertArrayHasKey('ValidationProblemDetails', $schemas);

        $problemSchemaJson = json_encode($schemas['ProblemDetails'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach (['type', 'title', 'status'] as $member) {
            self::assertStringContainsString('"' . $member . '"', $problemSchemaJson, 'ProblemDetails ohne ' . $member);
        }
        foreach (ProblemType::cases() as $problemType) {
            self::assertStringContainsString(
                $problemType->value,
                $problemSchemaJson,
                'type-Wert nicht in ProblemDetails dokumentiert: ' . $problemType->value,
            );
        }

        $validationSchemaJson = json_encode(
            $schemas['ValidationProblemDetails'],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
        foreach (['violations', 'field', 'message'] as $member) {
            self::assertStringContainsString(
                '"' . $member . '"',
                $validationSchemaJson,
                'ValidationProblemDetails ohne ' . $member,
            );
        }
    }

    public function testOpenApiErrorResponsesOfCustomerRoutesReferenceProblemSchemas(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::CUSTOMER_OPERATIONS as [$method, $path]) {
            $responses = $spec['paths'][$path][$method]['responses'] ?? null;
            self::assertIsArray($responses, sprintf('%s %s ohne responses.', strtoupper($method), $path));

            foreach ($responses as $statusCode => $response) {
                if ((int) $statusCode < 400) {
                    continue;
                }

                $operationName = sprintf('%s %s → %s', strtoupper($method), $path, $statusCode);
                self::assertIsArray($response);
                $schemaRef = $response['content']['application/problem+json']['schema']['$ref'] ?? null;
                self::assertSame(
                    (int) $statusCode === Response::HTTP_UNPROCESSABLE_ENTITY
                        ? self::VALIDATION_PROBLEM_SCHEMA_REF
                        : self::PROBLEM_SCHEMA_REF,
                    $schemaRef,
                    $operationName . ': kein application/problem+json mit Problem-Schema.',
                );
            }
        }
    }

    public function testOpenApiDocumentsAdminRoutes(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::ADMIN_OPERATIONS as [$method, $path, $requiresBearer, $statusCodes]) {
            $name = sprintf('%s %s', strtoupper($method), $path);
            $operation = $spec['paths'][$path][$method] ?? null;
            self::assertIsArray($operation, $name . ' fehlt in OpenAPI.');
            self::assertSame(['Admin'], $operation['tags'] ?? null, $name . ': Tag Admin erwartet.');

            $security = $operation['security'] ?? $spec['security'] ?? [];
            self::assertIsArray($security);
            self::assertSame(
                $requiresBearer,
                in_array(['Bearer' => []], $security, true),
                $name . ': Bearer-Anforderung falsch dokumentiert.',
            );

            $responses = $operation['responses'] ?? [];
            self::assertIsArray($responses);
            foreach ($statusCodes as $statusCode) {
                self::assertArrayHasKey($statusCode, $responses, $name . ' ohne Antwort ' . $statusCode);
            }
            foreach ($responses as $statusCode => $response) {
                if ((int) $statusCode < 400) {
                    continue;
                }
                self::assertIsArray($response);
                self::assertSame(
                    (int) $statusCode === Response::HTTP_UNPROCESSABLE_ENTITY
                        ? self::VALIDATION_PROBLEM_SCHEMA_REF
                        : self::PROBLEM_SCHEMA_REF,
                    $response['content']['application/problem+json']['schema']['$ref'] ?? null,
                    sprintf('%s → %s: kein Problem-Schema.', $name, $statusCode),
                );
            }
        }

        $tags = array_column($spec['tags'] ?? [], 'name');
        self::assertContains('Admin', $tags, 'Tag Admin ohne Beschreibung in documentation.tags.');
    }

    public function testAdminWriteOperationsDocumentRequestBody(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::ADMIN_OPERATIONS as [$method, $path]) {
            if (!in_array($method, ['post', 'put'], true) || !$this->isCatalogPath($path)) {
                continue;
            }
            $name = sprintf('%s %s', strtoupper($method), $path);
            $requestBody = $spec['paths'][$path][$method]['requestBody'] ?? [];
            $schemaRef = $requestBody['content']['application/json']['schema']['$ref'] ?? null;
            self::assertIsString($schemaRef, $name . ': Request-Body ohne Schema-Ref.');
            $schemaName = substr($schemaRef, strlen('#/components/schemas/'));
            self::assertArrayHasKey($schemaName, $spec['components']['schemas'], $name . ': Schema fehlt.');

            $description = mb_strtolower((string) ($requestBody['description'] ?? ''));
            self::assertStringContainsString('unbekannte felder', $description, $name . ': Hinweis fehlt.');
            self::assertStringContainsString('422', $description, $name . ': Hinweis auf 422 fehlt.');
        }
    }

    public function testAdminListOperationsDocumentPaginationAndItems(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::ADMIN_OPERATIONS as [$method, $path]) {
            if ('get' !== $method || !$this->isCatalogPath($path) || str_contains($path, '{id}')) {
                continue;
            }
            $name = 'GET ' . $path;
            $schema = $spec['paths'][$path]['get']['responses']['200']['content']['application/json']['schema']
                ?? null;
            self::assertIsArray($schema, $name . ': 200 ohne Schema.');
            $properties = $schema['properties'] ?? [];
            foreach (['items', 'page', 'limit', 'total'] as $field) {
                self::assertArrayHasKey($field, $properties, $name . ': Listenantwort ohne ' . $field);
            }
            self::assertSame('array', $properties['items']['type'] ?? null, $name . ': items kein Array.');
            self::assertNotEmpty($properties['items']['items'] ?? null, $name . ': items ohne Elementschema.');
        }
    }

    public function testOpenApiDocumentsCatalogRoutes(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::CATALOG_OPERATIONS as [$method, $path, $statusCodes]) {
            $name = sprintf('%s %s', strtoupper($method), $path);
            $operation = $spec['paths'][$path][$method] ?? null;
            self::assertIsArray($operation, $name . ' fehlt in OpenAPI.');
            self::assertSame(['Katalog'], $operation['tags'] ?? null, $name . ': Tag Katalog erwartet.');

            $security = $operation['security'] ?? $spec['security'] ?? [];
            self::assertIsArray($security);
            self::assertNotContains(['Bearer' => []], $security, $name . ': darf keine Bearer-Pflicht haben.');

            $responses = $operation['responses'] ?? [];
            self::assertIsArray($responses);
            self::assertSame($statusCodes, array_map('strval', array_keys($responses)), $name . ': Statuscodes.');
            self::assertArrayNotHasKey('401', $responses, $name . ': kein 401 erwartet.');
            foreach ($statusCodes as $statusCode) {
                if ((int) $statusCode < 400) {
                    continue;
                }
                $response = $responses[$statusCode];
                self::assertIsArray($response);
                self::assertSame(
                    (int) $statusCode === Response::HTTP_UNPROCESSABLE_ENTITY
                        ? self::VALIDATION_PROBLEM_SCHEMA_REF
                        : self::PROBLEM_SCHEMA_REF,
                    $response['content']['application/problem+json']['schema']['$ref'] ?? null,
                    sprintf('%s → %s: kein Problem-Schema.', $name, $statusCode),
                );
            }
        }

        self::assertContains('Katalog', array_column($spec['tags'] ?? [], 'name'), 'Tag Katalog ohne Beschreibung.');
    }

    public function testOpenApiDocumentsOrderRoutes(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::ORDER_OPERATIONS as [$method, $path, $statusCodes]) {
            $name = sprintf('%s %s', strtoupper($method), $path);
            $operation = $spec['paths'][$path][$method] ?? null;
            self::assertIsArray($operation, $name . ' fehlt in OpenAPI.');
            self::assertSame(['Bestellung'], $operation['tags'] ?? null, $name . ': Tag Bestellung erwartet.');

            $security = $operation['security'] ?? $spec['security'] ?? [];
            self::assertIsArray($security);
            self::assertContains(['Bearer' => []], $security, $name . ': Bearer-Pflicht fehlt.');

            $responses = $operation['responses'] ?? [];
            self::assertIsArray($responses);
            $codes = array_map('strval', array_keys($responses));
            sort($codes);
            self::assertSame($statusCodes, $codes, $name . ': Statuscodes.');
            foreach ($statusCodes as $statusCode) {
                if ((int) $statusCode < 400) {
                    continue;
                }
                $response = $responses[$statusCode];
                self::assertIsArray($response);
                $expected = $statusCode === '409' && $method === 'post'
                    ? self::ARTICLES_NOT_ORDERABLE_SCHEMA_REF
                    : self::PROBLEM_SCHEMA_REF;
                self::assertSame(
                    $expected,
                    $response['content']['application/problem+json']['schema']['$ref'] ?? null,
                    sprintf('%s → %s: Problem-Schema.', $name, $statusCode),
                );
            }
        }

        $schemas = $spec['components']['schemas'] ?? [];
        self::assertIsArray($schemas);
        self::assertArrayHasKey('ArticlesNotOrderableProblemDetails', $schemas);
        $schemaJson = json_encode($schemas['ArticlesNotOrderableProblemDetails'], JSON_THROW_ON_ERROR);
        foreach (['articles', 'articleId', 'reason', 'reserved'] as $member) {
            self::assertStringContainsString($member, $schemaJson);
        }
        $order = $schemas['OrderResponse'] ?? null;
        self::assertIsArray($order);
        self::assertContains('completedAt', $order['required'] ?? []);
    }

    public function testOpenApiDocumentsCartRoutes(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::CART_OPERATIONS as [$method, $path, $statusCodes]) {
            $name = sprintf('%s %s', strtoupper($method), $path);
            $operation = $spec['paths'][$path][$method] ?? null;
            self::assertIsArray($operation, $name . ' fehlt in OpenAPI.');
            self::assertSame(['Warenkorb'], $operation['tags'] ?? null, $name . ': Tag Warenkorb erwartet.');

            $security = $operation['security'] ?? $spec['security'] ?? [];
            self::assertIsArray($security);
            self::assertContains(['Bearer' => []], $security, $name . ': Bearer-Pflicht fehlt.');

            $responses = $operation['responses'] ?? [];
            self::assertIsArray($responses);
            $codes = array_map('strval', array_keys($responses));
            sort($codes);
            self::assertSame($statusCodes, $codes, $name . ': Statuscodes.');
            foreach ($statusCodes as $statusCode) {
                if ((int) $statusCode < 400) {
                    continue;
                }
                $response = $responses[$statusCode];
                self::assertIsArray($response);
                self::assertSame(
                    (int) $statusCode === Response::HTTP_UNPROCESSABLE_ENTITY
                        ? self::VALIDATION_PROBLEM_SCHEMA_REF
                        : self::PROBLEM_SCHEMA_REF,
                    $response['content']['application/problem+json']['schema']['$ref'] ?? null,
                    sprintf('%s → %s: kein Problem-Schema.', $name, $statusCode),
                );
            }
        }
    }

    public function testCatalogListOperationsDocumentPaginationFilterAndItems(): void
    {
        $spec = $this->fetchOpenApiSpec();

        foreach (self::CATALOG_OPERATIONS as [, $path]) {
            if (str_contains($path, '{id}')) {
                continue;
            }
            $name = 'GET ' . $path;
            $operation = $spec['paths'][$path]['get'];
            $schema = $operation['responses']['200']['content']['application/json']['schema'] ?? null;
            self::assertIsArray($schema, $name . ': 200 ohne Schema.');
            $properties = $schema['properties'] ?? [];
            foreach (['items', 'page', 'limit', 'total'] as $field) {
                self::assertArrayHasKey($field, $properties, $name . ': Listenantwort ohne ' . $field);
            }
            self::assertSame('array', $properties['items']['type'] ?? null, $name . ': items kein Array.');
            self::assertNotEmpty($properties['items']['items'] ?? null, $name . ': items ohne Elementschema.');

            $parameters = [];
            foreach ($operation['parameters'] ?? [] as $parameter) {
                $parameters[$parameter['name']] = $parameter;
            }
            foreach (['page', 'limit', ...(self::CATALOG_FILTERS[$path] ?? [])] as $parameterName) {
                self::assertArrayHasKey($parameterName, $parameters, $name . ': Parameter ' . $parameterName);
                self::assertSame('query', $parameters[$parameterName]['in'] ?? null);
            }
            foreach (array_diff(self::CATALOG_FILTERS[$path] ?? [], ['sort']) as $uuidParameter) {
                self::assertSame(
                    'uuid',
                    $parameters[$uuidParameter]['schema']['format'] ?? null,
                    $name . ': ' . $uuidParameter,
                );
            }
            if ('/api/v1/articles' === $path) {
                self::assertEqualsCanonicalizing(
                    ['listed_at_desc', 'price_asc', 'price_desc'],
                    $parameters['sort']['schema']['enum'] ?? null,
                );
            }
        }
    }

    public function testCatalogSchemasExcludeInternalFields(): void
    {
        $spec = $this->fetchOpenApiSpec();
        $schemas = $spec['components']['schemas'];

        $refs = [];
        foreach (self::CATALOG_OPERATIONS as [$method, $path]) {
            $json = json_encode(
                $spec['paths'][$path][$method]['responses']['200'],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            );
            preg_match_all('#\#/components/schemas/([A-Za-z0-9_.-]+)#', $json, $matches);
            array_push($refs, ...$matches[1]);
        }
        $queue = array_values(array_unique($refs));
        self::assertNotEmpty($queue);

        $seen = [];
        while ([] !== $queue) {
            $schemaName = array_pop($queue);
            if (isset($seen[$schemaName])) {
                continue;
            }
            $seen[$schemaName] = true;
            self::assertArrayHasKey($schemaName, $schemas);
            $json = json_encode($schemas[$schemaName], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            foreach (array_keys($schemas[$schemaName]['properties'] ?? []) as $property) {
                self::assertNotContains($property, self::INTERNAL_FIELDS, $schemaName . ': internes Feld ' . $property);
            }
            preg_match_all('#\#/components/schemas/([A-Za-z0-9_.-]+)#', $json, $matches);
            array_push($queue, ...$matches[1]);
        }
        self::assertArrayHasKey('CatalogArticleResponse', $seen);
    }

    private function isCatalogPath(string $path): bool
    {
        $pattern = '#^/api/v1/admin/'
            . '(manufacturers|product-types|colors|product-models|product-versions|product-attributes|articles)#';

        return 1 === preg_match($pattern, $path);
    }

    public function testUpdateProfileRequestSchemaDocumentsAllFieldsAsOptional(): void
    {
        $schema = $this->schema($this->fetchOpenApiSpec(), 'UpdateProfileRequest');

        $properties = $schema['properties'] ?? null;
        self::assertIsArray($properties);
        foreach (['email', 'salutation', 'firstName', 'lastName', 'birthday', 'currentPassword'] as $field) {
            self::assertArrayHasKey($field, $properties, 'UpdateProfileRequest ohne Property ' . $field);
        }
        self::assertSame(
            [],
            $schema['required'] ?? [],
            'PATCH /api/v1/me: alle Felder optional, required muss fehlen oder leer sein.',
        );
    }

    public function testProfileResponseSchemaDocumentsPendingEmailAsRequiredAndNullable(): void
    {
        $schema = $this->schema($this->fetchOpenApiSpec(), 'ProfileResponse');

        $required = $schema['required'] ?? [];
        self::assertIsArray($required);
        self::assertContains('pendingEmail', $required, 'pendingEmail ist immer in der Antwort enthalten.');

        $pendingEmail = $schema['properties']['pendingEmail'] ?? null;
        self::assertIsArray($pendingEmail, 'ProfileResponse ohne Property pendingEmail');
        self::assertTrue($pendingEmail['nullable'] ?? false, 'pendingEmail muss nullable sein.');
    }

    public function testVerifyEmailBadRequestDocumentsEmailAlreadyTakenProblem(): void
    {
        $spec = $this->fetchOpenApiSpec();

        $description = $spec['paths']['/api/v1/customers/verify-email']['post']['responses']['400']['description']
            ?? null;
        self::assertIsString($description, 'POST /api/v1/customers/verify-email ohne 400-Beschreibung.');
        self::assertStringContainsString(ProblemType::EmailAlreadyTaken->value, $description);
    }

    public function testApiDoesNotStartSession(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/health');

        self::assertResponseNotHasCookie('PHPSESSID');
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchOpenApiSpec(): array
    {
        $client = self::createClient();
        $client->request('GET', '/api/doc.json');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $spec = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);

        /** @var array<string, mixed> $spec */
        return $spec;
    }

    /**
     * @param array<string, mixed> $spec
     *
     * @return array<string, mixed>
     */
    private function schema(array $spec, string $schemaName): array
    {
        $schema = $spec['components']['schemas'][$schemaName] ?? null;
        self::assertIsArray($schema, 'Schema fehlt in OpenAPI: ' . $schemaName);

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    /**
     * @param list<string> $keyOrder
     *
     * @return array<string, mixed>
     */
    private function sortedByKeys(mixed $values, array $keyOrder): array
    {
        self::assertIsArray($values);
        $sorted = [];
        foreach ($keyOrder as $key) {
            if (array_key_exists($key, $values)) {
                $sorted[$key] = $values[$key];
            }
        }

        return $sorted + $values;
    }
}
