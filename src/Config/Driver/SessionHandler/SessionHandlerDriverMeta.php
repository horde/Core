<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\SessionHandler;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Metadata for Horde session handler driver configuration.
 * SQL configuration can be individual or dependent on the base SQL driver configuration.
 */
final class SessionHandlerDriverMeta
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
                name: 'type',
                type: FieldType::SWITCH,
                description: 'Session handler driver',
                required: true,
                default: 'Builtin',
                options: [
                    'Builtin' => 'PHP default session handler',
                    'External' => 'Custom session handler callbacks',
                    'File' => 'Filesystem storage',
                    'HashTable' => 'Distributed hash table',
                    'Nosql' => 'NoSQL database',
                    'Sql' => 'SQL database',
                ],
                conditionalFields: new ConditionalFields([
                    'External' => ParamsMeta::wrap($this->externalFields()),
                    'File' => ParamsMeta::wrap([
                        new PropertyMetadata(
                            name: 'path',
                            type: FieldType::TEXT,
                            description: 'Directory for session files',
                            required: true,
                            default: '/tmp/',
                        ),
                    ]),
                    'HashTable' => ParamsMeta::wrap([
                        new PropertyMetadata(
                            name: 'track',
                            type: FieldType::BOOLEAN,
                            description: 'Track active session information',
                            required: false,
                            default: false,
                        ),
                    ]),
                    'Nosql' => ParamsMeta::wrap([
                        new PropertyMetadata(
                            name: 'driverconfig',
                            type: FieldType::TEXT,
                            description: 'NoSQL connection configuration',
                            required: true,
                        ),
                    ]),
                    'Sql' => ParamsMeta::wrap([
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
                            description: 'Session table name',
                            required: false,
                            default: 'horde_sessionhandler',
                        ),
                    ]),
                ]),
                aliases: [
                    'builtin' => 'Builtin',
                    'external' => 'External',
                    'file' => 'File',
                    'hashtable' => 'HashTable',
                    'nosql' => 'Nosql',
                    'sql' => 'Sql',
                ],
            ),
            new PropertyMetadata(
                name: 'hashtable',
                type: FieldType::BOOLEAN,
                description: 'Use a distributed hash table to cache session information',
                required: false,
                default: false,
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
    private function externalFields(): array
    {
        return array_map(
            static fn(string $name): PropertyMetadata => new PropertyMetadata(
                name: $name,
                type: FieldType::PHP_CODE,
                description: sprintf('Session handler %s() callback', $name),
                required: true,
            ),
            ['open', 'close', 'read', 'write', 'destroy', 'gc'],
        );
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

            $conditionalFields = $field->conditionalFields->getFieldsForCase((string) $value);
            $errors = array_merge($errors, $this->validateFields($conditionalFields, $config));
        }

        return $errors;
    }
}
