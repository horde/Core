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

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

class SqlAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'sql';
    }

    public function getDescription(): string
    {
        return 'SQL authentication';
    }

    public function getFields(): array
    {
        $algorithms = [
            'aprmd5', 'crypt', 'crypt-blowfish', 'crypt-des', 'crypt-md5', 'crypt-sha256',
            'crypt-sha512', 'joomla-md5', 'md5-base64', 'md5-hex', 'mysql', 'plain', 'sha',
            'sha1', 'sha256', 'smd5', 'ssha', 'ssha256',
        ];
        $text = static fn (string $name, string $description): PropertyMetadata => new PropertyMetadata(
            name: $name,
            type: FieldType::TEXT,
            description: $description,
            nativeBooleans: true,
        );

        return [
            new PropertyMetadata(name: 'driverconfig', type: FieldType::SWITCH, optionsSource: 'connection:sql'),
            $text('table', 'The name of the auth table in the database [horde_users]'),
            $text('username_field', 'The name of the username field in the auth table [user_uid]'),
            $text('password_field', 'The name of the password field in the auth table [user_pass]'),
            $text('soft_expiration_field', 'The name of a field containing a UNIX timestamp. When a user logs in after the specified time, if \'passwd\' is installed, that user will be asked to change his or her password. This feature is disabled by default.'),
            $text('hard_expiration_field', 'The name of a field containing a UNIX timestamp. A user will not be able to log in after the specified time. This feature is disabled by default.'),
            new PropertyMetadata('soft_expiration_window', FieldType::INTEGER, 'This is how often, in days, the user must change his or her password. When the user\'s password is updated, the "soft" expiration is set this many days in the future. If not provided, the user\'s password will not expire by default.'),
            new PropertyMetadata('hard_expiration_window', FieldType::INTEGER, 'The number of days in the grace period the user has to change his or her password after it has expired. If not provided, the grace period will not expire.'),
            new PropertyMetadata(
                name: 'encryption',
                type: FieldType::ENUM,
                description: 'The password hashing algorithm to use',
                default: 'ssha',
                options: array_combine($algorithms, $algorithms),
                aliases: ['bcrypt' => 'crypt-blowfish'],
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'show_encryption',
                type: FieldType::BOOLEAN,
                description: 'Prepend the password algorithm to the password value?',
                default: false,
            ),
        ];
    }
}
