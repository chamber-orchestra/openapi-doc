<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View;

use ChamberOrchestra\ViewBundle\View\ViewInterface;

class UnionView implements ViewInterface
{
    public int|string $id = 0;
    public int|string|null $maybe = null;
}
