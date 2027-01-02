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

use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

/**
 * Oracle driver configuration.
 */
class OracleDriver extends AbstractSqlDriver
{
    public function getName(): string
    {
        return 'oci8';
    }

    public function getDescription(): string
    {
        return 'Oracle';
    }

    public function getFields(): array
    {
        return [
            $this->username(),
            $this->password(),
            $this->charset(),
            new PropertyMetadata(
                name: 'method',
                type: FieldType::SWITCH,
                description: 'How should the database connection be specified',
                required: true,
                default: 'easy',
                options: ['tns' => 'TNS', 'easy' => 'Easy Connect'],
                conditionalFields: new ConditionalFields([
                    'tns' => [
                        new PropertyMetadata('tns', FieldType::TEXT, 'Connect name from tnsnames.ora', true),
                    ],
                    'easy' => [
                        $this->hostspec(),
                        $this->port(),
                        new PropertyMetadata('service', FieldType::TEXT, 'Service name'),
                        new PropertyMetadata('type', FieldType::TEXT, 'Server type'),
                        new PropertyMetadata('instance', FieldType::TEXT, 'Instance name'),
                    ],
                ]),
            ),
            $this->logQueries(),
        ];
    }
}
