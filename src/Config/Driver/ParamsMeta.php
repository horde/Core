<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver;

use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;

/**
 * Places the fields of a driver below the "params" key.
 *
 * conf.xml generates driver specific settings as $conf[section]['params'][...],
 * and that is where the factories read them. The schema describes them in
 * the same place.
 */
final class ParamsMeta
{
    public const NAME = 'params';

    /**
     * @param array<PropertyMetadata> $fields
     * @return array<PropertyMetadata>
     */
    public static function wrap(array $fields): array
    {
        return [
            new PropertyMetadata(
                name: self::NAME,
                type: FieldType::OBJECT,
                description: 'Driver parameters',
                objectFields: $fields,
            ),
        ];
    }
}
