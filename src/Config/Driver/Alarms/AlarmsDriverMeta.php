<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Alarms;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

final class AlarmsDriverMeta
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
                description: 'Alarm storage driver',
                required: true,
                default: 'sql',
                options: [
                    'none' => 'None',
                    'sql' => 'SQL',
                ],
                conditionalFields: new ConditionalFields([
                    'sql' => ParamsMeta::wrap([
                        ...(new SqlReferenceMeta($this->driverRepository))->getFields(),
                        new PropertyMetadata(
                            name: 'table',
                            type: FieldType::TEXT,
                            description: 'Alarm table name',
                            required: false,
                            default: 'horde_alarms',
                        ),
                        new PropertyMetadata(
                            name: 'ttl',
                            type: FieldType::INTEGER,
                            description: 'Alarm polling interval in seconds',
                            required: false,
                            default: 300,
                        ),
                    ]),
                ]),
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        $errors = $this->validateFields($this->getFields(), $config);
        $ttl = is_array($config[ParamsMeta::NAME] ?? null) ? ($config[ParamsMeta::NAME]['ttl'] ?? null) : null;
        if (is_numeric($ttl) && (int) $ttl < 1) {
            $errors[] = 'Alarm TTL must be at least 1 second';
        }
        return new ValidationResult($errors);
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
