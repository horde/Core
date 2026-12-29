<?php

declare(strict_types=1);

namespace Horde\Core\Factory;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Service\NullTokenGrantRepository;
use Horde\Core\Service\TokenGrantRepository;
use Horde\Injector\Injector;
use Throwable;

/** Factory for TokenGrantRepository - defaults to NullTokenGrantRepository. */
class TokenGrantRepositoryFactory
{
    public function create(Injector $injector): TokenGrantRepository
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get(
            'oauth_service.token_grant_repository_factory',
            '',
        );

        if ($factoryClass !== '' && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $repository = $injector->get($factoryClass)->create($injector);
                if ($repository instanceof TokenGrantRepository) {
                    return $repository;
                }
            } catch (Throwable) {
                // Fall through to the explicit unavailable implementation.
            }
        }

        return new NullTokenGrantRepository();
    }
}
