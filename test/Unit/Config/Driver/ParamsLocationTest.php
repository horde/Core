<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config\Driver;

use Horde\Core\Config\Driver\Alarms\AlarmsDriverMeta;
use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\HashTable\HashTableDriverMeta;
use Horde\Core\Config\Driver\HashTable\MemcacheDriver;
use Horde\Core\Config\Driver\History\HistoryDriverMeta;
use Horde\Core\Config\Driver\Lock\LockDriverMeta;
use Horde\Core\Config\Driver\Mailer\MailerDriverMeta;
use Horde\Core\Config\Driver\ParamsMeta;
use Horde\Core\Config\Driver\SessionHandler\SessionHandlerDriverMeta;
use Horde\Core\Config\Driver\Signup\SignupDriverMeta;
use Horde\Core\Config\Driver\Sql\MySQLDriver;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use Horde\Core\Config\Driver\Token\TokenDriverMeta;
use Horde\Core\Config\Driver\Vfs\VfsDriverMeta;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;
use Horde\Core\Config\Schema\ConfigSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Driver specific settings live below "params", as conf.xml generates them.
 */
#[CoversClass(ParamsMeta::class)]
#[CoversClass(LockDriverMeta::class)]
#[CoversClass(TokenDriverMeta::class)]
#[CoversClass(HistoryDriverMeta::class)]
#[CoversClass(AlarmsDriverMeta::class)]
#[CoversClass(SignupDriverMeta::class)]
#[CoversClass(SessionHandlerDriverMeta::class)]
#[CoversClass(VfsDriverMeta::class)]
#[CoversClass(MailerDriverMeta::class)]
#[CoversClass(HashTableDriverMeta::class)]
class ParamsLocationTest extends TestCase
{
    private DriverRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new DriverRepository();
        $this->repository->register(new MySQLDriver());
        $this->repository->register(new PostgreSQLDriver());
        $this->repository->register(new MemcacheDriver());
    }

    private function section(string $name): ConfigSection
    {
        $meta = match ($name) {
            'lock' => new LockDriverMeta($this->repository),
            'token' => new TokenDriverMeta($this->repository),
            'history' => new HistoryDriverMeta($this->repository),
            'alarms' => new AlarmsDriverMeta($this->repository),
            'signup' => new SignupDriverMeta($this->repository),
            'sessionhandler' => new SessionHandlerDriverMeta($this->repository),
            'vfs' => new VfsDriverMeta($this->repository),
            'mailer' => new MailerDriverMeta(),
            'hashtable' => new HashTableDriverMeta($this->repository),
        };
        return new ConfigSection($name, fields: $meta->getFields());
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function validProvider(): iterable
    {
        yield 'lock, horde sql' => ['lock', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde']]];
        yield 'lock, driver only' => ['lock', ['driver' => 'sql']];
        yield 'lock, own table' => ['lock', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde', 'table' => 'my_locks']]];
        yield 'lock, custom sql' => ['lock', ['driver' => 'sql', 'params' => [
            'driverconfig' => 'custom', 'phptype' => 'mysql', 'username' => 'horde', 'database' => 'horde',
        ]]];
        yield 'lock, nosql' => ['lock', ['driver' => 'nosql', 'params' => ['driverconfig' => 'horde']]];
        yield 'token, horde sql' => ['token', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde']]];
        yield 'token, file' => ['token', ['driver' => 'file', 'params' => ['token_dir' => '/tmp']]];
        yield 'history, horde sql' => ['history', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde']]];
        yield 'alarms, horde sql with ttl' => ['alarms', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde', 'ttl' => 300]]];
        yield 'signup, horde sql' => ['signup', ['allow' => true, 'driver' => 'sql', 'params' => ['driverconfig' => 'horde']]];
        yield 'sessionhandler, horde sql' => ['sessionhandler', ['type' => 'sql', 'params' => ['driverconfig' => 'horde']]];
        yield 'sessionhandler, file' => ['sessionhandler', ['type' => 'file', 'params' => ['path' => '/tmp/']]];
        yield 'mailer, smtp with opportunistic tls as conf.xml writes it' => ['mailer', ['type' => 'smtp', 'params' => ['secure' => true]]];
        yield 'mailer, smtp with tlsv1' => ['mailer', ['type' => 'smtp', 'params' => ['secure' => 'tlsv1']]];
        yield 'mailer, sendmail' => ['mailer', ['type' => 'sendmail', 'params' => ['sendmail_path' => '/usr/sbin/sendmail']]];
        yield 'vfs, file' => ['vfs', ['type' => 'file', 'params' => ['vfsroot' => '/var/vfs']]];
        yield 'vfs, horde sql' => ['vfs', ['type' => 'sql', 'params' => ['driverconfig' => 'horde']]];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('validProvider')]
    public function testConfigurationBelowParamsIsValid(string $section, array $values): void
    {
        $result = $this->section($section)->validate($values);
        $this->assertTrue($result->isValid(), implode('; ', $result->getErrors()));
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function invalidProvider(): iterable
    {
        yield 'lock, custom without phptype' => ['lock', ['driver' => 'sql', 'params' => ['driverconfig' => 'custom']], "'phptype'"];
        yield 'lock, custom without credentials' => ['lock', ['driver' => 'sql', 'params' => ['driverconfig' => 'custom', 'phptype' => 'mysql']], "'database'"];
        yield 'token, custom without phptype' => ['token', ['driver' => 'sql', 'params' => ['driverconfig' => 'custom']], "'phptype'"];
        yield 'history, custom without phptype' => ['history', ['driver' => 'sql', 'params' => ['driverconfig' => 'custom']], "'phptype'"];
        yield 'alarms, ttl is not a number' => ['alarms', ['driver' => 'sql', 'params' => ['driverconfig' => 'horde', 'ttl' => 'abc']], "'ttl'"];
        yield 'signup, custom without phptype' => ['signup', ['allow' => true, 'driver' => 'sql', 'params' => ['driverconfig' => 'custom']], "'phptype'"];
        yield 'sessionhandler, custom without phptype' => ['sessionhandler', ['type' => 'sql', 'params' => ['driverconfig' => 'custom']], "'phptype'"];
        yield 'vfs, file without root' => ['vfs', ['type' => 'file', 'params' => []], "'vfsroot'"];
        yield 'mailer, smtp port is not a number' => ['mailer', ['type' => 'smtp', 'params' => ['port' => 'abc']], "'port'"];
        yield 'vfs, file without params' => ['vfs', ['type' => 'file'], "'vfsroot'"];
        yield 'mailer, unknown encryption' => ['mailer', ['type' => 'smtp', 'params' => ['secure' => 'rot13']], "'secure'"];
        yield 'vfs, params is an empty string' => ['vfs', ['type' => 'file', 'params' => ''], "'params'"];
        yield 'lock, params is not an array' => ['lock', ['driver' => 'sql', 'params' => 'horde'], "'params'"];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('invalidProvider')]
    public function testMistakeBelowParamsIsReported(string $section, array $values, string $expected): void
    {
        $errors = $this->section($section)->validate($values)->getErrors();
        $this->assertNotSame([], $errors);
        $this->assertStringContainsString($expected, implode('; ', $errors));
    }

    /** @return iterable<string, array{string}> */
    public static function sectionProvider(): iterable
    {
        foreach (['lock', 'token', 'history', 'alarms', 'signup', 'sessionhandler', 'vfs', 'mailer', 'hashtable'] as $section) {
            yield $section => [$section];
        }
    }

    #[DataProvider('sectionProvider')]
    public function testEveryDriverCaseKeepsItsFieldsBelowParams(string $section): void
    {
        $switch = $this->driverSwitch($this->section($section)->getFields());
        $cases = $switch->conditionalFields?->getCases() ?? [];
        $this->assertNotSame([], $cases);
        foreach ($cases as $case) {
            $fields = $switch->conditionalFields->getFieldsForCase((string) $case);
            $this->assertCount(1, $fields, "$section, case $case");
            $this->assertSame(ParamsMeta::NAME, $fields[0]->name, "$section, case $case");
            $this->assertSame(FieldType::OBJECT, $fields[0]->type, "$section, case $case");
            $this->assertNotSame([], $fields[0]->objectFields, "$section, case $case");
        }
    }

    /**
     * The switch that selects the driver: "driver" or "type", for signup below allow=true.
     *
     * @param array<PropertyMetadata> $fields
     */
    private function driverSwitch(array $fields): PropertyMetadata
    {
        foreach ($fields as $field) {
            if (in_array($field->name, ['driver', 'type'], true)) {
                return $field;
            }
        }
        foreach ($fields as $field) {
            if ($field->conditionalFields !== null) {
                return $this->driverSwitch($field->conditionalFields->getFieldsForCase('true'));
            }
        }
        $this->fail('No driver switch found');
    }

    public function testAlarmTtlRuleReadsParams(): void
    {
        $meta = new AlarmsDriverMeta($this->repository);
        $errors = $meta->validate(['driver' => 'sql', 'params' => ['driverconfig' => 'horde', 'ttl' => 0]])->getErrors();
        $this->assertContains('Alarm TTL must be at least 1 second', $errors);
        $this->assertTrue($meta->validate(['driver' => 'sql', 'params' => ['driverconfig' => 'horde', 'ttl' => 60]])->isValid());
    }

    public function testFieldsAreFoundBelowParams(): void
    {
        $lock = $this->section('lock');
        $this->assertSame('driverconfig', $lock->getField('driver.params.driverconfig')?->name);
        $this->assertSame('table', $lock->getField('driver.params.table')?->name);
        $this->assertSame('phptype', $lock->getField('driver.params.driverconfig.phptype')?->name);
        $this->assertNull($lock->getField('driver.driverconfig'));
    }

    public function testMetaClassValidationSeesParams(): void
    {
        $meta = new LockDriverMeta($this->repository);
        $this->assertTrue($meta->validate(['driver' => 'sql', 'params' => ['driverconfig' => 'horde']])->isValid());
        $this->assertFalse($meta->validate(['driver' => 'sql', 'params' => ['driverconfig' => 'custom']])->isValid());
    }
}
