<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Cache;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Metadata\ConditionalFields;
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
        $sqlDrivers = $this->driverRepository->getByType('sql');
        $sqlOptions = [];
        $sqlFields = [];
        foreach ($sqlDrivers as $name => $driver) {
            $sqlOptions[$name] = $driver->getDescription();
            $sqlFields[$name] = $driver->getFields();
        }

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
                conditionalFields: new ConditionalFields([
                    'apc' => $this->prefixFields(),
                    'file' => [
                        new PropertyMetadata(
                            name: 'dir',
                            type: FieldType::TEXT,
                            description: 'Cache directory',
                            required: false,
                        ),
                        new PropertyMetadata(
                            name: 'sub',
                            type: FieldType::INTEGER,
                            description: 'Number of cache subdirectory levels',
                            required: false,
                            default: 0,
                        ),
                        ...$this->prefixFields(),
                    ],
                    'hashtable' => $this->prefixFields(),
                    'nosql' => [
                        new PropertyMetadata(
                            name: 'driverconfig',
                            type: FieldType::TEXT,
                            description: 'NoSQL connection configuration',
                            required: true,
                        ),
                    ],
                    'sql' => [
                        new PropertyMetadata(
                            name: 'driverconfig',
                            type: FieldType::SWITCH,
                            description: 'Use the Horde SQL defaults or custom SQL configuration',
                            required: true,
                            default: 'default',
                            options: [
                                'default' => 'Use Horde defaults',
                                'custom' => 'Custom configuration',
                            ],
                            conditionalFields: new ConditionalFields([
                                'custom' => [
                                    new PropertyMetadata(
                                        name: 'phptype',
                                        type: FieldType::ENUM,
                                        description: 'SQL database driver',
                                        required: true,
                                        options: $sqlOptions,
                                        conditionalFields: new ConditionalFields($sqlFields),
                                    ),
                                ],
                            ]),
                        ),
                        new PropertyMetadata(
                            name: 'table',
                            type: FieldType::TEXT,
                            description: 'Cache table name',
                            required: false,
                            default: 'horde_cache',
                        ),
                    ],
                    'xcache' => $this->prefixFields(),
                ]),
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
     * @return array<PropertyMetadata>
     */
    private function prefixFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'prefix',
                type: FieldType::TEXT,
                description: 'Prefix for cache entries',
                required: false,
            ),
        ];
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
