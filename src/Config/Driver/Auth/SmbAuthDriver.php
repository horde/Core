<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class SmbAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'smb';
    }

    public function getDescription(): string
    {
        return 'SMB (smbauth extension) authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'hostspec',
                type: FieldType::TEXT,
                description: 'IP, DNS Name or NetBios Name of the SMB server to authenticate with',
                required: true,
                default: 'localhost',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'domain',
                type: FieldType::TEXT,
                description: 'The domain name to authenticate with',
                required: true,
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'group',
                type: FieldType::TEXT,
                description: 'Optional group name that the user must be a member of',
                nativeBooleans: true,
            ),
        ];
    }
}
