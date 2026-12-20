<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shipping\Application\RateCache;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of shipping methods' answers does, the site's and the tests' alike (PLAN 1160): the rows put
 * under a key are read back as they were, each value of its type; no rows is an answer too (a method that failed),
 * not nothing kept; the later put in place of the earlier; keys of any length kept apart; and a time to keep them of
 * no seconds is a mistake of the code (WordPress would keep them for ever).
 */
abstract class RateCacheContract extends TestCase
{
    /** The keys of the test's own answers. */
    protected const string KEY = 'contract-1160:';

    abstract protected function cache(): RateCache;

    public function testTheRowsAreReadBackAsTheyWerePut(): void
    {
        $cache = $this->cache();
        $key = self::KEY . str_repeat('dhl|BG|1000|2.5kg|', 20);
        $rows = [
            ['code' => 'express', 'name' => 'Express – next day', 'price' => '12.50', 'days' => 1, 'pickup' => false],
            ['code' => 'locker', 'name' => 'Locker', 'price' => '4.90', 'days' => null, 'pickup' => true],
        ];
        self::assertNull($cache->get($key), 'nothing kept');

        $cache->put($key, $rows, 600);
        self::assertSame($rows, $cache->get($key));
        self::assertNull($cache->get($key . 'x'), 'a longer key is another');

        $cache->put($key, [], 60);
        self::assertSame([], $cache->get($key), 'no rows is an answer, in place of the earlier');
    }

    public function testATimeOfNoSecondsIsAMistake(): void
    {
        $cache = $this->cache();
        $key = self::KEY . 'forever';

        foreach ([0, -5] as $seconds) {
            try {
                $cache->put($key, [['code' => 'x']], $seconds);
                self::fail("refused: {$seconds}");
            } catch (ContractBroken) {
            }
        }
        self::assertNull($cache->get($key));
    }
}
