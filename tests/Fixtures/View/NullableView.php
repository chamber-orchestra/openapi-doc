<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View;

use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\SimpleDto;
use ChamberOrchestra\ViewBundle\View\ViewInterface;

/** ViewNormalizer drops null fields: nullable types are optional, never nullable values. */
class NullableView implements ViewInterface
{
    public ?int $count = null;
    public ?SimpleDto $child = null;
    public int|string|null $id = null;
    public string $name = '';
}
