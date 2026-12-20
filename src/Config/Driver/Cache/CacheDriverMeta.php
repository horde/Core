<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Cache;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Metadata for Horde Cache subsystem configuration.
 *
 * The hashtable is a reference to the central distributed hash table
 * configuration. You need to configure the Hashtable driver first to use it.
 */
final class CacheDriverMeta
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
    ) {}

    /**
     * @return array<PropertyMetadata>
     */
    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'default_lifetime',
                type: FieldType::INTEGER,
                description: 'Default cache lifetime in seconds',
                required: true,
                default: 86400,
            ),
            new PropertyMetadata(
                name: 'driver',
                type: FieldType::SWITCH,
                description: 'Persistent cache backend',
                required: true,
                default: 'file',
                options: [
                    'null' => 'None',
                    'apc' => 'APC',
                    'file' => 'Filesystem',
                    'hashtable' => 'Distributed hash table',
                    'nosql' => 'NoSQL database',
                    'sql' => 'SQL database',
                    'xcache' => 'XCache',
                ],
            ),
            new PropertyMetadata(
                name: 'params',
                type: FieldType::OBJECT,
                description: 'Cache backend parameters',
                objectFields: [
                new PropertyMetadata(
                    name: 'dir',
                    type: FieldType::TEXT,
                    description: 'Cache directory',
                ),
                new PropertyMetadata(
                    name: 'sub',
                    type: FieldType::INTEGER,
                    description: 'Number of cache subdirectory levels',
                    default: 0,
                ),
                new PropertyMetadata(
                    name: 'prefix',
                    type: FieldType::TEXT,
                    description: 'Prefix for cache entries',
                ),
                new PropertyMetadata(
                    name: 'driverconfig',
                    type: FieldType::TEXT,
                    description: 'Backend connection configuration',
                ),
                new PropertyMetadata(
                    name: 'table',
                    type: FieldType::TEXT,
                    description: 'Cache table name',
                    default: 'horde_cache',
                ),
                ],
            ),
            new PropertyMetadata(
                name: 'use_memorycache',
                type: FieldType::SWITCH,
                description: 'Separate memory cache backend',
                required: false,
                default: 'none',
                options: [
                    'none' => 'None',
                    'apc' => 'APC',
                    'eaccelerator' => 'eAccelerator',
                    'hashtable' => 'Distributed hash table',
                    'xcache' => 'XCache',
                ],
            ),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function validate(array $config): ValidationResult
    {
        return new ValidationResult($this->validateFields($this->getFields(), $config));
    }

    /**
     * @param array<PropertyMetadata> $fields
     * @param array<string, mixed> $config
     * @return array<string>
     */
    private function validateFields(array $fields, array $config): array
    {
        $errors = [];

        foreach ($fields as $field) {
            $result = $field->validate($config[$field->name] ?? null);
            $errors = array_merge($errors, $result->getErrors());

            if ($field->conditionalFields === null) {
                continue;
            }

            $value = $config[$field->name] ?? $field->default;
            if ($value === null) {
                continue;
            }

            $conditional = $field->conditionalFields->getFieldsForCase((string) $value);
            $errors = array_merge($errors, $this->validateFields($conditional, $config));
        }

        return $errors;
    }
}
