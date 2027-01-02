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

class ImapAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'imap';
    }

    public function getDescription(): string
    {
        return 'IMAP authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'hostspec',
                type: FieldType::TEXT,
                description: 'The hostname or IP address of the server',
                required: true,
                default: 'localhost',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'port',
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
                default: 'tls',
                options: ['none' => 'none', 'tls' => 'tls', 'ssl' => 'ssl'],
                nativeBooleans: true,
            ),
        ];
    }
}
