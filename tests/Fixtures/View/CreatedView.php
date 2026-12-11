<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View;

use ChamberOrchestra\ViewBundle\View\ResponseViewInterface;
use ChamberOrchestra\ViewBundle\View\ViewInterface;

class CreatedView implements ViewInterface, ResponseViewInterface
{
    public string $name = '';

    public function getStatus(): int
    {
        return 201;
    }

    public function getHeaders(): array
    {
        return ['Content-Type' => 'application/json'];
    }
}
