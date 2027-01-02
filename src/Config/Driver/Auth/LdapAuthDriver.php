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

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

class LdapAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'ldap';
    }

    public function getDescription(): string
    {
        return 'LDAP authentication';
    }

    public function getFields(): array
    {
        $algorithms = [
            'aprmd5', 'crypt', 'crypt-blowfish', 'crypt-des', 'crypt-md5', 'crypt-sha256',
            'crypt-sha512', 'md5-base64', 'md5-hex', 'msad', 'plain', 'sha', 'smd5', 'ssha',
        ];
        $days = static fn (string $name, string $description, string $default): PropertyMetadata => new PropertyMetadata(
            name: $name,
            type: FieldType::TEXT,
            description: $description,
            required: true,
            default: $default,
            nativeBooleans: true,
        );

        return [
            new PropertyMetadata(
                name: 'driverconfig',
                type: FieldType::SWITCH,
                optionsSource: 'connection:ldap:user',
                objectFields: [
                    new PropertyMetadata(
                        name: 'sizelimit',
                        type: FieldType::TEXT,
                        description: 'Size limit for listing users on large directories',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'ad',
                        type: FieldType::BOOLEAN,
                        description: 'Is this an AD server?',
                        required: true,
                        default: false,
                    ),
                    new PropertyMetadata(
                        name: 'uid',
                        type: FieldType::TEXT,
                        description: 'The username search key (set to samaccountname for AD)',
                        required: true,
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'encryption',
                        type: FieldType::ENUM,
                        description: 'The password hashing algorithm to use',
                        required: true,
                        default: 'ssha',
                        options: array_combine($algorithms, $algorithms),
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'newuser_objectclass',
                        type: FieldType::STRING_LIST,
                        description: 'What objectclasses should a new user account be member of? These objectclasses should cover the cn,sn,userPassword attributes as well as the username search key',
                        required: true,
                        default: ['shadowAccount', 'inetOrgPerson'],
                    ),
                    new PropertyMetadata(
                        name: 'filter',
                        type: FieldType::TEXT,
                        description: 'The LDAP RFC formatted filter used to search for users.',
                        required: true,
                        default: '(objectclass=shadowAccount)',
                        nativeBooleans: true,
                    ),
                    new PropertyMetadata(
                        name: 'password_expiration',
                        type: FieldType::SWITCH,
                        description: 'Enable the creating of accounts with expiring passwords? (Note: New users should have the shadowAccount objectclass)',
                        required: true,
                        default: 'no',
                        options: ['no' => 'no', 'yes' => 'yes'],
                        conditionalFields: new ConditionalFields([
                            'no' => [],
                            'yes' => [
                                $days('minage', 'After how many days may a password be changed again?', '5'),
                                $days('maxage', 'How many days will a password remain valid?', '30'),
                                $days('warnage', 'How many days before expiration should a user be warned?', '5'),
                            ],
                        ]),
                        nativeBooleans: true,
                    ),
                ],
            ),
        ];
    }
}
