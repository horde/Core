<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Driver;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\Mailer\MailerDriverMeta;
use Horde\Core\Config\Driver\NoSql\NoSqlDriverMeta;
use Horde\Core\Config\Driver\Share\ShareDriverMeta;
use Horde\Core\Config\Driver\Signup\SignupDriverMeta;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use Horde\Core\Config\Driver\Vfs\VfsDriverMeta;
use PHPUnit\Framework\TestCase;

class NewSubsystemMetaTest extends TestCase
{
    private DriverRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new DriverRepository();
        $this->repository->register(new PostgreSQLDriver());
    }

    public function testNoSqlDefaultsToNone(): void
    {
        $this->assertTrue((new NoSqlDriverMeta($this->repository))->validate(['driver' => 'none'])->isValid());
    }

    public function testVfsFileRequiresRoot(): void
    {
        $this->assertFalse((new VfsDriverMeta($this->repository))->validate(['type' => 'file'])->isValid());
    }

    public function testMailerSmtpUsesDefaultSecureMode(): void
    {
        $this->assertTrue((new MailerDriverMeta())->validate(['type' => 'smtp'])->isValid());
    }

    public function testSignupEnabledRequiresStorageConfiguration(): void
    {
        $this->assertFalse((new SignupDriverMeta($this->repository))->validate(['allow' => true])->isValid());
    }

    public function testShareDriverIsSelectable(): void
    {
        $this->assertTrue((new ShareDriverMeta())->validate(['driver' => 'Sqlng'])->isValid());
    }
}
