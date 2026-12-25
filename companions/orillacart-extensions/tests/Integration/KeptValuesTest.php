<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Shop;
use OrillaCart\Tests\Integration\SiteWiring;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseExtensionCache;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRouteAnswers;
use OrillaCartExtensions\Packages\Infrastructure\Database\KeptValues;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What extensions keep for a while: visitors write into the keys, so there is a fixed room for it. */
final class KeptValuesTest extends TestCase
{
    use ExtensionTablesInMySql;

    private const string ONE = 'contract_1314_kept';
    private const string OTHER = 'contract_1314_other';

    private MockClock $clock;
    private ?KeptValues $kept = null;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-26 10:00:00');
    }

    public function testAValueIsKeptForItsTimeAndForItsExtension(): void
    {
        $cache = $this->cache();
        $value = ['price' => ['#money' => '1.50', 'in' => 'EUR'], 'rate' => 1.0, 'много' => [1 => 'a', 5 => null]];
        $cache->put(self::ONE, 'rates', $value, 60);
        $cache->put(self::ONE, 'long', 1, 600);

        self::assertSame($value, $cache->get(self::ONE, 'rates'));
        self::assertNull($cache->get(self::OTHER, 'rates'));
        $this->clock->sleep(60);
        self::assertNull($cache->get(self::ONE, 'rates'));
        $cache->forgetEnded();
        self::assertSame(1, $this->rows(self::ONE));
        $cache->forget(self::ONE, 'long');
        self::assertSame(0, $this->rows(self::ONE));
    }

    public function testANewValueTakesThePlaceOfThoseThatEndSoonest(): void
    {
        $kept = $this->kept();
        for ($i = 1; $i <= 10; ++$i) {
            $kept->put(self::ONE, KeptValues::CACHE, "key {$i}", 'v', 100 + $i, 10, 1000);
        }
        $kept->put(self::ONE, KeptValues::CACHE, 'key 10', 'again', 200, 10, 1000);
        self::assertSame(10, $this->rows(self::ONE), 'one kept again takes its own place');

        $kept->put(self::ONE, KeptValues::CACHE, 'new', 'v', 50, 10, 1000);
        self::assertNull($kept->get(self::ONE, KeptValues::CACHE, 'key 1'));
        self::assertSame('again', $kept->get(self::ONE, KeptValues::CACHE, 'key 10'));
        self::assertSame('v', $kept->get(self::ONE, KeptValues::CACHE, 'new'));

        $kept->put(self::ONE, KeptValues::CACHE, 'large', str_repeat('x', 950), 300, 10, 1000);
        self::assertSame(950, \strlen($kept->get(self::ONE, KeptValues::CACHE, 'large') ?? ''));
        self::assertLessThanOrEqual(1000, $this->bytes(self::ONE));
    }

    /** An order being placed must not hold a row that every other shopper's run writes. */
    public function testWhatIsKeptInATransactionIsWrittenOnceItEnds(): void
    {
        $cache = $this->cache();
        $cache->put(self::ONE, '7', 'old', 600);
        $cache->put(self::ONE, 'gone', 'old', 600);
        try {
            $this->inTransaction(function () use ($cache): never {
                $cache->put(self::ONE, '7', 'first', 600);
                $cache->put(self::ONE, '7', 'last', 600);
                $cache->forget(self::ONE, 'gone');
                self::assertSame(['last', null], [$cache->get(self::ONE, '7'), $cache->get(self::ONE, 'gone')], 'the run reads what it kept');
                self::assertSame(['last' => 0, 'old' => 2], ['last' => $this->holding('"last"'), 'old' => $this->holding('"old"')], 'and nothing is written yet');
                throw new \DomainException('refused');
            });
        } catch (\DomainException) {
        }

        self::assertSame(['last', null], [$cache->get(self::ONE, '7'), $cache->get(self::ONE, 'gone')], 'kept although the rest was dropped');
        self::assertSame([1, 0], [$this->holding('"last"'), $this->holding('"old"')]);
    }

    public function testAnErasureFindsTheEmailInAValueInAKeyAndInARoutesAnswer(): void
    {
        $cache = $this->cache();
        $cache->put(self::ONE, 'lead', ['to' => 'Ada@Example.com'], 600);
        $cache->put(self::ONE, 'points:ada@example.com', 420, 600);
        $cache->put(self::ONE, 'other', ['to' => 'xada@example.com'], 600);
        $answers = $this->answers();
        $answers->set(self::ONE, 'build', '/who', ['of' => '1'], ['status' => 200, 'body' => ['email' => 'ada@example.com']], 600);

        $cache->forgetMentioning(self::ONE, 'ada@example.com');

        self::assertNull($answers->get(self::ONE, 'build', '/who', ['of' => '1']));
        self::assertSame(1, $this->rows(self::ONE));
        self::assertSame(['to' => 'xada@example.com'], $cache->get(self::ONE, 'other'));
        $cache->forgetExtension(self::ONE);
        self::assertSame(0, $this->rows(self::ONE));
    }

    /** Every other {id} a visitor writes is the same route's: 500 answers of it are kept, not 500 for each. */
    public function testARouteKeepsNoMoreAnswersHoweverItsAddressVaries(): void
    {
        $answers = $this->answers();
        $path = static fn(int $id): string => '/addons/x/capped/items/{id}|' . serialize(['id' => (string) $id]);
        $this->inTransaction(static function () use ($answers, $path): void {
            for ($id = 1; $id <= 501; ++$id) {
                $answers->set(self::ONE, 'build', $path($id), [], ['status' => 200, 'body' => ['id' => $id]], 60);
            }
        });

        self::assertSame(['status' => 200, 'body' => ['id' => 501]], $answers->get(self::ONE, 'build', $path(501), []), 'the newest is kept');
        self::assertLessThanOrEqual(500, $this->rows(self::ONE));
        self::assertNull($answers->get(self::ONE, 'another build', $path(501), []));
        $answers->set(self::ONE, 'build', '/map', ['b' => '1', 'a' => '2'], ['status' => 200, 'body' => ['none' => new \stdClass(), 'list' => []]], 60);
        self::assertSame('{"none":{},"list":[]}', json_encode($answers->get(self::ONE, 'build', '/map', ['a' => '2', 'b' => '1'])['body'] ?? null), 'a map stays a map, the query in any order');
    }

    private function kept(): KeptValues
    {
        return $this->kept ??= new KeptValues($this->tables(), $this->clock);
    }

    private function cache(): DatabaseExtensionCache
    {
        return new DatabaseExtensionCache($this->kept());
    }

    private function answers(): DatabaseRouteAnswers
    {
        return new DatabaseRouteAnswers(SiteWiring::get(Shop::class), $this->kept());
    }

    private function holding(string $value): int
    {
        return \count($this->tables()->database()->rows('SELECT hash FROM {extension_kept} WHERE extension = ? AND value = ?', [self::ONE, $value]));
    }

    private function rows(string $extension): int
    {
        return \count($this->tables()->database()->rows('SELECT hash FROM {extension_kept} WHERE extension = ?', [$extension]));
    }

    private function bytes(string $extension): int
    {
        $sum = $this->tables()->database()->rows('SELECT SUM(bytes) AS bytes FROM {extension_kept} WHERE extension = ?', [$extension])[0]['bytes'] ?? null;

        return is_numeric($sum) ? (int) $sum : 0;
    }
}
