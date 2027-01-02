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
use Horde\PhpConfigFile\Schema\ValidationResult;

final class FilePrefsDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'File';
    }

    public function getDescription(): string
    {
        return 'Files';
    }

    public function getType(): string
    {
        return 'prefs';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'directory',
                type: FieldType::TEXT,
                description: 'Directory to store the preferences in.',
                required: true,
                nativeBooleans: true,
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        $errors = parent::validate($config)->getErrors();
        if (isset($config['directory']) && trim($config['directory']) === '') {
            $errors[] = 'Directory path cannot be empty';
        }

        return new ValidationResult($errors);
    }
}
