<?php

declare(strict_types=1);

namespace Horde\Core\Service;

use RuntimeException;

final class ServiceTypeNotFoundException extends RuntimeException
{
    public function __construct(string $serviceTypeId)
    {
        parent::__construct('Service type not found: ' . $serviceTypeId);
    }
}
