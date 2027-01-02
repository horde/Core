<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\Core\Config\Driver\AbstractDriver;

abstract class AbstractAuthDriver extends AbstractDriver
{
    public function getType(): string
    {
        return 'auth';
    }
}
