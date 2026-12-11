<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto;

use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum\Priority;

class UnionDto
{
    public int|string $scalar;
    public int|string|null $nullableScalar;
    public int|float $number;
    public SimpleDto|NestedDto $objects;
    public Priority|string $enumOrString;
    public ?int $plainNullable;
}
