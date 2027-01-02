<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use Horde\Core\Config\LoggerConfigMeta;
use Horde\PhpConfigFile\Schema\ConfigSchema;
use Horde\PhpConfigFile\Schema\ConfigSection;
use Horde\PhpConfigFile\Schema\FieldType;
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
            'params' => ['append' => true, 'format' => 'default'],
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testCustomFormatRequiresTemplate(): void
    {
        $meta = new LoggerConfigMeta();
        $result = $meta->validate([
            'enabled' => true,
            'priority' => 'INFO',
            'type' => 'stream',
            'name' => 'php://stderr',
            'params' => ['format' => 'custom'],
        ]);

        $this->assertSame(["Property 'template' is required but not provided"], $result->getErrors());
    }

    public function testNameAndParamsFollowTheLogType(): void
    {
        $schema = new ConfigSchema('horde', '', [
            new ConfigSection('log', '', (new LoggerConfigMeta())->getFields()),
        ]);
        $field = static fn (string $type, string ...$path) => $schema->getActiveField(
            ['log', ...$path],
            ['log' => ['enabled' => true, 'type' => $type]],
        );

        $this->assertSame(FieldType::TEXT, $field('file', 'name')->type);
        $this->assertSame(FieldType::PHP_CODE, $field('syslog', 'name')->type);
        $this->assertNotNull($field('file', 'params', 'append'));
        $this->assertNull($field('stream', 'params', 'append'));
        $this->assertNull($field('syslog', 'params'));
    }
}
