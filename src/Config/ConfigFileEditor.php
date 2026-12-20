<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\PhpConfigFile\PhpConfigFile;
use RuntimeException;
/**
 * Modern OO implementation of the ConfigFile editor.
 * Base on Horde\Core\ConfigLoader and Horde\PhpConfigFile library
 * Mimicks the logic behind the older Horde_Config UI
 */
final class ConfigFileEditor
{
    public function __construct(
        private readonly ConfigLoader $loader,
        private readonly string $header = '/* CONFIG START. DO NOT CHANGE ANYTHING IN OR AFTER THIS LINE. */',
        private readonly string $footer = '/* CONFIG END. DO NOT CHANGE ANYTHING IN OR BEFORE THIS LINE. */',
    ) {}

    /** @return array<string, mixed> */
    public function read(string $app = 'horde'): array
    {
        $file = new PhpConfigFile($this->path($app), $this->header, $this->footer);
        $parsed = $file->readConfigFile()->parseContent('contentBetweenHeaderAndFooter');

        return is_array($parsed['conf'] ?? null) ? $parsed['conf'] : [];
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $mutator
     * @return array<string, mixed>
     */
    public function update(callable $mutator, string $app = 'horde'): array
    {
        $path = $this->path($app);
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException("Unable to lock configuration file: {$path}");
        }

        try {
            $file = new PhpConfigFile($path, $this->header, $this->footer);
            $parsed = $file->readConfigFile()->parseContent('contentBetweenHeaderAndFooter');
            $conf = is_array($parsed['conf'] ?? null) ? $parsed['conf'] : [];
            $updated = $mutator($conf);

            $backup = $path . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($path, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }

            $file->writeConfigFile(['conf' => $updated]);
            $verified = $this->read($app);
            if ($verified !== $updated) {
                throw new RuntimeException('Configuration write verification failed.');
            }

            return $updated;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function path(string $app): string
    {
        $path = $this->loader->getConfigFilePath($app);
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new RuntimeException("Configuration file is not readable and writable: {$path}");
        }
        return $path;
    }
}
