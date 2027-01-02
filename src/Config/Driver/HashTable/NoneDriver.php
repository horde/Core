<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\HashTable;

use Horde\Core\Config\Driver\AbstractDriver;

final class NoneDriver extends AbstractDriver
{
    public function getName(): string
    {
        return 'none';
    }

    public function getDescription(): string
    {
        return 'None';
    }

    public function getType(): string
    {
        return 'hashtable';
    }

    public function getFields(): array
    {
        return [];
    }
}
