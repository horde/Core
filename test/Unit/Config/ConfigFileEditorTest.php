<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use Horde\Core\Config\ConfigFileEditor;
use Horde\Core\Config\ConfigLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigFileEditor::class)]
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
}
