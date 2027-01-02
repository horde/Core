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

final class MemcacheDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'Memcache';
    }

    public function getDescription(): string
    {
        return 'Memcache Server';
    }

    public function getType(): string
    {
        return 'hashtable';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'hostspec',
                type: FieldType::STRING_LIST,
                description: 'What hostname(s) is the memcache server(s) running on, or what is the name of the system DSN(s)? Specify multiple servers by separating with commas.',
                default: ['localhost'],
            ),
            new PropertyMetadata(
                name: 'port',
                type: FieldType::STRING_LIST,
                description: 'Port(s) the memcache server(s) are running on. If more than one host is used, specify ports for respective servers, separated by commas.',
                default: ['11211'],
            ),
            new PropertyMetadata(
                name: 'weight',
                type: FieldType::STRING_LIST,
                description: 'The weight to give each memcache server. If more than one host is used, specify weights for respective servers, separated by commas.',
            ),
            new PropertyMetadata(
                name: 'persistent',
                type: FieldType::BOOLEAN,
                description: 'Enable persistent connections to server(s).',
                default: false,
            ),
            new PropertyMetadata(
                name: 'compression',
                type: FieldType::BOOLEAN,
                description: 'Enable compression when storing entries on server.',
                required: true,
                default: false,
                options: ['false' => 'No', 'true' => 'Yes'],
                nativeBooleans: true,
                conditionalFields: new ConditionalFields([
                    'false' => [],
                    'true' => [
                        new PropertyMetadata(
                            name: 'c_threshold',
                            type: FieldType::INTEGER,
                            description: 'The threshold length before compressing data.',
                            default: 0,
                        ),
                    ],
                ]),
            ),
            new PropertyMetadata(
                name: 'prefix',
                type: FieldType::PHP_CODE,
                description: 'Prefix to use for the memcache keys. PHP expressions are allowed.',
            ),
            new PropertyMetadata(
                name: 'large_items',
                type: FieldType::PHP_CODE,
                description: 'Memcache natively supports data of limited length only (default: 1 MB). If this option is true, Horde will transparently work around this limitation.',
                default: 'true',
            ),
        ];
    }
}
