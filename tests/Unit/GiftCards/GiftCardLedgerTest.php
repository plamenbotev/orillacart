<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\GiftCards;

use OrillaCart\GiftCards\Application\Dto\IssueGiftCard;
use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardCode;
use OrillaCart\GiftCards\Domain\GiftCardEntry;
use OrillaCart\GiftCards\Domain\GiftCardRecipient;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** A new card's ledger opens with its whole value, however it was made (PLAN 1209): the lines add up to the balance. */
final class GiftCardLedgerTest extends TestCase
{
    public function testACardTheShopMakesOpensItsLedgerWithItsValue(): void
    {
        $shop = new TestShop();
        $issued = $shop->giftCards->issue(new IssueGiftCard('30', recipientName: 'Ada', recipientEmail: 'ada@example.com'), 7);

        $id = $issued->card->id;
        self::assertNotNull($id);
        $entries = $shop->giftCardRecords->entries($id);
        self::assertCount(1, $entries);
        self::assertTrue($entries[0]->amount()->equals(Money::of('30')));
        self::assertSame('Made by the shop', $entries[0]->note());
        self::assertTrue($entries[0]->amount()->equals(Money::of($issued->card->balance)));
    }

    public function testTheOpeningLineIsTheCardsWholeValue(): void
    {
        $shop = new TestShop();
        $card = GiftCard::issue(GiftCardCode::generate(), Money::of('12.50'), 'EUR', $shop->clock->now(), null, new GiftCardRecipient('Ada', 'ada@example.com'));
        $shop->transactions->run(static function () use ($shop, $card): void {
            $shop->giftCardRecords->save($card);
        });

        $line = GiftCardEntry::opening($card, 'Refund of order #4', $shop->clock->now(), 4, 2);

        self::assertSame($card->id(), $line->cardId());
        self::assertTrue($line->amount()->equals(Money::of('12.50')));
        self::assertTrue($line->amount()->equals($card->balance()));
        self::assertSame(4, $line->orderId());
    }
}
