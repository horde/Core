<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Driver;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\SessionHandler\SessionHandlerDriverMeta;
use Horde\Core\Config\Driver\Sql\MySQLDriver;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SessionHandlerDriverMeta::class)]
class SessionHandlerDriverMetaTest extends TestCase
{
    private SessionHandlerDriverMeta $meta;

    protected function setUp(): void
    {
        $repository = new DriverRepository();
        $repository->register(new MySQLDriver());
        $repository->register(new PostgreSQLDriver());
        $this->meta = new SessionHandlerDriverMeta($repository);
    }

    public function testDescribesAllSessionHandlerTypes(): void
    {
        $fields = $this->meta->getFields();
        $type = $fields[0];

        $this->assertSame('type', $type->name);
        $this->assertSame(
            ['builtin', 'external', 'file', 'hashtable', 'nosql', 'sql'],
            array_keys($type->options)
        );
    }

    public function testSqlCustomConfigurationUsesRegisteredSqlMetadata(): void
    {
        $result = $this->meta->validate([
            'type' => 'sql',
            'params' => [
                'driverconfig' => 'custom',
                'phptype' => 'pgsql',
                'hostspec' => 'db.example.test',
                'username' => 'horde',
                'database' => 'horde',
                'charset' => 'utf8',
                'table' => 'horde_sessionhandler',
            ],
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testSqlCustomConfigurationRequiresSelectedSqlDriverFields(): void
    {
        $result = $this->meta->validate([
            'type' => 'sql',
            'params' => [
                'driverconfig' => 'custom',
                'phptype' => 'pgsql',
            ],
        ]);

        $this->assertFalse($result->isValid());
        $this->assertNotEmpty($result->getErrors());
    }
}
