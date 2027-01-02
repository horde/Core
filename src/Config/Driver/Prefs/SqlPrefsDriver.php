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

namespace Horde\Core\Config\Driver\Prefs;

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class SqlPrefsDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'Sql';
    }

    public function getDescription(): string
    {
        return 'SQL Database';
    }

    public function getType(): string
    {
        return 'prefs';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'driverconfig',
                type: FieldType::SWITCH,
                optionsSource: 'connection:sql',
                objectFields: [
                    new PropertyMetadata(
                        name: 'table',
                        type: FieldType::TEXT,
                        description: 'The name of the preference table in the database [horde_prefs]',
                        nativeBooleans: true,
                    ),
                ],
            ),
        ];
    }
}
