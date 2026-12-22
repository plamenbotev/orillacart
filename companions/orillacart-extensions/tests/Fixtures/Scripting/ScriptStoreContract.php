<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Scripting;

use OrillaCart\Scripting\Application\ScriptStore;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of compiled classes does, the site's and the tests' alike (PLAN 1160): a class put is defined
 * and loads again under its key; a key never put loads nothing; what the gate refuses (code outside the compiler's
 * grammar, another site's namespace) is refused and never defined.
 */
abstract class ScriptStoreContract extends TestCase
{
    /** The keys of the test's own classes. */
    protected const string KEY = 'contract_1160_';

    abstract protected function store(): ScriptStore;

    public function testAClassPutIsDefinedAndLoadsAgainUnderItsKey(): void
    {
        $store = $this->store();
        self::assertMatchesRegularExpression('/^[1-9][0-9]*$/', $store->site(), 'the site\'s id');
        [$key, $class, $source] = $this->compiled();
        self::assertFalse($store->load($key, $class), 'never put');

        $store->put($key, $class, $source);
        self::assertTrue(class_exists($class, false), 'defined');
        self::assertTrue($store->load($key, $class));
        self::assertTrue($this->store()->load($key, $class), 'kept for the next request\'s store');
    }

    public function testWhatTheGateRefusesIsNeverDefined(): void
    {
        $store = $this->store();
        [$key, $class, $source] = $this->compiled();

        foreach ([
            'outside the grammar' => str_replace('return [];', 'system(\'id\'); return [];', $source),
            'another site\'s' => str_replace('\\Site' . $store->site() . ';', '\\Site' . ((int) $store->site() + 7) . ';', $source),
        ] as $why => $refused) {
            try {
                $store->put($key, $class, $refused);
                self::fail("refused: {$why}");
            } catch (\InvalidArgumentException) {
            }
            self::assertFalse(class_exists($class, false), "not defined: {$why}");
            self::assertFalse($store->load($key, $class), "not kept: {$why}");
        }
    }

    public function testAKeyAskedForAnotherClassLoadsNothing(): void
    {
        $store = $this->store();
        [$key, $class, $source] = $this->compiled();
        $store->put($key, $class, $source);

        self::assertFalse($this->store()->load($key, $class . '_other'), 'the class the key holds is not the one asked for');
    }

    /** @return array{string, class-string, string} a key, a class never defined and the compiler's source of it */
    protected function compiled(): array
    {
        $site = $this->store()->site();
        $name = 'Script_' . self::KEY . bin2hex(random_bytes(6));
        /** @var class-string $class */
        $class = "OrillaCart\\Generated\\Scripts\\Site{$site}\\{$name}";
        $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace OrillaCart\\Generated\\Scripts\\Site{$site};\n\n/** Generated from a script package: do not edit. */\nfinal class {$name} extends \\OrillaCart\\Scripting\\Application\\CompiledScript\n{\n    public static function manifest(): array\n    {\n        return [];\n    }\n}\n";

        return ["s{$site}-" . self::KEY . substr($name, -12), $class, $source];
    }
}
