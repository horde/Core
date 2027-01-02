<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class LoginAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'login';
    }

    public function getDescription(): string
    {
        return 'Login (su) authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'location',
                type: FieldType::TEXT,
                description: 'Location of the su binary',
                required: true,
                default: '/bin/su',
                nativeBooleans: true,
            ),
        ];
    }
}
