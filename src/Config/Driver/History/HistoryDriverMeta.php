<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\History;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Horde History backend
 *
 * Heavily used in sync backends and some other items which track history.
 */
final class HistoryDriverMeta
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
                description: 'History storage driver',
                required: true,
                default: 'sql',
                options: [
                    'none' => 'Disable history',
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
                    'sql' => ParamsMeta::wrap((new SqlReferenceMeta($this->driverRepository))->getFields()),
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
