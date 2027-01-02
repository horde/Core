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

class AutoAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'auto';
    }

    public function getDescription(): string
    {
        return 'Automatic authentication as a certain user';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'username',
                type: FieldType::TEXT,
                description: 'The username to authenticate everyone as',
                required: true,
                default: 'horde_user',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password',
                type: FieldType::TEXT,
                description: 'The password to use for the user\'s credentials',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'requestuser',
                type: FieldType::BOOLEAN,
                description: 'Allow username to be passed by GET, POST or cookie?',
                required: true,
                default: false,
            ),
        ];
    }
}
