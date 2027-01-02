<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author    Ralf Lang <ralf.lang@ralf-lang.de>
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */

namespace Horde\Core\Config\Driver\Alarms;

use Horde\Core\Config\Driver\AbstractDriver;

final class NullAlarmsDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'false';
    }

    public function getDescription(): string
    {
        return 'None';
    }

    public function getType(): string
    {
        return 'alarms';
    }

    public function getFields(): array
    {
        return [];
    }
}
