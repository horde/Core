<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */

namespace Horde\Core\Service;

use Horde\Core\Service\Exception\GroupReadOnlyException;

/**
 * Group service for installations that have no groups.
 *
 * Always empty and readonly.
 *
 * Thin wrapper around MockGroupService to really declare "no groups features on this system".
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
class NoGroupService extends MockGroupService implements GroupCapabilities
{
    /**
     * Constructor.
     *
     * Takes no fixtures: MockGroupService would feed them through create(),
     * which this service rejects.
     */
    public function __construct()
    {
        parent::__construct();
    }

    public function create(string $name): GroupInfo
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function delete(string $identifier): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function addMember(string $identifier, string $username): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function addMembers(string $identifier, array $usernames): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function removeMember(string $identifier, string $username): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function removeMembers(string $identifier, array $usernames): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function setMembers(string $identifier, array $usernames): void
    {
        throw new GroupReadOnlyException('Groups are disabled');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function groupFeaturesDisabled(): bool
    {
        return true;
    }

    public function supportsRename(): bool
    {
        return false;
    }
}
