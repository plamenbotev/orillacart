<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Customers\Application\Erasures;
use OrillaCart\Customers\Application\FinishErasure;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Jobs\Infrastructure\Privacy\ForgetErasedCustomers;
use OrillaCart\Platform\WordPress\Extensions\AddOnErasures;
use OrillaCart\Platform\WordPress\Extensions\AddOnHolders;
use OrillaCart\Platform\WordPress\Extensions\AddOnPrivacyFailed;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\ElsewhereAddOn;
use OrillaCart\Tests\Fixtures\Extension\HoldingAddOn;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;

/** PLAN 1441: an erasure is a job that is done once every add-on has forgotten the person, and the shop after them. */
final class ErasuresTest extends TestCase
{
    private TestJobs $jobs;
    private ElsewhereAddOn $elsewhere;
    private HoldingAddOn $here;
    private MemoryLogger $logger;
    private Erasures $erasures;

    protected function setUp(): void
    {
        $shop = new TestShop();
        $this->jobs = new TestJobs();
        $this->logger = new MemoryLogger();
        $this->elsewhere = new ElsewhereAddOn();
        $this->here = new HoldingAddOn();
        $addOns = new AddOnErasures(new AddOnHolders(LoneRegistry::with($this->logger, [$this->elsewhere, new ElsewhereAddOn('acme_other'), $this->here]), $this->logger), $shop->accounts);
        $data = new PersonalData($shop->orderCustomers, $shop->customers, $shop->customerNotes, $shop->newsletter, $shop->accounts, $shop->catalog, new PersonalDataErasers([$addOns, new ForgetErasedCustomers($this->jobs->queue->failed, $this->jobs->queue, $this->jobs)]), $shop->transactions);
        $this->erasures = new Erasures($data, $addOns, $this->jobs->jobs, $this->jobs->clock);
        $this->jobs->with(new FinishErasure($this->erasures));
    }

    public function testTheAddOnsForgetFirstAndTheJobIsTakenBackOnceTheShopHasToo(): void
    {
        $this->elsewhere->whenAsked = function (): void {
            self::assertSame(1, $this->jobs->jobs->pending(FinishErasure::TYPE), 'the job is there should this request end here');
            self::assertSame([], $this->here->asked, 'nothing of the shop\'s is erased yet');
        };

        self::assertTrue($this->erasures->erase('ada@example.com', 1)['done']);

        self::assertSame(['first ada@example.com guest', 'person ada@example.com guest'], $this->elsewhere->asked);
        self::assertSame(['person ada@example.com guest'], $this->here->asked);
        self::assertSame(0, $this->jobs->jobs->unfinished(FinishErasure::TYPE));
    }

    public function testOneThatDidNotForgetKeepsTheShopsPartAndTheJobFinishesItLater(): void
    {
        $this->elsewhere->fails = 'Callers';
        try {
            $this->erasures->erase('ada@example.com', 1);
            self::fail('It looked done.');
        } catch (AddOnPrivacyFailed $e) {
            self::assertStringContainsString('"Callers" could not erase', $e->getMessage());
        }
        self::assertSame([], $this->here->asked, 'the shop erased nothing');
        self::assertStringNotContainsString('ada@', print_r($this->logger->records, true));

        $this->work('+9 minutes');
        self::assertCount(1, $this->elsewhere->asked, 'not before the first try can have ended');
        $this->work('+2 minutes');
        self::assertCount(2, $this->elsewhere->asked);
        self::assertSame([], $this->here->asked, 'still not');

        $this->elsewhere->fails = null;
        $this->work('+1 day');
        self::assertSame(['person ada@example.com guest'], $this->here->asked);
        self::assertSame(0, $this->jobs->jobs->unfinished(FinishErasure::TYPE));
    }

    public function testOneThatNeverForgetsIsLeftForTheOwnerUntilThePersonIsErasedAfterAll(): void
    {
        $this->elsewhere->fails = 'Callers';
        try {
            $this->erasures->erase('ada@example.com', 1);
        } catch (AddOnPrivacyFailed) {
        }
        for ($day = 0; $day < 12; ++$day) {
            $this->work('+1 day');
        }
        $failed = $this->jobs->jobs->failed(FinishErasure::TYPE);
        self::assertCount(1, $failed);
        self::assertStringContainsString('"Callers"', $failed[0]->error);
        self::assertStringNotContainsString('ada', $failed[0]->error . $failed[0]->about);
        self::assertSame([], $this->here->asked);

        $this->elsewhere->fails = null;
        self::assertTrue($this->erasures->erase('Ada@example.com', 1)['done']);
        self::assertSame(0, $this->jobs->jobs->unfinished(FinishErasure::TYPE), 'what failed holds their email no longer');
    }

    private function work(string $later): void
    {
        $this->jobs->clock->modify($later);
        while ($this->jobs->runner->work([FinishErasure::queue()], 10, 'test')->count() > 0);
    }
}
