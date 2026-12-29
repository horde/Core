<?php

declare(strict_types=1);

namespace Horde\Core\Service;

interface ServiceTypeRegistry
{
    /** @return list<ServiceTypeDescriptor> */
    public function all(): array;

    public function get(string $serviceTypeId): ServiceTypeDescriptor;
}
