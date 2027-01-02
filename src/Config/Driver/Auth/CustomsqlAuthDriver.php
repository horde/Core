<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class CustomsqlAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'customsql';
    }

    public function getDescription(): string
    {
        return 'SQL authentication w/custom-made queries';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'phptype',
                type: FieldType::ENUM,
                description: 'The name of the database',
                required: true,
                default: 'mysql',
                options: [
                    'mysql' => 'MySQL',
                    'mysqli' => 'MySQL (mysqli)',
                    'odbc' => 'ODBC',
                    'pgsql' => 'PostgreSQL',
                ],
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'protocol',
                type: FieldType::SWITCH,
                description: 'What protocol will we use to connect to the database?',
                required: true,
                default: 'unix',
                options: [
                    'unix' => 'UNIX Sockets',
                    'tcp' => 'TCP/IP',
                ],
                conditionalFields: new ConditionalFields(
                    cases: [
                        'unix' => [
                            new PropertyMetadata(
                                name: 'socket',
                                type: FieldType::TEXT,
                                description: 'Location of UNIX socket',
                                nativeBooleans: true,
                            ),
                        ],
                        'tcp' => [
                            new PropertyMetadata(
                                name: 'hostspec',
                                type: FieldType::TEXT,
                                description: 'What hostname is the database server running on, or what is the name of the system DSN to use?',
                                required: true,
                                default: 'localhost',
                                nativeBooleans: true,
                            ),
                            new PropertyMetadata(
                                name: 'port',
                                type: FieldType::INTEGER,
                                description: 'Port the DB is running on, if non-standard',
                            ),
                        ],
                    ],
                ),
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'username',
                type: FieldType::TEXT,
                description: 'What username do we authenticate to the database server as?',
                required: true,
                default: 'horde',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password',
                type: FieldType::TEXT,
                description: 'What password do we authenticate to the database server with?',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'database',
                type: FieldType::TEXT,
                description: 'What database name/tablespace are we using?',
                required: true,
                default: 'horde',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_auth',
                type: FieldType::TEXT,
                description: 'Authenticate the user',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_add',
                type: FieldType::TEXT,
                description: 'Add user',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_getpw',
                type: FieldType::TEXT,
                description: 'Get a user\'s password',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_update',
                type: FieldType::TEXT,
                description: 'Update user',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_resetpassword',
                type: FieldType::TEXT,
                description: 'Reset a user\'s password',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_remove',
                type: FieldType::TEXT,
                description: 'Remove user',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_list',
                type: FieldType::TEXT,
                description: 'List users',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'query_exists',
                type: FieldType::TEXT,
                description: 'Check if an account exists',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'encryption',
                type: FieldType::ENUM,
                description: 'The password hashing algorithm to use',
                required: true,
                default: 'ssha',
                options: [
                    'aprmd5' => 'aprmd5',
                    'crypt' => 'crypt',
                    'crypt-blowfish' => 'crypt-blowfish',
                    'crypt-des' => 'crypt-des',
                    'crypt-md5' => 'crypt-md5',
                    'crypt-sha256' => 'crypt-sha256',
                    'crypt-sha512' => 'crypt-sha512',
                    'joomla-md5' => 'joomla-md5',
                    'md5-base64' => 'md5-base64',
                    'md5-hex' => 'md5-hex',
                    'mysql' => 'mysql',
                    'plain' => 'plain',
                    'sha' => 'sha',
                    'smd5' => 'smd5',
                    'ssha' => 'ssha',
                ],
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'show_encryption',
                type: FieldType::BOOLEAN,
                description: 'Prepend the password algorithm to the password value?',
                required: true,
                default: false,
            ),
        ];
    }
}
