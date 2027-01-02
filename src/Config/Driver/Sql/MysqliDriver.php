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

namespace Horde\Core\Config\Driver\Sql;

/**
 * MySQL (mysqli extension) driver configuration. Same fields as PDO MySQL.
 */
class MysqliDriver extends MySQLDriver
{
    public function getName(): string
    {
        return 'mysqli';
    }

    public function getDescription(): string
    {
        return 'MySQL (mysqli)';
    }
}
