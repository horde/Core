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

    public function testMcpAcceptsNestedObjectsAsDecodedByTheTransport(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('horde', '', [], [
            new PropertyMetadata('debug_level', FieldType::INTEGER),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $result = $provider->invoke('horde.config.validate', [
            'config' => json_decode('{"debug_level": 1, "nested": {"a": {}}}'),
        ]);
        $this->assertTrue($result->value['valid']);

        $provider->invoke('horde.config.set_sessionhandler', [
            'type' => 'File',
            'params' => json_decode('{"path": "/tmp"}'),
        ]);
        $this->assertSame(['path' => '/tmp'], $editor->read()['sessionhandler']['params']);
    }

    public function testMcpReplaceAddsOnlyUnsetKeysKnownToTheSchema(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('horde', '', [
            new ConfigSection('sql', fields: [new PropertyMetadata('port', FieldType::INTEGER)]),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $provider->invoke('horde.config.patch', [
            'operations' => [['op' => 'replace', 'path' => '/sql/port', 'value' => 5432]],
        ]);
        $this->assertSame(5432, $editor->read()['sql']['port']);

        $this->expectExceptionMessage('Configuration path does not exist: /sql/prot');
        $provider->invoke('horde.config.patch', [
            'operations' => [['op' => 'replace', 'path' => '/sql/prot', 'value' => 5432]],
        ]);
    }

    public function testMcpProviderForAnotherAppEditsOnlyThatAppsConfig(): void
    {
        mkdir($this->configBase . '/passwd');
        $appFile = $this->configBase . '/passwd/conf.php';
        file_put_contents($appFile, "<?php\n/* CONFIG START */\n\$conf['user']['change'] = true;\n/* CONFIG END */\n");
        $hordeConfig = file_get_contents($this->configFile);

        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('passwd', '', [
            new ConfigSection('user', fields: [new PropertyMetadata('change', FieldType::BOOLEAN)]),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema, app: 'passwd');

        try {
            $this->assertFalse($provider->hasMethod('horde.config.patch'));
            $this->assertFalse($provider->hasMethod('passwd.config.set_cookie_domain'));
            $provider->invoke('passwd.config.patch', [
                'operations' => [['op' => 'replace', 'path' => '/user/change', 'value' => false]],
            ]);

            $this->assertFalse($provider->invoke('passwd.config.get', [])->value['user']['change']);
            $this->assertSame($hordeConfig, file_get_contents($this->configFile));
        } finally {
            array_map('unlink', glob($this->configBase . '/passwd/*'));
            rmdir($this->configBase . '/passwd');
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

    public function testMcpPatchHonorsNativeBooleanMetadata(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('horde', '', [], [
            new PropertyMetadata('driver', FieldType::SWITCH, nativeBooleans: true),
            new PropertyMetadata('label', FieldType::TEXT),
            new PropertyMetadata('mode', FieldType::INTEGER, options: [0 => 'Off', 2 => 'Detect']),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $provider->invoke('horde.config.patch', [
            'operations' => [
                ['op' => 'add', 'path' => '/driver', 'value' => 'false'],
                ['op' => 'add', 'path' => '/label', 'value' => 'false'],
                ['op' => 'add', 'path' => '/mode', 'value' => '2'],
            ],
        ]);

        $this->assertFalse($editor->read()['driver']);
        $this->assertSame('false', $editor->read()['label']);
        $this->assertSame(2, $editor->read()['mode']);
        $content = file_get_contents($this->configFile);
        $this->assertStringContainsString("\$conf['driver'] = false;", $content);
        $this->assertStringContainsString("\$conf['label'] = 'false';", $content);
        $this->assertStringContainsString("\$conf['mode'] = 2;", $content);
    }

    public function testMcpPatchUsesTheFieldOfTheSelectionInOrder(): void
    {
        $editor = new ConfigFileEditor(
            new ConfigLoader($this->configBase),
            '/* CONFIG START */',
            '/* CONFIG END */'
        );
        $schema = new ConfigSchema('horde', '', [
            new ConfigSection('log', '', [
                new PropertyMetadata(
                    name: 'type',
                    type: FieldType::SWITCH,
                    default: 'file',
                    options: ['file' => 'File', 'syslog' => 'Syslog'],
                    conditionalFields: new ConditionalFields([
                        'file' => [
                            new PropertyMetadata('name', FieldType::TEXT),
                            new PropertyMetadata('level', FieldType::ENUM, options: ['a' => 'A']),
                        ],
                        'syslog' => [
                            new PropertyMetadata('name', FieldType::PHP_CODE),
                            new PropertyMetadata('level', FieldType::ENUM, options: ['b' => 'B']),
                        ],
                    ]),
                ),
            ]),
        ]);
        $provider = new ConfigAdminProvider($editor, new DriverRepository(), $schema);

        $result = $provider->invoke('horde.config.patch', [
            'operations' => [['op' => 'add', 'path' => '/log', 'value' => ['type' => 'file', 'name' => 'LOG_USER']]],
        ])->value;

        $this->assertSame([], $result['outside_schema']);
        $this->assertSame('LOG_USER', $editor->read()['log']['name']);

        $result = $provider->invoke('horde.config.patch', [
            'operations' => [
                ['op' => 'replace', 'path' => '/log/type', 'value' => 'syslog'],
                ['op' => 'replace', 'path' => '/log/name', 'value' => 'LOG_USER'],
                ['op' => 'add', 'path' => '/log/custom', 'value' => 'x'],
                ['op' => 'add', 'path' => '/safe_ips/0', 'value' => '::1'],
            ],
        ])->value;

        $this->assertSame(['/log/custom', '/safe_ips/0'], $result['outside_schema']);
        $this->assertStringContainsString("\$conf['log']['name'] = LOG_USER;", file_get_contents($this->configFile));

        $this->expectExceptionMessage("Property 'level' must be one of: b");
        $provider->invoke('horde.config.patch', [
            'operations' => [['op' => 'add', 'path' => '/log/level', 'value' => 'a']],
        ]);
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
