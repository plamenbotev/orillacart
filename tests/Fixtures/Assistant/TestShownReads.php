<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Assistant;

use OrillaCart\Assistant\Infrastructure\Descriptions\ShownReads;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;

/**
 * What the descriptions read of a test shop, as the one asking may (ShownReads itself, on the shop's services).
 */
final class TestShownReads
{
    /** @param Authorization|null $as who asks; the shop's staff when left out */
    public static function of(TestShop $shop, ?Authorization $as = null): ShownReads
    {
        // The test shop has no imports: one read here is a test's mistake, and says so.
        $imports = new \ReflectionClass(ProductImports::class)->newLazyGhost(static function (): never {
            throw new \LogicException('The test shop has no product imports to describe.');
        });

        return new ShownReads($as ?? $shop->staff, $shop->orders, $shop->refunds, $shop->itemRefunds, $shop->returns, $shop->consignments, $shop->emails, $shop->giftCards, $imports);
    }
}
