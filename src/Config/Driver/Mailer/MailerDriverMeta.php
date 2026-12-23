<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Mailer;

use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Driver schema for sending out mail from applications
 *
 * Full blown mail apps like imp will rely on their multi account setup instead.
 */
final class MailerDriverMeta
{
    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'type',
                type: FieldType::SWITCH,
                description: 'Mail transport',
                required: true,
                default: 'null',
                options: ['null' => 'Disabled', 'sendmail' => 'Sendmail', 'smtp' => 'SMTP'],
                conditionalFields: new ConditionalFields([
                    'sendmail' => ParamsMeta::wrap([
                        new PropertyMetadata('sendmail_path', FieldType::TEXT, 'Sendmail path', false, '/usr/lib/sendmail'),
                        new PropertyMetadata('sendmail_args', FieldType::TEXT, 'Sendmail arguments', false, '-oi'),
                        new PropertyMetadata('sendmail_eol', FieldType::TEXT, 'Sendmail line ending', false),
                    ]),
                    'smtp' => ParamsMeta::wrap([
                        new PropertyMetadata('host', FieldType::TEXT, 'SMTP server', false, 'localhost'),
                        new PropertyMetadata('port', FieldType::INTEGER, 'SMTP port', false, 25),
                        new PropertyMetadata(
                            name: 'secure',
                            type: FieldType::ENUM,
                            description: 'SMTP encryption',
                            required: false,
                            default: 'tls',
                            options: [
                                'none' => 'None',
                                'ssl' => 'SSL',
                                'sslv2' => 'SSL version 2',
                                'sslv3' => 'SSL version 3',
                                'tls' => 'TLS',
                                'tlsv1' => 'TLS version 1.x, direct connection',
                                'true' => 'Opportunistic TLS',
                            ],
                        ),
                        new PropertyMetadata('localhost', FieldType::TEXT, 'Local hostname', false, 'localhost'),
                        new PropertyMetadata(
                            name: 'auth',
                            type: FieldType::SWITCH,
                            description: 'Authenticate',
                            required: false,
                            default: 'false',
                            options: ['false' => 'No', 'true' => 'Yes'],
                            conditionalFields: new ConditionalFields([
                                'true' => [
                                    new PropertyMetadata('username', FieldType::TEXT, 'SMTP username', false),
                                    new PropertyMetadata('password', FieldType::PASSWORD, 'SMTP password', false),
                                    new PropertyMetadata('username_auth', FieldType::BOOLEAN, 'Use Horde username', false, true),
                                    new PropertyMetadata('password_auth', FieldType::BOOLEAN, 'Use Horde password', false, true),
                                ],
                            ])
                        ),
                        new PropertyMetadata('lmtp', FieldType::BOOLEAN, 'Use LMTP', false, false),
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
