<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use Horde\Core\Admin\ConfigAdminProvider;
use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\ConfigFileEditor;
use Horde\Core\Config\ConfigLoader;
use Horde\PhpConfigFile\LiteralCode;
use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\ConfigSchema;
use Horde\PhpConfigFile\Schema\ConfigSection;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;
use ParseError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ConfigFileEditor::class)]
#[CoversClass(ConfigAdminProvider::class)]
class ConfigFileEditorTest extends TestCase
{
    private string $configBase;
    private string $configFile;

    protected function setUp(): void
    {
        $this->configBase = sys_get_temp_dir() . '/horde-config-editor-' . uniqid();
        $configDir = $this->configBase . '/horde';
        $this->configFile = $configDir . '/conf.php';
        mkdir($configDir, 0o755, recursive: true);
        file_put_contents($this->configFile, <<<'PHP'
            <?php
            /* CONFIG START */
            $conf['server']['name'] = $_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
            $conf['debug_level'] = E_ALL & ~E_NOTICE;
            $conf['log_facility'] = LOG_USER;
            $conf['umask'] = 077;
            $conf['safe_ips'] = [];
            /* CONFIG END */
            PHP);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configBase . '/horde/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->configBase . '/horde');
        rmdir($this->configBase);
    }

    public function testUpdatePreservesLiteralExpressions(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );

        $editor->update(
            static function (array $conf): array {
                $conf['safe_ips'] = ['127.0.0.1'];
                return $conf;
            }
        );

        $content = file_get_contents($this->configFile);
        $this->assertStringContainsString(
            "\$conf['server']['name'] = \$_SERVER['SERVER_NAME'] ?? \$_SERVER['HTTP_HOST'] ?? 'localhost';",
            $content
        );
        $this->assertStringContainsString("\$conf['debug_level'] = E_ALL & ~E_NOTICE;", $content);
        $this->assertStringContainsString("\$conf['log_facility'] = LOG_USER;", $content);
        $this->assertStringContainsString("\$conf['umask'] = 077;", $content);
        $this->assertStringContainsString("\$conf['safe_ips'][0] = '127.0.0.1';", $content);
    }

    public function testSessionHandlerApiWritesCanonicalTypeForBothVariants(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $provider = new ConfigAdminProvider($editor, new DriverRepository());

        foreach (['file', 'File'] as $type) {
            $provider->invoke('horde.config.set_sessionhandler', [
                'type' => $type,
                'params' => ['path' => '/tmp'],
            ]);
            $this->assertSame('File', $editor->read()['sessionhandler']['type']);
        }
    }

    public function testMcpPatchWritesPhpCodeFieldsAsExpressions(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('horde', '', [], [
            new PropertyMetadata('debug_level', FieldType::PHP_CODE),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $provider->invoke('horde.config.patch', [
            'operations' => [[
                'op' => 'replace',
                'path' => '/debug_level',
                'value' => 'E_ALL',
            ]],
        ]);

        $content = file_get_contents($this->configFile);
        $this->assertStringContainsString("\$conf['debug_level'] = E_ALL;", $content);
        $this->assertStringNotContainsString("\$conf['debug_level'] = 'E_ALL';", $content);
    }

    public function testMcpPatchCanRemoveAnUnsetOptionalSwitchValue(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $editor->update(static function (array $conf): array {
            $conf['spell']['driver'] = 'aspell';
            return $conf;
        });
        $schema = new ConfigSchema('horde', '', [
            new ConfigSection('spell', '', [
                new PropertyMetadata(
                    name: 'driver',
                    type: FieldType::SWITCH,
                    options: ['' => 'None', 'aspell' => 'Aspell'],
                    conditionalFields: new ConditionalFields(['' => [], 'aspell' => []]),
                    allowUnset: true,
                ),
            ]),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $provider->invoke('horde.config.patch', [
            'operations' => [[
                'op' => 'remove',
                'path' => '/spell/driver',
            ]],
        ]);

        $this->assertArrayNotHasKey('driver', $editor->read()['spell']);
        $this->assertStringNotContainsString("\$conf['spell']['driver']", file_get_contents($this->configFile));
    }

    public function testUnparseableResultRestoresThePreviousFile(): void
    {
        $before = file_get_contents($this->configFile);
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );

        try {
            $editor->update(
                static function (array $conf): array {
                    $conf['debug_level'] = new LiteralCode('E_ALL &');
                    return $conf;
                }
            );
            $this->fail('update() should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('previous file was restored', $e->getMessage());
            $this->assertInstanceOf(ParseError::class, $e->getPrevious());
        }

        $this->assertSame($before, file_get_contents($this->configFile));
    }
}
