<?php

declare(strict_types=1);

namespace Horde\Core\Service;

use InvalidArgumentException;

/**
 * A destination offered for an application service type.
 *
 * References existing application/provider configurations
 */
final class ServiceTargetDescriptor
{
    /**
     * @param list<CredentialType> $credentialTypes
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        private readonly string $id,
        private readonly string $serviceTypeId,
        private readonly string $label,
        private readonly ServiceTargetOwnership $ownership,
        private readonly array $credentialTypes,
        private readonly ?string $referenceType = null,
        private readonly ?string $referenceId = null,
        private readonly array $metadata = [],
    ) {
        if ($id === '' || $serviceTypeId === '' || $label === '') {
            throw new InvalidArgumentException('Service target identifiers and label must not be empty');
        }

        if ($this->credentialTypes === []) {
            throw new InvalidArgumentException('A service target must support at least one credential type');
        }

        if (($referenceType === null) !== ($referenceId === null)) {
            throw new InvalidArgumentException('Target reference type and ID must be supplied together');
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function serviceTypeId(): string
    {
        return $this->serviceTypeId;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function ownership(): ServiceTargetOwnership
    {
        return $this->ownership;
    }

    /** @return list<CredentialType> */
    public function credentialTypes(): array
    {
        return $this->credentialTypes;
    }

    public function referenceType(): ?string
    {
        return $this->referenceType;
    }

    public function referenceId(): ?string
    {
        return $this->referenceId;
    }

    /** @return array<string, scalar|null> */
    public function metadata(): array
    {
        return $this->metadata;
    }

    public function key(): string
    {
        return $this->serviceTypeId . ':' . $this->id;
    }
}
