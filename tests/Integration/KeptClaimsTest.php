<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Infrastructure\WordPress\OnceClaims;
use OrillaCart\Platform\WordPress\Scheduling\ForgetRunOutClaims;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

/**
 * Runs inside wp-env. PLAN 1172: the plugin's claims in the options table (a yes spent, a key's change, a signature
 * taken) were written through WordPress's database, past the shop's write check, and one taken inside a transaction
 * went with its rollback while what it guarded may have happened. They run on the shop's connection, each in a
 * transaction of its own, kept whatever becomes of the work after them, and are refused inside another.
 */
final class KeptClaimsTest extends TestCase
{
    public function testAClaimIsKeptWhateverBecomesOfTheWorkAfterIt(): void
    {
        $claims = new OnceClaims(ShopDatabase::keptClaims(), new NativeClock());
        $what = 'kept|' . wp_generate_password(12, false);
        self::assertTrue($claims->claim($what, time() + 60));
        try {
            ShopDatabase::transactions()->run(static fn(): never => throw new \RuntimeException('The work failed'));
        } catch (\RuntimeException) {
        }

        self::assertFalse($claims->claim($what, time() + 60), 'still claimed');
    }

    /**
     * PLAN 1192: a one-time claim ran out by the server's time while the moment it was kept until came from the
     * shop's clock, so a claim the clock says has ran out was still held, and one still held could be taken again.
     */
    public function testAOneTimeClaimRunsOutByTheShopsClock(): void
    {
        $clock = new MockClock(new \DateTimeImmutable('@' . (time() + 3 * 3600)));
        $claims = new OnceClaims(ShopDatabase::keptClaims(), $clock);
        $what = 'clocked|' . wp_generate_password(12, false);
        try {
            self::assertTrue($claims->claim($what, $clock->now()->getTimestamp() + 60));
            self::assertFalse($claims->claim($what, $clock->now()->getTimestamp() + 60), 'held while the clock says it holds');

            $clock->sleep(120);
            self::assertTrue($claims->claim($what, $clock->now()->getTimestamp() + 60), 'ran out by the shop\'s clock, though not by the server\'s');
        } finally {
            ShopDatabase::keptClaims()->release(ClaimPrefix::Once, $what);
        }
    }

    /**
     * PLAN 1223: a claim cleared what had run out and then inserted, two statements whose locks crossed when two
     * requests claimed at once: one of them died in a deadlock and answered 500. Of several at once, one claims and
     * none fails, whether the claim is new or one that ran out.
     */
    public function testOfManyClaimingAtOnceOneClaimsAndNoneFails(): void
    {
        $now = time();
        $new = 'at-once|' . wp_generate_password(12, false);
        $ranOut = 'ran-out|' . wp_generate_password(12, false);
        $claims = ShopDatabase::keptClaims();
        self::assertTrue($claims->claim(ClaimPrefix::Once, $ranOut, $now - 1, $now - 60));
        try {
            foreach ([$new, $ranOut] as $key) {
                $answers = AtOnce::together(...array_fill(0, 4, AtOnce::keptClaim($key, $now + 60, $now)));
                $told = (string) wp_json_encode($answers);
                self::assertSame([200, 200, 200, 200], array_column($answers, 'status'), $told);
                self::assertCount(1, array_filter(array_column($answers, 'data'), static fn(mixed $claimed): bool => $claimed === true), $told);
            }
        } finally {
            $claims->release(ClaimPrefix::Once, $new);
            $claims->release(ClaimPrefix::Once, $ranOut);
        }
    }

    public function testAClaimInsideATransactionIsRefused(): void
    {
        $claims = new OnceClaims(ShopDatabase::keptClaims(), new NativeClock());
        $what = 'inside|' . wp_generate_password(12, false);
        try {
            ShopDatabase::transactions()->run(static function () use ($claims, $what): void {
                if ($claims->claim($what, time() + 60)) {
                    throw new \RuntimeException('The work failed');
                }
            });
            self::fail('A claim inside a transaction would go with its rollback.');
        } catch (ContractBroken $e) {
            self::assertStringContainsString('A claim is kept whatever becomes of the work it guards', $e->getMessage());
        } catch (\RuntimeException) {
            self::fail('The claim was taken inside the transaction, and given back by its rollback.');
        }
    }

    /**
     * PLAN 1188: a claim that ran out was cleared only when a new claim of its kind was taken, so a kind no longer
     * claimed kept its rows in the options table for ever. Every day they go, of every kind, a bounded number at a
     * time, and nothing else in the options table with them.
     */
    public function testClaimsThatRanOutAreForgottenDailyOfEveryKindAndNothingElse(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $claims = ShopDatabase::keptClaims();
        $now = time();
        $tag = wp_generate_password(12, false);
        foreach (ClaimPrefix::cases() as $prefix) {
            self::assertTrue($claims->claim($prefix, "ran out|{$tag}", $now - 60, $now - 120, 'kept'));
        }
        self::assertTrue($claims->claim(ClaimPrefix::Once, "holds|{$tag}", $now + 3600, $now));
        // Not a claim, though its name starts as theirs do and its value reads as a moment long past.
        $unrelated = "_orillacart_once_unrelated_{$tag}";
        add_option($unrelated, '5', '', false);

        try {
            self::assertSame(1, $claims->forgetRunOut($now, 1), 'at most as many as asked');
            new ForgetRunOutClaims($claims, new MockClock(new \DateTimeImmutable("@{$now}")))->run();

            foreach (ClaimPrefix::cases() as $prefix) {
                self::assertNull($claims->value($prefix, "ran out|{$tag}"), "{$prefix->name}: what ran out is gone");
            }
            self::assertSame('', $claims->value(ClaimPrefix::Once, "holds|{$tag}"), 'a claim that holds stays');
            self::assertSame('5', $wpdb->get_var((string) $wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $unrelated)), 'another option stays');
        } finally {
            $claims->release(ClaimPrefix::Once, "holds|{$tag}");
            delete_option($unrelated);
            foreach (ClaimPrefix::cases() as $prefix) {
                $claims->release($prefix, "ran out|{$tag}");
            }
        }
    }
}
