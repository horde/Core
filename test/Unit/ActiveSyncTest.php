<?php

declare(strict_types=1);

/**
 * Copyright 2010-2026 The Horde Project (http://www.horde.org/)
 *
 * @author  Michael J Rubinsky <mrubinsk@horde.org>
 * @category   Horde
 * @package    Core
 * @subpackage UnitTests
 */

namespace Horde\Core\Test\Unit;

use Horde\Core\Test\Mock\MockConnector;
use Horde\Core\Test\Mock\MockIMPMailbox;
use Horde\Core\Test\Support\MockSkipConstructorTrait;
use Horde\Http\ServerRequest;
use Horde\Http\Uri;
use Horde_ActiveSync_Device;
use Horde_Core_ActiveSync_Driver;
use Horde_Date;
use Horde_Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;

/**
 * Unit tests for ActiveSync functionality in Core.
 *
 * Covers Horde_Core_ActiveSync_Driver: folder structure handling, free/busy
 * string generation, and the getUser() priority chain.
 *
 * @author  Michael J Rubinsky <mrubinsk@horde.org>
 * @category   Horde
 * @package    Core
 * @subpackage UnitTests
 */
#[CoversClass(Horde_Core_ActiveSync_Driver::class)]
class ActiveSyncTest extends TestCase
{
    use MockSkipConstructorTrait;

    protected $_auth;
    protected $_state;
    protected $_mailboxes;
    protected $_special;
    protected $_serverRequest;
    protected $_registry;

    public function setUp(): void
    {
        // Property-bag mocks for the getFolder* tests (which mostly skip on
        // CI without horde/imap_client). Tests that care about specific call
        // shapes ignore these and build mocks inline. The placeholders pass
        // type checks but pin no expectations.
        $this->_auth = $this->getMockSkipConstructor('Horde_Auth_Auto');
        $this->_state = $this->getMockSkipConstructor('Horde_ActiveSync_State_Sql');
        $this->_serverRequest = new ServerRequest('POST', '/');
        $this->_registry = $this->getMockSkipConstructor(Horde_Registry::class);
    }

    public function tearDown(): void
    {
        unset($GLOBALS['registry']);
    }

    /**
     * Build a mock that asserts the path under test never invokes a method
     * on it. Constructor placeholders for collaborators the test method
     * does not exercise.
     *
     * @param class-string $className
     */
    private function expectUntouched(string $className): MockObject
    {
        $mock = $this->getMockSkipConstructor($className);
        $mock->expects($this->never())->method($this->anything());

        return $mock;
    }

    /**
     * State mock pinned to the calls Horde_ActiveSync_Driver_Base::__construct
     * makes during driver setup (setLogger + setBackend).
     */
    private function createDriverStateMock(): MockObject
    {
        $state = $this->getMockSkipConstructor('Horde_ActiveSync_State_Sql');
        $state->expects($this->once())->method('setLogger');
        $state->expects($this->once())->method('setBackend');

        return $state;
    }

    public function _setupDeepStructure()
    {
        $this->_mailboxes = [
            'INBOX' => [
                'a' => 40,
                'd' => '.',
                'label' => 'Inbox',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Drafts' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Drafts',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.ACS' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.ACS',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Amazon' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.Amazon',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Computer Stuff' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.Computer Stuff',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Computer Stuff.Mailing Lists' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.Computer Stuff.Mailing Lists',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde' => [
                'a' => 40,
                'd' => '.',
                'label' => 'Saved Emails.Computer Stuff.Mailing Lists.Horde',
                'level' => 3,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde.Archived Horde' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.Computer Stuff.Mailing Lists.Horde.Archived Horde',
                'level' => 4,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde.BugsHordeOrg' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Saved Emails.Computer Stuff.Mailing Lists.Horde.BugsHordeOrg',
                'level' => 4,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Sent' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Sent',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Spam' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Spam',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'INBOX.Trash' => [
                'a' => 8,
                'd' => '.',
                'label' => 'Trash',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin.Drafts' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin.Drafts',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin.Saved Emails' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin.Saved Emails',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin.Sent' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin.Sent',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin.Spam' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin.Spam',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.benjamin.Trash' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.benjamin.Trash',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina.Drafts' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina.Drafts',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina.Saved Emails' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina.Saved Emails',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina.Sent' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina.Sent',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina.Spam' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina.Spam',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],

            'user.chiarina.Trash' => [
                'a' => 8,
                'd' => '.',
                'label' => 'user.chiarina.Trash',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
        ];
        $this->_special = [
            'composetemplates' => new MockIMPMailbox('Templates'),
            'drafts' => new MockIMPMailbox('INBOX.Drafts'),
            'sent' => new MockIMPMailbox('INBOX.Sent'),
            'spam' => new MockIMPMailbox('INBOX.Spam'),
            'trash' => new MockIMPMailbox('INBOX.Trash'),
        ];
    }

    public function _setUpMailTest()
    {
        $this->_mailboxes = [
            'INBOX' => [
                'a' => 40,
                'd' => '/',
                'label' => 'Inbox',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'sent-mail' => [
                'a' => 8,
                'd' => '/',
                'label' => 'Sent',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'Draft' => [
                'a' => 8,
                'd' => '/',
                'label' => 'Drafts',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'spam_folder' => [
                'a' => 8,
                'd' => '/',
                'label' => 'Spam',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'One' => [
                'a' => 12,
                'd' => '/',
                'label' => 'One',
                'level' => 0,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'One/Two' => [
                'a' => 12,
                'd' => '/',
                'label' => 'One/Two',
                'level' => 1,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
            'One/Two/Three' => [
                'a' => 8,
                'd' => '/',
                'label' => 'One/Two/Three',
                'level' => 2,
                'ob' => $this->getMockSkipConstructor('Horde_Imap_Client_Mailbox'), ],
        ];

        $this->_special = [
            'composetemplates' => new MockIMPMailbox('Templates'),
            'drafts' => new MockIMPMailbox('Draft'),
            'sent' => new MockIMPMailbox('sent-mail'),
            'spam' => new MockIMPMailbox('Spam'),
            'trash' => new MockIMPMailbox('Trash'),
            'userhook' => [],
        ];
    }

    public function testGetFolderWithDeepFolderStructureAndPeriodDelimiter()
    {
        if (!class_exists('Horde_Imap_Client_Mailbox')) {
            $this->markTestSkipped('horde/imap_client not available');
        }
        $GLOBALS['registry'] = $this->_registry;
        $this->_registry->method('hasInterface')->willReturn(false);

        $mockDevice = $this->getMockSkipConstructor('Horde_ActiveSync_Device');
        $mockDevice->multiplex = Horde_ActiveSync_Device::MULTIPLEX;

        $this->_setupDeepStructure();
        $adapter = $this->getMockSkipConstructor('Horde_ActiveSync_Imap_Adapter');
        $adapter->expects($this->once())->method('getMailboxes')->will($this->returnValue($this->_mailboxes));
        $adapter->expects($this->any())->method('getSpecialMailboxes')->will($this->returnValue($this->_special));
        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->_state,
            'connector' => new MockConnector(),
            'auth' => $this->_auth,
            'serverrequest' => $this->_serverRequest,
            'registry' => $this->_registry,
            'imap' => $adapter, ]);
        $driver->setDevice($mockDevice);
        $folders = $driver->getFolders();

        // Test the EAS Type of each special folder
        foreach ($folders as $f) {
            // Save some nested folders for testing later.)
            if ($f->_serverid == 'INBOX.Saved Emails') {
                $one = $f;
            } elseif ($f->_serverid == 'INBOX.Saved Emails.Computer Stuff') {
                $two = $f;
            } elseif ($f->_serverid == 'INBOX.Saved Emails.Computer Stuff.Mailing Lists') {
                $three = $f;
            } elseif ($f->_serverid == 'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde') {
                $four = $f;
            } elseif ($f->_serverid == 'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde.Archived Horde') {
                $five = $f;
            } elseif ($f->_serverid == 'INBOX.Saved Emails.Computer Stuff.Mailing Lists.Horde.BugsHordeOrg') {
                $five_sibling = $f;
            }

            if ($f->_serverid == 'user.benjamin') {
                $b_root = $f;
            } elseif ($f->_serverid == 'user.benjamin.Drafts') {
                $b_drafts = $f;
            }

            $have[$f->_serverid] = true;
            switch ($f->_serverid) {
                case 'INBOX.Drafts':
                    $this->assertEquals(3, $f->type);
                    break;
                case 'INBOX':
                    $this->assertEquals(2, $f->type);
                    break;
                case 'INBOX.Sent':
                    $this->assertEquals(5, $f->type);
                    break;
                case 'INBOX.Spam':
                    $this->assertEquals(12, $f->type);
                    break;
            }
        }

        $this->assertEquals($five_sibling->parentid, $four->serverid);
        $this->assertEquals($five->parentid, $four->serverid);
        $this->assertEquals($four->parentid, $three->serverid);
        $this->assertEquals($three->parentid, $two->serverid);
        $this->assertEquals($two->parentid, $one->serverid);
        $this->assertEquals($one->parentid, 0);

        $this->assertEquals($b_root->parentid, 0);
        $this->assertEquals($b_drafts->parentid, $b_root->serverid);
    }

    public function testGetFoldersWhenEmailSupportDisabled()
    {
        $GLOBALS['registry'] = $this->_registry;
        $this->_registry->method('hasInterface')->willReturn(false);

        $mockDevice = $this->getMockSkipConstructor('Horde_ActiveSync_Device');
        $mockDevice->multiplex = Horde_ActiveSync_Device::MULTIPLEX;

        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->_state,
            'connector' => new MockConnector(),
            'auth' => $this->_auth,
            'serverrequest' => $this->_serverRequest,
            'registry' => $this->_registry,
            'imap' => false, ]);
        $driver->setDevice($mockDevice);

        $folders = $driver->getFolders();
        $have = [
            'Trash' => false,
            'Sent' => false,
            'INBOX' => false,
        ];
        foreach ($folders as $f) {
            $have[$f->_serverid] = true;
            switch ($f->_serverid) {
                case 'INBOX':
                    $this->assertEquals(2, $f->type);
                    break;
                case 'Sent':
                    $this->assertEquals(5, $f->type);
                    break;
                case 'Trash':
                    $this->assertEquals(4, $f->type);
                    break;
            }
        }

        // Make sure we have them all.
        foreach (['INBOX', 'Trash', 'Sent'] as $test) {
            if (!$have[$test]) {
                $this->fail('Missing ' . $test);
            }
        }
    }

    public function testGetFoldersWithForwardSlashDelimiter()
    {
        if (!class_exists('Horde_Imap_Client_Mailbox')) {
            $this->markTestSkipped('horde/imap_client not available');
        }
        $GLOBALS['registry'] = $this->_registry;
        $this->_registry->method('hasInterface')->willReturn(false);

        $mockDevice = $this->getMockSkipConstructor('Horde_ActiveSync_Device');
        $mockDevice->multiplex = Horde_ActiveSync_Device::MULTIPLEX;

        $this->_setUpMailTest();
        $adapter = $this->getMockSkipConstructor('Horde_ActiveSync_Imap_Adapter');
        $adapter->expects($this->once())->method('getMailboxes')->will($this->returnValue($this->_mailboxes));
        $adapter->expects($this->any())->method('getSpecialMailboxes')->will($this->returnValue($this->_special));
        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->_state,
            'connector' => new MockConnector(),
            'auth' => $this->_auth,
            'serverrequest' => $this->_serverRequest,
            'registry' => $this->_registry,
            'imap' => $adapter, ]);
        $driver->setDevice($mockDevice);
        $folders = $driver->getFolders();
        $have = [
            'Draft' => false,
            'INBOX' => false,
            'sent-mail' => false,
            'spam_folder' => false, ];

        // Test the EAS Type of each special folder
        foreach ($folders as $f) {
            // Save the nested folder uids for testing later.
            if ($f->_serverid == 'One') {
                $one = $f;
            } elseif ($f->_serverid == 'One/Two') {
                $two = $f;
            } elseif ($f->_serverid == 'One/Two/Three') {
                $three = $f;
            }

            $have[$f->_serverid] = true;
            switch ($f->_serverid) {
                case 'Draft':
                    $this->assertEquals(3, $f->type);
                    break;
                case 'INBOX':
                    $this->assertEquals(2, $f->type);
                    break;
                case 'sent-mail':
                    $this->assertEquals(5, $f->type);
                    break;
                case 'spam_folder':
                    $this->assertEquals(12, $f->type);
                    break;
            }
        }

        // Make sure we have them all.
        foreach (['Draft', 'INBOX', 'sent-mail', 'spam_folder', 'One', 'One/Two', 'One/Two/Three'] as $test) {
            if (!$have[$test]) {
                $this->fail('Missing ' . $test);
            }
        }

        // Make sure the hierarchy looks right.
        $this->assertEquals($two->serverid, $three->parentid);
        $this->assertEquals($one->serverid, $two->parentid);
        $this->assertEquals(0, $one->parentid);
    }

    public function testFbGeneration()
    {
        $oldTz = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        $connector = new MockConnector();
        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->createDriverStateMock(),
            'connector' => $connector,
            'auth' => $this->expectUntouched('Horde_Auth_Auto'),
            'serverrequest' => new ServerRequest('POST', '/'),
            'registry' => $this->expectUntouched(Horde_Registry::class),
            'imap' => null, ]);

        $fixture = new stdClass();
        $fixture->s = '20130529';
        $fixture->e = '20130628';
        $fixture->b = [
            '1369850400' => 1369854000,  // 5/29 2:00PM - 3:00PM EDT
            '1370721600' => 1370728800,
        ];

        // Times requested by the client in a RESOLVERECIPIENTS request.
        $start = new Horde_Date('2013-05-29T03:00:00.000Z'); // 5/28 11:00PM EDT
        $end = new Horde_Date('2013-05-30T03:00:00.000Z'); // 5/29 11:00 PM EDT
        $fb = $driver->buildFbString($fixture, $start, $end);
        $expected = '440000000000000000000000000000220000000000000000';
        $this->assertEquals($expected, $fb);

        date_default_timezone_set($oldTz);
    }

    public function testGetUserReturnsAuthenticatedUser()
    {
        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->createDriverStateMock(),
            'connector' => new MockConnector(),
            'auth' => $this->expectUntouched('Horde_Auth_Auto'),
            'serverrequest' => new ServerRequest('POST', '/'),
            'registry' => $this->expectUntouched(Horde_Registry::class),
            'imap' => null,
        ]);

        // Simulate authentication by setting _authUser via parent::authenticate()
        // We cannot call $driver->authenticate() because it depends on globals.
        // Instead, use reflection to set the protected _authUser property.
        $ref = new ReflectionProperty($driver, '_authUser');
        $ref->setValue($driver, 'authenticated_user');

        $this->assertEquals('authenticated_user', $driver->getUser());
    }

    public function testGetUserFallsBackToGetParameter()
    {
        $serverRequest = (new ServerRequest('POST', '/'))
            ->withQueryParams(['User' => 'get_param_user']);

        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->createDriverStateMock(),
            'connector' => new MockConnector(),
            'auth' => $this->expectUntouched('Horde_Auth_Auto'),
            'serverrequest' => $serverRequest,
            'registry' => $this->expectUntouched(Horde_Registry::class),
            'imap' => null,
        ]);

        // No authentication, should use GET parameter; registry must not be consulted.
        $this->assertEquals('get_param_user', $driver->getUser());
    }

    public function testGetUserFallsBackToRegistry()
    {
        // Path 3 actively calls the registry — pin the call shape.
        $registry = $this->getMockSkipConstructor(Horde_Registry::class);
        $registry->expects($this->once())
            ->method('getAuth')
            ->willReturn('registry_user');

        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->createDriverStateMock(),
            'connector' => new MockConnector(),
            'auth' => $this->expectUntouched('Horde_Auth_Auto'),
            'serverrequest' => new ServerRequest('POST', '/'),
            'registry' => $registry,
            'imap' => null,
        ]);

        $this->assertEquals('registry_user', $driver->getUser());
    }

    public function testGetParameterOverridesRegistry()
    {
        $serverRequest = (new ServerRequest('POST', '/'))
            ->withQueryParams(['User' => 'get_param_user']);

        $driver = new Horde_Core_ActiveSync_Driver([
            'state' => $this->createDriverStateMock(),
            'connector' => new MockConnector(),
            'auth' => $this->expectUntouched('Horde_Auth_Auto'),
            'serverrequest' => $serverRequest,
            // GET param wins; registry must NOT be consulted.
            'registry' => $this->expectUntouched(Horde_Registry::class),
            'imap' => null,
        ]);

        $this->assertEquals('get_param_user', $driver->getUser());
    }
}
