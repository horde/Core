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

namespace Horde\Core\Config\Driver\Alarms;

use Horde\Core\Config\Driver\AbstractDriver;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;
use Horde\PhpConfigFile\Schema\ValidationResult;

final class SqlAlarmsDriver extends AbstractDriver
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
        return 'alarms';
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
                        description: 'The name of the alarm table in the database [horde_alarms]',
                        nativeBooleans: true,
                    ),
                ],
            ),
            new PropertyMetadata(
                name: 'ttl',
                type: FieldType::INTEGER,
                description: 'How often should the applications be queried for new alarms, in seconds?',
                required: true,
                default: 300,
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        $errors = parent::validate($config)->getErrors();
        if (isset($config['ttl']) && $config['ttl'] < 1) {
            $errors[] = 'TTL must be at least 1 second';
        }

        return new ValidationResult($errors);
    }
}
