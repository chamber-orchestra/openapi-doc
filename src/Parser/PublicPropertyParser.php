<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Utils\TypeConverter;

/**
 * Shared logic for building a Property from a PHP type name.
 * Used by both ViewParser and ObjectParser to avoid duplication.
 */
class PublicPropertyParser
{
    public function __construct(
        private TypeConverter $typeConverter,
        private DescriberInterface $describer,
    ) {
    }

    /**
     * Build a Property from a reflected type. Unions become oneOf (3.0.1-valid) with
     * nullable set when null is a member; non-union types delegate to {@see build()}.
     */
    public function buildFromType(string $name, ?\ReflectionType $type, Component $parent): Property
    {
        if ($type instanceof \ReflectionUnionType) {
            $members = [];
            $nullable = false;
            foreach ($type->getTypes() as $member) {
                if (!$member instanceof \ReflectionNamedType) {
                    return Property::factory($name, 'string'); // DNF intersection member: not expressible
                }
                if ('null' === $member->getName()) {
                    $nullable = true;
                    continue;
                }
                $members[$member->getName()] = $this->build($name, $member->getName(), $parent);
            }
            // integer is a subset of number: keep oneOf alternatives mutually exclusive
            if (isset($members['float'])) {
                unset($members['int']);
            }
            $members = array_values($members);

            if (1 === count($members)) {
                $members[0]->nullable = $nullable;

                return $members[0];
            }

            $property = Property::factory($name);
            $property->oneOf = $members;
            $property->nullable = $nullable;

            return $property;
        }

        return $this->build($name, $type instanceof \ReflectionNamedType ? $type->getName() : null, $parent);
    }

    /**
     * Build a Property from a resolved PHP type name.
     *
     * Resolution order:
     *   1. No type → type: string (fallback)
     *   2. Primitive (int, bool, …) → mapped OpenAPI scalar
     *   3. BackedEnum / Uuid / DateTime → typed property with enum/format
     *   4. Other class → ComponentDescriber → $ref
     *   5. Unresolvable class → type: string (fallback)
     */
    public function build(string $name, ?string $typeName, Component $parent): Property
    {
        if (null === $typeName) {
            return Property::factory($name, 'string');
        }

        if ($openApiType = $this->typeConverter->toOpenApiType($typeName)) {
            return Property::factory($name, $openApiType);
        }

        if ($openApiProperty = $this->typeConverter->toOpenApiProperty($typeName)) {
            $property = Property::factory($name, $openApiProperty['type']);
            $property->format = $openApiProperty['format'] ?? null;
            $property->enum   = $openApiProperty['enum'] ?? [];

            return $property;
        }

        try {
            $child         = $this->describer->describe($typeName);
            $property      = Property::factory($name, 'object');
            $property->ref = $child;

            return $property;
        } catch (ShortNameCollisionException $e) {
            throw $e;
        } catch (\Throwable) {
            return Property::factory($name, 'string');
        }
    }
}
