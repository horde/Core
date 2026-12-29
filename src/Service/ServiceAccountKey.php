<?php

declare(strict_types=1);

namespace Horde\Core\Service;

use InvalidArgumentException;

/**
 * Identifies one remote service identity for one horde user's account at one service target.
 *
 * This is needed to discern a single horde user's multiple accounts on a remote service.
 */
final class ServiceAccountKey
{
    public function __construct(
        private readonly string $targetKey,
        private readonly string $accountId,
    ) {
        if ($targetKey === '' || $accountId === '') {
            throw new InvalidArgumentException('Service target and account identifiers must not be empty');
        }
    }

    public function targetKey(): string
    {
        return $this->targetKey;
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function value(): string
    {
        return $this->targetKey . ':' . $this->accountId;
    }
}
