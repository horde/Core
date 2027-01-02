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

class HttpRemoteAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'httpRemote';
    }

    public function getDescription(): string
    {
        return 'Remote HTTP Authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'url',
                type: FieldType::TEXT,
                description: 'The remote HTTP endpoint to authenticate against',
                required: true,
                nativeBooleans: true,
            ),
        ];
    }
}
