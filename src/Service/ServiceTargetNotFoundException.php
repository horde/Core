<?php

declare(strict_types=1);

namespace Horde\Core\Service;

use RuntimeException;

final class ServiceTargetNotFoundException extends RuntimeException
{
    public function __construct(string $serviceTypeId, string $targetId)
    {
        parent::__construct(
            sprintf('Service target "%s" not found for service type "%s"', $targetId, $serviceTypeId)
        );
    }
}
