<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Driver;

use Horde\Core\Config\Driver\Alarms\AlarmsDriverMeta;
use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\History\HistoryDriverMeta;
use Horde\Core\Config\Driver\Lock\LockDriverMeta;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use Horde\Core\Config\Driver\Token\TokenDriverMeta;
use PHPUnit\Framework\TestCase;

class StorageMetaTest extends TestCase
{
    private DriverRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new DriverRepository();
        $this->repository->register(new PostgreSQLDriver());
    }

    public function testTokenSqlConfigurationUsesSqlMetadata(): void
    {
        $meta = new TokenDriverMeta($this->repository);
        $result = $meta->validate([
            'driver' => 'sql',
            'params' => [
                'driverconfig' => 'custom',
                'phptype' => 'pgsql',
                'hostspec' => 'db.example.test',
                'username' => 'horde',
                'database' => 'horde',
                'charset' => 'utf8',
            ],
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testLockDefaultSqlConfiguration(): void
    {
        $result = (new LockDriverMeta($this->repository))->validate([
            'driver' => 'sql',
            'params' => ['driverconfig' => 'default'],
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testHistoryCanBeDisabled(): void
    {
        $result = (new HistoryDriverMeta($this->repository))->validate([
            'driver' => 'none',
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testAlarmTtlMustBePositive(): void
    {
        $result = (new AlarmsDriverMeta($this->repository))->validate([
            'driver' => 'sql',
            'params' => ['driverconfig' => 'default', 'ttl' => 0],
        ]);

        $this->assertFalse($result->isValid());
    }
}
