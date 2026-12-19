<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Search;

use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Tests\Fixtures\Search\MemorySearchIndex;
use OrillaCart\Tests\Fixtures\Search\SearchIndexContract;

/** The tests' index, to the same contract as the shop's (EngineSearchIndexTest). */
final class MemorySearchIndexTest extends SearchIndexContract
{
    private MemorySearchIndex $index;

    protected function setUp(): void
    {
        $this->index = new MemorySearchIndex();
    }

    protected function index(): SearchIndex
    {
        return $this->index;
    }
}
