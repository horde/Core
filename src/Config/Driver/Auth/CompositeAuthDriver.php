<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver\Auth;

final class CompositeAuthDriver extends AbstractAuthDriver
{
    public function getName(): string
    {
        return 'composite';
    }

    public function getDescription(): string
    {
        return 'Composite authentication';
    }

    public function getFields(): array
    {
        return [];
    }
}
