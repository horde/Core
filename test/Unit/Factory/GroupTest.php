<?php

declare(strict_types=1);

/**
 * Test the Group factory.
 *
 * Copyright 2011-2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @package  Core
 * @author   Gunnar Wrobel <wrobel@pardus.de>
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */

namespace Horde\Core\Test\Unit\Factory;

use Horde\Core\Service\GroupCapabilities;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use Horde_Cache;
use Horde_Cache_Storage_Mock;
use Horde_Core_Factory_Group;
use Horde_Core_Group_None;
use Horde_Group_Mock;
use Horde_Injector;
use Horde_Injector_TopLevel;

#[CoversMethod(Horde_Core_Factory_Group::class, 'create')]
class GroupTest extends TestCase
{
    public function testNone()
    {
        $injector = new Horde_Injector(new Horde_Injector_TopLevel());
        $injector->bindFactory('Horde_Group', 'Horde_Core_Factory_Group', 'create');
        $GLOBALS['conf']['group']['driver'] = 'None';
        $group = $injector->get('Horde_Group');
        $this->assertInstanceOf(Horde_Core_Group_None::class, $group);
        $this->assertInstanceOf(GroupCapabilities::class, $group);
        $this->assertTrue($group->readOnly());
        $this->assertFalse($group->renameSupported());
        $this->assertFalse($group->supportsRename());
        $this->assertTrue($group->groupFeaturesDisabled());
        $this->assertSame([], $group->listAll());
        $this->expectException('Horde_Group_Exception');
        $group->create('x');
    }

    /**
     * Horde_Group_Base shares one list cache key between drivers. A list
     * cached by the previously configured backend must not resurface once
     * the driver is switched to None.
     */
    public function testNoneIgnoresSharedGroupCache()
    {
        $cache = new Horde_Cache(new Horde_Cache_Storage_Mock());
        $previous = new Horde_Group_Mock(['cache' => $cache]);
        $previous->create('admins');
        $this->assertCount(1, $previous->listAll());

        $group = new Horde_Core_Group_None(['cache' => $cache]);
        $this->assertSame([], $group->listAll());
        $this->assertSame([], $group->listGroups('alice'));

        $group->setCache($cache);
        $this->assertSame([], $group->listAll());
    }

    public function testMock()
    {
        $injector = new Horde_Injector(new Horde_Injector_TopLevel());
        $injector->bindFactory('Horde_Group', 'Horde_Core_Factory_Group', 'create');
        $GLOBALS['conf']['group']['driver'] = 'mock';
        $this->assertInstanceOf(
            'Horde_Group_Mock',
            $injector->get('Horde_Group')
        );
    }
}
