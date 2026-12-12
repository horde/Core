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

use Horde\Core\Service\GroupCapabilities;

/**
 * Legacy group driver for installations without groups.
 *
 * Always empty and readonly.
 * See Horde\Core\Service\NoGroupService.
 *
 * The driver never uses a Horde_Cache: Horde_Group_Base shares its list
 * cache key between all drivers, so a list cached by a previously
 * configured backend would otherwise be served as "existing groups".
 *
 * @category Horde
 * @package  Core
 */
class Horde_Core_Group_None extends Horde_Group_Mock implements GroupCapabilities
{
    /**
     * Constructor.
     *
     * @param array $params  Driver parameters. A 'cache' entry is ignored.
     */
    public function __construct($params = [])
    {
        unset($params['cache']);
        parent::__construct($params);
    }

    /**
     * Ignores the cache object; this driver must stay empty.
     *
     * @param Horde_Cache $cache  The cache object.
     */
    public function setCache(Horde_Cache $cache)
    {
    }

    public function readOnly()
    {
        return true;
    }

    public function renameSupported()
    {
        return false;
    }

    /**
     * Whether group features should be disabled entirely.
     *
     * @return bool
     */
    public function groupFeaturesDisabled(): bool
    {
        return true;
    }

    /**
     * Whether groups can be renamed (GroupCapabilities spelling of
     * renameSupported()).
     *
     * @return bool
     */
    public function supportsRename(): bool
    {
        return false;
    }

    protected function _create($name, $email = null)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }

    protected function _rename($gid, $name)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }

    protected function _remove($gid)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }

    protected function _setData($gid, $attribute, $value = null)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }

    protected function _addUser($gid, $user)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }

    protected function _removeUser($gid, $user)
    {
        throw new Horde_Group_Exception('Groups are disabled');
    }
}
