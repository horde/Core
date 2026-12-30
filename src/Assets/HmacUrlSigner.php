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

use Horde\Url\Url;
use Psr\Http\Message\UriInterface;

class HmacUrlSigner implements UrlSigner
{
    public function __construct(
        private readonly string $secretKey,
        private readonly int $lifetimeMinutes = 30,
    ) {
    }

    public function signUrl(string|UriInterface|Url $url, ?int $now = null): string
    {
        $url = $url instanceof Url ? $url->toString(raw: true) : (string) $url;
        if ($url === '') {
            return $url;
        }

        [$url, $fragment] = self::splitFragment($url);
        $url = self::removeSignatureParams($url, true);
        $now ??= time();

        $separator = str_contains($url, '?') ? '&' : '?';
        $url .= $separator . '_t=' . $now . '&_h=';
        $url .= self::uriB64Encode(
            hash_hmac('sha1', $url, $this->secretKey, true)
        );

        return $url . $fragment;
    }

    public function verifySignedUrl(string|UriInterface|Url $data, ?int $now = null): string|false
    {
        $data = $data instanceof Url ? $data->toString(raw: true) : (string) $data;
        [$data, $fragment] = self::splitFragment($data);
        if (!str_contains($data, '?')) {
            return false;
        }
        $url = $this->verifySignature($data, $now);
        return $url === false ? false : $url . $fragment;
    }

    public function signQueryString(string $queryString, ?int $now = null): string
    {
        $now ??= time();

        $queryString = self::removeSignatureParams($queryString);
        $queryString .= ($queryString === '' ? '' : '&') . '_t=' . $now . '&_h=';

        return $queryString . self::uriB64Encode(
            hash_hmac('sha1', $queryString, $this->secretKey, true)
        );
    }

    public function verifySignedQueryString(string $data, ?int $now = null): bool
    {
        return $this->verifySignature($data, $now) !== false;
    }

    private function verifySignature(string $data, ?int $now): string|false
    {
        if (!preg_match('/(^|[?&])_t=(-?\d+)&_h=([A-Za-z0-9_-]+)$/D', $data, $matches, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        $prefix = substr($data, 0, $matches[3][1]);
        if (!hash_equals(self::uriB64Encode(hash_hmac('sha1', $prefix, $this->secretKey, true)), $matches[3][0])) {
            return false;
        }

        if ((int) $matches[2][0] + $this->lifetimeMinutes * 60 < ($now ?? time())) {
            return false;
        }

        return substr($data, 0, $matches[0][1]);
    }

    private static function splitFragment(string $url): array
    {
        $pos = strpos($url, '#');
        return $pos === false ? [$url, ''] : [substr($url, 0, $pos), substr($url, $pos)];
    }

    private static function removeSignatureParams(string $data, bool $isUrl = false): string
    {
        $pos = $isUrl ? strpos($data, '?') : false;
        if ($isUrl && $pos === false) {
            return $data;
        }
        $query = $isUrl ? substr($data, $pos + 1) : $data;
        $parameters = explode('&', $query);
        $remaining = array_filter($parameters, static function (string $parameter): bool {
            $name = urldecode(explode('=', $parameter, 2)[0]);
            return !preg_match('/^_(?:t|h)(?:\[|$)/', $name);
        });
        if (count($remaining) === count($parameters)) {
            return $data;
        }
        $query = implode('&', $remaining);
        if (!$isUrl) {
            return $query;
        }
        return substr($data, 0, $pos) . ($remaining === [] ? '' : '?' . $query);
    }

    private static function uriB64Encode(string $string): string
    {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($string));
    }
}
