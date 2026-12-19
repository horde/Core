<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL-2.1-only). If
 * you did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.gnu.org/licenses/lgpl21 LGPL-2.1-only
 */

namespace Horde\Core\Test\Unit\Factory;

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Config\State;
use Horde\Injector\Injector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Horde_Core_Factory_Db;

#[CoversClass(Horde_Core_Factory_Db::class)]
final class LegacyDbFactoryTest extends TestCase
{
    public function testGetConfigReadsStateWithoutGlobals(): void
    {
        $loader = $this->createStub(ConfigLoader::class);
        $loader->method('load')->willReturn(new State([
            'umask' => 0o777,
            'sql' => [
                'phptype' => 'mysqli',
                'hostspec' => 'db.example.test',
                'port' => 3306,
                'username' => 'horde',
            ],
            'auth' => [
                'params' => [
                    'driverconfig' => 'auth',
                    'database' => 'auth',
                    'protocol' => 'unix',
                    'socket' => '/var/run/mysql.sock',
                ],
            ],
        ]));

        $injector = $this->createStub(Injector::class);
        $injector->method('get')->willReturnMap([
            [ConfigLoader::class, $loader],
        ]);

        $previousConfig = $GLOBALS['conf'] ?? null;
        unset($GLOBALS['conf']);

        try {
            $factory = new Horde_Core_Factory_Db($injector);
            $config = $factory->getConfig('auth');
        } finally {
            if ($previousConfig === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $previousConfig;
            }
        }

        self::assertSame('mysqli', $config['phptype']);
        self::assertSame('auth', $config['database']);
        self::assertSame(0o777, $config['umask']);
        self::assertArrayNotHasKey('hostspec', $config);
        self::assertArrayNotHasKey('port', $config);
        self::assertSame('/var/run/mysql.sock', $config['socket']);
    }
}
