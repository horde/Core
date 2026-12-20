<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Sql;

use Horde\Core\Config\Driver\DriverRepository;
use Horde\Core\Config\Metadata\ConditionalFields;
use Horde\Core\Config\Metadata\FieldType;
use Horde\Core\Config\Metadata\PropertyMetadata;

/**
 * Metadata for a subsystem's SQL driver reference.
 *
 * This is the reusable switch between configuring your own SQL access instance or using the base "sql" configuration.
 */
final class SqlReferenceMeta
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
    ) {}

    /**
     * @return array<PropertyMetadata>
     */
    public function getFields(): array
    {
        $drivers = $this->driverRepository->getByType('sql');
        $options = [];
        $fields = [];

        foreach ($drivers as $name => $driver) {
            $options[$name] = $driver->getDescription();
            $fields[$name] = $driver->getFields();
        }

        return [
            new PropertyMetadata(
                name: 'driverconfig',
                type: FieldType::SWITCH,
                description: 'Use the Horde SQL defaults or custom SQL configuration',
                required: true,
                default: 'default',
                options: [
                    'default' => 'Use Horde defaults',
                    'custom' => 'Custom configuration',
                ],
                conditionalFields: new ConditionalFields([
                    'custom' => [
                        new PropertyMetadata(
                            name: 'phptype',
                            type: FieldType::ENUM,
                            description: 'SQL database driver',
                            required: true,
                            options: $options,
                            conditionalFields: new ConditionalFields($fields),
                        ),
                    ],
                ]),
            ),
        ];
    }
}
