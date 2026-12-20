<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Share;

use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Driver configuration for the Shares system used by nag, kronolith, turba etc for shareable calendars/tasklists etc.
 * Since we dropped Kolab backed shares, the SQL and SQL NG drivers are the only supported options.
 */
final class ShareDriverMeta
{
    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                'driver',
                FieldType::ENUM,
                'Share storage backend',
                true,
                'Sqlng',
                ['Sqlng' => 'Next-Generation SQL', 'Sql' => 'SQL']
            ),
            new PropertyMetadata('no_sharing', FieldType::BOOLEAN, 'Prevent sharing', false, false),
            new PropertyMetadata('auto_create', FieldType::BOOLEAN, 'Automatically create personal shares', false, true),
            new PropertyMetadata('world', FieldType::BOOLEAN, 'Allow world sharing', false, true),
            new PropertyMetadata('any_group', FieldType::BOOLEAN, 'Allow sharing with any group', false, false),
            new PropertyMetadata('hidden', FieldType::BOOLEAN, 'Hide unsubscribed shares', false, false),
            new PropertyMetadata('cache', FieldType::BOOLEAN, 'Cache shares in the session', false, false),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        $errors = [];
        foreach ($this->getFields() as $field) {
            $errors = array_merge($errors, $field->validate($config[$field->name] ?? null)->getErrors());
        }
        return new ValidationResult($errors);
    }
}
