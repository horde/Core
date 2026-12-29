<?php

/**
 * Factory for ServiceCredentialManager.
 *
 * @package Horde_Core
 */

declare(strict_types=1);

namespace Horde\Core\Service\Factory;

use Horde\Core\Service\NullServiceCredentialManager;
use Horde\Core\Service\ServiceCredentialManager;
use Horde\Core\Config\ConfigLoader;
use Horde\Injector\Injector;
use Horde_Injector;
use Throwable;

class ServiceCredentialManagerFactory
{
    public function create(Horde_Injector|Injector $injector): ServiceCredentialManager
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get(
            'service_credentials.manager_factory',
            '',
        );

        if ($factoryClass !== '' && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $manager = $injector->get($factoryClass)->create($injector);
                if ($manager instanceof ServiceCredentialManager) {
                    return $manager;
                }
            } catch (Throwable) {
                // Fall through to the explicit unavailable implementation.
            }
        }

        return new NullServiceCredentialManager();
    }
}
