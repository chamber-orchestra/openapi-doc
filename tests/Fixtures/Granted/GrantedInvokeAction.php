<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Granted;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\SimpleView;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Operation]
#[Route('/granted', name: 'granted', methods: ['GET'])]
class GrantedInvokeAction
{
    #[IsGranted('ROLE_USER')]
    public function __invoke(): SimpleView
    {
        return new SimpleView();
    }
}
