<?php

declare(strict_types=1);

namespace Horde\Core\Config;

use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Metadata for Horde logging configuration.
 * This configures both the legacy Horde_Log_Logger and the PSR compatible Horde\Log\Logger
 */
final class LoggerConfigMeta
{
    /**
     * @return array<PropertyMetadata>
     */
    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'enabled',
                type: FieldType::SWITCH,
                description: 'Enable Horde logging',
                required: true,
                default: true,
                options: [
                    'true' => 'Yes',
                    'false' => 'No',
                ],
                conditionalFields: new ConditionalFields([
                    'true' => [
                        new PropertyMetadata(
                            name: 'priority',
                            type: FieldType::ENUM,
                            description: 'Minimum log priority',
                            required: true,
                            default: 'NOTICE',
                            options: [
                                'EMERG' => 'EMERG',
                                'ALERT' => 'ALERT',
                                'CRIT' => 'CRIT',
                                'ERR' => 'ERR',
                                'WARNING' => 'WARNING',
                                'NOTICE' => 'NOTICE',
                                'INFO' => 'INFO',
                                'DEBUG' => 'DEBUG',
                            ],
                        ),
                        new PropertyMetadata(
                            name: 'ident',
                            type: FieldType::TEXT,
                            description: 'Log identifier',
                            required: false,
                            default: 'HORDE',
                        ),
                        new PropertyMetadata(
                            name: 'time_format',
                            type: FieldType::TEXT,
                            description: 'PHP date() time format',
                            required: false,
                        ),
                        new PropertyMetadata(
                            name: 'type',
                            type: FieldType::SWITCH,
                            description: 'Log destination',
                            required: true,
                            default: 'file',
                            options: [
                                'file' => 'File',
                                'stream' => 'PHP stream',
                                'syslog' => 'Syslog',
                            ],
                            conditionalFields: new ConditionalFields([
                                'file' => [
                                    new PropertyMetadata(
                                        name: 'name',
                                        type: FieldType::TEXT,
                                        description: 'Path to the log file',
                                        required: true,
                                        default: '/tmp/horde.log',
                                    ),
                                    $this->paramsField([$this->appendField(), $this->formatField()]),
                                ],
                                'stream' => [
                                    new PropertyMetadata(
                                        name: 'name',
                                        type: FieldType::TEXT,
                                        description: 'PHP stream to log to',
                                        required: true,
                                    ),
                                    $this->paramsField([$this->formatField()]),
                                ],
                                'syslog' => [
                                    new PropertyMetadata(
                                        name: 'name',
                                        type: FieldType::PHP_CODE,
                                        description: 'Syslog facility, e.g. LOG_USER',
                                        required: true,
                                    ),
                                ],
                            ]),
                        ),
                    ],
                ]),
                nativeBooleans: true,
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
     */
    private function paramsField(array $fields): PropertyMetadata
    {
        return new PropertyMetadata(
            name: 'params',
            type: FieldType::OBJECT,
            description: 'Log formatter and handler options',
            objectFields: $fields,
        );
    }

    private function appendField(): PropertyMetadata
    {
        return new PropertyMetadata(
            name: 'append',
            type: FieldType::BOOLEAN,
            description: 'Append to an existing log',
            required: false,
            default: true,
        );
    }

    private function formatField(): PropertyMetadata
    {
        return new PropertyMetadata(
            name: 'format',
            type: FieldType::SWITCH,
            description: 'Log format',
            required: false,
            default: 'default',
            options: [
                'default' => 'Default',
                'custom' => 'Custom template',
                'xml' => 'XML',
            ],
            conditionalFields: new ConditionalFields([
                'custom' => [
                    new PropertyMetadata(
                        name: 'template',
                        type: FieldType::TEXT,
                        description: 'Custom logging template',
                        required: true,
                    ),
                ],
            ]),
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

            $conditional = $field->conditionalFields->getFieldsForCase(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
            $errors = array_merge($errors, $this->validateFields($conditional, $config));
        }

        return $errors;
    }
}
