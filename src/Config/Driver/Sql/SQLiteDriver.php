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
 * SQLite driver configuration.
 */
class SQLiteDriver extends AbstractSqlDriver
{
    public function getName(): string
    {
        return 'sqlite';
    }

    public function getDescription(): string
    {
        return 'SQLite';
    }

    public function getFields(): array
    {
        return [
            $this->database('Absolute path to the database file'),
            $this->charset(),
            $this->logQueries(),
        ];
    }
}
