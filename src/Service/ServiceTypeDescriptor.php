<?php

declare(strict_types=1);

namespace Horde\Core\Service;

use InvalidArgumentException;

/**
 * Declaration of a credential-protected capability exposed by an application to users.
 */
final class ServiceTypeDescriptor
{
    /**
     * @param list<CredentialType> $credentialTypes
     * @param list<ServiceTargetDescriptor> $targets
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly ServicePurpose $purpose,
        private readonly string $targetKind,
        private readonly array $credentialTypes,
        private readonly array $targets = [],
        private readonly array $metadata = [],
    ) {
        if ($id === '' || $label === '' || $targetKind === '') {
            throw new InvalidArgumentException('Service type identifiers and label must not be empty');
        }

        if ($this->credentialTypes === []) {
            throw new InvalidArgumentException('A service type must support at least one credential type');
        }

        foreach ($this->targets as $target) {
            if ($target->serviceTypeId() !== $this->id) {
                throw new InvalidArgumentException(
                    'Service target belongs to a different service type: ' . $target->id()
                );
            }
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function purpose(): ServicePurpose
    {
        return $this->purpose;
    }

    public function targetKind(): string
    {
        return $this->targetKind;
    }

    /** @return list<CredentialType> */
    public function credentialTypes(): array
    {
        return $this->credentialTypes;
    }

    /** @return list<ServiceTargetDescriptor> */
    public function targets(): array
    {
        return $this->targets;
    }

    public function target(string $targetId): ServiceTargetDescriptor
    {
        foreach ($this->targets as $target) {
            if ($target->id() === $targetId) {
                return $target;
            }
        }

        throw new ServiceTargetNotFoundException($this->id, $targetId);
    }

    /** @return array<string, scalar|null> */
    public function metadata(): array
    {
        return $this->metadata;
    }
}
