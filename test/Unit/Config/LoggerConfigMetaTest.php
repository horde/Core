<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use Horde\Core\Config\LoggerConfigMeta;
use PHPUnit\Framework\TestCase;

class LoggerConfigMetaTest extends TestCase
{
    public function testFileLoggingMetadata(): void
    {
        $meta = new LoggerConfigMeta();
        $result = $meta->validate([
            'enabled' => true,
            'priority' => 'INFO',
            'type' => 'file',
            'name' => '/var/log/horde.log',
            'append' => true,
            'format' => 'default',
            'log_accesskeys' => false,
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testCustomFormatRequiresTemplate(): void
    {
        $meta = new LoggerConfigMeta();
        $result = $meta->validate([
            'enabled' => true,
            'type' => 'stream',
            'name' => 'php://stderr',
            'format' => 'custom',
        ]);

        $this->assertFalse($result->isValid());
        $this->assertNotEmpty($result->getErrors());
    }
}
