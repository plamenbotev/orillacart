<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Infrastructure\WordPress\OnceClaims;
use OrillaCart\Shared\Domain\ContractBroken;
use PHPUnit\Framework\TestCase;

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
        $claims = new OnceClaims(ShopDatabase::keptClaims());
        $what = 'kept|' . wp_generate_password(12, false);
        self::assertTrue($claims->claim($what, time() + 60));
        try {
            ShopDatabase::transactions()->run(static fn(): never => throw new \RuntimeException('The work failed'));
        } catch (\RuntimeException) {
        }

        self::assertFalse($claims->claim($what, time() + 60), 'still claimed');
    }

    public function testAClaimInsideATransactionIsRefused(): void
    {
        $claims = new OnceClaims(ShopDatabase::keptClaims());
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
}
