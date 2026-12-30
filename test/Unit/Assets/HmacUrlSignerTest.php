<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Assets;

use Horde\Core\Assets\HmacUrlSigner;
use Horde\Core\Assets\UrlSigner;
use Horde\Core\Horde as CoreHorde;
use Horde\Http\Uri;
use Horde\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HmacUrlSigner::class)]
class HmacUrlSignerTest extends TestCase
{
    private HmacUrlSigner $signer;
    private string $secret = 'test-secret-key-2026';

    protected function setUp(): void
    {
        $this->signer = new HmacUrlSigner($this->secret, 30);
    }

    #[Test]
    public function implementsUrlSigner(): void
    {
        self::assertInstanceOf(UrlSigner::class, $this->signer);
    }

    #[Test]
    public function signUrlAppendsParams(): void
    {
        $signed = $this->signer->signUrl('/app/page', 1700000000);

        self::assertStringContainsString('?_t=1700000000', $signed);
        self::assertStringContainsString('&_h=', $signed);
    }

    #[Test]
    public function signUrlWithExistingQuery(): void
    {
        $signed = $this->signer->signUrl('/app/page?foo=bar', 1700000000);

        self::assertStringContainsString('&_t=1700000000', $signed);
        self::assertStringContainsString('&_h=', $signed);
        self::assertStringNotContainsString('?_t=', $signed);
    }

    #[Test]
    public function signEmptyUrlReturnsEmpty(): void
    {
        self::assertSame('', $this->signer->signUrl(''));
    }

    #[Test]
    public function signAndVerifyRoundTrip(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signUrl('/app/page', $now);
        $result = $this->signer->verifySignedUrl($signed, $now);

        self::assertSame('/app/page', $result);
    }

    #[Test]
    public function signAndVerifyWithQuery(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signUrl('/app/page?action=do', $now);
        $result = $this->signer->verifySignedUrl($signed, $now);

        self::assertSame('/app/page?action=do', $result);
    }

    #[Test]
    public function verifyRejectsTamperedUrl(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signUrl('/app/page', $now);
        $tampered = str_replace('/app/page', '/evil/page', $signed);

        self::assertFalse($this->signer->verifySignedUrl($tampered, $now));
    }

    #[Test]
    public function verifyRejectsExpiredUrl(): void
    {
        $signTime = 1700000000;
        $signed = $this->signer->signUrl('/app/page', $signTime);

        $expired = $signTime + (31 * 60);
        self::assertFalse($this->signer->verifySignedUrl($signed, $expired));
    }

    #[Test]
    public function verifyAcceptsWithinLifetime(): void
    {
        $signTime = 1700000000;
        $signed = $this->signer->signUrl('/app/page', $signTime);

        $withinLifetime = $signTime + (29 * 60);
        self::assertSame('/app/page', $this->signer->verifySignedUrl($signed, $withinLifetime));
    }

    #[Test]
    public function verifyRejectsNoSignature(): void
    {
        self::assertFalse($this->signer->verifySignedUrl('/app/page'));
    }

    #[Test]
    public function signQueryStringRoundTrip(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signQueryString('action=do&id=5', $now);
        $result = $this->signer->verifySignedQueryString($signed, $now);

        self::assertTrue($result);
    }

    #[Test]
    public function verifyQueryStringRejectsTampered(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signQueryString('action=do&id=5', $now);
        $tampered = str_replace('action=do', 'action=evil', $signed);

        self::assertFalse($this->signer->verifySignedQueryString($tampered, $now));
    }

    #[Test]
    public function verifyQueryStringRejectsExpired(): void
    {
        $signTime = 1700000000;
        $signed = $this->signer->signQueryString('action=do', $signTime);

        $expired = $signTime + (31 * 60);
        self::assertFalse($this->signer->verifySignedQueryString($signed, $expired));
    }

    #[Test]
    public function verifyQueryStringRejectsNoSignature(): void
    {
        self::assertFalse($this->signer->verifySignedQueryString('action=do'));
    }

    #[Test]
    public function customLifetime(): void
    {
        $signer = new HmacUrlSigner($this->secret, 60);
        $signTime = 1700000000;
        $signed = $signer->signUrl('/app/page', $signTime);

        $at59min = $signTime + (59 * 60);
        self::assertSame('/app/page', $signer->verifySignedUrl($signed, $at59min));

        $at61min = $signTime + (61 * 60);
        self::assertFalse($signer->verifySignedUrl($signed, $at61min));
    }

    #[Test]
    public function differentKeysProduceDifferentSignatures(): void
    {
        $signer2 = new HmacUrlSigner('different-key', 30);
        $now = 1700000000;

        $signed1 = $this->signer->signUrl('/app/page', $now);
        $signed2 = $signer2->signUrl('/app/page', $now);

        self::assertNotSame($signed1, $signed2);
    }

    #[Test]
    public function crossKeyVerificationFails(): void
    {
        $signer2 = new HmacUrlSigner('different-key', 30);
        $now = 1700000000;

        $signed = $this->signer->signUrl('/app/page', $now);
        self::assertFalse($signer2->verifySignedUrl($signed, $now));
    }

    public static function urlEdgeCases(): array
    {
        return [
            'query-only' => ['?foo=bar'],
            'empty query-only' => ['?'],
            'empty query' => ['/app?'],
            'zero path' => ['0'],
            'fragment' => ['/app#section'],
            'query and fragment' => ['/app?a=1#section?other=2'],
            'fragment-only' => ['#section'],
            'empty fragment' => ['/app#'],
            'raw query' => ['/app?a=1&a=2&x=%2f&empty=&flag'],
        ];
    }

    #[Test]
    #[DataProvider('urlEdgeCases')]
    public function edgeCasesRemainInterchangeableWithLegacyApis(string $url): void
    {
        $conf = $GLOBALS['conf'] ?? null;
        $GLOBALS['conf'] = ['secret_key' => $this->secret, 'urls' => ['hmac_lifetime' => 30]];
        try {
            $now = 1700000000;
            $signed = $this->signer->signUrl($url, $now);
            self::assertSame($signed, \Horde::signUrl($url, $now));
            self::assertSame($signed, CoreHorde::signUrl($url, $now));
            self::assertSame($url, $this->signer->verifySignedUrl($signed, $now));
            self::assertSame($url, \Horde::verifySignedUrl($signed, $now));
            self::assertSame($url, CoreHorde::verifySignedUrl($signed, $now));
        } finally {
            if ($conf === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $conf;
            }
        }
    }

    #[Test]
    public function fragmentsArePreservedButNotAuthenticated(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signUrl('/app?a=1#section', $now);
        self::assertSame(
            $this->signer->signUrl('/app?a=1', $now) . '#section',
            $signed,
        );
        self::assertSame('/app?a=1', $this->signer->verifySignedUrl(explode('#', $signed, 2)[0], $now));
        self::assertSame('/app?a=1#changed', $this->signer->verifySignedUrl(str_replace('#section', '#changed', $signed), $now));
    }

    #[Test]
    public function repeatedSigningReplacesSignatureWithoutReencodingQuery(): void
    {
        $now = 1700000000;
        $url = '/app?a=1&a=2&x=%2f&empty=&flag#section';
        $signed = $this->signer->signUrl($url, $now);
        $resigned = $this->signer->signUrl($signed, $now + 1);
        self::assertSame($this->signer->signUrl($url, $now + 1), $resigned);
        self::assertSame($url, $this->signer->verifySignedUrl($resigned, $now + 1));
        self::assertSame(
            $this->signer->signUrl('/app?a=1', $now),
            $this->signer->signUrl('/app?_t=old&a=1&%5Fh=old&_t[]=old', $now),
        );
    }

    #[Test]
    public function repeatedQuerySigningReplacesSignature(): void
    {
        $now = 1700000000;
        $query = 'a=1&a=2&x=%2f';
        $signed = $this->signer->signQueryString($query, $now);
        $resigned = $this->signer->signQueryString($signed, $now + 1);
        self::assertSame($this->signer->signQueryString($query, $now + 1), $resigned);
        self::assertTrue($this->signer->verifySignedQueryString($resigned, $now + 1));
    }

    #[Test]
    public function emptyQuerySignaturesWorkWithoutALeadingSeparator(): void
    {
        $now = 1700000000;
        $signed = $this->signer->signQueryString('', $now);
        self::assertStringStartsWith('_t=', $signed);
        self::assertTrue($this->signer->verifySignedQueryString($signed, $now));
        self::assertSame($this->signer->signQueryString('', $now + 1), $this->signer->signQueryString($signed, $now + 1));
    }

    #[Test]
    public function objectInputsAreRenderedRawWithoutMutation(): void
    {
        $now = 1700000000;
        $uri = new Uri('/app?a=1&b=2#section');
        $url = new Url('/app?a=1&b=2#section', false);
        $signed = $this->signer->signUrl($uri, $now);
        self::assertSame($signed, $this->signer->signUrl($url, $now));
        self::assertSame('/app?a=1&b=2#section', (string) $uri);
        self::assertFalse($url->raw);
        self::assertSame('/app?a=1&b=2#section', $this->signer->verifySignedUrl(new Uri($signed), $now));
        self::assertSame('/app?a=1&b=2#section', $this->signer->verifySignedUrl(new Url($signed, false), $now));
    }

    #[Test]
    public function preservesLegacyGoldenSignaturesAndExpiryBoundary(): void
    {
        $signer = new HmacUrlSigner('abcdefghijklmnopqrstuvwxyz', 30);
        $now = 1000000000;
        $signed = 'http://www.example.com?_t=1000000000&_h=UcbwFn6pLKHh2U35cK-GHwGT6_Q';
        self::assertSame($signed, $signer->signUrl('http://www.example.com', $now));
        self::assertSame('http://www.example.com', $signer->verifySignedUrl($signed, $now + 1800));
        self::assertFalse($signer->verifySignedUrl($signed, $now + 1801));
        self::assertSame(
            'foo=42&bar=xyz&_t=1000000000&_h=Zt9M0io4vBpM2dA2gMpiPiDKTUA',
            $signer->signQueryString('foo=42&bar=xyz', $now),
        );
    }

    #[Test]
    public function rejectsMalformedTimestampWithoutWarnings(): void
    {
        foreach (['/app?_h=', '/app?_t[]=1700000000&_h=', '/app?_t=invalid&_h='] as $prefix) {
            $hmac = rtrim(strtr(base64_encode(hash_hmac('sha1', $prefix, $this->secret, true)), '+/', '-_'), '=');
            self::assertFalse($this->signer->verifySignedUrl($prefix . $hmac, 1700000000));
        }
    }
}
