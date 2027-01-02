<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class SmbclientAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'smbclient';
    }

    public function getDescription(): string
    {
        return 'SMB (smbclient) authentication';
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
                name: 'smbclient_path',
                type: FieldType::TEXT,
                description: 'The location of the smbclient program',
                required: true,
                default: '/usr/bin/smbclient',
                nativeBooleans: true,
            ),
        ];
    }
}
