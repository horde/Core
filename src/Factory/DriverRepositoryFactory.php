<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author    Ralf Lang <ralf.lang@ralf-lang.de>
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */

namespace Horde\Core\Factory;

use Horde\Core\Config\Driver\Alarms\NullAlarmsDriver;
use Horde\Core\Config\Driver\Alarms\SqlAlarmsDriver;
use Horde\Core\Config\Driver\Auth\ApplicationAuthDriver;
use Horde\Core\Config\Driver\Auth\AutoAuthDriver;
use Horde\Core\Config\Driver\Auth\CompositeAuthDriver;
use Horde\Core\Config\Driver\Auth\CustomsqlAuthDriver;
use Horde\Core\Config\Driver\Auth\CyrsqlAuthDriver;
use Horde\Core\Config\Driver\Auth\FtpAuthDriver;
use Horde\Core\Config\Driver\Auth\HttpAuthDriver;
use Horde\Core\Config\Driver\Auth\HttpRemoteAuthDriver;
use Horde\Core\Config\Driver\Auth\ImapAuthDriver;
use Horde\Core\Config\Driver\Auth\IpbasicAuthDriver;
use Horde\Core\Config\Driver\Auth\LdapAuthDriver;
use Horde\Core\Config\Driver\Auth\LoginAuthDriver;
use Horde\Core\Config\Driver\Auth\PamAuthDriver;
use Horde\Core\Config\Driver\Auth\PasswdAuthDriver;
use Horde\Core\Config\Driver\Auth\RadiusAuthDriver;
use Horde\Core\Config\Driver\Auth\ShibbolethAuthDriver;
use Horde\Core\Config\Driver\Auth\SmbAuthDriver;
use Horde\Core\Config\Driver\Auth\SmbclientAuthDriver;
use Horde\Core\Config\Driver\Auth\SqlAuthDriver;
use Horde\Core\Config\Driver\Auth\X509AuthDriver;
use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Driver\Group\LdapGroupDriver;
use Horde\Core\Config\Driver\Group\MockGroupDriver;
use Horde\Core\Config\Driver\Group\NoGroupDriver;
use Horde\Core\Config\Driver\Group\SqlGroupDriver;
use Horde\Core\Config\Driver\HashTable\MemcacheDriver;
use Horde\Core\Config\Driver\HashTable\NoneDriver;
use Horde\Core\Config\Driver\HashTable\RedisDriver;
use Horde\Core\Config\Driver\Ldap\LdapDriver;
use Horde\Core\Config\Driver\NoSql\MongoDBDriver;
use Horde\Core\Config\Driver\Perms\NullPermsDriver;
use Horde\Core\Config\Driver\Perms\SqlPermsDriver;
use Horde\Core\Config\Driver\Prefs\FilePrefsDriver;
use Horde\Core\Config\Driver\Prefs\LdapPrefsDriver;
use Horde\Core\Config\Driver\Prefs\NoSqlPrefsDriver;
use Horde\Core\Config\Driver\Prefs\SessionPrefsDriver;
use Horde\Core\Config\Driver\Prefs\SqlPrefsDriver;
use Horde\Core\Config\Driver\Sql\MySQLDriver;
use Horde\Core\Config\Driver\Sql\MysqliDriver;
use Horde\Core\Config\Driver\Sql\OracleDriver;
use Horde\Core\Config\Driver\Sql\PostgreSQLDriver;
use Horde\Core\Config\Driver\Sql\SQLiteDriver;
use Horde\Injector\Injector;

/**
 * Factory for DriverRepository.
 *
 * Bootstraps the driver repository with all available drivers.
 *
 * @author    Ralf Lang <ralf.lang@ralf-lang.de>
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */
class DriverRepositoryFactory
{
    public function __construct(
        private readonly Injector $injector,
    ) {
    }

    /**
     * Create and populate DriverRepository.
     */
    public function create(): DriverRepository
    {
        $repository = new DriverRepository();

        // Register built-in SQL drivers
        $repository->register(new MySQLDriver());
        $repository->register(new MysqliDriver());
        $repository->register(new OracleDriver());
        $repository->register(new PostgreSQLDriver());
        $repository->register(new SQLiteDriver());

        // Register LDAP driver
        $repository->register(new LdapDriver());

        // Register NoSQL drivers (document stores)
        $repository->register(new MongoDBDriver());

        // Register HashTable drivers (distributed caching)
        $repository->register(new NoneDriver());
        $repository->register(new MemcacheDriver());
        $repository->register(new RedisDriver());

        // Register Auth drivers (authentication backends)
        $repository->register(new ApplicationAuthDriver());
        $repository->register(new AutoAuthDriver());
        $repository->register(new CompositeAuthDriver());
        $repository->register(new FtpAuthDriver());
        $repository->register(new HttpAuthDriver());
        $repository->register(new HttpRemoteAuthDriver());
        $repository->register(new ImapAuthDriver());
        $repository->register(new IpbasicAuthDriver());
        $repository->register(new LdapAuthDriver());
        $repository->register(new LoginAuthDriver());
        $repository->register(new PamAuthDriver());
        $repository->register(new PasswdAuthDriver());
        $repository->register(new RadiusAuthDriver());
        $repository->register(new ShibbolethAuthDriver());
        $repository->register(new SmbAuthDriver());
        $repository->register(new SmbclientAuthDriver());
        $repository->register(new SqlAuthDriver());
        $repository->register(new CustomsqlAuthDriver());
        $repository->register(new CyrsqlAuthDriver());
        $repository->register(new X509AuthDriver());

        // Register Prefs drivers (preference storage)
        $repository->register(new NoSqlPrefsDriver());
        $repository->register(new SqlPrefsDriver());
        $repository->register(new FilePrefsDriver());
        $repository->register(new LdapPrefsDriver());
        $repository->register(new SessionPrefsDriver());

        // Register Group drivers (group management)
        $repository->register(new LdapGroupDriver());
        $repository->register(new MockGroupDriver());
        $repository->register(new NoGroupDriver());
        $repository->register(new SqlGroupDriver());

        // Register Perms drivers (permissions)
        $repository->register(new NullPermsDriver());
        $repository->register(new SqlPermsDriver());

        // Register Alarms drivers (alarm storage)
        $repository->register(new NullAlarmsDriver());
        $repository->register(new SqlAlarmsDriver());

        // Future: Auto-discover drivers from applications
        // Future: Allow apps to register custom drivers via hooks

        return $repository;
    }
}
