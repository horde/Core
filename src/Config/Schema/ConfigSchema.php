<?php

declare(strict_types=1);

namespace Horde\Core\Config\Schema;

use Horde\Core\Config\Metadata\ValidationResult;
use InvalidArgumentException;
use JsonSerializable;

/**
 * A configuration schema outlines the legal fields, values, subsystems and drivers for a Horde 6 application.
 *
 * It is a superset of what the confxml can do.
 */
class ConfigSchema implements JsonSerializable
{
    /**
     * @param array<ConfigSection> $sections
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description = '',
        private readonly array $sections = [],
    ) {}

    /** @return array<ConfigSection> */
    public function getSections(): array
    {
        return $this->sections;
    }

    public function getSection(string $name): ?ConfigSection
    {
        foreach ($this->sections as $section) {
            if ($section->name === $name) {
                return $section;
            }
        }
        return null;
    }

    public function getField(string $path): ?\Horde\Core\Config\Metadata\PropertyMetadata
    {
        [$sectionName, $fieldName] = array_pad(explode('.', $path, 2), 2, null);
        $section = $this->getSection($sectionName);
        if ($section === null || $fieldName === null) {
            return null;
        }
        return $section->getField($fieldName);
    }

    /** @return array<string, array<string, mixed>> */
    public function getDefaultConfig(): array
    {
        $config = [];
        foreach ($this->sections as $section) {
            $values = [];
            foreach ($section->getFields() as $field) {
                if ($field->default !== null) {
                    $values[$field->name] = $field->normalizeValue($field->default);
                } elseif ($field->type === \Horde\Core\Config\Metadata\FieldType::OBJECT) {
                    $values[$field->name] = $this->defaultObject($field->objectFields);
                }
            }
            $config[$section->name] = $values;
        }
        return $config;
    }

    /** @param array<\Horde\Core\Config\Metadata\PropertyMetadata> $fields */
    private function defaultObject(array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            if ($field->default !== null) {
                $values[$field->name] = $field->normalizeValue($field->default);
            } elseif ($field->type === \Horde\Core\Config\Metadata\FieldType::OBJECT) {
                $values[$field->name] = $this->defaultObject($field->objectFields);
            }
        }
        return $values;
    }

    /** @param array<string, mixed> $config */
    public function validate(array $config): ValidationResult
    {
        $errors = [];
        foreach ($this->sections as $section) {
            $values = $config[$section->name] ?? [];
            if (!is_array($values)) {
                $errors[] = "Configuration section '{$section->name}' must be an array";
                continue;
            }
            $errors = array_merge($errors, $section->validate($values)->getErrors());
        }
        return new ValidationResult($errors);
    }

    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'sections' => array_map(
                static fn(ConfigSection $section): array => $section->jsonSerialize(),
                $this->sections
            ),
        ];
    }
}
