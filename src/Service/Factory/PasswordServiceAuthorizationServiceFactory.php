<?php

/**
 * Factory for PasswordServiceAuthorizationService.
 *
 * @package Horde_Core
 */

declare(strict_types=1);

namespace Horde\Core\Service\Factory;

use Horde\Core\Service\NullPasswordServiceAuthorizationService;
use Horde\Core\Service\PasswordServiceAuthorizationService;
use Horde\Core\Config\ConfigLoader;
use Horde\Injector\Injector;
use Horde_Injector;
use Throwable;

class PasswordServiceAuthorizationServiceFactory
{
    public function create(Horde_Injector|Injector $injector): PasswordServiceAuthorizationService
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get(
            'password_credentials.authorization_factory',
            '',
        );

        if ($factoryClass !== '' && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $service = $injector->get($factoryClass)->create($injector);
                if ($service instanceof PasswordServiceAuthorizationService) {
                    return $service;
                }
            } catch (Throwable) {
                // Fall through to the explicit unavailable implementation.
            }
        }

        return new NullPasswordServiceAuthorizationService();
    }
}
