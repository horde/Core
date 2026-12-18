<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @license http://www.horde.org/licenses/lgpl21 LGPL-2.1
 */

namespace Horde\Core\Factory;

use Horde\Core\Auth\AuthService;
use Horde\Core\Middleware\CheckCredentials;
use Horde\Injector\Injector;

class CheckCredentialsFactory
{
    public function create(Injector $injector): CheckCredentials
    {
        $authService = $injector->get(AuthService::class);

        return new CheckCredentials($authService);
    }
}
