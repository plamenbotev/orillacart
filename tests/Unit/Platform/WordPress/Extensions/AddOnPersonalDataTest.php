<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Customers\Infrastructure\TaggedPersonalDataSources;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnErasures;
use OrillaCart\Platform\WordPress\Extensions\AddOnHolders;
use OrillaCart\Platform\WordPress\Extensions\AddOnPersonalData;
use OrillaCart\Platform\WordPress\Extensions\AddOnPrivacyFailed;
use OrillaCart\Platform\WordPress\Extensions\TablesNotReady;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Extension\Registrant;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\HoldingAddOn;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;

/** PLAN 1303: what add-ons keep of a person is given out and erased with the shop's own, and never looks done when it is not. */
final class AddOnPersonalDataTest extends TestCase
{
    private TestShop $shop;
    private HoldingAddOn $addOn;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->addOn = new HoldingAddOn();
        $this->logger = new MemoryLogger();
    }

    public function testEachThingKeptIsInTheExportUnderItsGroup(): void
    {
        $items = $this->personalData($this->addOn)->export('ada@example.com', 1)['items'];

        self::assertSame(['Appointments', 'Appointments'], array_column($items, 'label'));
        self::assertCount(1, array_unique(array_column($items, 'group')));
        self::assertCount(2, array_unique(array_column($items, 'id')));
        self::assertSame([['name' => 'Date', 'value' => '22 December 2026'], ['name' => 'Note', 'value' => 'Window seat']], $items[0]['data'] ?? null);
        self::assertSame(['export ada@example.com guest '], $this->addOn->asked);
    }

    public function testThePersonAndEachOrderAreErasedInTheShopsTransaction(): void
    {
        $this->personalData($this->addOn)->erase('ada@example.com', 1);
        new AddOnErasures($this->holders($this->addOn), $this->shop->accounts)->erasedFromOrder(7, 'ada@work.example.com');

        self::assertSame(['person ada@example.com guest', 'order 7 ada@work.example.com'], $this->addOn->asked);
    }

    public function testAFailureEndsTheRequestSaysWhoseItIsAndIsLogged(): void
    {
        $this->addOn->fails = true;
        $data = $this->personalData(new HoldingAddOn('acme_other'), $this->addOn);
        foreach ([fn() => $data->export('ada@example.com', 1), fn() => $data->erase('ada@example.com', 1)] as $number => $ask) {
            try {
                $ask();
                self::fail('It looked done.');
            } catch (AddOnPrivacyFailed $e) {
                self::assertStringContainsString('"acme_bookings"', $e->getMessage());
                self::assertCount($number + 1, $this->logger->records);
            }
        }

        $this->addOn->fails = false;
        self::assertTrue($data->erase('ada@example.com', 1)['done'], 'asked for again, it is done');
    }

    /** An add-on whose tables wait is left out, and with it the one who would say what they hold. */
    public function testAnAddOnLeftOutForItsTablesHoldsTheRequestUp(): void
    {
        $waiting = new class implements Registrant {
            public function register(Registry $registry): void
            {
                $registry->tables(new Tables('bookings', 'acme.php', [1 => 'CREATE TABLE {a} (id INT)']));
            }
        };

        $this->expectExceptionMessageMatches('/"bookings" could not erase/');
        $this->personalData($waiting)->erase('ada@example.com', 1);
    }

    public function testASecondHolderOfTheSameIdIsAMistakeNotLeftOutInSilence(): void
    {
        $second = new HoldingAddOn();
        $this->personalData($this->addOn, $second)->export('ada@example.com', 1);

        self::assertSame([], $second->asked);
        self::assertStringContainsString('acme_bookings', print_r($this->logger->records[0]['context']['message'] ?? null, true));
    }

    private function holders(Registrant ...$addOns): AddOnHolders
    {
        $unread = static fn() => throw new \LogicException('Not read in this test.');
        $extensions = new WordPressExtensions([], $this->logger, ...[...array_fill(0, 13, $unread), static fn() => throw new TablesNotReady('step 1 failed'), array_values($addOns)]);

        return new AddOnHolders($extensions, $this->logger);
    }

    private function personalData(Registrant ...$addOns): PersonalData
    {
        $holders = $this->holders(...$addOns);

        return new PersonalData($this->shop->orderCustomers, $this->shop->customers, $this->shop->customerNotes, $this->shop->newsletter, $this->shop->accounts, $this->shop->catalog, new PersonalDataErasers([new AddOnErasures($holders, $this->shop->accounts)]), $this->shop->transactions, sources: new TaggedPersonalDataSources([new AddOnPersonalData($holders, $this->shop->orders)]));
    }
}
