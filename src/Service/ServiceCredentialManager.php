<?php

/**
 * Unified credential manager
 *
 * Dispatches to OAuth or Password subsystem transparently
 * based on provider configuration.
 *
 * @package Horde_Core
 */

declare(strict_types=1);

namespace Horde\Core\Service;

interface ServiceCredentialManager
{
    /**
     * Retrieve credential for a service purpose.
     */
    public function get(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        ?ServiceAccountKey $accountKey = null,
    ): ServiceCredentialResult;

    public function getForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
    ): ServiceCredentialResult;

    /**
     * Initiate acquisition if credential doesn't exist.
     *
     * The return URL and requesting application are preserved for OAuth flows.
     * Callers can resume their original service request after authorization.
     */
    public function initiate(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        string $returnUrl = '',
        ?string $requestingApp = null,
        ?ServiceAccountKey $accountKey = null,
    ): CredentialAcquisitionResult;

    public function initiateForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
        string $returnUrl = '',
        ?string $requestingApp = null,
    ): CredentialAcquisitionResult;

    /**
     * Revoke credential.
     */
    public function revoke(
        string $userId,
        string $providerId,
        ServicePurpose $purpose,
        ?ServiceAccountKey $accountKey = null,
    ): void;

    public function revokeForService(
        string $userId,
        string $serviceTypeId,
        string $targetId,
        ?string $accountId = null,
    ): void;
}
