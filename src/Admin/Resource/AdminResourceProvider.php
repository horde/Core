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
 * Contract for an administratively manageable resource type.
 *
 * Each provider exposes one resource type (e.g. "horde.group") with a
 * uniform CRUD+search surface over an underlying service or app backend.
 * Providers advertise only the operations they implement via the
 * descriptor's operations list.
 *
 * Unimplemented verbs are absent from the admin catalog.
 *
 * Return values are plain arrays (resource representations)
 * The identity field is named per the descriptor.
 *
 * @category Horde
 * @package  Core
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
interface AdminResourceProvider
{
    /**
     * The fully-qualified resource type, e.g. "horde.group".
     */
    public function type(): string;

    /**
     * Resource-shaped metadata, including the operations actually supported
     * in the current configuration/state.
     */
    public function descriptor(): AdminResourceDescriptor;

    /**
     * List resources.
     *
     * @param array $params e.g. page, perPage.
     * @return array A list representation (items + optional pagination).
     */
    public function list(array $params): array;

    /**
     * Get a single resource by identity.
     *
     * @param string $id Identity value.
     * @return array Resource representation.
     */
    public function get(string $id): array;

    /**
     * Create a resource.
     *
     * @param array $data Creatable fields.
     * @return array The created resource representation.
     */
    public function create(array $data): array;

    /**
     * Update a resource.
     *
     * @param string $id    Identity value.
     * @param array  $patch Fields to change.
     * @return array The updated resource representation.
     */
    public function update(string $id, array $patch): array;

    /**
     * Delete a resource.
     *
     * @param string $id Identity value.
     */
    public function delete(string $id): void;

    /**
     * Search resources.
     *
     * @param array $filter Field => value pairs over searchFields.
     * @return array A list representation of matches.
     */
    public function search(array $filter): array;
}
