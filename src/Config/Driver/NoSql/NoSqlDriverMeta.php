<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\NoSql;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * NoSql backend. Currently only Mongodb and "No Nosql support" is available. See separate MongoDb driver schema.
 */
final class NoSqlDriverMeta
{
    public function __construct(private readonly DriverRepository $driverRepository) {}

    public function getFields(): array
    {
        $options = ['none' => 'None'];
        $fields = [];
        foreach ($this->driverRepository->getByType('nosql') as $name => $driver) {
            $options[$name] = $driver->getDescription();
            $fields[$name] = $driver->getFields();
        }

        return [
            new PropertyMetadata(
                name: 'driver',
                type: FieldType::SWITCH,
                description: 'NoSQL backend',
                required: true,
                default: 'none',
                options: $options,
                conditionalFields: new ConditionalFields($fields),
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
            $errors = array_merge($errors, $field->validate($config[$field->name] ?? null)->getErrors());
            if ($field->conditionalFields === null) {
                continue;
            }
            $value = $config[$field->name] ?? $field->default;
            if ($value !== null) {
                $errors = array_merge($errors, $this->validateFields(
                    $field->conditionalFields->getFieldsForCase((string) $value),
                    $config
                ));
            }
        }
        return $errors;
    }
}
