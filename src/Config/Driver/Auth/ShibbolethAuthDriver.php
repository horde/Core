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

class ShibbolethAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'shibboleth';
    }

    public function getDescription(): string
    {
        return 'Shibboleth Authentication';
    }

    public function getFields(): array
    {
        $text = static fn (string $name, string $description): PropertyMetadata => new PropertyMetadata(
            name: $name,
            type: FieldType::TEXT,
            description: $description,
            nativeBooleans: true,
        );

        return [
            new PropertyMetadata(
                name: 'username_header',
                type: FieldType::TEXT,
                description: 'The HTTP header holding the username',
                required: true,
                default: 'REMOTE_USER',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password_holder',
                type: FieldType::SWITCH,
                description: 'Where should we get the password for hordeauth from?',
                required: true,
                default: 'none',
                options: [
                    'none' => 'No passwords',
                    'header' => 'HTTP Header',
                    'preferences' => 'Horde Preferences',
                ],
                conditionalFields: new ConditionalFields([
                    'none' => [],
                    'header' => [$text('password_header', 'The HTTP header holding the password')],
                    'preferences' => [$text('password_preference', 'The Horde preference that contains the password')],
                ]),
                nativeBooleans: true,
            ),
        ];
    }
}
