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
 * Checks a GroupService or a legacy Horde_Group_Base if group features are disabled.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class GroupFeatures
{
    public static function disabled(object $backend): bool
    {
        if ($backend instanceof GroupCapabilities) {
            return $backend->groupFeaturesDisabled();
        }
        return method_exists($backend, 'groupFeaturesDisabled')
            && (bool) $backend->groupFeaturesDisabled();
    }
}
