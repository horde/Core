<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Vfs;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\NoSql\NoSqlDriverMeta;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\Sql\SqlReferenceMeta;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Metadata\ValidationResult;

/**
 * Virtual filesystem drivers abstract between how applications think about storing files vs where they are really stored.
 * Besides ansel galleries and gollem file manager, this plays a role in all upload/attach workflows.
 */
final class VfsDriverMeta
{
    public function __construct(private readonly DriverRepository $driverRepository) {}

    public function getFields(): array
    {
        return [
            new PropertyMetadata(
                name: 'type',
                type: FieldType::SWITCH,
                description: 'Virtual file storage backend',
                required: true,
                default: 'none',
                options: [
                    'none' => 'None',
                    'file' => 'Local filesystem',
                    'ftp' => 'FTP',
                    'smb' => 'SMB',
                    'nosql' => 'NoSQL',
                    'sql' => 'SQL',
                    'sqlfile' => 'SQL with filesystem storage',
                    'musql' => 'MuSQL',
                    'ssh2' => 'SSH2',
                ],
                conditionalFields: new ConditionalFields([
                    'file' => ParamsMeta::wrap($this->fileFields()),
                    'ftp' => ParamsMeta::wrap($this->ftpFields()),
                    'smb' => ParamsMeta::wrap($this->smbFields()),
                    'nosql' => ParamsMeta::wrap((new NoSqlDriverMeta($this->driverRepository))->getFields()),
                    'sql' => ParamsMeta::wrap($this->sqlFields()),
                    'sqlfile' => ParamsMeta::wrap($this->sqlFields()),
                    'musql' => ParamsMeta::wrap($this->sqlFields()),
                    'ssh2' => ParamsMeta::wrap($this->sshFields()),
                ]),
            ),
        ];
    }

    public function validate(array $config): ValidationResult
    {
        return new ValidationResult($this->validateFields($this->getFields(), $config));
    }

    private function fileFields(): array
    {
        return [
            new PropertyMetadata('vfsroot', FieldType::TEXT, 'Filesystem root directory', true),
            new PropertyMetadata('umask', FieldType::INTEGER, 'Filesystem umask', false),
        ];
    }

    private function ftpFields(): array
    {
        return [
            new PropertyMetadata('hostspec', FieldType::TEXT, 'FTP server', true),
            new PropertyMetadata('username', FieldType::TEXT, 'FTP username', true),
            new PropertyMetadata('password', FieldType::PASSWORD, 'FTP password', true),
            new PropertyMetadata('port', FieldType::INTEGER, 'FTP port', false, 21),
            new PropertyMetadata('ssl', FieldType::BOOLEAN, 'Use TLS', false, false),
            new PropertyMetadata('pasv', FieldType::BOOLEAN, 'Use passive mode', false, false),
            new PropertyMetadata('timeout', FieldType::INTEGER, 'Connection timeout', false),
        ];
    }

    private function smbFields(): array
    {
        return [
            new PropertyMetadata('hostspec', FieldType::TEXT, 'SMB server', true),
            new PropertyMetadata('share', FieldType::TEXT, 'SMB share', true),
            new PropertyMetadata('username', FieldType::TEXT, 'SMB username', true),
            new PropertyMetadata('password', FieldType::PASSWORD, 'SMB password', true),
            new PropertyMetadata('smbclient', FieldType::TEXT, 'smbclient executable', true),
            new PropertyMetadata('port', FieldType::INTEGER, 'SMB port', false),
            new PropertyMetadata('ipaddress', FieldType::TEXT, 'SMB server IP address', false),
        ];
    }

    private function sqlFields(): array
    {
        return [
            ...(new SqlReferenceMeta($this->driverRepository))->getFields(),
            new PropertyMetadata('table', FieldType::TEXT, 'VFS table name', false, 'horde_vfs'),
            new PropertyMetadata('vfsroot', FieldType::TEXT, 'Filesystem root directory', false),
            new PropertyMetadata('umask', FieldType::INTEGER, 'Filesystem umask', false),
        ];
    }

    private function sshFields(): array
    {
        return [
            new PropertyMetadata('hostspec', FieldType::TEXT, 'SSH server', true),
            new PropertyMetadata('username', FieldType::TEXT, 'SSH username', true),
            new PropertyMetadata('password', FieldType::PASSWORD, 'SSH password', false),
            new PropertyMetadata('port', FieldType::INTEGER, 'SSH port', false, 22),
            new PropertyMetadata('vfsroot', FieldType::TEXT, 'Remote root directory', false),
        ];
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
