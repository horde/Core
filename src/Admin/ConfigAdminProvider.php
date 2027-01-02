<?php

declare(strict_types=1);

namespace Horde\Core\Admin;

use Horde\Core\Config\ConfigFileEditor;
use Horde\Core\Config\LegacyConfigActivator;
use Horde\Core\Config\SchemaConfigActivator;
use Horde\Core\Config\Driver\SessionHandler\SessionHandlerDriverMeta;
use Horde\PhpConfigFile\LiteralCode;
use Horde\PhpConfigFile\Schema\ConfigSchema;
use Horde\PhpConfigFile\Schema\ConfigSection;
use Horde\PhpConfigFile\Schema\DriverRepository;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\OptionProvider;
use Horde\PhpConfigFile\Schema\PropertyMetadata;
use Horde\Rpc\Dispatch\ApiCallContext;
use Horde\Rpc\Dispatch\ApiProvider;
use Horde\Rpc\Dispatch\MethodDescriptor;
use Horde\Rpc\Dispatch\MethodInvoker;
use Horde\Rpc\Dispatch\Result;
use InvalidArgumentException;

/**
 * MCP tool provider for manipulating horde base app and other app's config
 *
 * Each instance serves one app under "<app>.config.*". Activation, session
 * handler and cookie domain tools belong to the horde instance only.
 */
final class ConfigAdminProvider implements ApiProvider, MethodInvoker
{
    public function __construct(
        private readonly ConfigFileEditor $editor,
        private readonly DriverRepository $repository,
        private readonly ?ConfigSchema $schema = null,
        private readonly ?LegacyConfigActivator $activator = null,
        private readonly ?SchemaConfigActivator $schemaActivator = null,
        private readonly ?OptionProvider $optionProvider = null,
        private readonly string $app = 'horde',
    ) {
    }

    public function hasMethod(string $method, ?ApiCallContext $context = null): bool
    {
        return $this->operation($method) !== null;
    }

    /** The part of a method name following this instance's app, if served */
    private function operation(string $method): ?string
    {
        foreach ($this->operations() as $operation) {
            if ($method === "{$this->app}.{$operation}") {
                return $operation;
            }
        }
        return null;
    }

    /** @return list<string> */
    private function operations(): array
    {
        $operations = ['config.get', 'configschema.get', 'config.validate', 'config.patch'];
        if ($this->app === 'horde') {
            array_push($operations, 'config.activate', 'config.set_sessionhandler', 'config.set_cookie_domain');
        }
        return $operations;
    }

    public function getMethodDescriptor(string $method, ?ApiCallContext $context = null): ?MethodDescriptor
    {
        return match ($this->operation($method)) {
            'config.get' => new MethodDescriptor(
                $method,
                "Read the current {$this->app} configuration values used by the configuration tools",
                inputSchema: ['type' => 'object', 'additionalProperties' => false],
            ),
            'configschema.get' => new MethodDescriptor(
                $method,
                'Read the application configuration schema',
                inputSchema: ['type' => 'object', 'additionalProperties' => false],
            ),
            'config.validate' => new MethodDescriptor(
                $method,
                'Validate configuration without writing it',
                inputSchema: [
                    'type' => 'object',
                    'properties' => ['config' => ['type' => 'object']],
                    'required' => ['config'],
                    'additionalProperties' => false,
                ],
            ),
            'config.patch' => new MethodDescriptor(
                $method,
                'Apply and validate a JSON path configuration patch.',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'operations' => [
                            'type' => 'array',
                            'items' => ['type' => 'object'],
                        ],
                    ],
                    'required' => ['operations'],
                    'additionalProperties' => false,
                ],
            ),
            'config.activate' => new MethodDescriptor(
                $method,
                'Create an application configuration from its available provider',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'app' => ['type' => 'string'],
                        'force' => ['type' => 'boolean'],
                    ],
                    'required' => ['app'],
                    'additionalProperties' => false,
                ],
            ),
            'config.set_sessionhandler' => new MethodDescriptor(
                $method,
                'Select and configure the Horde session handler',
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['Builtin', 'External', 'File', 'HashTable', 'Nosql', 'Sql', 'builtin', 'external', 'file', 'hashtable', 'nosql', 'sql']],
                        'params' => ['type' => 'object'],
                        'hashtable' => ['type' => 'boolean'],
                    ],
                    'required' => ['type', 'params'],
                    'additionalProperties' => false,
                ],
            ),
            'config.set_cookie_domain' => new MethodDescriptor(
                $method,
                'Set the Horde session cookie domain',
                inputSchema: [
                    'type' => 'object',
                    'properties' => ['domain' => ['type' => 'string']],
                    'required' => ['domain'],
                    'additionalProperties' => false,
                ],
            ),
            default => null,
        };
    }

    public function listMethods(?ApiCallContext $context = null): array
    {
        return array_map(
            fn (string $operation) => $this->getMethodDescriptor("{$this->app}.{$operation}", $context),
            $this->operations(),
        );
    }

    public function invoke(string $method, array $params, ?ApiCallContext $context = null): Result
    {
        // The RPC transport decodes nested JSON objects as stdClass
        $params = $this->normalizeValue($params);

        return match ($this->operation($method)) {
            'config.get' => new Result($this->get()),
            'configschema.get' => new Result($this->getSchema()),
            'config.validate' => new Result($this->validate($params)),
            'config.patch' => new Result($this->patch($params)),
            'config.activate' => new Result($this->activate($params)),
            'config.set_sessionhandler' => new Result($this->setSessionHandler($params)),
            'config.set_cookie_domain' => new Result($this->setCookieDomain($params)),
            default => throw new InvalidArgumentException("Unknown configuration method: {$method}"),
        };
    }

    private function get(): array
    {
        return $this->editor->read($this->app);
    }

    private function getSchema(): array
    {
        return $this->getResolvedSchema()->jsonSerialize();
    }

    private function validate(array $params): array
    {
        if (!is_array($params['config'] ?? null)) {
            throw new InvalidArgumentException("'config' must be an object.");
        }
        $result = $this->getResolvedSchema()->validate($params['config']);
        return ['valid' => $result->isValid(), 'errors' => $result->getErrors()];
    }

    private function getResolvedSchema(): ConfigSchema
    {
        if ($this->schema === null) {
            throw new InvalidArgumentException('No configuration schema is available.');
        }
        return $this->optionProvider === null
            ? $this->schema
            : $this->schema->withOptions($this->optionProvider);
    }

    private function patch(array $params): array
    {
        $schema = $this->getResolvedSchema();

        $operations = $params['operations'] ?? null;
        if (is_array($operations) && array_key_exists('op', $operations)) {
            $operations = [$operations];
        }
        if (!is_array($operations) || $operations === []) {
            throw new InvalidArgumentException("'operations' must be a non-empty array.");
        }

        $outside = [];
        $updated = $this->editor->update(function (array $conf) use ($operations, $schema, &$outside): array {
            $before = $schema->validate($conf)->getErrors();
            foreach ($operations as $operation) {
                if (!is_array($operation)) {
                    throw new InvalidArgumentException('Each operation must be an object.');
                }
                $this->applyOperation($conf, $operation, $schema, $outside);
            }
            $after = $schema->validate($conf)->getErrors();
            $newErrors = array_values(array_diff($after, $before));
            if ($newErrors !== []) {
                throw new InvalidArgumentException(implode('; ', $newErrors));
            }
            return $conf;
        }, $this->app);

        return ['config' => $updated, 'outside_schema' => array_values(array_unique($outside))];
    }

    private function activate(array $params): array
    {
        if ($this->activator === null) {
            throw new InvalidArgumentException('No configuration activation provider is available.');
        }
        $app = $params['app'] ?? null;
        if (!is_string($app) || $app === '') {
            throw new InvalidArgumentException("'app' must be a non-empty string.");
        }
        $force = (bool) ($params['force'] ?? false);
        if ($this->schemaActivator?->supports($app)) {
            return $this->schemaActivator->activate($app, $force);
        }
        return $this->activator->activate($app, $force);
    }

    /**
     * @param array<string, mixed> $operation
     * @param list<string> $outside Collects paths the schema does not describe
     */
    private function applyOperation(array &$config, array $operation, ConfigSchema $schema, array &$outside): void
    {
        $op = $operation['op'] ?? null;
        $path = $operation['path'] ?? null;
        if (!is_string($op) || !is_string($path) || $path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException("Each operation requires a JSON Pointer 'path'.");
        }
        $parts = array_map(
            static fn (string $part): string => strtr($part, ['~1' => '/', '~0' => '~']),
            explode('/', ltrim($path, '/'))
        );
        // Keys known to the schema may be replaced while still unset.
        $mayCreate = $op === 'add'
            || ($op === 'replace' && $schema->getActiveField($parts, $config) !== null);
        $last = array_pop($parts);
        $cursor = & $config;
        foreach ($parts as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                if (!$mayCreate) {
                    throw new InvalidArgumentException("Configuration path does not exist: {$path}");
                }
                $cursor[$part] = [];
            }
            $cursor = & $cursor[$part];
        }
        if ($op === 'remove') {
            if (!is_array($cursor) || !array_key_exists($last, $cursor)) {
                throw new InvalidArgumentException("Configuration path does not exist: {$path}");
            }
            unset($cursor[$last]);
            return;
        }
        if (!in_array($op, ['add', 'replace'], true) || !array_key_exists('value', $operation)) {
            throw new InvalidArgumentException("Invalid configuration patch operation: {$op}");
        }
        if (!$mayCreate && (!is_array($cursor) || !array_key_exists($last, $cursor))) {
            throw new InvalidArgumentException("Configuration path does not exist: {$path}");
        }
        $cursor[$last] = $operation['value'];
        unset($cursor);
        $this->applySchema($config, [...$parts, $last], $schema, $outside);
    }

    /**
     * Validate and convert a value which has just been set.
     *
     * @param list<string> $path
     * @param list<string> $outside
     */
    private function applySchema(array &$config, array $path, ConfigSchema $schema, array &$outside): void
    {
        $value = & $config;
        foreach ($path as $part) {
            $value = & $value[$part];
        }

        $field = $schema->getActiveField($path, $config);
        if ($field === null) {
            // Elements of lists and free-form objects belong to their field.
            for ($parent = array_slice($path, 0, -1); $parent !== []; array_pop($parent)) {
                $owner = $schema->getActiveField($parent, $config);
                if ($owner !== null && ($owner->type !== FieldType::OBJECT || $owner->objectFields === [])) {
                    return;
                }
            }
        }
        if (is_array($value) && $value !== []
            && ($field === null || ($field->type === FieldType::OBJECT && $field->objectFields !== []))) {
            foreach (array_keys($value) as $key) {
                $this->applySchema($config, [...$path, (string) $key], $schema, $outside);
            }
            return;
        }
        if ($field === null) {
            if ($value !== [] || count($path) !== 1 || $schema->getSection($path[0]) === null) {
                $outside[] = '/' . implode('/', array_map(
                    static fn (string $part): string => strtr($part, ['~' => '~0', '/' => '~1']),
                    $path
                ));
            }
            return;
        }
        // Objects may be filled by later operations, the final validation covers them.
        if ($field->type !== FieldType::OBJECT) {
            $errors = $field->validate($value)->getErrors();
            if ($errors !== []) {
                throw new InvalidArgumentException(implode('; ', $errors));
            }
        }
        if ($field->nativeBooleans || ($field->type === FieldType::INTEGER && $field->options !== [])) {
            $value = $field->normalizeValue($value);
        }
        if ($field->type === FieldType::PHP_CODE && is_string($value)) {
            $value = new LiteralCode($value);
        }
    }

    private function normalizeValue(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->normalizeValue($item);
            }
        }
        return $value;
    }

    private function setSessionHandler(array $params): array
    {
        $type = (string) ($params['type'] ?? '');
        $type = match (strtolower($type)) {
            'hashtable' => 'HashTable',
            default => ucfirst(strtolower($type)),
        };
        $driverParams = $params['params'] ?? null;
        if ($driverParams === null || !is_array($driverParams)) {
            throw new InvalidArgumentException("'params' must be an object.");
        }

        $logical = ['type' => $type, 'params' => $driverParams];
        $fields = (new SessionHandlerDriverMeta($this->repository))->getFields();
        $errors = (new ConfigSection('sessionhandler', fields: $fields))->validate($logical)->getErrors();
        if ($errors !== []) {
            throw new InvalidArgumentException(implode('; ', $errors));
        }

        $updated = $this->editor->update(function (array $conf) use ($type, $driverParams, $params): array {
            $conf['sessionhandler'] = [
                'type' => $type,
                'params' => $driverParams,
                'hashtable' => (bool) ($params['hashtable'] ?? false),
            ];
            return $conf;
        });

        return ['sessionhandler' => $updated['sessionhandler']];
    }

    private function setCookieDomain(array $params): array
    {
        if (!array_key_exists('domain', $params) || !is_string($params['domain'])) {
            throw new InvalidArgumentException("'domain' must be a string.");
        }

        $updated = $this->editor->update(function (array $conf) use ($params): array {
            $conf['cookie']['domain'] = $params['domain'];
            return $conf;
        });

        return ['cookie' => $updated['cookie']];
    }
}
