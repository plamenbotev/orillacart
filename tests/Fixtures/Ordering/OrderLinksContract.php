<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the links to an order does, the site's and the tests' alike (PLAN 1160): a receipt's link
 * carries a signed key that names its order; a download's carries its token, read back whole; and an order whose way
 * back expired is looked for on the page that lists a customer's orders.
 */
abstract class OrderLinksContract extends TestCase
{
    abstract protected function links(): OrderLinks;

    public function testAReceiptsLinkCarriesAKeyThatNamesItsOrder(): void
    {
        $links = $this->links();
        $url = $links->receiptUrl(4711);

        ReadLink::assertWhole($url);
        $key = ReadLink::query($url)['orillacart_order'] ?? null;
        self::assertIsString($key);
        self::assertMatchesRegularExpression('/^4711-\d{1,6}-[a-f0-9]{32}$/', $key, 'the order, the day and the signature');
        self::assertStringStartsWith('4712-', ReadLink::value($links->receiptUrl(4712), 'orillacart_order') ?? '');
    }

    public function testADownloadsLinkCarriesItsTokenWhole(): void
    {
        ReadLink::assertCarries($this->links()->downloadUrl(ReadLink::AWKWARD), 'orillacart_download', ReadLink::AWKWARD);
    }

    public function testAnExpiredWayBackIsLookedForOnThePageOfTheCustomersOrders(): void
    {
        $links = $this->links();
        $orders = $links->ordersUrl();
        $lookup = $links->lookupUrl();

        ReadLink::assertWhole($orders);
        ReadLink::assertCarries($lookup, 'orillacart_find', 'expired');
        self::assertSame(ReadLink::page($orders), ReadLink::page($lookup), 'the same page');
        self::assertSame(ReadLink::query($orders) + ['orillacart_find' => 'expired'], ReadLink::query($lookup), 'with no key in the orders link');
    }
}
