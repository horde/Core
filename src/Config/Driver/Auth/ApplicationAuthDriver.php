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

/** Delegates authentication to another Horde application. */
class ApplicationAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'application';
    }

    public function getDescription(): string
    {
        return 'Let a Horde application handle authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'app',
                type: FieldType::ENUM,
                description: 'The application which is providing authentication',
                required: true,
                default: 'imp',
                optionsSource: 'configspecial:horde:apps',
                nativeBooleans: true,
            ),
        ];
    }
}
