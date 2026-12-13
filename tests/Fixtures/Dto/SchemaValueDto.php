<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto;

use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum\Priority;

class SchemaValueDto
{
    public ?int $count = null;
    public ?SimpleDto $child = null;
    public ?Priority $priority = null;
    public false|string $literal = false;
    public true|int $trueOrInt = true;
    public Priority|string $enumOrString = Priority::Low;
    public SimpleDto|NestedDto $objects;
    public int|float $number = 1;
    public ?self $next = null;
    public string $optional = '';
}
