<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Admin\Resource;

use RuntimeException;
use Throwable;

/**
 * A normalized admin resource operation failure.
 *
 * Carries a stable error code from the admin REST vocabulary.
 *
 * The MCP transport can report as tools/call isError content.
 * This can be reused for REST API as well.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class AdminResourceException extends RuntimeException
{
    public const NOT_FOUND = 'NOT_FOUND';
    public const ALREADY_EXISTS = 'ALREADY_EXISTS';
    public const NOT_SUPPORTED = 'NOT_SUPPORTED';
    public const INVALID_REQUEST = 'INVALID_REQUEST';
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';

    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function notFound(string $message, ?Throwable $previous = null): self
    {
        return new self(self::NOT_FOUND, $message, $previous);
    }

    public static function alreadyExists(string $message, ?Throwable $previous = null): self
    {
        return new self(self::ALREADY_EXISTS, $message, $previous);
    }

    public static function notSupported(string $message, ?Throwable $previous = null): self
    {
        return new self(self::NOT_SUPPORTED, $message, $previous);
    }

    public static function invalidRequest(string $message, ?Throwable $previous = null): self
    {
        return new self(self::INVALID_REQUEST, $message, $previous);
    }
    public static function internalError(string $message, ?Throwable $previous = null): self
    {
        return new self(self::INTERNAL_ERROR, $message, $previous);
    }
}
