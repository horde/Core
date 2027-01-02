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
    ) {
    }

    public function hasMethod(string $method, ?ApiCallContext $context = null): bool
    {
        return in_array($method, [
            'horde.config.get',
            'horde.configschema.get',
            'horde.config.validate',
            'horde.config.patch',
            'horde.config.activate',
            'horde.config.set_sessionhandler',
            'horde.config.set_cookie_domain',
        ], true);
    }

    public function getMethodDescriptor(string $method, ?ApiCallContext $context = null): ?MethodDescriptor
    {
        return match ($method) {
            'horde.config.get' => new MethodDescriptor(
                $method,
                'Read the current Horde configuration values used by the configuration tools',
                inputSchema: ['type' => 'object', 'additionalProperties' => false],
            ),
            'horde.configschema.get' => new MethodDescriptor(
                $method,
                'Read the application configuration schema',
                inputSchema: ['type' => 'object', 'additionalProperties' => false],
            ),
            'horde.config.validate' => new MethodDescriptor(
                $method,
                'Validate configuration without writing it',
                inputSchema: [
                    'type' => 'object',
                    'properties' => ['config' => ['type' => 'object']],
                    'required' => ['config'],
                    'additionalProperties' => false,
                ],
            ),
            'horde.config.patch' => new MethodDescriptor(
                $method,
                'Apply and validate a JSON path configuration patch',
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
            'horde.config.activate' => new MethodDescriptor(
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
            'horde.config.set_sessionhandler' => new MethodDescriptor(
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
            'horde.config.set_cookie_domain' => new MethodDescriptor(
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
        return array_values(array_filter([
            $this->getMethodDescriptor('horde.config.get', $context),
            $this->getMethodDescriptor('horde.configschema.get', $context),
            $this->getMethodDescriptor('horde.config.validate', $context),
            $this->getMethodDescriptor('horde.config.patch', $context),
            $this->getMethodDescriptor('horde.config.activate', $context),
            $this->getMethodDescriptor('horde.config.set_sessionhandler', $context),
            $this->getMethodDescriptor('horde.config.set_cookie_domain', $context),
        ]));
    }

    public function invoke(string $method, array $params, ?ApiCallContext $context = null): Result
    {
        return match ($method) {
            'horde.config.get' => new Result($this->get()),
            'horde.configschema.get' => new Result($this->getSchema()),
            'horde.config.validate' => new Result($this->validate($params)),
            'horde.config.patch' => new Result($this->patch($params)),
            'horde.config.activate' => new Result($this->activate($params)),
            'horde.config.set_sessionhandler' => new Result($this->setSessionHandler($params)),
            'horde.config.set_cookie_domain' => new Result($this->setCookieDomain($params)),
            default => throw new InvalidArgumentException("Unknown configuration method: {$method}"),
        };
    }

    private function get(): array
    {
        return $this->editor->read();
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
        $result = $this->getResolvedSchema()->validate($this->normalizeValue($params['config']));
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

        $updated = $this->editor->update(function (array $conf) use ($operations, $schema): array {
            $before = $schema->validate($conf)->getErrors();
            foreach ($operations as $operation) {
                if (is_object($operation)) {
                    $operation = (array) $operation;
                }
                if (!is_array($operation)) {
                    throw new InvalidArgumentException('Each operation must be an object.');
                }
                $this->applyOperation($conf, $operation, $schema);
            }
            $after = $schema->validate($conf)->getErrors();
            $newErrors = array_values(array_diff($after, $before));
            if ($newErrors !== []) {
                throw new InvalidArgumentException(implode('; ', $newErrors));
            }
            return $conf;
        });

        return ['config' => $updated];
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

    /** @param array<string, mixed> $operation */
    private function applyOperation(array &$config, array $operation, ConfigSchema $schema): void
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
        $last = array_pop($parts);
        $cursor = & $config;
        foreach ($parts as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                if ($op !== 'add') {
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
        if ($op === 'replace' && (!is_array($cursor) || !array_key_exists($last, $cursor))) {
            throw new InvalidArgumentException("Configuration path does not exist: {$path}");
        }
        $value = $this->normalizeValue($operation['value']);
        $field = $schema->getField(implode('.', [...$parts, $last]));
        if ($field?->type === FieldType::PHP_CODE && is_string($value)) {
            $value = new LiteralCode($value);
        }
        $cursor[$last] = $value;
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
