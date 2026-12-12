<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */

namespace Horde\Core\Config\Driver\Group;

/**
 * "No groups" driver configuration metadata.
 *
 * Disables group features. UIs should react to GroupCapabilities rather than checking for this driver.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
class NoGroupDriver extends MockGroupDriver
{
    public function getName(): string
    {
        return 'none';
    }

    public function getDescription(): string
    {
        return 'No Groups';
    }
}
