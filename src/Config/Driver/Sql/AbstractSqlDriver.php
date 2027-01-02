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

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

/**
 * Fields shared by the SQL drivers, as offered by Horde_Config::configSQL().
 */
abstract class AbstractSqlDriver extends AbstractDriver
{
    public function getType(): string
    {
        return 'sql';
    }

    protected function username(): PropertyMetadata
    {
        return new PropertyMetadata('username', FieldType::TEXT, 'Username to connect to the database as', true);
    }

    protected function password(): PropertyMetadata
    {
        return new PropertyMetadata('password', FieldType::PASSWORD, 'Password to connect with');
    }

    protected function database(string $description = 'Database name to use'): PropertyMetadata
    {
        return new PropertyMetadata('database', FieldType::TEXT, $description, true);
    }

    protected function charset(): PropertyMetadata
    {
        return new PropertyMetadata('charset', FieldType::TEXT, 'Internally used charset', true, 'utf-8');
    }

    protected function hostspec(): PropertyMetadata
    {
        return new PropertyMetadata('hostspec', FieldType::TEXT, 'Database server/host', true);
    }

    protected function port(?int $default = null): PropertyMetadata
    {
        return new PropertyMetadata('port', FieldType::INTEGER, 'Port the DB is running on, if non-standard', false, $default);
    }

    protected function protocol(?int $tcpPort = null, bool $unixPort = false): PropertyMetadata
    {
        $unix = [new PropertyMetadata('socket', FieldType::TEXT, 'Location of UNIX socket')];
        if ($unixPort) {
            $unix[] = $this->port();
        }

        return new PropertyMetadata(
            name: 'protocol',
            type: FieldType::SWITCH,
            description: 'How should we connect to the database?',
            required: true,
            default: 'unix',
            options: ['unix' => 'UNIX Sockets', 'tcp' => 'TCP/IP'],
            conditionalFields: new ConditionalFields([
                'unix' => $unix,
                'tcp' => [$this->hostspec(), $this->port($tcpPort)],
            ]),
        );
    }

    protected function ssl(): PropertyMetadata
    {
        return new PropertyMetadata(
            name: 'ssl',
            type: FieldType::BOOLEAN,
            description: 'Use SSL to connect to the server?',
            default: false,
            options: ['false' => 'No', 'true' => 'Yes'],
            conditionalFields: new ConditionalFields([
                'false' => [],
                'true' => [
                    new PropertyMetadata('ca', FieldType::TEXT, 'Certification Authority to use for SSL connections'),
                ],
            ]),
            nativeBooleans: true,
        );
    }

    protected function logQueries(): PropertyMetadata
    {
        return new PropertyMetadata(
            'logqueries',
            FieldType::BOOLEAN,
            'Should Horde log all queries. If selected, queries will be logged at the DEBUG level to your configured logger.',
            false,
            false,
        );
    }

    /**
     * Append the split-read switch. The read server takes the same fields,
     * without a further split.
     *
     * @param list<PropertyMetadata> $fields Connection fields, logqueries last
     *
     * @return list<PropertyMetadata>
     */
    protected function withSplitRead(array $fields): array
    {
        $splitread = new PropertyMetadata(
            name: 'splitread',
            type: FieldType::BOOLEAN,
            description: 'Split reads to a different server?',
            default: false,
            options: ['false' => 'Disabled', 'true' => 'Enabled'],
            conditionalFields: new ConditionalFields([
                'false' => [],
                'true' => [
                    new PropertyMetadata('read', FieldType::OBJECT, 'Read server', objectFields: $fields),
                ],
            ]),
            nativeBooleans: true,
        );
        array_splice($fields, -1, 0, [$splitread]);

        return $fields;
    }
}
