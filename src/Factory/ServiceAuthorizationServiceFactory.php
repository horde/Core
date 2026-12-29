<?php

declare(strict_types=1);

namespace Horde\Core\Factory;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Service\NullServiceAuthorizationService;
use Horde\Core\Service\ServiceAuthorizationService;
use Horde\Injector\Injector;
use Throwable;

/** Factory for ServiceAuthorizationService - defaults to NullServiceAuthorizationService. */
class ServiceAuthorizationServiceFactory
{
    public function create(Injector $injector): ServiceAuthorizationService
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get(
            'oauth_service.authorization_factory',
            '',
        );

        if ($factoryClass !== '' && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $service = $injector->get($factoryClass)->create($injector);
                if ($service instanceof ServiceAuthorizationService) {
                    return $service;
                }
            } catch (Throwable) {
                // Fall through to the explicit unavailable implementation.
            }
        }

        return new NullServiceAuthorizationService();
    }
}
