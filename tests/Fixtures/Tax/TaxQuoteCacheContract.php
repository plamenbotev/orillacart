<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Application\TaxQuoteCache;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of tax services' answers does, the site's and the tests' alike (PLAN 1160): nothing until put;
 * the rows put come back as they were, by their key alone; a put replaces the one before; and an answer is gone once
 * its time is up, so a stale rate is not charged.
 */
abstract class TaxQuoteCacheContract extends TestCase
{
    /** @var list<string> the keys the test put under, for the real side to take away */
    protected array $keys = [];

    abstract protected function cache(): TaxQuoteCache;

    /** Lets so many seconds pass. */
    abstract protected function wait(int $seconds): void;

    public function testTheRowsPutComeBackAsTheyWereByTheirKey(): void
    {
        $cache = $this->cache();
        $key = $this->keys[] = 'contract|' . bin2hex(random_bytes(6));
        $rows = [['rate' => '0.2000', 'name' => 'Mehrwertsteuer – Österreich', 'shipping' => true, 'jurisdiction' => null], ['rate' => '0', 'name' => '', 'shipping' => false, 'jurisdiction' => 'AT']];
        self::assertNull($cache->get($key), 'nothing until put');

        $cache->put($key, $rows, 300);
        self::assertSame($rows, $cache->get($key));
        self::assertNull($cache->get($key . 'x'), 'by its key alone');

        $cache->put($key, [['rate' => '0.1000']], 300);
        self::assertSame([['rate' => '0.1000']], $cache->get($key), 'replaced');
    }

    public function testAnAnswerIsGoneOnceItsTimeIsUp(): void
    {
        $cache = $this->cache();
        $key = $this->keys[] = 'contract|' . bin2hex(random_bytes(6));
        $cache->put($key, [['rate' => '0.2000']], 1);
        self::assertNotNull($cache->get($key), 'kept for its time');

        $this->wait(2);
        self::assertNull($cache->get($key));
    }
}
