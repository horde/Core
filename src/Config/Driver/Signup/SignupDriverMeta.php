<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Signup;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Signup configuration. This supports new users self-registering via a classic form.
 *
 * We rarely use this in practice. Sites either have a closed user base such as a company or university or some portal integration or, increasingly, OIDC.
 */
final class SignupDriverMeta
{
    public function __construct(private readonly DriverRepository $driverRepository) {}

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'allow',
                type: FieldType::BOOLEAN,
                description: 'Allow user registration',
                required: true,
                default: false,
                conditionalFields: new ConditionalFields([
                    'true' => [
                        new PropertyMetadata(
                            name: 'driver',
                            type: FieldType::SWITCH,
                            description: 'Signup storage backend',
                            required: true,
                            default: 'sql',
                            options: ['sql' => 'SQL'],
                            conditionalFields: new ConditionalFields([
                                'sql' => ParamsMeta::wrap([
                                    ...(new SqlReferenceMeta($this->driverRepository))->getFields(),
                                    new PropertyMetadata('table', FieldType::TEXT, 'Signup table name', false, 'horde_signups'),
                                ]),
                            ])
                        ),
                        new PropertyMetadata('email', FieldType::TEXT, 'Signup notification address', false),
                        new PropertyMetadata('approve', FieldType::BOOLEAN, 'Require administrator approval', false, true),
                    ],
                ])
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
            if ($field->conditionalFields !== null) {
                $value = $config[$field->name] ?? $field->default;
                if ($value !== null) {
                    $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                    $errors = array_merge($errors, $this->validateFields(
                        $field->conditionalFields->getFieldsForCase($value),
                        $config
                    ));
                }
            }
        }
        return $errors;
    }
}
