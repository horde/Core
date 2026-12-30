<?php

declare(strict_types=1);

namespace Horde\Core\Test\Integration\Assets;

use Horde\Core\Assets\HmacUrlSigner;
use Horde\Core\Assets\NullUrlSigner;
use Horde\Core\Assets\UrlSigner;
use Horde\Core\Config\ConfigLoader;
use Horde\Core\Config\State;
use Horde\Core\Horde as CoreHorde;
use Horde\Injector\Injector;
use Horde\Injector\TopLevel;
use Horde\Url\Url;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class UrlSignerFactoryIntegrationTest extends TestCase
{
    private function injector(array $config): Injector
    {
        $loader = $this->createMock(ConfigLoader::class);
        $loader->expects($this->once())->method('load')->with('horde')->willReturn(new State($config));
        $injector = new Injector(new TopLevel());
        $injector->setInstance(ConfigLoader::class, $loader);
        return $injector;
    }

    #[Test]
    public function injectorResolvesHmacWhenSecretConfigured(): void
    {
        $GLOBALS['conf']['secret_key'] = 'ignored-global-key';

        try {
            $injector = $this->injector([
                'secret_key' => 'integration-test-key',
                'urls' => ['hmac_lifetime' => 30],
            ]);
            $signer = $injector->get(UrlSigner::class);

            self::assertInstanceOf(UrlSigner::class, $signer);
            self::assertInstanceOf(HmacUrlSigner::class, $signer);
            self::assertSame(
                (new HmacUrlSigner('integration-test-key'))->signUrl('/test', 1700000000),
                $signer->signUrl('/test', 1700000000),
            );
        } finally {
            unset($GLOBALS['conf']);
        }
    }

    #[Test]
    public function injectorResolvesNullWhenNoSecret(): void
    {
        unset($GLOBALS['conf']);

        $injector = $this->injector([]);
        $signer = $injector->get(UrlSigner::class);

        self::assertInstanceOf(NullUrlSigner::class, $signer);
    }

    #[Test]
    public function injectorReturnsSameInstance(): void
    {
        $injector = $this->injector(['secret_key' => 'test-key']);
        $first = $injector->get(UrlSigner::class);
        $second = $injector->get(UrlSigner::class);

        self::assertSame($first, $second);
    }

    #[Test]
    public function factoryProducedSignerWorksEndToEnd(): void
    {
        unset($GLOBALS['conf']);

        $injector = $this->injector([
            'secret_key' => 'e2e-test-key',
            'urls' => ['hmac_lifetime' => 5],
        ]);
        $signer = $injector->get(UrlSigner::class);

        $now = 1700000000;
        $signed = $signer->signUrl('/test/page', $now);
        $verified = $signer->verifySignedUrl($signed, $now);

        self::assertSame('/test/page', $verified);
        self::assertFalse($signer->verifySignedUrl($signed, $now + 301));
    }

    #[Test]
    public function staticApisUseTheConfiguredSignerService(): void
    {
        $conf = $GLOBALS['conf'] ?? null;
        $injector = $GLOBALS['injector'] ?? null;
        $GLOBALS['injector'] = $this->injector([
            'secret_key' => 'static-service-key',
            'urls' => ['hmac_lifetime' => 5],
        ]);
        $GLOBALS['conf'] = ['secret_key' => 'ignored-global-key'];
        try {
            $now = 1700000000;
            $original = '/app?a=1&b=2#section';
            $signer = new HmacUrlSigner('static-service-key', 5);
            $expected = $signer->signUrl($original, $now);
            foreach ([$original, new Url($original, false), new \Horde_Url($original, false)] as $url) {
                $signed = CoreHorde::signUrl($url, $now);
                self::assertSame($expected, (string) $signed);
                self::assertSame($expected, (string) \Horde::signUrl($url, $now));
                if (!is_string($url)) {
                    self::assertSame($url, $signed);
                }
            }
            unset($GLOBALS['conf']);
            self::assertSame($expected, \Horde::signUrl($original, $now));
            self::assertSame($original, CoreHorde::verifySignedUrl($expected, $now + 300));
            self::assertFalse(\Horde::verifySignedUrl($expected, $now + 301));
            $query = 'a=1&b=2';
            $signedQuery = $signer->signQueryString($query, $now);
            self::assertSame($signedQuery, CoreHorde::signQueryString($query, $now));
            self::assertSame($signedQuery, \Horde::signQueryString($query, $now));
            self::assertTrue(\Horde::verifySignedQueryString($signedQuery, $now));
            self::assertFalse(CoreHorde::verifySignedQueryString($signedQuery, $now + 301));
        } finally {
            if ($conf === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $conf;
            }
            if ($injector === null) {
                unset($GLOBALS['injector']);
            } else {
                $GLOBALS['injector'] = $injector;
            }
        }
    }

    #[Test]
    public function staticApisHonorAnOverriddenSignerWithoutMutatingUrls(): void
    {
        $conf = $GLOBALS['conf'] ?? null;
        $injector = $GLOBALS['injector'] ?? null;
        $GLOBALS['injector'] = new Injector(new TopLevel());
        $GLOBALS['injector']->setInstance(UrlSigner::class, new NullUrlSigner());
        $GLOBALS['conf'] = ['secret_key' => 'must-not-be-used'];
        try {
            foreach ([new Url('/app?a=1&_t=123', false), new \Horde_Url('/app?a=1&_t=123', false)] as $url) {
                $before = $url->toString(true);
                self::assertSame($url, \Horde::signUrl($url));
                self::assertSame($before, $url->toString(true));
                self::assertFalse($url->raw);
            }
            $url = new Url('/app?', false);
            $parameters = $url->parameters;
            self::assertSame($url, CoreHorde::signQueryString($url));
            self::assertSame($parameters, $url->parameters);
            self::assertFalse($url->raw);
            self::assertSame('/unsigned', \Horde::verifySignedUrl('/unsigned'));
            self::assertTrue(CoreHorde::verifySignedQueryString('a=1'));
        } finally {
            if ($conf === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $conf;
            }
            if ($injector === null) {
                unset($GLOBALS['injector']);
            } else {
                $GLOBALS['injector'] = $injector;
            }
        }
    }
}
