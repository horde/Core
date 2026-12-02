<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Admin\Resource;

use Horde\Core\Service\ApplicationService;
use Horde\Injector\Injector;
use Throwable;

/**
 * Discovers application provided admin resource providers by namespace.
 *
 * For each active application the scanner derives the conventional bundle
 * class name (Horde\<App>\<App>AdminResources)
 *
 * If that class exists and implements AdminResourceProviderBundle, registers every
 * provider it returns. Installing and activating an app is the registration.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class AppResourceProviderScanner
{
    public function __construct(
        private readonly ApplicationService $applications,
        private readonly Injector $injector,
    ) {}

    /**
     * Register every discovered app provider into the registry.
     *
     * A broken or incompatible bundle in one app is skipped so the rest of the catalog still serves.
     */
    public function registerInto(AdminResourceRegistry $registry): void
    {
        foreach ($this->discover() as $provider) {
            $registry->register($provider);
        }
    }

    /**
     * @return list<AdminResourceProvider>
     */
    public function discover(): array
    {
        $providers = [];

        foreach ($this->applications->listApplications() as $app) {
            if (empty($app['active'])) {
                continue;
            }

            $class = $this->bundleClass((string) ($app['name'] ?? ''));
            if ($class === null || !class_exists($class)) {
                continue;
            }

            try {
                $bundle = $this->injector->get($class);
                if (!$bundle instanceof AdminResourceProviderBundle) {
                    continue;
                }
                foreach ($bundle->providers() as $provider) {
                    if ($provider instanceof AdminResourceProvider) {
                        $providers[] = $provider;
                    }
                }
            } catch (Throwable) {
                // Skip an app whose bundle cannot be constructed or enumerated
                continue;
            }
        }

        return $providers;
    }

    /**
     * Derive the conventional bundle class for an application id.
     *
     * The namespace segment is the application id lower-cased with its first
     * letter upper-cased (mnemo -> Mnemo, IMP -> Imp). Returns null for an
     * empty or non-simple id.
     */
    private function bundleClass(string $appId): ?string
    {
        if ($appId === '' || !ctype_alnum($appId)) {
            return null;
        }

        $appNamespace = ucfirst(strtolower($appId));

        return 'Horde\\' . $appNamespace . '\\' . $appNamespace . 'AdminResources';
    }
}
