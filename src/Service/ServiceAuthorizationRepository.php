<?php

declare(strict_types=1);

namespace Horde\Core\Service;

interface ServiceAuthorizationRepository
{
    public function find(
        string         $userId,
        string         $providerId,
        ServicePurpose $purpose,
        ?ServiceAccountKey $accountKey = null,
    ): ?ServiceAuthorization;

    /** All authorizations for a (userId, providerId) pair either qualified to a service account key or across accounts when unqualified. */
    public function findAll(
        string $userId,
        string $providerId,
        ?ServiceAccountKey $accountKey = null,
    ): array;

    /** All authorizations for a user across all providers. */
    public function findAllForUser(string $userId): array;

    public function save(ServiceAuthorization $authorization): void;

    public function delete(ServiceAuthorization $authorization): void;

    /** Remove all authorizations for a pair either for a specific service account key or across accounts when unqualified. */
    public function deleteAll(
        string $userId,
        string $providerId,
        ?ServiceAccountKey $accountKey = null,
    ): void;
}
