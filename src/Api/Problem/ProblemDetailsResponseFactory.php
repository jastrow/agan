<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/** Builds responses in the format `application/problem+json` (RFC 9457). */
final readonly class ProblemDetailsResponseFactory
{
    private const string CONTENT_TYPE = 'application/problem+json';
    private const string GENERIC_TYPE = 'about:blank';
    /** English template of the RequestPayloadValueResolver for unknown fields (no symfony/translation). */
    private const string EXTRA_ATTRIBUTE_TEMPLATE = 'This attribute was not expected.';
    private const int JSON_FLAGS = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    /** Without argument (unit tests) with its own metadata factory, in the container with the serializer's. */
    public function __construct(
        private ClassMetadataFactoryInterface $classMetadataFactory = new ClassMetadataFactory(new AttributeLoader()),
    ) {
    }

    /**
     * @param array<string, string> $headers    e.g. Retry-After for 429
     * @param array<string, mixed>  $extensions extra fields in the response body
     */
    public function fromProblemType(
        ProblemType $problemType,
        ?string $detail = null,
        array $headers = [],
        array $extensions = [],
    ): JsonResponse {
        return $this->create(
            type: $problemType->value,
            title: $problemType->title(),
            status: $problemType->status(),
            detail: $detail,
            extensions: $extensions,
            headers: $headers,
        );
    }

    /**
     * @param mixed $payload the validated request DTO (`ValidationFailedException::getValue()`); the resolver reports
     *                       unknown fields without a root, their parent path then refers to this object
     */
    public function fromViolations(ConstraintViolationListInterface $violations, mixed $payload = null): JsonResponse
    {
        $fieldErrors = [];
        foreach ($violations as $violation) {
            $isExtraAttribute = $violation->getMessageTemplate() === self::EXTRA_ATTRIBUTE_TEMPLATE;
            $fieldErrors[] = [
                'field' => $isExtraAttribute && $violation->getRoot() === null
                    ? $this->extraAttributePath($violation->getPropertyPath(), $payload)
                    : $this->wireFieldPath($violation),
                'message' => $isExtraAttribute
                    ? 'Dieses Feld ist nicht erlaubt.'
                    : (string) $violation->getMessage(),
            ];
        }

        $problemType = ProblemType::ValidationFailed;

        return $this->create(
            type: $problemType->value,
            title: $problemType->title(),
            status: $problemType->status(),
            extensions: ['violations' => $fieldErrors],
        );
    }

    /**
     * The validator reports PHP property names (`productTypeId`); the response uses the wire names of the DTO
     * (`warentypId`, `#[SerializedName]`), also in nested paths such as `attributeValues[0].value`.
     */
    private function wireFieldPath(ConstraintViolationInterface $violation): string
    {
        return $this->wireFieldPathOf($violation->getPropertyPath(), $violation->getRoot());
    }

    private function wireFieldPathOf(string $path, mixed $root): string
    {
        $current = $root;
        $segments = [];

        foreach (explode('.', $path) as $segment) {
            if (preg_match('/^([^\[]+)((?:\[[^\]]*\])*)$/', $segment, $parts) !== 1) {
                return $path;
            }

            [, $name, $indexes] = $parts;
            $segments[] = $this->wireName($current, $name) . $indexes;
            $current = $this->descend($current, $name, $indexes);
        }

        return implode('.', $segments);
    }

    /** Translates only the parent segments (PHP names); the last one is the key sent by the client and stays literal. */
    private function extraAttributePath(string $path, mixed $payload): string
    {
        $parents = explode('.', $path);
        $key = array_pop($parents);
        if ($parents === []) {
            return $path;
        }

        $translated = $this->wireFieldPathOf(implode('.', $parents), $payload);

        return $translated . '.' . $key;
    }

    private function wireName(mixed $object, string $property): string
    {
        if (!\is_object($object)) {
            return $property;
        }

        $attributes = $this->classMetadataFactory->getMetadataFor($object)->getAttributesMetadata();

        return ($attributes[$property] ?? null)?->getSerializedName() ?? $property;
    }

    private function descend(mixed $object, string $property, string $indexes): ?object
    {
        if (!\is_object($object) || !property_exists($object, $property)) {
            return null;
        }

        $value = new \ReflectionProperty($object, $property)->getValue($object);
        preg_match_all('/\[([^\]]*)\]/', $indexes, $matches);
        foreach ($matches[1] as $index) {
            if (!\is_array($value) || !\array_key_exists($index, $value)) {
                return null;
            }

            $value = $value[$index];
        }

        return \is_object($value) ? $value : null;
    }

    /**
     * Generic HTTP error without a domain type; the title is the status text.
     *
     * @param array<string, string> $headers
     */
    public function fromStatus(int $status, array $headers = []): JsonResponse
    {
        return $this->create(
            type: self::GENERIC_TYPE,
            title: Response::$statusTexts[$status] ?? 'Error',
            status: $status,
            headers: $headers,
        );
    }

    /**
     * @param array<string, mixed>  $extensions
     * @param array<string, string> $headers
     */
    private function create(
        string $type,
        string $title,
        int $status,
        ?string $detail = null,
        array $extensions = [],
        array $headers = [],
    ): JsonResponse {
        $body = ['type' => $type, 'title' => $title, 'status' => $status];
        if ($detail !== null) {
            $body['detail'] = $detail;
        }

        $response = new JsonResponse(
            data: null,
            status: $status,
            headers: [...$headers, 'Content-Type' => self::CONTENT_TYPE],
        );
        // Readable German messages and `/problems/...` without escaping.
        $response->setEncodingOptions($response->getEncodingOptions() | self::JSON_FLAGS);

        return $response->setData([...$body, ...$extensions]);
    }
}
