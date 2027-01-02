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

namespace Horde\Core\Config\Driver\HashTable;

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;
use Horde\PhpConfigFile\Schema\ValidationResult;

final class RedisDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'Predis';
    }

    public function getDescription(): string
    {
        return 'Redis Server';
    }

    public function getType(): string
    {
        return 'hashtable';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'protocol',
                type: FieldType::SWITCH,
                description: 'Protocol used to connect to the Redis server?',
                required: true,
                default: 'tcp',
                options: ['unix' => 'UNIX Sockets', 'tcp' => 'TCP/IP'],
                nativeBooleans: true,
                conditionalFields: new ConditionalFields([
                    'unix' => [
                        new PropertyMetadata(
                            name: 'socket',
                            type: FieldType::TEXT,
                            description: 'Location of UNIX socket',
                            required: true,
                            nativeBooleans: true,
                        ),
                    ],
                    'tcp' => [
                        new PropertyMetadata(
                            name: 'hostspec',
                            type: FieldType::STRING_LIST,
                            description: 'Hostname(s) the Redis server(s) are running on, or the name of the system DSN(s). Specify multiple servers by separating with commas.',
                            default: ['localhost'],
                        ),
                        new PropertyMetadata(
                            name: 'port',
                            type: FieldType::STRING_LIST,
                            description: 'Port(s) the Redis server(s) are running on. If more than one host is used, specify ports for respective servers, separated by commas.',
                            default: ['6379'],
                        ),
                        new PropertyMetadata(
                            name: 'replication',
                            type: FieldType::SWITCH,
                            description: 'Replication Protocol',
                            required: true,
                            default: 'none',
                            options: ['none' => 'None', 'sentinel' => 'Sentinel'],
                            nativeBooleans: true,
                            conditionalFields: new ConditionalFields([
                                'none' => [],
                                'sentinel' => [
                                    new PropertyMetadata(
                                        name: 'service',
                                        type: FieldType::TEXT,
                                        description: 'Name of the Service',
                                        required: true,
                                        default: 'mymaster',
                                        nativeBooleans: true,
                                    ),
                                    new PropertyMetadata(
                                        name: 'sentinelPassword',
                                        type: FieldType::TEXT,
                                        description: 'Password to authenticate to Sentinel nodes (if different from data node password).',
                                        nativeBooleans: true,
                                    ),
                                ],
                            ]),
                        ),
                    ],
                ]),
            ),
            new PropertyMetadata(
                name: 'username',
                type: FieldType::TEXT,
                description: 'Redis 6+ ACL username (leave empty for default user).',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password',
                type: FieldType::TEXT,
                description: 'Password to authenticate to the Redis server with.',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'database',
                type: FieldType::INTEGER,
                description: 'Database index to select when connected to Redis server.',
            ),
            new PropertyMetadata(
                name: 'persistent',
                type: FieldType::BOOLEAN,
                description: 'Enable persistent connections to Redis server(s)?',
                default: false,
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        $errors = parent::validate($config)->getErrors();
        $database = $config['database'] ?? 0;
        if ($database < 0 || $database > 15) {
            $errors[] = 'Redis database number must be between 0 and 15';
        }

        return new ValidationResult($errors);
    }
}
