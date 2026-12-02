<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Core\Admin\Resource;

/**
 * Resource shaped metadata for a single admin resource type.
 *
 * A distinct descriptor for the admin plane. The AdminResourceRegistry projects
 * one MethodDescriptor per (type, operation) from this at tools/list time.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final readonly class AdminResourceDescriptor
{
    /**
     * @param string           $type          Fully qualified type, e.g. "horde.group".
     * @param list<string>     $operations    Supported operations. Subset of
     *                                         list|get|create|update|delete|search.
     * @param list<string>     $identity      Field name(s) forming the resource identity.
     * @param list<string>     $searchFields  Fields that search may filter on.
     * @param string           $version       Type schema version.
     * @param ?array           $schema        JSON Schema for an instance.
     * @param list<array>      $relationships Relationship descriptors.
     * @param string           $description   Human readable type description.
     */
    public function __construct(
        public string $type,
        public array $operations,
        public array $identity = ['id'],
        public array $searchFields = [],
        public string $version = 'v1',
        public ?array $schema = null,
        public array $relationships = [],
        public string $description = '',
    ) {}

    public function supports(string $operation): bool
    {
        return in_array($operation, $this->operations, true);
    }
}
