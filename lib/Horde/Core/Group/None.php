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

/**
 * Legacy group driver for installations without groups.
 *
 * Always empty and readonly.
 * See Horde\Core\Service\NoGroupService.
 *
 * @category Horde
 * @package  Core
 */
class Horde_Core_Group_None extends Horde_Group_Mock
{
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
     * @return boolean
     */
    public function groupFeaturesDisabled()
    {
        return true;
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
