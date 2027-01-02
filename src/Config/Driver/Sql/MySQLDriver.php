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
 * MySQL / PDO driver configuration.
 */
class MySQLDriver extends AbstractSqlDriver
{
    public function getName(): string
    {
        return 'mysql';
    }

    public function getDescription(): string
    {
        return 'MySQL / PDO';
    }

    public function getFields(): array
    {
        return $this->withSplitRead([
            $this->username(),
            $this->password(),
            $this->protocol(tcpPort: 3306),
            $this->database(),
            $this->charset(),
            $this->ssl(),
            $this->logQueries(),
        ]);
    }
}
