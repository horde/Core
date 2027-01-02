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

namespace Horde\Core\Config\Driver\Group;

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class LdapGroupDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'Ldap';
    }

    public function getDescription(): string
    {
        return 'LDAP';
    }

    public function getType(): string
    {
        return 'group';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'driverconfig',
                type: FieldType::SWITCH,
                optionsSource: 'connection:ldap',
                objectFields: [
                    new PropertyMetadata(
                        name: 'gid',
                        type: FieldType::TEXT,
                        description: 'The group search key',
                        required: true,
                        default: 'cn',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'memberuid',
                        type: FieldType::TEXT,
                        description: 'Group membership field',
                        required: true,
                        default: 'memberUid',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'attrisdn',
                        type: FieldType::BOOLEAN,
                        description: 'Are the user member attributes returned from LDAP expected to be fully qualified DNs?',
                        default: 'false',
                        options: ['false' => 'No', 'true' => 'Yes'],
                        allowUnset: true,
                        nativeBooleans: true,
                        conditionalFields: new ConditionalFields([
                            'false' => [],
                            'true' => [
                                new PropertyMetadata(
                                    name: 'user',
                                    type: FieldType::SWITCH,
                                    optionsSource: 'connection:ldapuser',
                                ),
                            ],
                        ]),
                    ),
                    new PropertyMetadata(
                        name: 'newgroup_objectclass',
                        type: FieldType::STRING_LIST,
                        description: 'What objectclasses should a new group be member of? These objectclasses should cover the mail and gidnumber attributes as well as the group search key',
                        required: true,
                        default: ['posixGroup', 'hordeGroup'],
                    ),
                    new PropertyMetadata(
                        name: 'writedn',
                        type: FieldType::TEXT,
                        description: 'DN used to bind for creating and editing LDAP groups.',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'writepw',
                        type: FieldType::TEXT,
                        description: 'Password for bind DN.',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'search',
                        type: FieldType::OBJECT,
                        objectFields: [
                            new PropertyMetadata(
                                name: 'filter_type',
                                type: FieldType::SWITCH,
                                description: 'How to specify a filter for the group lists',
                                required: true,
                                default: 'objectclass',
                                options: ['objectclass' => 'One or more objectclass filters', 'filter' => 'A complete LDAP filter expression'],
                                nativeBooleans: true,
                                conditionalFields: new ConditionalFields([
                                    'objectclass' => [
                                        new PropertyMetadata(
                                            name: 'objectclass',
                                            type: FieldType::STRING_LIST,
                                            description: 'The objectclass filter used to search for groups. Can be a single objectclass or a list.',
                                            required: true,
                                            default: ['posixGroup'],
                                        ),
                                    ],
                                    'filter' => [
                                        new PropertyMetadata(
                                            name: 'filter',
                                            type: FieldType::TEXT,
                                            description: 'The LDAP RFC formatted filter used to search for groups.',
                                            required: true,
                                            nativeBooleans: true,
                                        ),
                                    ],
                                ]),
                            ),
                        ],
                    ),
                ],
            ),
        ];
    }
}
