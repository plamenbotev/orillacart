<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Records\Application\DeclaresFields;
use OrillaCart\Records\Application\PluginStores;
use OrillaCart\Records\Application\RecordFields;
use OrillaCart\Records\Application\RecordFieldWriting;
use OrillaCart\Search\Application\IndexProducts;
use OrillaCart\Search\Application\SearchIndexing;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;
use OrillaCart\Tests\Fixtures\Invoicing\SofiaCalendar;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Search\MemorySearchIndex;

/** The store of what add-ons keep, with the shop it needs around it: orders 71 and 72, product 12, one customer. */
final class StoreShop
{
    public readonly TestShop $shop;
    public readonly InMemoryObjectStore $records;
    public readonly InMemoryAccounts $accounts;
    public readonly TestJobs $jobs;
    public readonly PluginStores $stores;
    public readonly int $customer;
    private readonly RecordFieldWriting $writing;

    public function __construct()
    {
        $this->shop = new TestShop();
        $this->records = new InMemoryObjectStore($this->shop->clock);
        $this->records->transactions = $this->shop->transactions;
        $this->records->shop = ['order' => [71, 72], 'product' => [12]];
        $this->accounts = new InMemoryAccounts();
        $this->customer = $this->accounts->add('ada@example.com');
        $this->jobs = new TestJobs($this->shop->clock);
        $this->jobs->transactions = $this->shop->transactions;
        $this->writing = new RecordFieldWriting($this->records, $this->accounts, $this->shop->transactions, $this->indexing(...));
        $this->stores = new PluginStores($this->shop->extensions, $this->records, $this->writing, $this->accounts, $this->shop->transactions, new SofiaCalendar());
    }

    /** As the registry does: opened, then known to the shop. */
    public function open(StoreDeclaration $declaration): Store
    {
        $store = $this->stores->open($declaration);
        $this->shop->extensions->stores[] = $declaration;

        return $store;
    }

    public function fields(DeclaresFields ...$others): RecordFields
    {
        return new RecordFields([...$others, $this->stores], $this->records, $this->writing, new SofiaCalendar(), $this->shop->logger);
    }

    private function indexing(): SearchIndexing
    {
        // Only queues: nothing here builds the index.
        $handler = new \ReflectionClass(IndexProducts::class)->newInstanceWithoutConstructor();
        $this->jobs->with($handler);

        return new SearchIndexing($this->jobs->jobs, new ProductLookup($this->shop->productRecords, $this->shop->content), $handler, new MemorySearchIndex(), $this->shop->productTranslations);
    }
}
