<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\HashTable;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Metadata for the Horde distributed hash table configuration.
 *
 * Currently all hashtable-dependent driver backends rely on this and don't offer a "custom" config variant.
 */
final class HashTableDriverMeta
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
    ) {}

    /**
     * @return array<PropertyMetadata>
     */
    public function getFields(): array
    {
        $drivers = $this->driverRepository->getByType('hashtable');
        $options = ['none' => 'None'];
        $fields = [];

        foreach ($drivers as $name => $driver) {
            $options[$name] = $driver->getDescription();
            $fields[$name] = ParamsMeta::wrap($driver->getFields());
        }

        return [
            new PropertyMetadata(
                name: 'driver',
                type: FieldType::SWITCH,
                description: 'Distributed hash table backend',
                required: true,
                default: 'none',
                options: $options,
                conditionalFields: new ConditionalFields($fields),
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
