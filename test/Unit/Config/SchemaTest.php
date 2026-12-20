<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Schema\ConfigSchema;
use Horde\Core\Config\Schema\ConfigSection;
use PHPUnit\Framework\TestCase;

class ConfigSchemaTest extends TestCase
{
    public function testSectionsAreAddressableAndValidated(): void
    {
        $schema = new ConfigSchema('test', sections: [
            new ConfigSection('general', fields: [
                new PropertyMetadata('enabled', FieldType::BOOLEAN, required: true),
            ]),
        ]);

        $this->assertNotNull($schema->getField('general.enabled'));
        $this->assertFalse($schema->validate(['general' => []])->isValid());
        $this->assertTrue($schema->validate(['general' => ['enabled' => true]])->isValid());
    }
}
