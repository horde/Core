<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */

namespace Horde\Core\Assets;

use Horde\Core\Factory\UrlSignerFactory;
use Horde\Injector\Attribute\Factory;
use Horde\Url\Url;
use Psr\Http\Message\UriInterface;

#[Factory(factory: UrlSignerFactory::class, method: 'create')]
interface UrlSigner
{
    /**
     * Replace _t/_h parameters with a timestamp and HMAC.
     * Fragments are preserved but are not authenticated.
     */
    public function signUrl(string|UriInterface|Url $url, ?int $now = null): string;

    /**
     * Verify a signed URL. Returns the original URL (without signature
     * params) on success, or false if verification fails.
     * A supplied fragment is preserved but is not authenticated.
     */
    public function verifySignedUrl(string|UriInterface|Url $data, ?int $now = null): string|false;

    /**
     * Sign a query string by appending or replacing _t and _h params.
     */
    public function signQueryString(string $queryString, ?int $now = null): string;

    /**
     * Verify a signed query string.
     */
    public function verifySignedQueryString(string $data, ?int $now = null): bool;
}
