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

/**
 * Optional capability queries for group backends.
 *
 * Lets UIs and APIs react to what a backend can or cannot do.
 * Backends not implementing this interface are assumed to support groups and renames.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
interface GroupCapabilities
{
    // @todo H7: isReadOnly() should move here from GroupService to keep all capabilities in one consistent place.

    /**
     * True indicates UIs and APIs should hide group features.
     */
    public function groupFeaturesDisabled(): bool;

    /**
     * Whether groups can be renamed.
     */
    public function supportsRename(): bool;
}
