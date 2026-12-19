<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */

namespace Horde\Core\Test\Unit\Service;

use Horde\Core\Service\GroupFeatures;
use Horde\Core\Service\MockGroupService;
use Horde\Core\Service\NoGroupService;
use Horde_Core_Group_None;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Horde_Group_Mock;

#[CoversClass(GroupFeatures::class)]
class GroupFeaturesTest extends TestCase
{
    public function testModernBackends(): void
    {
        $this->assertTrue(GroupFeatures::disabled(new NoGroupService()));
        $this->assertFalse(GroupFeatures::disabled(new MockGroupService()));
    }

    public function testLegacyBackends(): void
    {
        $this->assertTrue(GroupFeatures::disabled(new Horde_Core_Group_None()));
        $this->assertFalse(GroupFeatures::disabled(new Horde_Group_Mock()));
    }
}
