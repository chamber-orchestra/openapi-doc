<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View;

use ChamberOrchestra\ViewBundle\View\ResponseViewInterface;
use ChamberOrchestra\ViewBundle\View\ViewInterface;

class OkView implements ViewInterface, ResponseViewInterface
{
    public string $name = '';

    public function getStatus(): int
    {
        return 200;
    }

    public function getHeaders(): array
    {
        return ['Content-Type' => 'application/json'];
    }
}
