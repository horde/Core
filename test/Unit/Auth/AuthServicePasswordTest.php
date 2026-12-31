<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Auth;

use Horde\Auth\AccessPolicy;
use Horde\Auth\CredentialValidator;
use Horde\Auth\UserLifecycleManager;
use Horde\Core\Auth\AuthNotSupportedException;
use Horde\Core\Auth\AuthService;
use Horde\Core\Auth\IdentityBridgeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthService::class)]
class AuthServicePasswordTest extends TestCase
{
    public function testUpdatePasswordDelegatesToUserLifecycleManager(): void
    {
        $provider = $this->createMockForIntersectionOfInterfaces([
            CredentialValidator::class,
            UserLifecycleManager::class,
        ]);
        $provider->expects(self::once())
            ->method('updateUser')
            ->with('alice', ['password' => 'new-password']);

        $service = new AuthService(
            $provider,
            $this->createStub(AccessPolicy::class),
            $this->createStub(IdentityBridgeService::class),
        );
        $service->updatePassword('alice', 'new-password');
    }

    public function testUpdatePasswordRejectsUnsupportedBackend(): void
    {
        $service = new AuthService(
            $this->createStub(CredentialValidator::class),
            $this->createStub(AccessPolicy::class),
            $this->createStub(IdentityBridgeService::class),
        );

        $this->expectException(AuthNotSupportedException::class);
        $service->updatePassword('alice', 'new-password');
    }
}
