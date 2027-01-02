<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class IpbasicAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'ipbasic';
    }

    public function getDescription(): string
    {
        return 'IP based authentication';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'blocks',
                type: FieldType::STRING_LIST,
                description: 'A list of CIDR masks which are allowed access',
                required: true,
            ),
        ];
    }
}
