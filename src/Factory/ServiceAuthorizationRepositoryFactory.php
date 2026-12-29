<?php

declare(strict_types=1);

namespace Horde\Core\Factory;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Service\NullServiceAuthorizationRepository;
use Horde\Core\Service\ServiceAuthorizationRepository;
use Horde\Injector\Injector;
use Throwable;

/** Factory for ServiceAuthorizationRepository - defaults to NullServiceAuthorizationRepository. */
class ServiceAuthorizationRepositoryFactory
{
    public function create(Injector $injector): ServiceAuthorizationRepository
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get(
            'oauth_service.authorization_repository_factory',
            '',
        );

        if ($factoryClass !== '' && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $repository = $injector->get($factoryClass)->create($injector);
                if ($repository instanceof ServiceAuthorizationRepository) {
                    return $repository;
                }
            } catch (Throwable) {
                // Fall through to the explicit unavailable implementation.
            }
        }

        return new NullServiceAuthorizationRepository();
    }
}
