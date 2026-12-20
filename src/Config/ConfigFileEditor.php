<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\PhpConfigFile\PhpConfigFile;
use Horde\PhpConfigFile\LiteralCode;
use Horde\PhpConfigFile\Formatter\ClassicHordeFormatter;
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
            $literals = $this->literalExpressions($file->getContentBetweenHeaderAndFooter(), $conf);
            $updated = $mutator($conf);
            $updated = $this->restoreUnchangedLiterals($updated, $conf, $literals);

            $backup = $path . '.backup.' . date('Y-m-d_H-i-s');
            if (!copy($path, $backup)) {
                throw new RuntimeException("Unable to create configuration backup: {$backup}");
            }

            $file->writeConfigFile(['conf' => $updated], new ClassicHordeFormatter());
            $verified = $this->read($app);
            if ($this->normalizeForComparison($verified)
                !== $this->normalizeForComparison($this->withoutLiteralCode($updated, $literals))) {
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

    /**
     * @param array<string, mixed> $conf
     * @return array<string, array{code: string, value: mixed}>
     */
    private function literalExpressions(string $content, array $conf): array
    {
        $literals = [];
        preg_match_all(
            '/^\s*\$conf((?:\[[\'"][^\'"]+[\'"]\])+)\s*=\s*(.+?);\s*$/m',
            $content,
            $matches,
            PREG_SET_ORDER
        );
        foreach ($matches as $match) {
            if (!preg_match('/\$(?:_SERVER|_ENV|_GET|_POST|_COOKIE|_REQUEST|_SESSION)\b/', $match[2])) {
                continue;
            }
            preg_match_all('/\[([\'"])(.*?)\1\]/', $match[1], $parts);
            $path = implode('.', $parts[2]);
            $value = $this->getPathValue($conf, $path);
            if ($value !== null) {
                $literals[$path] = ['code' => trim($match[2]), 'value' => $value];
            }
        }
        return $literals;
    }

    /**
     * @param array<string, mixed> $updated
     * @param array<string, mixed> $original
     * @param array<string, array{code: string, value: mixed}> $literals
     * @return array<string, mixed>
     */
    private function restoreUnchangedLiterals(array $updated, array $original, array $literals): array
    {
        foreach ($literals as $path => $literal) {
            if ($this->getPathValue($updated, $path) === $this->getPathValue($original, $path)) {
                $this->setPathValue($updated, $path, new LiteralCode($literal['code']));
            }
        }
        return $updated;
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, array{code: string, value: mixed}> $literals
     * @return array<string, mixed>
     */
    private function withoutLiteralCode(array $value, array $literals): array
    {
        foreach ($literals as $path => $literal) {
            if ($this->getPathValue($value, $path) instanceof LiteralCode) {
                $this->setPathValue($value, $path, $literal['value']);
            }
        }
        return $value;
    }

    private function getPathValue(array $value, string $path): mixed
    {
        $current = $value;
        foreach (explode('.', $path) as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return null;
            }
            $current = $current[$part];
        }
        return $current;
    }

    private function setPathValue(array &$value, string $path, mixed $newValue): void
    {
        $parts = explode('.', $path);
        $last = array_pop($parts);
        $current =& $value;
        foreach ($parts as $part) {
            if (!isset($current[$part]) || !is_array($current[$part])) {
                $current[$part] = [];
            }
            $current =& $current[$part];
        }
        $current[$last] = $newValue;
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
