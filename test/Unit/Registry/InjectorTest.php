<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Test\Unit\Registry;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\DefaultInjectorBindings;
use Horde\Core\Factory\HordeRegistryFactory;
use Horde\Core\Middleware\HordeCore;
use Horde\Injector\Injector;
use Horde\Injector\NotFoundException;
use Horde\Injector\TopLevel;
use Horde_Autoloader;
use Horde_Injector;
use Horde_Registry;
use Horde_Registry_Api;
use Horde_Registry_Application;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use stdClass;

#[CoversClass(Horde_Registry::class)]
#[CoversClass(Horde_Registry_Api::class)]
#[CoversClass(Horde_Registry_Application::class)]
#[CoversClass(HordeRegistryFactory::class)]
#[CoversClass(DefaultInjectorBindings::class)]
#[CoversClass(HordeCore::class)]
class InjectorTest extends TestCase
{
    private array $savedGlobals;

    protected function setUp(): void
    {
        $this->savedGlobals = array_intersect_key(
            $GLOBALS,
            array_flip(['injector', 'registry', '__autoloader'])
        );
        unset($GLOBALS['injector'], $GLOBALS['registry'], $GLOBALS['__autoloader']);

        foreach ([
            'Horde\\Registryinjectorpsr4test\\Application' => InjectionApplication::class,
            'Horde\\Registryinjectorpsr4test\\Api' => InjectionApi::class,
            'Registryinjectorlegacytest_Application' => InjectionApplication::class,
            'Registryinjectorlegacytest_Api' => InjectionApi::class,
        ] as $alias => $class) {
            if (!class_exists($alias, false)) {
                class_alias($class, $alias);
            }
        }
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['injector'], $GLOBALS['registry'], $GLOBALS['__autoloader']);
        foreach ($this->savedGlobals as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    public function testApplicationReceivesExplicitInjectorBeforeBootstrap(): void
    {
        $injector = new Injector(new TopLevel());
        $globalInjector = new Injector(new TopLevel());
        $GLOBALS['injector'] = $globalInjector;
        $GLOBALS['registry'] = $this->registry('registryinjectorlegacytest');

        $application = new InjectionApplication('registryinjectorlegacytest', $injector);

        $this->assertSame($injector, $application->bootstrapInjector);
        $this->assertSame($injector, $this->injectorOf($application));
        $this->assertSame($globalInjector, $GLOBALS['injector']);
    }

    public function testApplicationFallsBackToCurrentGlobalInjector(): void
    {
        $first = new Injector(new TopLevel());
        $GLOBALS['injector'] = $first;
        $GLOBALS['registry'] = $this->registry('registryinjectorlegacytest');

        $application = new InjectionApplication('registryinjectorlegacytest');
        $this->assertSame($first, $application->bootstrapInjector);

        $second = new Injector(new TopLevel());
        $GLOBALS['injector'] = $second;
        $this->assertSame($second, $this->injectorOf($application));
    }

    public function testApiReceivesExplicitInjectorWithoutGlobalInjector(): void
    {
        $injector = new Injector(new TopLevel());
        $api = new InjectionApi($injector);

        $this->assertSame($injector, $this->injectorOf($api));
        $this->assertArrayNotHasKey('injector', $GLOBALS);
    }

    public function testApiWithoutInjectorDefersGlobalFallback(): void
    {
        $api = new InjectionApi();
        $this->assertSame(['ping'], $api->methods());

        $legacyStub = new stdClass();
        $GLOBALS['injector'] = $legacyStub;
        $this->assertSame($legacyStub, $this->injectorOf($api));

        $injector = new Injector(new TopLevel());
        $GLOBALS['injector'] = $injector;
        $this->assertSame($injector, $this->injectorOf($api));
    }

    public function testApiExplicitInjectorTakesPrecedenceOverGlobal(): void
    {
        $injector = new Injector(new TopLevel());
        $globalInjector = new Injector(new TopLevel());
        $GLOBALS['injector'] = $globalInjector;
        $api = new InjectionApi($injector);

        $this->assertSame($injector, $this->injectorOf($api));
        $this->assertSame($globalInjector, $GLOBALS['injector']);
        $this->assertSame(['ping'], $api->methods());
    }

    public function testApiAutowiringInjectsResolvingContainer(): void
    {
        $injector = new Injector(new TopLevel());

        $api = $injector->get(InjectionApi::class);

        $this->assertSame($injector, $this->injectorOf($api));
        $this->assertArrayNotHasKey('injector', $GLOBALS);
    }

    #[DataProvider('constructorInjectors')]
    public function testRegistryConstructorSelectsInjectorOnce(
        bool $provided,
        bool $global
    ): void {
        $injector = new Injector(new TopLevel());
        $injector->bindImplementation(ConfigLoader::class, stdClass::class);
        $binding = $injector->getBinder(ConfigLoader::class);
        $globalInjector = new Injector(new TopLevel());
        if ($global) {
            $GLOBALS['injector'] = $provided ? $globalInjector : $injector;
        }

        try {
            new BootstrapProbeRegistry(0, [], $provided ? $injector : null);
            $this->fail('Expected to stop before loading application configuration');
        } catch (BootstrapStopped) {
        }

        $registry = $GLOBALS['registry'];
        $selected = $GLOBALS['injector'];
        $this->assertSame($selected, $this->injectorOf($registry));
        $this->assertSame($selected, $selected->get(Injector::class));
        $this->assertSame($selected, $selected->get(Horde_Injector::class));
        $this->assertSame($registry, $selected->get(Horde_Registry::class));
        if ($provided || $global) {
            $this->assertSame($injector, $selected);
            $this->assertSame($binding, $selected->getBinder(ConfigLoader::class));
        } else {
            $this->assertInstanceOf(HordeRegistryFactory::class, $selected->getBinder(Horde_Registry::class));
        }
    }

    public static function constructorInjectors(): array
    {
        return [
            'explicit without global' => [true, false],
            'explicit overrides global' => [true, true],
            'legacy global' => [false, true],
            'classic creates injector' => [false, false],
        ];
    }

    public function testAppInitReusesSuppliedInjectorsRegistryInsteadOfGlobal(): void
    {
        $injector = new Injector(new TopLevel());
        $application = (new ReflectionClass(Horde_Registry_Application::class))->newInstanceWithoutConstructor();
        $registry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getApiInstance'])
            ->getMock();
        $registry->expects($this->exactly(2))->method('getApiInstance')
            ->with('turba', 'application')
            ->willReturn($application);
        $injector->setInstance(Horde_Registry::class, $registry);

        $foreignRegistry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getApiInstance'])
            ->getMock();
        $foreignRegistry->expects($this->never())->method('getApiInstance');
        $GLOBALS['registry'] = $foreignRegistry;
        $GLOBALS['injector'] = new Injector(new TopLevel());

        $this->assertSame($application, Horde_Registry::appInit('turba', [], $injector));
        unset($GLOBALS['injector'], $GLOBALS['registry']);
        $this->assertSame($application, Horde_Registry::appInit('turba', [], $injector));
        $this->assertSame($injector, $GLOBALS['injector']);
        $this->assertSame($registry, $GLOBALS['registry']);
    }

    public function testAppInitWithoutInjectorPreservesGlobalRegistryShortcut(): void
    {
        $application = (new ReflectionClass(Horde_Registry_Application::class))->newInstanceWithoutConstructor();
        $registry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getApiInstance'])
            ->getMock();
        $registry->expects($this->once())->method('getApiInstance')
            ->with('turba', 'application')
            ->willReturn($application);
        $GLOBALS['registry'] = $registry;

        $this->assertSame($application, Horde_Registry::appInit('turba'));
    }

    public function testAppInitPassesUnboundInjectorIntoNewRegistry(): void
    {
        $injector = $this->getMockBuilder(Injector::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['hasInstance', 'setInstance', 'get'])
            ->getMock();
        $injector->expects($this->once())->method('hasInstance')
            ->with(Horde_Registry::class)->willReturn(false);
        $injector->expects($this->never())->method('get');
        $injector->expects($this->exactly(3))->method('setInstance')
            ->willReturnCallback(function (string $class, mixed $instance) use ($injector): Injector {
                if ($class === Horde_Registry::class) {
                    $this->assertInstanceOf(Horde_Registry::class, $instance);
                    $this->assertSame($injector, $this->injectorOf($instance));
                    $this->assertSame($injector, $GLOBALS['injector']);
                    throw new BootstrapStopped();
                }
                $this->assertContains($class, [Injector::class, Horde_Injector::class]);
                $this->assertSame($injector, $instance);
                return $injector;
            });
        $GLOBALS['injector'] = new Injector(new TopLevel());
        $foreignRegistry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getApiInstance'])
            ->getMock();
        $foreignRegistry->expects($this->never())->method('getApiInstance');
        $GLOBALS['registry'] = $foreignRegistry;

        $this->expectException(BootstrapStopped::class);
        Horde_Registry::appInit('turba', [], $injector);
    }

    public function testRegistryFactoryRetainsCallerScopeDuringBootstrap(): void
    {
        $injector = new BootstrapProbeInjector(new TopLevel());
        (new DefaultInjectorBindings())->register($injector);
        $GLOBALS['injector'] = new Injector(new TopLevel());

        try {
            $injector->get(Horde_Registry::class);
            $this->fail('Expected to stop after registering Registry');
        } catch (NotFoundException $exception) {
            $this->assertInstanceOf(BootstrapStopped::class, $exception->getPrevious());
        }

        $this->assertSame($injector->registry, $GLOBALS['registry']);
        $this->assertSame($injector, $GLOBALS['injector']);
        $this->assertSame($injector, $this->injectorOf($injector->registry));
        $this->assertSame($injector->registry, $injector->get(Horde_Registry::class));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHordeCoreInitializesWithItsSuppliedInjector(): void
    {
        if (!class_exists('Horde_Application', false)) {
            class_alias(InjectionApplication::class, 'Horde_Application');
        }
        $injector = new Injector(new TopLevel());
        $application = (new ReflectionClass(Horde_Registry_Application::class))->newInstanceWithoutConstructor();
        $registry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getApiInstance', 'pushApp'])
            ->getMock();
        $registry->expects($this->once())->method('getApiInstance')
            ->with('horde', 'application')->willReturn($application);
        $registry->expects($this->once())->method('pushApp')
            ->with('registryinjectorlegacytest')->willReturn(true);
        $injector->setInstance(Horde_Registry::class, $registry);
        $GLOBALS['injector'] = new Injector(new TopLevel());

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('withAttribute')->willReturn($request);
        $request->method('getAttribute')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => [
                'app' => 'registryinjectorlegacytest',
                'stack' => [HordeCore::class],
            ][$name] ?? $default
        );

        $response = (new HordeCore($injector))->process(
            $request,
            $this->createStub(RequestHandlerInterface::class)
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame($injector, $GLOBALS['injector']);
        $this->assertSame($registry, $GLOBALS['registry']);
    }

    #[DataProvider('registryObjects')]
    public function testRegistryForwardsInjectorAndPreservesCachedObject(
        string $app,
        string $type,
        string $expectedClass
    ): void {
        $injector = new Injector(new TopLevel());
        $injector->setInstance('Horde_Autoloader', $this->createStub(Horde_Autoloader::class));
        $registry = $this->registry($app, $injector);
        $GLOBALS['registry'] = $registry;

        $object = $registry->getApiInstance($app, $type);

        $this->assertInstanceOf($expectedClass, $object);
        $this->assertSame($injector, $this->injectorOf($object));
        if ($object instanceof InjectionApplication) {
            $this->assertSame($injector, $object->bootstrapInjector);
        }

        $replacement = new Injector(new TopLevel());
        $GLOBALS['injector'] = $replacement;
        $this->assertSame($object, $registry->getApiInstance($app, $type));
        $this->assertSame($injector, $this->injectorOf($object));
        $this->assertSame($replacement, $GLOBALS['injector']);
    }

    public static function registryObjects(): array
    {
        return [
            'PSR-4 application' => ['registryinjectorpsr4test', 'application', InjectionApplication::class],
            'PSR-4 API' => ['registryinjectorpsr4test', 'api', InjectionApi::class],
            'legacy application' => ['registryinjectorlegacytest', 'application', InjectionApplication::class],
            'legacy API' => ['registryinjectorlegacytest', 'api', InjectionApi::class],
            'base application fallback' => ['registryinjectorfallbacktest', 'application', Horde_Registry_Application::class],
            'base API fallback' => ['registryinjectorfallbacktest', 'api', Horde_Registry_Api::class],
        ];
    }

    private function registry(string $app, ?Injector $injector = null): Horde_Registry
    {
        $class = new ReflectionClass(Horde_Registry::class);
        $registry = $class->newInstanceWithoutConstructor();
        $class->getProperty('_injector')->setValue($registry, $injector);
        $registry->applications[$app] = [
            'fileroot' => __DIR__,
            'templates' => __DIR__,
        ];
        return $registry;
    }

    private function injectorOf(Horde_Registry|Horde_Registry_Application|Horde_Registry_Api $object): mixed
    {
        return (new ReflectionMethod($object, '_getInjector'))->invoke($object);
    }
}

class BootstrapStopped extends RuntimeException
{
}

class BootstrapProbeRegistry extends Horde_Registry
{
    public function importConfig($app)
    {
        throw new BootstrapStopped();
    }
}

class BootstrapProbeInjector extends Injector
{
    public ?Horde_Registry $registry = null;

    public function createChildInjector(): Injector
    {
        throw new RuntimeException('Registry must use the caller injector, not a child');
    }

    public function setInstance(string $interface, $instance): Injector
    {
        parent::setInstance($interface, $instance);
        if ($interface === Horde_Registry::class) {
            $this->registry = $instance;
            $this->get(Horde_Registry::class);
            throw new BootstrapStopped();
        }
        return $this;
    }
}

class InjectionApplication extends Horde_Registry_Application
{
    public mixed $bootstrapInjector = null;

    protected function _bootstrap(): void
    {
        $this->bootstrapInjector = $this->_getInjector();
    }
}

class InjectionApi extends Horde_Registry_Api
{
    public function ping(): string
    {
        return 'pong';
    }
}
