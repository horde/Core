<?php

declare(strict_types=1);

namespace Horde\Core\Config\Driver;

use Horde\PhpConfigFile\Schema\ConfigSection;
use Horde\PhpConfigFile\Schema\DriverAvailability;
use Horde\PhpConfigFile\Schema\DriverInterface;
use Horde\PhpConfigFile\Schema\ValidationResult;

abstract class AbstractDriver implements DriverInterface
{
    public function validate(array $config): ValidationResult
    {
        return (new ConfigSection('params', '', $this->getFields()))->validate($config);
    }

    public function checkAvailability(): DriverAvailability
    {
        return DriverAvailability::available();
    }
}
