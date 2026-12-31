<?php

declare(strict_types=1);

namespace Horde\Core\Test\Unit\Config;

use DOMDocument;
use Horde\Util\Variables;
use Horde_Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(Horde_Config::class)]
class LegacyConfigAliasesTest extends TestCase
{
    public function testAliasesAreLoadedAndWrittenAsCanonicalValues(): void
    {
        $hadInjector = array_key_exists('injector', $GLOBALS);
        $oldInjector = $GLOBALS['injector'] ?? null;
        $GLOBALS['injector'] = new class () {
            public function get(string $name): object
            {
                return new class () {
                    public function filter(string $value, string $filter): string
                    {
                        return $value;
                    }
                };
            }
        };

        try {
            $xml = new DOMDocument();
            $xml->loadXML(<<<'XML'
                <configuration>
                 <configsection name="demo">
                  <configswitch name="driver">Canonical
                   <case name="Canonical" aliases="old, legacy"><configstring name="path" /></case>
                  </configswitch>
                  <configenum name="mode">modern
                   <values><value aliases="oldmode">modern</value></values>
                  </configenum>
                  <configmultienum name="features">
                   <values><value aliases="oldfeature">newfeature</value></values>
                  </configmultienum>
                 </configsection>
                </configuration>
                XML);
            $config = new Horde_Config();
            $reflection = new ReflectionClass(Horde_Config::class);
            $reflection->getProperty('_currentConfig')->setValue($config, [
                'demo' => ['driver' => 'legacy', 'mode' => 'oldmode', 'features' => ['oldfeature']],
            ]);
            $tree = [];
            $args = [&$tree, $xml->documentElement->childNodes, ''];
            $reflection->getMethod('_parseLevel')->invokeArgs($config, $args);
            self::assertSame('Canonical', $tree['demo']['driver']['default']);
            self::assertSame('modern', $tree['demo']['mode']['default']);
            self::assertArrayHasKey('newfeature', $tree['demo']['features']['default']);

            $reflection->getProperty('_phpConfig')->setValue($config, '');
            $reflection->getMethod('_generatePHPConfig')->invoke($config, $tree, '', new Variables([
                'demo__driver' => 'old',
                'demo__path' => '/tmp',
                'demo__mode' => 'oldmode',
                'demo__features' => ['oldfeature'],
            ]));
            $generated = $reflection->getProperty('_phpConfig')->getValue($config);
            self::assertStringContainsString("\$conf['demo']['driver'] = 'Canonical';", $generated);
            self::assertStringContainsString("\$conf['demo']['mode'] = 'modern';", $generated);
            self::assertStringContainsString("\$conf['demo']['path'] = '/tmp';", $generated);
            self::assertStringContainsString("\$conf['demo']['features'] = array('newfeature');", $generated);
        } finally {
            if ($hadInjector) {
                $GLOBALS['injector'] = $oldInjector;
            } else {
                unset($GLOBALS['injector']);
            }
        }
    }
}
