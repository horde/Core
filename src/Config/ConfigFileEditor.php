<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\PhpConfigFile\PhpConfigFile;
use Horde\PhpConfigFile\LiteralCode;
use Horde\PhpConfigFile\ReadMode;
use Horde\PhpConfigFile\Formatter\ClassicHordeFormatter;
use RuntimeException;
use Throwable;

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
    ) {
    }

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
            $parsed = $file->readConfigFile()->parseContent(
                'contentBetweenHeaderAndFooter',
                ReadMode::LiteralCode
            );
            $conf = is_array($parsed['conf'] ?? null) ? $parsed['conf'] : [];
            $updated = $mutator($conf);

            $backup = $path . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($path, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }

            try {
                $file->writeConfigFile(
                    ['conf' => $updated],
                    new ClassicHordeFormatter(),
                    $this->removedPaths($conf, $updated),
                );
                $verifiedFile = new PhpConfigFile($path, $this->header, $this->footer);
                $verifiedParsed = $verifiedFile->readConfigFile()->parseContent(
                    'contentBetweenHeaderAndFooter',
                    ReadMode::LiteralCode
                );
                $verified = is_array($verifiedParsed['conf'] ?? null)
                    ? $verifiedParsed['conf']
                    : [];
                if ($this->normalizeForComparison($verified)
                    !== $this->normalizeForComparison($updated)) {
                    throw new RuntimeException('Configuration write verification failed.');
                }
            } catch (Throwable $e) {
                // Do not leave a file in place that failed verification or threw while being read back.
                if (!copy($backup, $path)) {
                    throw new RuntimeException(
                        "Configuration write failed and the previous file could not be restored from {$backup}: "
                        . $e->getMessage(),
                        0,
                        $e
                    );
                }
                throw new RuntimeException(
                    'Configuration write failed, the previous file was restored: ' . $e->getMessage(),
                    0,
                    $e
                );
            }

            return $updated;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param list<string|int> $prefix
     * @return list<list<string|int>>
     */
    private function removedPaths(array $before, array $after, array $prefix = []): array
    {
        $removed = [];
        foreach ($before as $key => $value) {
            $path = [...$prefix, $key];
            if (!array_key_exists($key, $after)) {
                $removed[] = $path;
                continue;
            }
            if (is_array($value) && is_array($after[$key])) {
                $removed = [...$removed, ...$this->removedPaths($value, $after[$key], $path)];
            } elseif (is_array($value) !== is_array($after[$key])) {
                $removed[] = $path;
            }
        }
        return $removed;
    }

    private function path(string $app): string
    {
        $path = $this->loader->getConfigFilePath($app);
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new RuntimeException("Configuration file is not readable and writable: {$path}");
        }
        return $path;
    }

    private function normalizeForComparison(mixed $value): mixed
    {
        if ($value instanceof LiteralCode) {
            return ['literalCode' => $value->getCode()];
        }
        if (!is_array($value)) {
            return $value;
        }
        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeForComparison($item);
        }
        return $value;
    }
}
