<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class CyrsqlAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'cyrsql';
    }

    public function getDescription(): string
    {
        return 'SQL implementation for the Cyrus IMAP server';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'cyradmin',
                type: FieldType::TEXT,
                description: 'The username of the cyrus administrator',
                required: true,
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'cyrpass',
                type: FieldType::TEXT,
                description: 'The password for the cyrus administrator',
                required: true,
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'cyrhost',
                type: FieldType::TEXT,
                description: 'The hostname or IP address of the server',
                required: true,
                default: 'localhost',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'cyrport',
                type: FieldType::INTEGER,
                description: 'The server port to which we will connect. IMAP is generally 143, while IMAP-SSL is generally 993.',
                required: true,
                default: 143,
            ),
            new PropertyMetadata(
                name: 'secure',
                type: FieldType::ENUM,
                description: 'The encryption to use to connect to the IMAP server.',
                required: true,
                default: 'none',
                options: [
                    'none' => 'none',
                    'tls' => 'tls',
                    'ssl' => 'ssl',
                ],
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'phptype',
                type: FieldType::ENUM,
                description: 'The name of the database',
                required: true,
                default: 'mysql',
                options: [
                    'mysql' => 'MySQL',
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
                                name: 'port',
                                type: FieldType::INTEGER,
                                description: 'Port the DB is running on, if non-standard',
                                default: 5432,
                            ),
                        ],
                    ],
                ),
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'hostspec',
                type: FieldType::TEXT,
                description: 'What hostname is the database server running on, or what is the name of the system DSN to use?',
                required: true,
                default: 'localhost',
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
                name: 'table',
                type: FieldType::TEXT,
                description: 'The name of the auth table in the database',
                required: true,
                default: 'horde_users',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'username_field',
                type: FieldType::TEXT,
                description: 'The name of the username field in the auth table',
                required: true,
                default: 'user_uid',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password_field',
                type: FieldType::TEXT,
                description: 'The name of the password field in the auth table',
                required: true,
                default: 'user_pass',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'domain_field',
                type: FieldType::TEXT,
                description: 'If set to anything other than \'none\' this is used as field name where domain is stored',
                required: true,
                default: 'none',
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
                    'md5-base64' => 'md5-base64',
                    'md5-hex' => 'md5-hex',
                    'plain' => 'plain',
                    'sha' => 'sha',
                    'smd5' => 'smd5',
                    'ssha' => 'ssha',
                ],
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'folders',
                type: FieldType::STRING_LIST,
                description: 'A list of folders to create under username',
            ),
            new PropertyMetadata(
                name: 'quota',
                type: FieldType::INTEGER,
                description: 'The quota (in kilobytes) to grant on the mailbox',
            ),
            new PropertyMetadata(
                name: 'userhierarchy',
                type: FieldType::TEXT,
                description: 'The user hierarchy prefix.',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'hidden_accounts',
                type: FieldType::STRING_LIST,
                description: 'A list of accounts to hide from the user interface',
                default: [
                    'cyrus',
                ],
            ),
        ];
    }
}
