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
            $parsed = $file->readConfigFile()->parseContent(
                'contentBetweenHeaderAndFooter',
                ReadMode::LiteralCode
            );
            $conf = is_array($parsed['conf'] ?? null) ? $parsed['conf'] : [];
            $effectiveParsed = $file->parseContent('contentBetweenHeaderAndFooter');
            $effective = is_array($effectiveParsed['conf'] ?? null)
                ? $effectiveParsed['conf']
                : [];
            $updated = $mutator($conf);

            $backup = $path . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($path, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }

            try {
                $file->writeConfigFile(['conf' => $updated], new ClassicHordeFormatter());
                $verified = $this->read($app);
                if ($this->normalizeForComparison($verified)
                    !== $this->normalizeForComparison($this->withoutLiteralCode($updated, $effective))) {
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

    private function path(string $app): string
    {
        $path = $this->loader->getConfigFilePath($app);
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new RuntimeException("Configuration file is not readable and writable: {$path}");
        }
        return $path;
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, mixed> $fallback
     * @return array<string, mixed>
     */
    private function withoutLiteralCode(array $value, array $fallback): array
    {
        foreach ($value as $key => $item) {
            if ($item instanceof LiteralCode && array_key_exists($key, $fallback)) {
                $value[$key] = $fallback[$key];
            } elseif (is_array($item) && isset($fallback[$key]) && is_array($fallback[$key])) {
                $value[$key] = $this->withoutLiteralCode($item, $fallback[$key]);
            }
        }

        return $value;
    }

    private function normalizeForComparison(mixed $value): mixed
    {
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
