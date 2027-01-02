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

class RadiusAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'radius';
    }

    public function getDescription(): string
    {
        return 'Radius authentication';
    }

    public function getFields(): array
    {
        $text = static fn (string $name, string $description, bool $required = false, ?string $default = null): PropertyMetadata => new PropertyMetadata(
            name: $name,
            type: FieldType::TEXT,
            description: $description,
            required: $required,
            default: $default,
            nativeBooleans: true,
        );

        return [
            $text('host', 'The RADIUS host to use (IP address or fully qualified hostname)', true, 'localhost'),
            new PropertyMetadata('port', FieldType::INTEGER, 'The port to use on the RADIUS server'),
            new PropertyMetadata(
                name: 'method',
                type: FieldType::ENUM,
                description: 'The RADIUS method to use for validating the request',
                required: true,
                default: 'PAP',
                options: [
                    'PAP' => 'PAP',
                    'CHAP_MD5' => 'CHAP_MD5 (not supported at the moment)',
                    'MSCHAPv1' => 'MSCHAPv1 (not supported at the moment)',
                    'MSCHAPv2' => 'MSCHAPv2 (not supported at the moment)',
                ],
                nativeBooleans: true,
            ),
            $text('nas', 'The RADIUS NAS identifier to use.'),
            $text('secret', 'The RADIUS shared secret string for the host. The RADIUS protocol ignores all but the leading 128 bytes of the shared secret.', true),
            new PropertyMetadata('retries', FieldType::INTEGER, 'The maximum number of repeated requests to make before giving up [3]'),
            $text('suffix', 'The domain name to add to unqualified user names'),
            new PropertyMetadata('timeout', FieldType::INTEGER, 'The timeout for receiving replies from the server (in seconds) [3]'),
        ];
    }
}
