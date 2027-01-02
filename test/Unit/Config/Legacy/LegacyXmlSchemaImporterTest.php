<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Legacy;

use Horde\Core\Config\Legacy\LegacyXmlSchemaImporter;
use Horde\PhpConfigFile\Formatter\ClassicHordeFormatter;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\SchemaHydrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LegacyXmlSchemaImporter::class)]
final class LegacyXmlSchemaImporterTest extends TestCase
{
    public function testUnquotedSelectionDefaultsRetainPhpScalarTypes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'horde-schema-');
        self::assertNotFalse($file);
        file_put_contents($file, <<<'XML'
            <configuration>
              <configenum name="ssl" quote="false">2
                <values><value>0</value><value>2</value></values>
              </configenum>
              <configswitch name="enabled" quote="false">false
                <case name="false"/><case name="true"/>
              </configswitch>
              <configswitch name="size" quote="false">
                <case name="2048"/><case name="4096"/>
              </configswitch>
              <configenum name="quoted">2
                <values><value>2</value></values>
              </configenum>
              <configswitch name="backend">Sql
                <case name="false"/><case name="Sql">
                  <configsection name="params">
                    <configinteger name="port">5432</configinteger>
                  </configsection>
                </case>
              </configswitch>
              <configstring name="text">false</configstring>
              <configboolean name="blank"/>
              <configsecret name="secret"/>
            </configuration>
            XML);
        try {
            $schema = (new LegacyXmlSchemaImporter())->import($file);
        } finally {
            unlink($file);
        }

        $wire = json_decode(json_encode($schema, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $schema = (new SchemaHydrator())->schema($wire);
        self::assertSame(2, $schema->getField('ssl')?->default);
        self::assertSame(FieldType::INTEGER, $schema->getField('ssl')?->type);
        self::assertSame(2, $schema->getField('ssl')?->normalizeValue('2'));
        self::assertTrue($schema->getField('ssl')?->validate('2')->isValid());
        self::assertFalse($schema->getField('ssl')?->validate('3')->isValid());
        self::assertSame(false, $schema->getField('enabled')?->default);
        self::assertSame(FieldType::BOOLEAN, $schema->getField('enabled')?->type);
        self::assertSame(2048, $schema->getField('size')?->default);
        self::assertSame(FieldType::INTEGER, $schema->getField('size')?->type);
        self::assertSame('2', $schema->getField('quoted')?->default);
        self::assertSame(FieldType::ENUM, $schema->getField('quoted')?->type);
        self::assertSame(FieldType::SWITCH, $schema->getField('backend')?->type);
        self::assertTrue($schema->getField('backend')?->nativeBooleans);
        self::assertFalse($schema->getField('backend')?->normalizeValue('false'));
        self::assertSame('Sql', $schema->getField('backend')?->normalizeValue('Sql'));
        self::assertSame(['port' => 5432], $schema->getDefaultConfig()['params']);
        self::assertTrue($schema->getField('text')?->nativeBooleans);
        self::assertFalse($schema->getDefaultConfig()['text']);
        self::assertFalse($schema->getDefaultConfig()['blank']);
        self::assertArrayNotHasKey('secret', $schema->getDefaultConfig());
        self::assertSame(
            "\$conf['enabled'] = false;\n\$conf['size'] = 2048;\n\$conf['ssl'] = 2;\n",
            (new ClassicHordeFormatter())->format(['conf' => array_intersect_key(
                $schema->getDefaultConfig(),
                array_flip(['enabled', 'size', 'ssl']),
            )]),
        );
    }
}
