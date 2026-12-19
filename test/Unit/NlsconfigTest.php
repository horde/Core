<?php

declare(strict_types=1);

/**
 * Copyright 2016-2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */

namespace Horde\Core\Test\Unit;

use Horde\Core\Session\HordeSession;
use Horde\Core\Session\SessionAccess;
use Horde\Core\Session\SessionAccessor;
use Horde\Core\Test\Stub\Loadconfig;
use Horde\Core\Test\Stub\Registry as StubRegistry;
use Horde\SessionHandler\SessionId;
use Horde_Injector;
use Horde_Injector_TopLevel;
use Horde_Registry_Nlsconfig;
use Horde_Session;
use Horde_Support_Stub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Horde_Registry_Nlsconfig.
 *
 * @author   Jan Schneider <jan@horde.org>
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */
#[CoversClass(Horde_Registry_Nlsconfig::class)]
class NlsconfigTest extends TestCase
{
    public function setUp(): void
    {
        $GLOBALS['session'] = new Horde_Session();
        $GLOBALS['session']->sessionHandler = new Horde_Support_Stub();

        // Nlsconfig now resolves SessionAccess from $GLOBALS['injector'].
        // Provide a real accessor over an empty in-memory HordeSession so
        // the session-cache slots used by validLang() round-trip
        // correctly.
        $hordeSession = new HordeSession(new SessionId('test-session'));
        $accessor = new SessionAccessor();
        $accessor->replaceWith($hordeSession);
        $GLOBALS['injector'] = new Horde_Injector(new Horde_Injector_TopLevel());
        $GLOBALS['injector']->setInstance(HordeSession::class, $hordeSession);
        $GLOBALS['injector']->setInstance(SessionAccess::class, $accessor);

        $GLOBALS['registry'] = new StubRegistry('john', 'horde');
        $config = new Loadconfig('horde', 'nls.php', 'horde_nls_config');
        foreach ($this->providerForTestGet() as $values) {
            $config->config['horde_nls_config'][$values[0]] = $values[1];
        }
        $GLOBALS['registry']->setConfigFile(
            $config,
            'nls.php',
            'horde_nls_config',
            'horde'
        );
    }

    public static function providerForTestGet()
    {
        return [
            'languages' => [
                'languages', ['en_US' => '&#x202d;English (American)'],
            ],
            'aliases' => [
                'aliases',
                ['ar' => 'ar_SY', 'bg' => 'bg_BG'],
            ],
            'charsets' => [
                'charsets',
                ['bg_BG' => 'windows-1251', 'bs_BA' => 'ISO-8859-2'],
            ],
        ];
    }

    /**
     * @todo Implement test for accessing language/alias/charset data via __get()
     */
    public function testGet()
    {
        $this->markTestIncomplete(
            'Test for Nlsconfig::__get() not yet implemented. '
            . 'Should test accessing $nls->languages, $nls->aliases, and $nls->charsets.'
        );
    }

    public function testValidLang()
    {
        $nls = new Horde_Registry_Nlsconfig();
        $this->assertTrue($nls->validLang('en_US'));
        $this->assertFalse($nls->validLang('xy_XY'));
    }
}
