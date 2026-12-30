<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */

namespace Horde\Core\Factory;

use Horde\Injector\Binder;
use Horde\Injector\Injector;
use Horde_Registry;

/**
 * Creates Registry in the caller's scope instead of a factory child scope.
 */
class HordeRegistryFactory implements Binder
{
    public function create(Injector $injector): Horde_Registry
    {
        return new Horde_Registry(0, [], $injector);
    }

    public function equals(Binder $binder): bool
    {
        return $binder instanceof self;
    }
}
