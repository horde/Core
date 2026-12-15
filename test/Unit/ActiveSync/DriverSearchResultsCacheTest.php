<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author Torben Dannhauer <torben@dannhauer.de>
 * @category Horde
 * @copyright 2026 The Horde Project
 * @license http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package Core
 * @subpackage UnitTests
 */

namespace Horde\Core\Test\Unit\ActiveSync;

use Horde\Http\ServerRequest;
use Horde_ActiveSync_Search_Params;
use Horde_Cache;
use Horde_Cache_Storage_Memory;
use Horde_Core_ActiveSync_Auth;
use Horde_Core_ActiveSync_Connector;
use Horde_Core_ActiveSync_Driver;
use Horde_Log_Handler_Null;
use Horde_Log_Logger;
use Horde_Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

/**
 * Mailbox Search/Find result caching: SearchId session scope, Range sharing,
 * and generation bump on delete/move.
 */
#[CoversClass(Horde_Core_ActiveSync_Driver::class)]
#[CoversMethod(Horde_Core_ActiveSync_Driver::class, 'getSearchResults')]
class DriverSearchResultsCacheTest extends TestCase
{
    private ?Horde_Registry $savedRegistry = null;

    protected function setUp(): void
    {
        $this->savedRegistry = $GLOBALS['registry'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->savedRegistry !== null) {
            $GLOBALS['registry'] = $this->savedRegistry;
        } else {
            unset($GLOBALS['registry']);
        }
    }

    public function testPagingWithDifferentRangeSharesCacheWithinSearchId(): void
    {
        $driver = $this->createSearchDriver([
            ['uniqueid' => 'INBOX:1', 'searchfolderid' => 'INBOX'],
            ['uniqueid' => 'INBOX:2', 'searchfolderid' => 'INBOX'],
            ['uniqueid' => 'INBOX:3', 'searchfolderid' => 'INBOX'],
        ]);

        $first = $driver->getSearchResults($this->mailboxParams(
            searchId: 'session-a',
            options: ['range' => '0-1'],
            start: 0,
            limit: 2,
        ));
        $second = $driver->getSearchResults($this->mailboxParams(
            searchId: 'session-a',
            options: ['range' => '2-2'],
            start: 2,
            limit: 1,
        ));

        $this->assertSame(1, $driver->mailboxSearchCalls);
        $this->assertSame(3, $first->total);
        $this->assertCount(2, $first->rows);
        $this->assertSame(3, $second->total);
        $this->assertSame(
            [['uniqueid' => 'INBOX:3', 'searchfolderid' => 'INBOX']],
            $second->rows
        );
    }

    public function testNewSearchIdMissesCache(): void
    {
        $driver = $this->createSearchDriver([
            ['uniqueid' => 'INBOX:1', 'searchfolderid' => 'INBOX'],
        ]);

        $driver->getSearchResults($this->mailboxParams(searchId: 'session-a'));
        $driver->getSearchResults($this->mailboxParams(searchId: 'session-b'));

        $this->assertSame(2, $driver->mailboxSearchCalls);
    }

    public function testDeleteMessageBumpsGenerationAndMissesCache(): void
    {
        $imap = $this->getMockBuilder('Horde_ActiveSync_Imap_Adapter')
            ->disableOriginalConstructor()
            ->onlyMethods(['deleteMessages'])
            ->getMock();
        $imap->method('deleteMessages')->willReturn([1]);

        $driver = $this->createSearchDriver(
            [
                ['uniqueid' => 'INBOX:1', 'searchfolderid' => 'INBOX'],
            ],
            $imap
        );

        $driver->getSearchResults($this->mailboxParams(searchId: 'session-a'));
        $this->assertSame(1, $driver->mailboxSearchCalls);

        $driver->deleteMessage('INBOX', [1]);

        $driver->getSearchResults($this->mailboxParams(searchId: 'session-a'));
        $this->assertSame(2, $driver->mailboxSearchCalls);
    }

    /**
     * @param list<array{uniqueid:string,searchfolderid:string}> $rows
     */
    private function createSearchDriver(
        array $rows,
        ?object $imap = null
    ): DriverSearchResultsCacheTestDouble {
        $registry = $this->getMockBuilder(Horde_Registry::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getAuth'])
            ->getMock();
        $registry->method('getAuth')->willReturn('alice@example.com');
        $GLOBALS['registry'] = $registry;

        $state = $this->getMockBuilder('Horde_ActiveSync_State_Sql')
            ->disableOriginalConstructor()
            ->getMock();
        $state->method('setLogger');
        $state->method('setBackend');

        $auth = $this->getMockBuilder(Horde_Core_ActiveSync_Auth::class)
            ->disableOriginalConstructor()
            ->getMock();
        $connector = $this->getMockBuilder(Horde_Core_ActiveSync_Connector::class)
            ->disableOriginalConstructor()
            ->getMock();

        $params = [
            'connector' => $connector,
            'auth' => $auth,
            'serverrequest' => new ServerRequest('POST', '/'),
            'registry' => $registry,
            'state' => $state,
            'cache' => new Horde_Cache(new Horde_Cache_Storage_Memory()),
        ];
        if ($imap !== null) {
            $params['imap'] = $imap;
        }

        $driver = new DriverSearchResultsCacheTestDouble($params);
        $driver->mailboxRows = $rows;
        $driver->setLogger(new Horde_Log_Logger(new Horde_Log_Handler_Null()));

        return $driver;
    }

    private function mailboxParams(
        ?string $searchId = null,
        array $options = [],
        int $start = 0,
        int $limit = 100
    ): Horde_ActiveSync_Search_Params {
        return new Horde_ActiveSync_Search_Params(
            type: 'mailbox',
            query: [
                [
                    'op' => 'And',
                    'value' => [
                        'FolderType' => 'Email',
                        'FreeText' => 'Ralf',
                    ],
                ],
            ],
            options: $options,
            start: $start,
            limit: $limit,
            rebuildResults: false,
            deepTraversal: false,
            searchId: $searchId,
        );
    }
}

/**
 * @internal Test double — overrides mailbox search only.
 */
class DriverSearchResultsCacheTestDouble extends Horde_Core_ActiveSync_Driver
{
    /** @var list<array{uniqueid:string,searchfolderid:string}> */
    public array $mailboxRows = [];

    public int $mailboxSearchCalls = 0;

    protected function _searchMailbox(array $query, array $options, bool $deepTraversal): ?array
    {
        unset($query, $options, $deepTraversal);
        $this->mailboxSearchCalls++;

        return $this->mailboxRows;
    }
}
