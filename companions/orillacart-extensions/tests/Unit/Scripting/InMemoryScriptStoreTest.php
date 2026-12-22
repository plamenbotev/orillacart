<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Scripting;

use OrillaCart\Scripting\Application\ScriptStore;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCart\Tests\Fixtures\Scripting\ScriptStoreContract;

/** The tests' prepared programs, to the same contract as the site's (CompiledScriptStoreContractTest). */
final class InMemoryScriptStoreTest extends ScriptStoreContract
{
    private InMemoryScriptStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryScriptStore();
    }

    protected function store(): ScriptStore
    {
        return $this->store;
    }
}
