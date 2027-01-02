<?php

declare(strict_types=1);

namespace Horde\Core\Config\Legacy;

use DOMDocument;
use DOMElement;
use DOMNode;
use Horde\PhpConfigFile\Schema\ConditionalFields;
use Horde\PhpConfigFile\Schema\ConfigSchema;
use Horde\PhpConfigFile\Schema\ConfigSection;
use Horde\PhpConfigFile\Schema\FieldType;
use Horde\PhpConfigFile\Schema\PropertyMetadata;
use RuntimeException;

/**
 * Imports the declarative part of a legacy conf.xml schema.
 *
 * Framework-specific elements (SQL/LDAP/VFS driver expansion) are delegated
 * to the caller.
 */
final class LegacyXmlSchemaImporter
{
    /**
     * @param array<string, string> $sectionAliases
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     */
    public function import(
        string $path,
        array $sectionAliases = [],
        ?callable $specialFieldResolver = null,
        ?string $schemaName = null,
    ): ConfigSchema {
        $document = new DOMDocument();
        if (!$document->load($path)) {
            throw new RuntimeException("Unable to load configuration schema XML: {$path}");
        }

        $rootFields = [];
        $sections = [];
        foreach ($document->documentElement?->childNodes ?? [] as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if ($node->tagName === 'configtab') {
                $this->importTab($node, $rootFields, $sections, $sectionAliases, $specialFieldResolver);
                continue;
            }
            if ($node->tagName === 'configsection') {
                $name = $node->getAttribute('name');
                if ($name !== '') {
                    $sections[] = new ConfigSection(
                        $sectionAliases[$name] ?? $name,
                        $node->getAttribute('desc'),
                        $this->fields($node, $specialFieldResolver),
                    );
                }
                continue;
            }
            $field = $this->field($node, $specialFieldResolver);
            if ($field !== null) {
                $rootFields[] = $field;
            }
        }

        return new ConfigSchema(
            $schemaName ?? basename(dirname(dirname($path))),
            'Configuration imported from conf.xml',
            $this->mergeSections($sections),
            $rootFields,
        );
    }

    /**
     * Import fields within an XML node for a framework-specific element handler.
     *
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     * @return list<PropertyMetadata>
     */
    public function importFields(DOMNode $parent, ?callable $specialFieldResolver = null): array
    {
        return $this->fields($parent, $specialFieldResolver);
    }

    /**
     * A configtab is only a presentation group.
     *
     * These are for logical grouping without appending a new key level
     *
     * @param list<PropertyMetadata> $rootFields
     * @param list<ConfigSection> $sections
     * @param array<string, string> $sectionAliases
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     */
    private function importTab(
        DOMElement $tab,
        array &$rootFields,
        array &$sections,
        array $sectionAliases,
        ?callable $specialFieldResolver,
    ): void {
        foreach ($tab->childNodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if ($node->tagName === 'configsection') {
                $name = $node->getAttribute('name');
                if ($name !== '') {
                    $sections[] = new ConfigSection(
                        $sectionAliases[$name] ?? $name,
                        $node->getAttribute('desc') ?: $tab->getAttribute('desc'),
                        $this->fields($node, $specialFieldResolver),
                    );
                }
                continue;
            }
            if (in_array($node->tagName, ['configheader', 'configdescription', 'configplaceholder'], true)) {
                continue;
            }
            $field = $this->field($node, $specialFieldResolver);
            if ($field !== null) {
                $rootFields[] = $field;
            }
        }
    }

    /**
     * @return list<ConfigSection>
     */
    private function mergeSections(array $sections): array
    {
        $merged = [];
        foreach ($sections as $section) {
            if (!isset($merged[$section->name])) {
                $merged[$section->name] = $section;
                continue;
            }
            $merged[$section->name] = $merged[$section->name]->withFallback($section);
        }
        return array_values($merged);
    }

    /**
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     * @return list<PropertyMetadata>
     */
    private function fields(DOMNode $parent, ?callable $specialFieldResolver): array
    {
        $fields = [];
        foreach ($parent->childNodes as $node) {
            if (!$node instanceof DOMElement || in_array($node->tagName, [
                'configheader',
                'configdescription',
                'configplaceholder',
            ], true)) {
                continue;
            }
            $field = $this->field($node, $specialFieldResolver);
            if ($field !== null) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     */
    private function field(DOMElement $node, ?callable $specialFieldResolver): ?PropertyMetadata
    {
        if (in_array($node->tagName, [
            'configheader',
            'configdescription',
            'configplaceholder',
        ], true)) {
            return null;
        }
        if ($node->tagName === 'configsection') {
            $name = $node->getAttribute('name');
            if ($name === '') {
                throw new RuntimeException('A <configsection> element is missing its name.');
            }
            return new PropertyMetadata(
                name: $name,
                type: FieldType::OBJECT,
                description: $node->getAttribute('desc'),
                required: $node->getAttribute('required') === 'true',
                objectFields: $this->fields($node, $specialFieldResolver),
            );
        }
        if ($node->tagName === 'configswitch') {
            return $this->switchField($node, $specialFieldResolver);
        }
        if (in_array($node->tagName, [
            'configsql',
            'confignosql',
            'configldap',
            'configldapuser',
            'configvfs',
        ], true)) {
            if ($specialFieldResolver === null) {
                throw new RuntimeException("No handler for specialized XML element <{$node->tagName}>.");
            }
            $field = $specialFieldResolver($node);
            if ($field->name === '') {
                throw new RuntimeException("The handler for <{$node->tagName}> returned an unnamed field.");
            }
            return $field;
        }

        $field = $this->leafField($node);
        if ($field === null) {
            throw new RuntimeException("Unsupported configuration XML element <{$node->tagName}>.");
        }
        if ($field->name === '') {
            throw new RuntimeException("Configuration XML element <{$node->tagName}> is missing its field name.");
        }
        return $field;
    }

    /**
     * @param callable(DOMElement): PropertyMetadata|null $specialFieldResolver
     */
    private function switchField(DOMElement $node, ?callable $specialFieldResolver): PropertyMetadata
    {
        $options = [];
        $cases = [];
        $aliases = [];
        $unsetFields = [];
        $hasUnsetCase = false;
        $firstCaseHasName = null;
        foreach ($node->childNodes as $case) {
            if (!$case instanceof DOMElement || $case->tagName !== 'case') {
                continue;
            }
            if ($firstCaseHasName === null) {
                $firstCaseHasName = $case->hasAttribute('name');
            }
            if (!$case->hasAttribute('name')) {
                $hasUnsetCase = true;
                $unsetFields = [
                    ...$unsetFields,
                    ...$this->fields($case, $specialFieldResolver),
                ];
                continue;
            }
            $name = $case->getAttribute('name');
            $options[$name] = $case->getAttribute('desc') ?: $name;
            $cases[$name] = $this->fields($case, $specialFieldResolver);
            $this->readAliases($case, $name, $aliases);
        }

        $default = $this->defaultValue($node, FieldType::SWITCH);
        if ($default === null && $options !== [] && $firstCaseHasName !== false) {
            $default = array_key_first($options);
        }
        $default = $this->unquotedSelectionDefault($node, $default);
        $required = $node->getAttribute('required') !== 'false';

        return new PropertyMetadata(
            name: $this->fieldName($node),
            type: $this->selectionType($node, $options, FieldType::SWITCH),
            description: $node->getAttribute('desc'),
            required: $required,
            default: $default,
            options: $options,
            conditionalFields: new ConditionalFields($cases, [], $unsetFields),
            aliases: $aliases,
            allowUnset: $hasUnsetCase || !$required,
            nativeBooleans: true,
        );
    }

    private function leafField(DOMElement $node): ?PropertyMetadata
    {
        $types = [
            'configstring' => FieldType::TEXT,
            'configinteger' => FieldType::INTEGER,
            'configboolean' => FieldType::BOOLEAN,
            'configsecret' => FieldType::PASSWORD,
            'configpassword' => FieldType::PASSWORD,
            'configenum' => FieldType::ENUM,
            'configmultienum' => FieldType::MULTI_ENUM,
            'configlist' => FieldType::STRING_LIST,
            'configphp' => FieldType::PHP_CODE,
        ];
        if (!isset($types[$node->tagName])) {
            return null;
        }

        $type = $types[$node->tagName];
        $options = [];
        $optionsSource = null;
        $aliases = [];
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->tagName !== 'values') {
                continue;
            }
            foreach ($child->childNodes as $option) {
                if (!$option instanceof DOMElement) {
                    continue;
                }
                if ($option->tagName === 'configspecial') {
                    $application = $option->getAttribute('application');
                    $specialName = $option->getAttribute('name');
                    if ($application === '' || $specialName === '') {
                        throw new RuntimeException('A <configspecial> element needs application and name attributes.');
                    }
                    $optionsSource = "configspecial:{$application}:{$specialName}";
                    continue;
                }
                if ($option->tagName !== 'value') {
                    continue;
                }
                $value = trim($option->textContent);
                $options[$value] = $option->getAttribute('desc') ?: $value;
                $this->readAliases($option, $value, $aliases);
            }
        }

        $default = $this->defaultValue($node, $type);
        if ($type === FieldType::ENUM && $default === null && $options !== []) {
            $default = array_key_first($options);
        }
        if ($type === FieldType::MULTI_ENUM && $default === null) {
            $default = [];
        }
        if ($type === FieldType::ENUM) {
            $default = $this->unquotedSelectionDefault($node, $default);
            $type = $this->selectionType($node, $options, $type);
        }

        return new PropertyMetadata(
            name: $this->fieldName($node),
            type: $type,
            description: $node->getAttribute('desc'),
            required: $node->getAttribute('required') !== 'false',
            default: $default,
            options: $options,
            aliases: $aliases,
            optionsSource: $optionsSource,
            nativeBooleans: in_array($node->tagName, ['configstring', 'configsecret', 'configpassword', 'configenum'], true),
        );
    }

    private function selectionType(DOMElement $node, array $options, FieldType $fallback): FieldType
    {
        if ($options === []) {
            return $fallback;
        }
        $keys = array_map('strval', array_keys($options));
        if (array_diff($keys, ['true', 'false']) === []) {
            return FieldType::BOOLEAN;
        }
        if ($node->getAttribute('quote') === 'false') {
            foreach ($keys as $key) {
                if (preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $key) !== 1
                    || filter_var($key, FILTER_VALIDATE_INT) === false) {
                    return $fallback;
                }
            }
            return FieldType::INTEGER;
        }
        return $fallback;
    }

    private function fieldName(DOMElement $node): string
    {
        return $node->getAttribute('name') ?: $node->getAttribute('switchname');
    }

    private function unquotedSelectionDefault(DOMElement $node, mixed $value): mixed
    {
        if ($node->getAttribute('quote') !== 'false' || !is_string($value)) {
            return $value;
        }
        return match (true) {
            $value === 'true' => true,
            $value === 'false' => false,
            preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $value) === 1
                && filter_var($value, FILTER_VALIDATE_INT) !== false => (int) $value,
            default => $value,
        };
    }

    private function defaultValue(DOMElement $node, FieldType $type): mixed
    {
        $value = $node->getAttribute('default');
        if ($value === '') {
            $value = $this->directText($node);
        }
        if ($value === '') {
            return $type === FieldType::BOOLEAN ? false : null;
        }

        if ($node->getAttribute('octal') === 'true' && preg_match('/^0[0-7]+$/', $value)) {
            return octdec($value);
        }

        return match ($type) {
            FieldType::INTEGER => is_numeric($value) ? (int) $value : $value,
            FieldType::BOOLEAN => in_array(strtolower($value), ['true', '1'], true),
            FieldType::MULTI_ENUM, FieldType::STRING_LIST => array_values(array_filter(
                array_map('trim', explode(',', $value)),
                static fn (string $item): bool => $item !== '',
            )),
            default => $value,
        };
    }

    private function directText(DOMElement $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= $child->textContent;
            }
        }
        return trim($text);
    }

    /** @param array<string, string> $aliases */
    private function readAliases(DOMElement $node, string $canonical, array &$aliases): void
    {
        foreach (explode(',', $node->getAttribute('aliases')) as $alias) {
            $alias = trim($alias);
            if ($alias !== '') {
                $aliases[$alias] = $canonical;
            }
        }
    }
}
