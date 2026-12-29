<?php

/**
 * Null implementation of ServiceCredentialManager.
 *
 * Throws exceptions for all operations.
 * Used when unified credential system is not configured.
 *
 * @package Horde_Core
 */

declare(strict_types=1);

namespace Horde\Core\Service;

use RuntimeException;

final class NullServiceCredentialManager implements ServiceCredentialManager
{
    public function get(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        ?ServiceAccountKey $accountKey = null,
    ): ServiceCredentialResult {
        throw new RuntimeException('Service credential manager not available');
    }

    public function getForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
    ): ServiceCredentialResult {
        throw new RuntimeException('Service credential manager not available');
    }

    public function initiate(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        string $returnUrl = '',
        ?string $requestingApp = null,
        ?ServiceAccountKey $accountKey = null,
    ): CredentialAcquisitionResult {
        return new CredentialAcquisitionResult(AcquisitionAction::Unavailable);
    }

    public function initiateForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
        string $returnUrl = '',
        ?string $requestingApp = null,
    ): CredentialAcquisitionResult {
        return new CredentialAcquisitionResult(AcquisitionAction::Unavailable);
    }

    public function revoke(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        ?ServiceAccountKey $accountKey = null,
    ): void {
        // No-op
    }

    public function revokeForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
    ): void {
        // No-op
    }
}
