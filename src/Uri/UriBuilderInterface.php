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

namespace Horde\Core\Uri;

use Horde\Core\Factory\UriBuilderFactory;
use Horde\Injector\Attribute\Factory;
use Horde\Url\Url;
use Psr\Http\Message\UriInterface;
use LogicException;

#[Factory(factory: UriBuilderFactory::class, method: 'create')]
interface UriBuilderInterface extends UriInterface
{
    public function withAppWebroot(string $app): static;

    public function withThemesUri(string $app): static;

    public function withJsUri(string $app): static;

    public function withStaticUri(): static;

    public function withNamedRoute(string $app, string $name, array $params = []): static;

    public function withQueryParams(array $params): static;

    public function withSlug(string $slug): static;

    public function withPart(string $part): static;

    /**
     * Sign the completed URI.
     *
     * Fragments are ignored both by the signer and the verifier.
     *
     * Without a configured secret, returns an unchanged clone.
     * @throws LogicException If no configuration state was supplied.
     */
    public function withHmac(?int $now = null): static;

    /**
     * Convert to a Horde URL, re-signing authenticated URLs if raw bytes change.
     * The original timestamp is preserved, including for expired links.
     * @throws LogicException If re-signing needs an unavailable secret or
     * the source signature is invalid.
     */
    public function toHordeUrl(): Url;
}
