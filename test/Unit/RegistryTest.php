<?php

declare(strict_types=1);

/**
 * Copyright 2011-2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */

namespace Horde\Core\Test\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Horde\Core\Config\LegacyMergedConfig;
use Horde\Core\Config\State;
use Horde\Core\Test\Stub\Registryconfig as RegistryconfigStub;
use Horde_Injector;
use Horde_Injector_TopLevel;
use Horde_Registry;
use Horde_Registry_Hordeconfig;
use Horde_Registry_Hordeconfig_Merged;
use Horde_Registry_Registryconfig;
use ReflectionClass;

/**
 * Tests for Horde_Registry.
 *
 * @author   Michael Slusarz <slusarz@horde.org>
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */
#[CoversClass(Horde_Registry_Registryconfig::class)]
#[CoversClass(Horde_Registry_Hordeconfig::class)]
#[CoversClass(Horde_Registry_Hordeconfig_Merged::class)]
#[CoversClass(Horde_Registry::class)]
class RegistryTest extends TestCase
{
    protected string $_tmpdir = '';

    public function testImportConfigBindsCurrentMergedConfig(): void
    {
        $registryClass = new ReflectionClass(Horde_Registry::class);
        $registry = $registryClass->newInstanceWithoutConstructor();
        $injector = new Horde_Injector(new Horde_Injector_TopLevel());
        $registryClass->getProperty('_injector')->setValue($registry, $injector);

        $horde = new Horde_Registry_Hordeconfig([
            'app' => 'horde',
            'config' => ['shared' => 'horde'],
        ]);
        $app = new Horde_Registry_Hordeconfig([
            'app' => 'example',
            'config' => ['specific' => 'example'],
        ]);
        $merged = new Horde_Registry_Hordeconfig_Merged([
            'aconfig' => $app,
            'hconfig' => $horde,
        ]);
        $registryClass->getProperty('_cache')->setValue($registry, [
            'conf' => ['horde' => $horde, 'example' => $merged],
        ]);

        $hadConf = array_key_exists('conf', $GLOBALS);
        $oldConf = $GLOBALS['conf'] ?? null;
        try {
            $registry->importConfig('example');
            $config = $injector->get(LegacyMergedConfig::class);
            $this->assertSame($GLOBALS['conf'], $config->toArray());
            $this->assertSame('example', $config->get('specific'));

            $registry->importConfig('horde');
            $this->assertNotSame($config, $injector->get(LegacyMergedConfig::class));
            $this->assertSame($GLOBALS['conf'], $injector->get(LegacyMergedConfig::class)->toArray());
        } finally {
            if ($hadConf) {
                $GLOBALS['conf'] = $oldConf;
            } else {
                unset($GLOBALS['conf']);
            }
        }
    }

    public function tearDown(): void
    {
        if ($this->_tmpdir != '') {
            if (is_dir($this->_tmpdir)) {
                rmdir($this->_tmpdir);
                rmdir(dirname($this->_tmpdir));
            }
            $this->_tmpdir = '';
        }
    }

    public function testShowServiceUsesDefaultsWhenMenuLinkIsMissing(): void
    {
        $registryClass = new ReflectionClass(Horde_Registry::class);
        $registry = $registryClass->newInstanceWithoutConstructor();
        $config = $registryClass->getProperty('_config');
        $config->setAccessible(true);

        $config->setValue($registry, new State([]));
        $this->assertTrue($registry->showService('login'));

        $config->setValue($registry, new State([
            'menu' => ['links' => ['login' => 'never']],
        ]));
        $this->assertFalse($registry->showService('login'));
    }

    public function testDetectWebroot()
    {
        $this->_tmpdir = sys_get_temp_dir() . '/' . uniqid() . '/horde';
        mkdir($this->_tmpdir, 0o777, true);
        $config = new RegistryconfigStub();

        $_SERVER['SCRIPT_URL'] = '/horde/foo/bar';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_URL'] = '/horde/foo/bar/horde';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_URL'] = '/horde';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_URL'] = '/foo';
        $this->assertEquals('', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_URL'] = '/';
        $this->assertEquals('', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_URL'] = '';
        $this->assertEquals('', $config->detectWebroot($this->_tmpdir));

        $_SERVER['SCRIPT_URL'] = '/horde';
        $this->assertEquals('', $config->detectWebroot(dirname($this->_tmpdir)));

        unset($_SERVER['SCRIPT_URL']);
        $_SERVER['SCRIPT_NAME'] = '/horde/foo/bar';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        unset($_SERVER['SCRIPT_NAME']);
        $_SERVER['PHP_SELF'] = '/horde/foo/bar';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['PHP_SELF'] = '/horde';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['PHP_SELF'] = '/horde/';
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));

        $_SERVER['PHP_SELF'] = '/foo';
        $this->assertEquals('', $config->detectWebroot($this->_tmpdir));

        $_SERVER['PHP_SELF'] = '/foo/';
        $this->assertEquals('', $config->detectWebroot($this->_tmpdir));

        $_SERVER['PHP_SELF'] = '/horde';
        $this->assertEquals('', $config->detectWebroot(dirname($this->_tmpdir)));

        unset($_SERVER['PHP_SELF']);
        $this->assertEquals('/horde', $config->detectWebroot($this->_tmpdir));
    }

    public function testBug10381()
    {
        $a1 = [
            'conf' => [
                'foo' => 'a',
                'bar' => 'b',
                'foobar' => [
                    'a', 'b', 'c',
                ],
                'foobar2' => [
                    'a' => 1,
                    'b' => 2,
                ],
            ],
            'a1_only' => [
                'a' => 1,
                'b' => [
                    'c' => 2,
                ],
            ],
        ];

        $a2 = [
            'conf' => [
                'bar' => 'c',
                'baz' => 'g',
                'foobar' => [
                    'd', 'e',
                ],
                'foobar2' => [
                    'a' => 3,
                    'c' => 4,
                ],
            ],
            'a2_only' => [
                'a' => 1,
                'b' => [
                    'c' => 2,
                ],
            ],
        ];

        $ob = new Horde_Registry_Hordeconfig_Merged([
            'aconfig' => new Horde_Registry_Hordeconfig([
                'app' => 'bar',
                'config' => $a2,
            ]),
            'hconfig' => new Horde_Registry_Hordeconfig([
                'app' => 'foo',
                'config' => $a1,
            ]),
        ]);

        $this->assertEquals(
            [
                'conf' => [
                    'foo' => 'a',
                    'bar' => 'c',
                    'baz' => 'g',
                    'foobar' => [
                        'd', 'e',
                    ],
                    'foobar2' => [
                        'a' => 3,
                        'b' => 2,
                        'c' => 4,
                    ],
                ],
                'a1_only' => [
                    'a' => 1,
                    'b' => [
                        'c' => 2,
                    ],
                ],
                'a2_only' => [
                    'a' => 1,
                    'b' => [
                        'c' => 2,
                    ],
                ],
            ],
            $ob->toArray()
        );
    }
}
