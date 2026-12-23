<?php

declare(strict_types=1);

namespace Horde\Core\Config\Schema;

use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;
use JsonSerializable;

/**
 * A section structure inside a Config Schema.
 *
 * Similar to a section in the config XML it logically groups individual settings.
 */
final class ConfigSection implements JsonSerializable
{
    /**
     * @param array<PropertyMetadata> $fields
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description = '',
        private readonly array $fields = [],
    ) {}

    /** @return array<PropertyMetadata> */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getField(string $name): ?PropertyMetadata
    {
        return $this->getFieldPath(explode('.', $name));
    }

    /** @param array<string> $parts */
    private function getFieldPath(array $parts): ?PropertyMetadata
    {
        $name = array_shift($parts);
        foreach ($this->fields as $field) {
            if ($field->name !== $name) {
                continue;
            }
            if ($parts === []) {
                return $field;
            }
            if ($field->objectFields !== []) {
                $nested = (new self($this->name, $this->description, $field->objectFields))
                    ->getFieldPath($parts);
                if ($nested !== null) {
                    return $nested;
                }
            }
            if ($field->conditionalFields === null) {
                return null;
            }
            foreach ($field->conditionalFields->getCases() as $case) {
                $nested = (new self($this->name, $this->description, $field->conditionalFields->getFieldsForCase($case)))
                    ->getFieldPath($parts);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }
        return null;
    }

    /** @param array<string, mixed> $values */
    public function validate(array $values): ValidationResult
    {
        $errors = [];
        foreach ($this->fields as $field) {
            $value = array_key_exists($field->name, $values) ? $values[$field->name] : $field->default;
            $errors = array_merge($errors, $field->validate($value)->getErrors());
            $errors = array_merge($errors, $this->validateConditional($field, $values));
        }
        return new ValidationResult($errors);
    }

    private function validateConditional(PropertyMetadata $field, array $values): array
    {
        if ($field->conditionalFields === null) {
            return [];
        }
        $value = array_key_exists($field->name, $values) ? $values[$field->name] : $field->default;
        if ($value === null) {
            return [];
        }
        $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        $section = new self($this->name, $this->description, $field->conditionalFields->getFieldsForCase($value));
        return $section->validate($values)->getErrors();
    }

    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'fields' => array_map(
                static fn(PropertyMetadata $field): array => $field->jsonSerialize(),
                $this->fields
            ),
        ];
    }
}
