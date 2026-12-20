<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\GiftCards;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardCode;
use OrillaCart\GiftCards\Domain\GiftCardEntry;
use OrillaCart\GiftCards\Domain\GiftCardRecipient;
use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of gift cards does, MySQL's and the tests' alike (PLAN 1160): a card found by its id and by its
 * code however it is typed, one card a code and one store credit a customer, the admin's list newest first and its
 * search, the cards of an order and of a recipient, the entries oldest first, and the locked reads and writes that
 * need a transaction. The real side shares its tables with the site's: the run's recipients and notes hold its own
 * tag, its customers' ids are far above any user's, and what it lists is narrowed to the cards it made.
 */
abstract class GiftCardRepositoryContract extends TestCase
{
    /** The first of the tests' orders: the fakes need none to be there. */
    private const int ORDER = 990_116_021;

    private string $tag = '';
    private int $customer = 0;
    /** @var list<int> the cards the run made */
    private array $made = [];

    abstract protected function cards(): GiftCardRepository;

    /**
     * Runs the work as the shop does: in a transaction.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what the side holds in memory is read again from where it keeps it. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->tag = 'zzgc' . bin2hex(random_bytes(3));
        $this->customer = random_int(1_500_000_000, 2_000_000_000);
    }

    /** The test's n-th order, which its rows name: the real side makes a real one. */
    protected function order(int $which = 0): int
    {
        return self::ORDER + $which;
    }

    /** What the run's recipients' addresses and entries' notes hold, for the real side to take away what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    /** The run's customer, whose store credit it makes. */
    protected function customer(): int
    {
        return $this->customer;
    }

    public function testWhatIsNotThereIsNullOrNone(): void
    {
        $cards = $this->cards();

        self::assertNull($cards->find(2_000_000_000));
        self::assertNull($cards->withCode(GiftCardCode::generate()));
        self::assertNull($cards->storeCreditOf($this->customer));
        self::assertSame([], $cards->boughtWith($this->order()));
        self::assertSame([], $cards->toRecipient("nobody-{$this->tag}@example.com"));
        self::assertSame([], $cards->entries(2_000_000_000));
        self::assertSame([], $cards->entriesOfOrder($this->order()));
    }

    public function testACardIsFoundByItsCodeHoweverItIsTyped(): void
    {
        $cards = $this->cards();
        $code = GiftCardCode::generate();
        $card = $this->saved($this->card($code, 'Ana', '25'));
        $this->forget();

        $typed = GiftCardCode::typed(strtolower(implode('-', str_split($this->codeOf($code), 4))));
        self::assertNotNull($typed);
        self::assertSame($card->id(), $cards->withCode($typed)?->id(), 'in lower case and in groups');
        self::assertSame(['25.0000', 'EUR', "ana-{$this->tag}@example.com"], [$cards->find($card->id())?->balance()->toFixed(), $cards->find($card->id())?->currency(), $cards->find($card->id())?->recipientEmail()]);
        self::assertSame($card->id(), $this->inTransaction(static fn(): ?int => $cards->withCode($code, true)?->id()), 'locked, in a transaction');
    }

    public function testACodeIsOneCards(): void
    {
        $code = GiftCardCode::generate();
        $this->saved($this->card($code, 'Ana', '10'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved($this->card($code, 'Ben', '20'));
    }

    public function testACustomersStoreCreditIsMadeOnce(): void
    {
        $cards = $this->cards();
        $now = new \DateTimeImmutable('2026-12-20 10:00:00 UTC');

        $first = $this->inTransaction(fn(): GiftCard => $cards->storeCreditFor($this->customer, 'EUR', $now));
        $this->made[] = $first->id();
        $this->forget();
        $again = $this->inTransaction(fn(): GiftCard => $cards->storeCreditFor($this->customer, 'USD', $now));

        self::assertSame($first->id(), $again->id(), 'the one the customer has');
        self::assertSame(['EUR', '0.0000'], [$again->currency(), $again->balance()->toFixed()], 'as it was made: empty, in its currency');
        self::assertSame($first->id(), $cards->storeCreditOf($this->customer)?->id());
        self::assertSame([], $this->own($cards->page('', 1, 10_000)['cards']), 'a store credit is no gift card of the list');
    }

    public function testTheListIsNewestFirstAndSearchedByRecipientOrCodeEnd(): void
    {
        $cards = $this->cards();
        $code = GiftCardCode::generate();
        $ana = $this->saved($this->card(GiftCardCode::generate(), 'Ana', '10'));
        $ben = $this->saved($this->card($code, 'Ben', '20'));
        $cara = $this->saved($this->card(GiftCardCode::generate(), 'Cara', '30'));

        self::assertSame([$cara->id(), $ben->id(), $ana->id()], $this->own($cards->page($this->tag, 1, 10_000)['cards']), 'newest first');
        self::assertSame(3, $cards->page($this->tag, 1, 10_000)['total']);
        self::assertSame([$ben->id()], $this->own($cards->page($this->tag, 2, 1)['cards']), 'a page');
        self::assertSame([$ben->id()], $this->own($cards->page("BEN-{$this->tag}", 1, 10_000)['cards']), 'by a part of the address, letter case aside');
        self::assertSame([$cara->id()], $this->own($cards->page("Cara {$this->tag}", 1, 10_000)['cards']), 'by the name');
        self::assertSame([$ben->id()], $this->own($cards->page('xx-' . strtolower(substr($this->codeOf($code), -4)), 1, 10_000)['cards']), 'by the code\'s end, however it is typed');
        self::assertSame([], $this->own($cards->page($this->tag . '%', 1, 10_000)['cards']), 'a wildcard is a character searched for');
    }

    public function testAnOrdersCardsAndARecipientsCards(): void
    {
        $cards = $this->cards();
        $first = $this->saved($this->card(GiftCardCode::generate(), 'Ana', '10', $this->order()));
        $this->saved($this->card(GiftCardCode::generate(), 'Ben', '10', $this->order(1)));
        $second = $this->saved($this->card(GiftCardCode::generate(), 'Ana', '20', $this->order()));
        $this->forget();

        self::assertSame([$first->id(), $second->id()], self::ids($cards->boughtWith($this->order())), 'by id');
        self::assertSame([$first->id(), $second->id()], self::sorted(self::ids($cards->toRecipient("  ANA-{$this->tag}@Example.com "))), 'the address in any case, spaces aside');
    }

    public function testEntriesComeOldestFirst(): void
    {
        $cards = $this->cards();
        $card = $this->saved($this->card(GiftCardCode::generate(), 'Ana', '50'));
        $other = $this->saved($this->card(GiftCardCode::generate(), 'Ben', '50'));
        $at = new \DateTimeImmutable('2026-12-20 10:00:00 UTC');
        $spent = $this->entry($card, '-10', $at, $this->order());
        $this->entry($other, '-5', $at, $this->order(1));
        $back = $this->entry($card, '4', $at->modify('-1 day'), $this->order());
        $given = $this->entry($card, '6', $at);
        $this->forget();

        self::assertSame([$spent->id(), $back->id(), $given->id()], self::entryIds($cards->entries($card->id())), 'as they were added');
        self::assertSame([$spent->id(), $back->id()], self::entryIds($cards->entriesOfOrder($this->order())));
        self::assertSame(['-10.0000', "spent {$this->tag}", $this->order()], [$cards->entries($card->id())[0]->amount()->toFixed(), $cards->entries($card->id())[0]->note(), $cards->entries($card->id())[0]->orderId()]);
    }

    public function testALockedReadAndAWriteNeedATransaction(): void
    {
        $cards = $this->cards();
        $card = $this->saved($this->card(GiftCardCode::generate(), 'Ana', '10'));
        $refused = 0;
        foreach ([
            static fn() => $cards->find($card->id(), true),
            fn() => $cards->storeCreditOf($this->customer, true),
            fn() => $cards->save($this->card(GiftCardCode::generate(), 'Ben', '10')),
            fn() => $cards->add(new GiftCardEntry($card->id(), Money::of('1'), "refused {$this->tag}", new \DateTimeImmutable())),
        ] as $work) {
            try {
                $work();
            } catch (\Throwable) {
                ++$refused;
            }
            $this->forget();
        }

        self::assertSame(4, $refused, 'locked reads and writes outside a transaction are refused');
        self::assertSame([$card->id()], $this->own($cards->page($this->tag, 1, 10_000)['cards']), 'the refused save kept nothing');
        self::assertSame([], $cards->entries($card->id()), 'nor the refused entry');
    }

    public function testAnEntryForACardThatIsNotThereIsRefused(): void
    {
        // PLAN 1189: the entry names its card, and the database holds it to one that is there.
        $cards = $this->cards();
        $missing = 2_000_000_000 + random_int(0, 100_000_000);

        $refused = false;
        try {
            $this->inTransaction(fn() => $cards->add(new GiftCardEntry($missing, Money::of('5'), "orphan {$this->tag}", new \DateTimeImmutable())));
        } catch (\Throwable) {
            $refused = true;
        }
        $this->forget();

        self::assertTrue($refused, 'an entry for a missing card is refused');
        self::assertSame([], $cards->entries($missing), 'and nothing of it kept');
    }

    private function card(GiftCardCode $code, string $name, string $amount, ?int $order = null): GiftCard
    {
        return GiftCard::issue($code, Money::of($amount), 'EUR', new \DateTimeImmutable('2026-12-20 10:00:00 UTC'), for: new GiftCardRecipient("{$name} {$this->tag}", strtolower($name) . "-{$this->tag}@example.com", '', $order));
    }

    private function saved(GiftCard $card): GiftCard
    {
        $cards = $this->cards();
        $this->inTransaction(static fn() => $cards->save($card));
        $this->made[] = $card->id();

        return $card;
    }

    private function entry(GiftCard $card, string $amount, \DateTimeImmutable $at, ?int $order = null): GiftCardEntry
    {
        $cards = $this->cards();
        $entry = new GiftCardEntry($card->id(), Money::of($amount), ($amount[0] === '-' ? 'spent ' : 'given ') . $this->tag, $at, $order);
        $this->inTransaction(static fn() => $cards->add($entry));

        return $entry;
    }

    /** The code the shop handed out, as the customer reads it. */
    private function codeOf(GiftCardCode $code): string
    {
        $text = new \ReflectionProperty(GiftCardCode::class, 'code')->getValue($code);
        self::assertIsString($text);

        return $text;
    }

    /**
     * @param list<GiftCard> $cards
     *
     * @return list<int> the run's own, in the order given
     */
    private function own(array $cards): array
    {
        return array_values(array_filter(self::ids($cards), fn(int $id): bool => \in_array($id, $this->made, true)));
    }

    /**
     * @param list<GiftCard> $cards
     *
     * @return list<int>
     */
    private static function ids(array $cards): array
    {
        return array_map(static fn(GiftCard $card): int => $card->id(), $cards);
    }

    /**
     * @param list<GiftCardEntry> $entries
     *
     * @return list<int>
     */
    private static function entryIds(array $entries): array
    {
        return array_map(static fn(GiftCardEntry $entry): int => $entry->id(), $entries);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
