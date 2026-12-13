<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Model;

/**
 * Class Property
 * @example
 *       id:
 *          type: integer
 * @package ChamberOrchestra\OpenApiDocBundle\Model
 */
class Property
{
    public ?string $name = null;
    public ?string $type = null;
    public ?string $format = null;
    public array $properties = [];
    /** Whether this property is required in its parent component's required[] list. */
    public ?bool $required = null;
    /** Required sub-property names for inline object schemas (type: object). Set by RepeatedTypeHandler. */
    public array $requiredProperties = [];
    public ?Component $ref = null;
    public ?Property $items = null;
    public array $enum = [];
    /** @var list<Property> Alternatives of a union type, rendered as oneOf (OpenAPI 3.0.1 has no type arrays). */
    public array $oneOf = [];
    /** @var list<Property> Alternatives that may overlap (enum|string, objects): anyOf, never oneOf. */
    public array $anyOf = [];
    /** True when the serialized value can be null (null member of a union, ?T, nullable named type). */
    public bool $nullable = false;
    public array $attributes = [];

    public static function factory(string $name, ?string $type = null, ?string $format = null): self
    {
        $property = new self();
        $property->name = $name;
        $property->type = $type;
        $property->format = $format;

        return $property;
    }
}
