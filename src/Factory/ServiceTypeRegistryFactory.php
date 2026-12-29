<?php

declare(strict_types=1);

namespace Horde\Core\Factory;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Service\InMemoryServiceTypeRegistry;
use Horde\Core\Service\ServiceTypeListProvider;
use Horde\Core\Service\ServiceTypeRegistry;
use Horde\Core\Config\RegistryConfigLoader;
use Horde\Injector\Injector;
use Throwable;

final class ServiceTypeRegistryFactory
{
    public function create(Injector $injector): ServiceTypeRegistry
    {
        $config = $injector->get(ConfigLoader::class)->load('horde');
        $factoryClass = (string) $config->get('service_types.registry_factory', '');

        if ($factoryClass !== ''
            && strtolower($factoryClass) !== 'null'
            && class_exists($factoryClass)
            && ltrim($factoryClass, '\\') !== self::class
        ) {
            try {
                $registry = $injector->get($factoryClass)->create($injector);
                if ($registry instanceof ServiceTypeRegistry) {
                    return $registry;
                }
            } catch (Throwable) {
                // Fall through to an empty registry.
            }
        }

        $registry = new InMemoryServiceTypeRegistry();
        $applications = $injector->get(RegistryConfigLoader::class)->load()->listApplications();

        foreach ($applications as $application) {
            $className = 'Horde\\' . ucfirst($application) . '\\ServiceTypes';
            if (!class_exists($className)
                || !is_subclass_of($className, ServiceTypeListProvider::class)
            ) {
                continue;
            }

            try {
                $provider = $injector->get($className);
                foreach ($provider->getServiceTypeList() as $type) {
                    $registry->register($type);
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $registry;
    }
}
