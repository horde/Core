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

class HttpAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'http';
    }

    public function getDescription(): string
    {
        return 'HTTP (Basic Authentication/.htpasswd) authentication';
    }

    public function getFields(): array
    {
        $algorithms = [
            'aprmd5', 'crypt', 'crypt-blowfish', 'crypt-des', 'crypt-md5', 'crypt-sha256',
            'crypt-sha512', 'md5-base64', 'md5-hex', 'plain', 'sha', 'smd5', 'ssha',
        ];

        return [
            new PropertyMetadata(
                name: 'show_encryption',
                type: FieldType::BOOLEAN,
                description: 'Prepend the password algorithm to the password value?',
                default: true,
            ),
            new PropertyMetadata(
                name: 'htpasswd_file',
                type: FieldType::TEXT,
                description: 'The location of the htpasswd file containing the user names and passwords',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'encryption',
                type: FieldType::ENUM,
                description: 'The password hashing algorithm used in the htpasswd file',
                required: true,
                default: 'crypt-des',
                options: array_combine($algorithms, $algorithms),
                nativeBooleans: true,
            ),
        ];
    }
}
