<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Driver;

use Horde\Core\Config\Driver\Cache\CacheDriverMeta;
use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\HashTable\MemcacheDriver;
use Horde\Core\Config\Driver\HashTable\RedisDriver;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use PHPUnit\Framework\TestCase;

class CacheDriverMetaTest extends TestCase
{
    public function testCacheUsesCentralHashtableAndSqlMetadata(): void
    {
        $repository = new DriverRepository();
        $repository->register(new MemcacheDriver());
        $repository->register(new RedisDriver());
        $repository->register(new PostgreSQLDriver());

        $meta = new CacheDriverMeta($repository);
        $result = $meta->validate([
            'default_lifetime' => 86400,
            'driver' => 'sql',
            'driverconfig' => 'custom',
            'phptype' => 'pgsql',
            'hostspec' => 'db.example.test',
            'username' => 'horde',
            'database' => 'horde',
            'charset' => 'utf8',
            'table' => 'horde_cache',
            'use_memorycache' => 'hashtable',
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    public function testHashtableDriversAreNotReconfiguredByCache(): void
    {
        $repository = new DriverRepository();
        $repository->register(new MemcacheDriver());
        $meta = new CacheDriverMeta($repository);

        $result = $meta->validate([
            'default_lifetime' => 86400,
            'driver' => 'hashtable',
            'prefix' => 'horde:',
            'use_memorycache' => 'none',
        ]);

        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }
}
