<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;

final class X509AuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'x509';
    }

    public function getDescription(): string
    {
        return 'X509 Client Certificates';
    }

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'username_field',
                type: FieldType::TEXT,
                description: 'The X509 field containing the username',
                required: true,
                default: 'SSL_CLIENT_S_DN_CN',
                nativeBooleans: true,
            ),
            new PropertyMetadata(
                name: 'password_source',
                type: FieldType::SWITCH,
                description: 'Where should Horde attempt to find user passwords?',
                required: true,
                default: 'none',
                options: [
                    'none' => 'Either no passwords are needed, or the           postauthenticate hook will provide them.',
                    'unified' => 'A single password will be used for all           users. ONLY USE THIS IF YOU KNOW WHAT YOU ARE DOING! YOUR SYSTEM MUST           BE PROPERLY SECURED!',
                ],
                conditionalFields: new ConditionalFields(
                    cases: [
                        'none' => [],
                        'unified' => [
                            new PropertyMetadata(
                                name: 'unified_password',
                                type: FieldType::TEXT,
                                description: 'The password to use.',
                                required: true,
                                nativeBooleans: true,
                            ),
                        ],
                    ],
                ),
                nativeBooleans: true,
            ),
        ];
    }
}
