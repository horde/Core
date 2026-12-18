<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author   Ralf Lang <ralf.lang@horde.org>
 * @license http://www.horde.org/licenses/lgpl21 LGPL-2.1
 */

namespace Horde\Core\Auth;

use DateTimeImmutable;
use Horde\Auth\AuthResultFail;
use Horde\Auth\AuthResultSuccess;
use Horde\Auth\CredentialValidator;

/**
 * Multi backend credential provider for chaining providers in order.
 *
 * Returns the first successful result. If all providers fail it returns
 * an AuthResultFail with sub-results from each backend in metadata.
 * Implements CredentialValidator itself for transparent composition.
 *
 * This class is currently a technology preview not covered by the Core library's BC promise.
 *
 * @experimental
 * @internal
 */
class CredentialValidatorRegistry implements CredentialValidator
{
    /** @var list<CredentialValidator> */
    private readonly array $providers;

    public function __construct(CredentialValidator ...$providers)
    {
        $this->providers = array_values($providers);
    }

    public function validate(string $userId, array $credentials): AuthResultSuccess|AuthResultFail
    {
        $subResults = [];

        foreach ($this->providers as $provider) {
            $result = $provider->validate($userId, $credentials);

            if ($result instanceof AuthResultSuccess) {
                return $result;
            }

            $subResults[] = $result;
        }

        return new AuthResultFail(
            'composite',
            new DateTimeImmutable(),
            [
                'reason' => 'all_providers_failed',
                'sub_results' => $subResults,
            ]
        );
    }
}
