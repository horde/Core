<?php

declare(strict_types=1);

namespace Horde\Core\Test\Integration\Uri;

use Horde\Core\Config\RegistryConfigLoader;
use Horde\Core\Config\ConfigLoader;
use Horde\Core\Config\State;
use Horde\Core\Assets\UrlSigner;
use Horde\Core\Config\RegistryState;
use Horde\Core\Uri\RouteMapperProvider;
use Horde\Core\Uri\UriBuilder;
use Horde\Core\Uri\UriBuilderInterface;
use Horde\Injector\Injector;
use Horde\Injector\TopLevel;
use Horde\Routes\Mapper;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class UriBuilderFactoryIntegrationTest extends TestCase
{
    private Injector $injector;

    protected function setUp(): void
    {
        $this->injector = new Injector(new TopLevel());

        $registryState = new RegistryState([
            'horde' => [
                'webroot' => '/horde',
                'staticuri' => '/horde/static',
            ],
            'kronolith' => [
                'webroot' => '/horde/kronolith',
            ],
        ]);

        $loader = $this->createStub(RegistryConfigLoader::class);
        $loader->method('load')->willReturn($registryState);
        $this->injector->setInstance(RegistryConfigLoader::class, $loader);

        $routeProvider = new class () implements RouteMapperProvider {
            public function getMapper(string $app): ?Mapper
            {
                return null;
            }
        };
        $this->injector->setInstance(RouteMapperProvider::class, $routeProvider);
    }

    #[Test]
    public function injectorResolvesUriBuilderInterface(): void
    {
        $builder = $this->injector->get(UriBuilderInterface::class);

        self::assertInstanceOf(UriBuilderInterface::class, $builder);
        self::assertInstanceOf(UriBuilder::class, $builder);
    }

    #[Test]
    public function factoryProducedBuilderResolvesRegistry(): void
    {
        $builder = $this->injector->get(UriBuilderInterface::class);
        $result = $builder->withAppWebroot('kronolith');

        self::assertSame('/horde/kronolith', $result->getPath());
    }

    #[Test]
    public function factoryProducedBuilderSupportsPsr7Chain(): void
    {
        $builder = $this->injector->get(UriBuilderInterface::class);
        $result = $builder
            ->withScheme('https')
            ->withHost('example.com')
            ->withAppWebroot('horde')
            ->withSlug('services')
            ->withPart('portal.php');

        self::assertInstanceOf(UriBuilder::class, $result);
        self::assertSame(
            'https://example.com/horde/services/portal.php',
            (string) $result
        );
    }

    #[Test]
    public function injectorReturnsSameInstance(): void
    {
        $first = $this->injector->get(UriBuilderInterface::class);
        $second = $this->injector->get(UriBuilderInterface::class);

        self::assertSame($first, $second);
    }

    #[Test]
    public function builderAndSignerUseTheSameLoadedConfiguration(): void
    {
        $conf = $GLOBALS['conf'] ?? null;
        $GLOBALS['conf'] = ['secret_key' => 'ignored-global-key'];
        try {
            $loader = $this->createMock(ConfigLoader::class);
            $loader->expects($this->exactly(2))->method('load')->with('horde')->willReturn(new State([
                'secret_key' => 'shared-loader-key',
                'urls' => ['hmac_lifetime' => 5],
                'use_ssl' => 1,
            ]));
            $this->injector->setInstance(ConfigLoader::class, $loader);
            $builder = $this->injector->get(UriBuilderInterface::class)
                ->withScheme('https')
                ->withHost('example.com')
                ->withAppWebroot('horde')
                ->withPart('page')
                ->withQuery('a=1&a=2')
                ->withFragment('section');
            $signer = $this->injector->get(UrlSigner::class);
            $now = 1700000000;
            $signed = $builder->withHmac($now);
            self::assertSame($signer->signUrl($builder, $now), (string) $signed);
            self::assertSame((string) $builder, $signer->verifySignedUrl($signed, $now + 300));
            self::assertFalse($signer->verifySignedUrl($signed, $now + 301));
        } finally {
            if ($conf === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $conf;
            }
        }
    }
}
