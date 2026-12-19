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
use Horde\Core\Factory\DbAdapterFactory;
use Horde\Db\Adapter\Mysqli;
use Horde\Injector\Injector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbAdapterFactory::class)]
final class DbAdapterFactoryTest extends TestCase
{
    public function testCreateReadsSqlConfigurationFromConfigLoaderWithoutGlobals(): void
    {
        $loader = $this->createStub(ConfigLoader::class);
        $loader->method('load')->willReturn(new State([
            'sql' => [
                'phptype' => 'mysqli',
                'hostspec' => 'db.example.test',
                'username' => 'horde',
                'password' => 'secret',
                'database' => 'horde',
            ],
        ]));

        $injector = $this->createStub(Injector::class);
        $injector->method('get')->willReturnMap([
            [ConfigLoader::class, $loader],
        ]);

        $previousConfig = $GLOBALS['conf'] ?? null;
        unset($GLOBALS['conf']);

        try {
            $adapter = (new DbAdapterFactory())->create($injector);
        } finally {
            if ($previousConfig === null) {
                unset($GLOBALS['conf']);
            } else {
                $GLOBALS['conf'] = $previousConfig;
            }
        }

        self::assertInstanceOf(Mysqli::class, $adapter);
    }
}
