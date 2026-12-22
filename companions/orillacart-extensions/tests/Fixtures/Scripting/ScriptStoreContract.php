<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCartExtensions\Scripting\Application\ScriptStore;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of prepared programs does, the site's and the tests' alike (PLAN 1160, design 82): a program
 * put loads again under its key, as it was put, for the next request's store too; a key never put loads nothing;
 * a program loads under no key but its own.
 */
abstract class ScriptStoreContract extends TestCase
{
    /** The keys of the test's own programs. */
    protected const string KEY = 'contract_1160_';

    abstract protected function store(): ScriptStore;

    public function testAProgramPutLoadsAgainUnderItsKeyAsItWasPut(): void
    {
        $store = $this->store();
        self::assertMatchesRegularExpression('/^[1-9][0-9]*$/', $store->site(), 'the site\'s id');
        [$key, $program] = $this->prepared();
        self::assertNull($store->load($key), 'never put');
        $store->put($key, $program);
        self::assertSame($program, $store->load($key));
        self::assertSame($program, $this->store()->load($key), 'kept for the next request\'s store');
    }

    public function testAProgramLoadsUnderNoOtherKey(): void
    {
        $store = $this->store();
        [$key, $program] = $this->prepared();
        $store->put($key, $program);
        self::assertNull($this->store()->load($key . '_other'), 'another key holds nothing');
    }

    /** @return array{string, array<mixed>} a key never used and a program of plain data, a float and a nested map in it */
    protected function prepared(): array
    {
        $site = $this->store()->site();
        $program = ['manifest' => [['kind' => 'extension', 'words' => [], 'name' => null, 'props' => ['price' => 1.0, 'name' => 'Ünïcode'], 'functions' => [], 'nested' => [], 'handler' => 'm_1']], 'functions' => ['m_1' => ['label' => 'x', 'line' => 1, 'params' => [], 'locals' => [], 'captured' => [], 'body' => [['return', 1, null, ['value', 2.5]]]]]];

        return ["s{$site}-" . self::KEY . bin2hex(random_bytes(6)), $program];
    }
}
