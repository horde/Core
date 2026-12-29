<?php

declare(strict_types=1);

namespace Horde\Core\Service;

interface ServiceTypeListProvider
{
    /** @return list<ServiceTypeDescriptor> */
    public function getServiceTypeList(): array;
}
