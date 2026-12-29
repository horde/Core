<?php

declare(strict_types=1);

namespace Horde\Core\Service;

final class InMemoryServiceTypeRegistry implements ServiceTypeRegistry
{
    /** @var array<string, ServiceTypeDescriptor> */
    private array $types = [];

    /** @param list<ServiceTypeDescriptor> $types */
    public function __construct(array $types = [])
    {
        foreach ($types as $type) {
            $this->register($type);
        }
    }

    public function register(ServiceTypeDescriptor $type): void
    {
        if (isset($this->types[$type->id()])) {
            throw new \InvalidArgumentException('Service type already registered: ' . $type->id());
        }

        $this->types[$type->id()] = $type;
    }

    public function all(): array
    {
        return array_values($this->types);
    }

    public function get(string $serviceTypeId): ServiceTypeDescriptor
    {
        if (!isset($this->types[$serviceTypeId])) {
            throw new ServiceTypeNotFoundException($serviceTypeId);
        }

        return $this->types[$serviceTypeId];
    }
}
