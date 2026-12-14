<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Test\Unit\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\Horde_Core_Auth_Application::class)]
class ApplicationListNamesTest extends TestCase
{
    private bool $hadInjector;

    private mixed $originalInjector;

    private bool $hadRegistry;

    private mixed $originalRegistry;

    protected function setUp(): void
    {
        $this->hadInjector = array_key_exists('injector', $GLOBALS);
        $this->originalInjector = $GLOBALS['injector'] ?? null;
        $this->hadRegistry = array_key_exists('registry', $GLOBALS);
        $this->originalRegistry = $GLOBALS['registry'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->hadInjector) {
            $GLOBALS['injector'] = $this->originalInjector;
        } else {
            unset($GLOBALS['injector']);
        }

        if ($this->hadRegistry) {
            $GLOBALS['registry'] = $this->originalRegistry;
        } else {
            unset($GLOBALS['registry']);
        }
    }

    #[Test]
    public function listsNamesForOnlyTheRequestedUsers(): void
    {
        $factory = $this->installIdentityFactory();
        $auth = $this->authWithUsers(['unused']);

        self::assertSame(
            ['alice' => 'ALICE', 'zoe' => 'ZOE'],
            $auth->listNames(['zoe', 'alice'])
        );
        self::assertSame(['zoe', 'alice'], $factory->created);
        self::assertFalse($auth->listUsersCalled);
    }

    #[Test]
    public function emptyUserListDoesNotFallBackToAllUsers(): void
    {
        $factory = $this->installIdentityFactory();
        $auth = $this->authWithUsers(['alice']);

        self::assertSame([], $auth->listNames([]));
        self::assertSame([], $factory->created);
        self::assertFalse($auth->listUsersCalled);
    }

    #[Test]
    public function omittedUserListStillListsAllUsers(): void
    {
        $factory = $this->installIdentityFactory();
        $auth = $this->authWithUsers(['zoe', 'alice']);

        self::assertSame(
            ['alice' => 'ALICE', 'zoe' => 'ZOE'],
            $auth->listNames()
        );
        self::assertSame(['zoe', 'alice'], $factory->created);
        self::assertTrue($auth->listUsersCalled);
    }

    #[Test]
    public function listUsersSortsApplicationProvidedIdsWhenRequested(): void
    {
        $GLOBALS['registry'] = new class () {
            public function callAppMethod(string $app, string $method): array
            {
                return ['zoe', 'alice'];
            }
        };
        $auth = new class () extends \Horde_Core_Auth_Application {
            public function __construct()
            {
                parent::__construct(['app' => 'imp']);
                $this->_appCapabilities = ['list'];
            }
        };

        self::assertSame(['alice', 'zoe'], $auth->listUsers(true));
    }

    private function installIdentityFactory(): object
    {
        $factory = new class () {
            public array $created = [];

            public function create(string $user): object
            {
                $this->created[] = $user;

                return new class ($user) {
                    public function __construct(private string $user)
                    {
                    }

                    public function getName(): string
                    {
                        return strtoupper($this->user);
                    }
                };
            }
        };

        $GLOBALS['injector'] = new class ($factory) {
            public function __construct(private object $factory)
            {
            }

            public function get(string $class): object
            {
                return $this->factory;
            }
        };

        return $factory;
    }

    private function authWithUsers(array $users): \Horde_Core_Auth_Application
    {
        return new class ($users) extends \Horde_Core_Auth_Application {
            public bool $listUsersCalled = false;

            public function __construct(private array $users)
            {
            }

            public function listUsers($sort = false)
            {
                $this->listUsersCalled = true;

                return $this->users;
            }
        };
    }
}
