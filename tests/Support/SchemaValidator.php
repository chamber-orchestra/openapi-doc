<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Support;

/**
 * Minimal OpenAPI 3.0.1 schema-object validator (type, nullable, enum, oneOf, anyOf, allOf,
 * properties, required, items, $ref into components.schemas). Test-only witness, not a full validator.
 */
final class SchemaValidator
{
    /** @param array<string, array<string, mixed>> $schemas components.schemas */
    public function __construct(private readonly array $schemas)
    {
    }

    /** @param array<string, mixed> $schema */
    public function isValid(mixed $value, array $schema): bool
    {
        if (isset($schema['$ref'])) {
            return $this->isValid($value, $this->schemas[basename($schema['$ref'])]);
        }
        foreach (['allOf'] as $key) {
            foreach ($schema[$key] ?? [] as $sub) {
                if (!$this->isValid($value, $sub)) {
                    return false;
                }
            }
        }
        if (isset($schema['anyOf']) && [] === array_filter($schema['anyOf'], fn ($s) => $this->isValid($value, $s))) {
            return false;
        }
        if (isset($schema['oneOf']) && 1 !== count(array_filter($schema['oneOf'], fn ($s) => $this->isValid($value, $s)))) {
            return false;
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return false;
        }
        // properties/required only make sense on an object: a schema carrying them without `type` is not a free pass.
        if (!isset($schema['type']) && (isset($schema['properties']) || isset($schema['required']))) {
            throw new \LogicException('Object schema (properties/required) without `type: object`.');
        }
        if (null === $value) {
            return ($schema['nullable'] ?? false) === true && isset($schema['type'])
                || (isset($schema['enum']) && in_array(null, $schema['enum'], true))
                || (!isset($schema['type']) && (isset($schema['oneOf']) || isset($schema['anyOf']) || isset($schema['allOf'])));
        }
        if (!isset($schema['type'])) {
            return true;
        }

        return match ($schema['type']) {
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'string' => is_string($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && array_is_list($value)
                && [] === array_filter($value, fn ($v) => !$this->isValid($v, $schema['items'] ?? [])),
            'object' => $this->isObject($value, $schema),
            default => false,
        };
    }

    private function isObject(mixed $value, array $schema): bool
    {
        if (!is_array($value) || ([] !== $value && array_is_list($value))) {
            return false;
        }
        foreach ($schema['required'] ?? [] as $name) {
            if (!array_key_exists($name, $value)) {
                return false;
            }
        }
        foreach ($schema['properties'] ?? [] as $name => $sub) {
            if (array_key_exists($name, $value) && !$this->isValid($value[$name], $sub)) {
                return false;
            }
        }

        return true;
    }
}
