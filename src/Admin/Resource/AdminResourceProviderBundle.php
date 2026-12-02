<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Admin\Resource;

/**
 * An application's bundle of admin resource providers.
 *
 * An application participates in the admin MCP plane by shipping one class
 * that implements this interface at a conventional location in its
 * namespace
 *
 *     Horde\<App>\<App>AdminResources
 *
 * The class and its providers are resolved by Horde's injector, so the bundle
 * may receive dependencies through its constructor. It returns the resource
 * providers the application exposes to administrators.
 * An application may expose several resource types (e.g. mnemo -> notepads, notes) from one bundle.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
interface AdminResourceProviderBundle
{
    /**
     * The admin resource providers this application exposes.
     *
     * @return list<AdminResourceProvider>
     */
    public function providers(): array;
}
