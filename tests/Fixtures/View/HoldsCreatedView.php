<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View;

use ChamberOrchestra\ViewBundle\View\ViewInterface;

class HoldsCreatedView implements ViewInterface
{
    public CreatedView $created;
}
