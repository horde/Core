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

namespace Horde\Core\Config\Driver\NoSql;

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

/**
 * MongoDB driver configuration.
 */
class MongoDBDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'mongodb';
    }

    public function getDescription(): string
    {
        return 'MongoDB';
    }

    public function getType(): string
    {
        return 'nosql';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                'hostspec',
                FieldType::TEXT,
                'Server specification (format: "mongodb://[username:password@]host1[:port1][,host2[:port2:],...]/db"; see http://www.php.net/manual/en/mongoclient.construct.php for further details)',
            ),
            new PropertyMetadata('dbname', FieldType::TEXT, 'Database name to use'),
        ];
    }
}
