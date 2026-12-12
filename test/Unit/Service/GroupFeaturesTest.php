<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Service;

use Horde\Core\Service\GroupFeatures;
use Horde\Core\Service\MockGroupService;
use Horde\Core\Service\NoGroupService;
use Horde_Core_Group_None;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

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
        $this->assertFalse(GroupFeatures::disabled(new \Horde_Group_Mock()));
    }
}
