<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\ScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\ScriptStoreContract;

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
