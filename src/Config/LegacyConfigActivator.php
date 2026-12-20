<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\Util\Variables;
use Horde_Registry;
use RuntimeException;

/**
 * Activates an application (except horde base) by reading the legacy conf.xml and writing a default conf.php file through the Horde_Config generator.
 *
 * H6 apps should generate their default config from the app's Config Schema class instead. This is a fallback vehicle.
 */
final class LegacyConfigActivator
{
    public function __construct(private readonly ?Horde_Registry $registry = null) {}

    /** @return array{app: string, path: string, source: string, created: bool} */
    public function activate(string $app, bool $force = false): array
    {
        if ($app === 'horde') {
            throw new RuntimeException('The base Horde configuration must be activated separately.');
        }
        $registry = $GLOBALS['registry'] ?? $this->registry;
        if (!$registry instanceof Horde_Registry) {
            throw new RuntimeException('The Horde registry is unavailable.');
        }

        if (!isset($registry->applications[$app])) {
            throw new RuntimeException(
                "Application '{$app}' is not installed or registered. "
                . "Install the application package and activate it before generating its configuration."
            );
        }

        $fileroot = $registry->get('fileroot', $app);
        if (!is_string($fileroot) || $fileroot === '') {
            throw new RuntimeException("Application '{$app}' has no registered file root.");
        }
        if (!is_dir($fileroot)) {
            throw new RuntimeException(
                "Application '{$app}' is registered but is not installed in the runtime web tree. "
                . "Install the application package before activating it."
            );
        }
        $configDir = $fileroot . '/config';
        $xmlFile = $configDir . '/conf.xml';
        if (!is_file($xmlFile)) {
            throw new RuntimeException("No legacy configuration schema found: {$xmlFile}");
        }

        $targetDir = (defined('HORDE_CONFIG_BASE') ? HORDE_CONFIG_BASE : $configDir);
        if (defined('HORDE_CONFIG_BASE')) {
            $targetDir .= DIRECTORY_SEPARATOR . $app;
        }
        $targetFile = $targetDir . '/conf.php';
        if (is_file($targetFile) && !$force) {
            return ['app' => $app, 'path' => $targetFile, 'source' => 'existing', 'created' => false];
        }
        if (!is_dir($targetDir) && !mkdir($targetDir, 0o750, true)) {
            throw new RuntimeException("Unable to create configuration directory: {$targetDir}");
        }

        $previousRegistry = $GLOBALS['registry'] ?? null;
        $GLOBALS['registry'] = $registry;
        try {
            $config = new \Horde_Config($app);
            $php = $config->generatePHPConfig(new Variables());
        } finally {
            if ($previousRegistry === null) {
                unset($GLOBALS['registry']);
            } else {
                $GLOBALS['registry'] = $previousRegistry;
            }
        }
        if ($force && is_file($targetFile)) {
            $backup = $targetFile . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($targetFile, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }
        }
        if (file_put_contents($targetFile, $php, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write configuration file: {$targetFile}");
        }
        chmod($targetFile, 0o600);

        return ['app' => $app, 'path' => $targetFile, 'source' => 'legacy-xml', 'created' => true];
    }
}
