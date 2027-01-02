<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\PhpConfigFile\Schema\ConfigSchema;
use Horde\Injector\Injector;
use Horde\PhpConfigFile\PhpConfigFile;
use Horde\PhpConfigFile\Formatter\ClassicHordeFormatter;
use Horde_Registry;
use RuntimeException;

final class SchemaConfigActivator
{
    public function __construct(
        private readonly Horde_Registry $registry,
        private readonly Injector $injector,
    ) {}

    public function supports(string $app): bool
    {
        return isset($this->registry->applications[$app])
            && class_exists($this->schemaClass($app));
    }

    /** @return array{app: string, path: string, source: string, created: bool} */
    public function activate(string $app, bool $force = false): array
    {
        if (!$this->supports($app)) {
            throw new RuntimeException("No modern configuration schema is registered for '{$app}'.");
        }

        $schema = $this->schema($app);

        $configDir = (defined('HORDE_CONFIG_BASE') ? HORDE_CONFIG_BASE : sys_get_temp_dir())
            . DIRECTORY_SEPARATOR . $app;
        $targetFile = $configDir . DIRECTORY_SEPARATOR . 'conf.php';
        if (is_file($targetFile) && !$force) {
            return ['app' => $app, 'path' => $targetFile, 'source' => 'existing', 'created' => false];
        }
        if (!is_dir($configDir) && !mkdir($configDir, 0o750, true)) {
            throw new RuntimeException("Unable to create configuration directory: {$configDir}");
        }
        if ($force && is_file($targetFile)) {
            $backup = $targetFile . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($targetFile, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }
        }

        $file = new PhpConfigFile(
            $targetFile,
            '/* CONFIG START. DO NOT CHANGE ANYTHING IN OR AFTER THIS LINE. */',
            '/* CONFIG END. DO NOT CHANGE ANYTHING IN OR BEFORE THIS LINE. */',
        );
        $file->writeConfigFile(['conf' => $schema->getDefaultConfig()], new ClassicHordeFormatter());
        chmod($targetFile, 0o600);

        return ['app' => $app, 'path' => $targetFile, 'source' => 'schema', 'created' => true];
    }

    public function schema(string $app): ConfigSchema
    {
        $class = $this->schemaClass($app);
        $schema = $this->injector->get($class);
        if (!$schema instanceof ConfigSchema) {
            throw new RuntimeException("Configuration schema {$class} is not a ConfigSchema.");
        }
        return $schema;
    }

    private function schemaClass(string $app): string
    {
        $name = ucfirst($app);
        return "Horde\\{$name}\\Config\\{$name}ConfigSchema";
    }
}
