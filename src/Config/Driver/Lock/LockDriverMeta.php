<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Lock;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;


/**
 * Horde's locking backend for application resources
 *
 *
 * Used in the auth driver's generic user lockout, in sync protocols and in wiki edits.
 */
final class LockDriverMeta
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
    ) {}

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'driver',
                type: FieldType::SWITCH,
                description: 'Lock storage driver',
                required: true,
                default: 'sql',
                options: [
                    'none' => 'Disable Horde locks',
                    'nosql' => 'NoSQL',
                    'sql' => 'SQL',
                ],
                conditionalFields: new ConditionalFields([
                    'nosql' => ParamsMeta::wrap([
                        new PropertyMetadata(
                            name: 'driverconfig',
                            type: FieldType::TEXT,
                            description: 'NoSQL connection configuration',
                            required: true,
                        ),
                    ]),
                    'sql' => ParamsMeta::wrap([
                        ...(new SqlReferenceMeta($this->driverRepository))->getFields(),
                        new PropertyMetadata(
                            name: 'table',
                            type: FieldType::TEXT,
                            description: 'Lock table name',
                            required: false,
                            default: 'horde_locks',
                        ),
                    ]),
                ]),
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        return new ValidationResult($this->validateFields($this->getFields(), $config));
    }

    private function validateFields(array $fields, array $config): array
    {
        $errors = [];
        foreach ($fields as $field) {
            $errors = array_merge(
                $errors,
                $field->validate($config[$field->name] ?? null)->getErrors()
            );
            if ($field->conditionalFields === null) {
                continue;
            }
            $value = $config[$field->name] ?? $field->default;
            if ($value !== null) {
                $errors = array_merge(
                    $errors,
                    $this->validateFields(
                        $field->conditionalFields->getFieldsForCase((string) $value),
                        $config
                    )
                );
            }
        }
        return $errors;
    }
}
