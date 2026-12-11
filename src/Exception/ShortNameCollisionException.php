<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Exception;

/**
 * Two different classes would produce the same component name (their short class name).
 * Deliberately not a DescriberException: the generator command skips those with a warning,
 * while a silent schema merge must fail the run.
 */
class ShortNameCollisionException extends \LogicException implements Exception
{
}
