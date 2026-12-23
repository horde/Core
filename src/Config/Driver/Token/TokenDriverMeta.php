<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Token;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Backend for maintaining tokens to protect forms, AJAX operations, email links etc.
 */
final class TokenDriverMeta
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
    ) {}

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'timeout',
                type: FieldType::INTEGER,
                description: 'Token storage timeout in seconds',
                required: false,
                default: 86400,
            ),
            new PropertyMetadata(
                name: 'driver',
                type: FieldType::SWITCH,
                description: 'Token storage driver',
                required: true,
                default: 'sql',
                options: [
                    'none' => 'Disable form tokens',
                    'file' => 'Filesystem',
                    'nosql' => 'NoSQL',
                    'sql' => 'SQL',
                ],
                conditionalFields: new ConditionalFields([
                    'file' => ParamsMeta::wrap([
                        new PropertyMetadata(
                            name: 'token_dir',
                            type: FieldType::TEXT,
                            description: 'Directory for token files',
                            required: false,
                        ),
                    ]),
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
                            description: 'Token table name',
                            required: false,
                            default: 'horde_tokens',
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
