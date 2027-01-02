<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class PasswdAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'passwd';
    }

    public function getDescription(): string
    {
        return 'password file authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'filename',
                type: FieldType::TEXT,
                description: 'The password file to use',
                required: true,
                default: '/etc/passwd',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'encryption',
                type: FieldType::ENUM,
                description: 'The password hashing algorithm used in the password file',
                default: 'crypt',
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
                name: 'show_encryption',
                type: FieldType::BOOLEAN,
                description: 'Prepend the password algorithm to the password value?',
                default: false,
            ),
            new PropertyMetadata(
                name: 'group_filename',
                type: FieldType::TEXT,
                description: 'An accompanying group file',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'required_groups',
                type: FieldType::STRING_LIST,
                description: 'A comma-separated list of groups allowed to log in. If blank, or if there is no group file, any valid user will be allowed to log in.',
            ),
            new PropertyMetadata(
                name: 'lock',
                type: FieldType::BOOLEAN,
                description: 'Should we lock the password file? This incurs a concurrent performance penalty, but is required if you want the ability to add, update, or delete users.',
                required: true,
                default: false,
            ),
        ];
    }
}
