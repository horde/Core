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

namespace Horde\Core\Factory;

use Horde\Core\Assets\HmacUrlSigner;
use Horde\Core\Assets\NullUrlSigner;
use Horde\Core\Assets\UrlSigner;
use Horde\Core\Config\ConfigLoader;
use Horde\Injector\Injector;

class UrlSignerFactory
{
    public function create(Injector $injector): UrlSigner
    {
        $conf = $injector->get(ConfigLoader::class)->load('horde');
        $secret = $conf->get('secret_key');

        if ($secret === null || $secret === '') {
            return new NullUrlSigner();
        }

        $lifetime = (int) $conf->get('urls.hmac_lifetime', 30);

        return new HmacUrlSigner($secret, $lifetime);
    }
}
