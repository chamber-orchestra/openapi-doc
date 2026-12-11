<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto;

class InternalFieldsDto
{
    public static int $counter = 0;
    public string $name = '';
    protected string $secret = '';
    private string $password = '';
}
