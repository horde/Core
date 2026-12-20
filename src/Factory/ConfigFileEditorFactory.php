<?php

declare(strict_types=1);

namespace Horde\Core\Factory;

use Horde\Core\Config\ConfigFileEditor;
use Horde\Core\Config\ConfigLoader;

/**
 * Load a ConfigFileEditor instance.
 */
final class ConfigFileEditorFactory
{
    public function __construct(private readonly ConfigLoader $loader) {}

    public function create(): ConfigFileEditor
    {
        return new ConfigFileEditor($this->loader);
    }
}
