<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Admin\Resource;

use Horde\Rpc\Dispatch\ApiCallContext;
use Horde\Rpc\Dispatch\ApiProvider;
use Horde\Rpc\Dispatch\MethodDescriptor;
use Horde\Rpc\Dispatch\MethodInvoker;
use Horde\Rpc\Dispatch\Result;
use InvalidArgumentException;
use stdClass;

/**
 * Registry of admin resource providers exposed to the MCP transport.
 *
 * Holds one AdminResourceProvider per resource type and projects each
 * (type, operation) pair into a Horde\Rpc\Dispatch\MethodDescriptor named
 * "<type>.<operation>". Implements shared dispatch interfaces.
 *
 * Distinct from the user facing Horde\Core\Api\ApiRegistry
 * wired exclusively to the admin MCP endpoint.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class AdminResourceRegistry implements ApiProvider, MethodInvoker
{
    /**
     * @var array<string, AdminResourceProvider> Keyed by resource type.
     */
    private array $providers = [];

    /**
     * Register (or replace) a provider for its resource type.
     */
    public function register(AdminResourceProvider $provider): void
    {
        $this->providers[$provider->type()] = $provider;
    }

    /**
     * The JSON Schema for a resource type's instance or null if the type is
     * unknown or carries no schema. For a non-MCP schema read path.
     */
    public function schemaFor(string $type): ?array
    {
        return $this->providers[$type]?->descriptor()->schema;
    }

    public function hasMethod(string $method, ?ApiCallContext $context = null): bool
    {
        $split = $this->split($method);
        if ($split === null) {
            return false;
        }
        [$type, $operation] = $split;

        $provider = $this->providers[$type] ?? null;

        return $provider !== null && $provider->descriptor()->supports($operation);
    }

    public function getMethodDescriptor(string $method, ?ApiCallContext $context = null): ?MethodDescriptor
    {
        $split = $this->split($method);
        if ($split === null) {
            return null;
        }
        [$type, $operation] = $split;

        $provider = $this->providers[$type] ?? null;
        if ($provider === null || !$provider->descriptor()->supports($operation)) {
            return null;
        }

        return $this->describe($provider->descriptor(), $operation);
    }

    /**
     * @return list<MethodDescriptor>
     */
    public function listMethods(?ApiCallContext $context = null): array
    {
        $methods = [];
        foreach ($this->providers as $provider) {
            $descriptor = $provider->descriptor();
            foreach ($descriptor->operations as $operation) {
                $methods[] = $this->describe($descriptor, $operation);
            }
        }

        return $methods;
    }

    public function invoke(string $method, array $params, ?ApiCallContext $context = null): Result
    {
        $split = $this->split($method);
        if ($split === null) {
            throw new InvalidArgumentException("Unknown admin resource method: {$method}");
        }
        [$type, $operation] = $split;

        $provider = $this->providers[$type] ?? null;
        if ($provider === null || !$provider->descriptor()->supports($operation)) {
            throw new InvalidArgumentException("Unknown admin resource method: {$method}");
        }

        $identity = $provider->descriptor()->identity[0] ?? 'id';

        // The transport shallow-casts arguments. Nested objects (filter, patch)
        // may still be stdClass.
        $params = $this->deepToArray($params);

        try {
            $value = match ($operation) {
                'list' => $provider->list($params),
                'get' => $provider->get($this->requireId($params, $identity, $method)),
                'create' => $provider->create($params),
                'update' => $provider->update(
                    $this->requireId($params, $identity, $method),
                    $params['patch'] ?? $params,
                ),
                'delete' => $this->asDeleted(
                    $provider,
                    $this->requireId($params, $identity, $method),
                    $identity,
                ),
                'search' => $provider->search($params['filter'] ?? $params),
                default => throw new InvalidArgumentException(
                    "Unsupported admin resource operation: {$operation}"
                ),
            };
        } catch (AdminResourceException $e) {
            // Rethrow with the stable error code prefixed.
            throw new AdminResourceException(
                $e->errorCode,
                '[' . $e->errorCode . '] ' . $e->getMessage(),
                $e->getPrevious(),
            );
        }

        return new Result($value);
    }

    /**
     * Run delete and return a small confirmation payload.
     */
    private function asDeleted(AdminResourceProvider $provider, string $id, string $identity): array
    {
        $provider->delete($id);

        return ['deleted' => true, $identity => $id];
    }

    /**
     * Recursively convert stdClass values to arrays.
     *
     * @param mixed $value
     * @return mixed
     */
    private function deepToArray(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $value = (array) $value;
        }

        if (is_array($value)) {
            return array_map(fn($v) => $this->deepToArray($v), $value);
        }

        return $value;
    }

    /**
     * Extract the identity argument.
     */
    private function requireId(array $params, string $identity, string $method): string
    {
        $value = $params[$identity] ?? $params['id'] ?? null;
        if (!is_string($value) || $value === '') {
            throw AdminResourceException::invalidRequest(
                "Method {$method} requires a '{$identity}' argument."
            );
        }

        return $value;
    }

    /**
     * Build the transport MethodDescriptor for one operation.
     */
    private function describe(AdminResourceDescriptor $descriptor, string $operation): MethodDescriptor
    {
        return new MethodDescriptor(
            name: $descriptor->type . '.' . $operation,
            description: $this->operationDescription($descriptor, $operation),
            inputSchema: $this->inputSchema($descriptor, $operation),
        );
    }

    private function operationDescription(AdminResourceDescriptor $descriptor, string $operation): string
    {
        $what = $descriptor->description !== '' ? $descriptor->description : $descriptor->type;

        return match ($operation) {
            'list' => "List {$what}",
            'get' => "Get a single {$what} by identity",
            'create' => "Create a {$what}",
            'update' => "Update a {$what}",
            'delete' => "Delete a {$what}",
            'search' => "Search {$what}",
            default => "{$operation} {$what}",
        };
    }

    /**
     * Project an operation specific input schema.
     *
     * When the resource type carries a JSON Schema, the operation schemas are
     * derived from it.
     * A minimal generic schema is used otherwise.
     */
    private function inputSchema(AdminResourceDescriptor $descriptor, string $operation): array
    {
        $identity = $descriptor->identity[0] ?? 'id';
        $properties = $descriptor->schema['properties'] ?? [];

        return match ($operation) {
            'list' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'minimum' => 1],
                    'perPage' => ['type' => 'integer', 'minimum' => 1],
                ],
                'additionalProperties' => false,
            ],
            'get', 'delete' => [
                'type' => 'object',
                'properties' => [$identity => $this->fieldSchema($properties, $identity)],
                'required' => [$identity],
                'additionalProperties' => false,
            ],
            'create' => $this->createSchema($descriptor, $properties),
            'update' => [
                'type' => 'object',
                'properties' => [
                    $identity => $this->fieldSchema($properties, $identity),
                    'patch' => [
                        'type' => 'object',
                        'properties' => $this->subset($properties, 'x-horde-modifiable'),
                        'additionalProperties' => false,
                    ],
                ],
                'required' => [$identity, 'patch'],
                'additionalProperties' => false,
            ],
            'search' => $this->searchSchema($descriptor, $properties),
            default => [
                'type' => 'object',
                'additionalProperties' => true,
            ],
        };
    }

    /**
     * Schema for the create operation.
     *
     * @param array<string, array> $properties
     */
    private function createSchema(AdminResourceDescriptor $descriptor, array $properties): array
    {
        $creatable = $this->subset($properties, 'x-horde-creatable');

        if ($creatable === []) {
            // No schema metadata: Accept anything and let the provider validate.
            return ['type' => 'object', 'additionalProperties' => true];
        }

        $required = array_values(array_intersect(
            $descriptor->schema['required'] ?? [],
            array_keys($creatable),
        ));

        $schema = [
            'type' => 'object',
            'properties' => $creatable,
            'additionalProperties' => false,
        ];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Schema for the search operation
     *
     * @param array<string, array> $properties
     */
    private function searchSchema(AdminResourceDescriptor $descriptor, array $properties): array
    {
        if ($descriptor->searchFields === []) {
            return ['type' => 'object', 'additionalProperties' => true];
        }

        $filterProps = [];
        foreach ($descriptor->searchFields as $field) {
            $filterProps[$field] = ['type' => 'string'];
        }

        return [
            'type' => 'object',
            'properties' => [
                'filter' => [
                    'type' => 'object',
                    'properties' => $filterProps,
                    'additionalProperties' => false,
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * Pick the subset of properties flagged by an x-horde-* keyword
     *
     * @param array<string, array> $properties
     * @return array<string, array>
     */
    private function subset(array $properties, string $flag): array
    {
        $subset = [];
        foreach ($properties as $name => $prop) {
            if (!empty($prop[$flag])) {
                $subset[$name] = $this->stripExtensions($prop);
            }
        }

        return $subset;
    }

    /**
     * Schema for a single named field
     *
     * Defaults to string.
     *
     * @param array<string, array> $properties
     */
    private function fieldSchema(array $properties, string $field): array
    {
        if (isset($properties[$field])) {
            return $this->stripExtensions($properties[$field]);
        }

        return ['type' => 'string'];
    }

    /**
     * Strip x-horde-* behavioural keywords from a property schema.
     * The plain JSON Schema remains.
     *
     * @param array $prop
     */
    private function stripExtensions(array $prop): array
    {
        foreach (array_keys($prop) as $key) {
            if (str_starts_with((string) $key, 'x-horde-')) {
                unset($prop[$key]);
            }
        }

        return $prop;
    }

    /**
     * Split "<type>.<operation>" into [type, operation]
     *
     * The type itself may contain dots (e.g. "horde.group.list" -> ["horde.group", "list"]).
     *
     * @return array{0: string, 1: string}|null
     */
    private function split(string $method): ?array
    {
        $pos = strrpos($method, '.');
        if ($pos === false) {
            return null;
        }

        return [substr($method, 0, $pos), substr($method, $pos + 1)];
    }
}
