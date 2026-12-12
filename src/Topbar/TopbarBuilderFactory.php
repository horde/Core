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

namespace Horde\Core\Topbar;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Service\PermissionService;
use Horde\Core\Service\PrefsService;
use Horde\Core\Session\SessionAccess;
use Horde_Injector;
use Horde\Injector\Injector;
use Horde_Registry;

/**
 * Factory for TopbarBuilder.
 *
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */
class TopbarBuilderFactory
{
    public function create(Horde_Injector|Injector $injector): TopbarBuilder
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');

        return new TopbarBuilder(
            $injector->get(Horde_Registry::class),
            $injector->get(PrefsService::class),
            $injector->get(PermissionService::class),
            $injector->get(SessionAccess::class),
            !empty($config->get('oauth_login.show_connected_accounts', true)),
        );
    }
}
