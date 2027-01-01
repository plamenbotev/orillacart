<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Newsletter;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Customers\Application\Dto\ChooseEmails;
use OrillaCart\Extension\SettingsHolder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Newsletter\Application\AddOnNewsletter;
use OrillaCart\Newsletter\Application\Dto\UpdateNewsletterSettings;
use OrillaCart\Newsletter\Application\SyncSubscriber;
use OrillaCart\Newsletter\Domain\Event\NewsletterChanged;
use OrillaCart\Newsletter\Domain\NewsletterRuleViolation;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Jobs\Handled;
use OrillaCart\Tests\Fixtures\Newsletter\ForgettingMailingList;
use OrillaCart\Tests\Fixtures\Newsletter\RecordingMailingList;
use PHPUnit\Framework\TestCase;

final class NewsletterTest extends TestCase
{
    private TestShop $shop;
    private RecordingMailingList $list;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->extensions->mailingLists[] = $this->list = new RecordingMailingList();
    }

    public function testTickingTheBoxAtCheckoutSignsUpWithItsWordsAndTheChosenListsHear(): void
    {
        $this->order('ada@example.com');
        self::assertSame(0, $this->shop->newsletter->settings()->subscribers, 'no newsletter offered, no sign-up');

        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'Send me the monthly letter.', ['test_list'], confirmNew: false));
        $this->order('ADA@example.com');
        $this->shop->jobs->runAll();

        $subscription = $this->shop->newsletter->subscription('ada@example.com');
        self::assertSame([true, 'checkout', 'Send me the monthly letter.'], [$subscription?->subscribed, $subscription?->source, $subscription?->consent]);
        self::assertSame(['+ada@example.com'], $this->list->heard);
        self::assertSame(['Ada', 'Lovelace', 'checkout'], [$this->list->members['ada@example.com']->firstName, $this->list->members['ada@example.com']->lastName, $this->list->members['ada@example.com']->source]);
    }

    public function testACustomerLeavesAndComesBackFromTheirAccountAgreeingAnew(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News and offers.', ['test_list'], confirmNew: false));
        $ada = $this->shop->accounts->add('ada@example.com');

        $customer = $this->shop->customers->chooseEmails($ada, new ChooseEmails(false, true));
        self::assertSame([false, true, 'account'], [$customer->cartReminders, $customer->newsletter?->subscribed, $customer->newsletter?->source]);
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'Monthly news.', ['test_list'], confirmNew: false));
        $this->shop->customers->chooseEmails($ada, new ChooseEmails(true, true));
        self::assertSame('News and offers.', $this->shop->newsletter->subscription('ada@example.com')?->consent, 'still subscribed: the first words stand');

        $this->shop->customers->chooseEmails($ada, new ChooseEmails(true, false));
        $customer = $this->shop->customers->chooseEmails($ada, new ChooseEmails(true, true));
        $this->shop->jobs->runAll();

        self::assertSame([true, 'Monthly news.'], [$customer->cartReminders, $customer->newsletter?->consent]);
        self::assertSame(['+ada@example.com', '-ada@example.com', '+ada@example.com'], $this->list->heard);
    }

    public function testAListTurnedOnGetsEveryoneSoFarAndOneThatIsDownIsAskedAgain(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', confirmNew: false));
        $this->order('ada@example.com');
        $this->order('grace@example.com');
        self::assertSame([], $this->list->heard, 'the list is not on yet');

        $this->list->down = true;
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->shop->jobs->runAll();
        self::assertSame([], $this->list->heard);

        $this->list->down = false;
        $this->shop->clock->modify('+1 hour');
        $this->shop->jobs->runAll();
        self::assertEqualsCanonicalizing(['+ada@example.com', '+grace@example.com'], $this->list->heard);
    }

    /** PLAN 1114: one who left while the list was off is taken off it when it is on again, as it may have them from before. */
    public function testAListTurnedOnAgainHearsOfThoseWhoLeftWhileItWasOff(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->order('grace@example.com');
        $this->shop->jobs->runAll();
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', [], confirmNew: false));
        $this->shop->newsletter->unsubscribe('ada@example.com');
        $this->shop->jobs->runAll();
        $this->list->heard = [];

        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->shop->jobs->runAll();

        self::assertEqualsCanonicalizing(['-ada@example.com', '+grace@example.com'], $this->list->heard);
    }

    /** PLAN 1115: a sign-up waiting to be confirmed keeps what was agreed to, where and when, however often the box is ticked. */
    public function testASignUpWaitingToBeConfirmedKeepsWhatWasAgreedTo(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News and offers.', ['test_list']));
        $ada = $this->shop->accounts->add('ada@example.com');
        $this->shop->customers->chooseEmails($ada, new ChooseEmails(false, true));
        $first = $this->shop->newsletter->subscription('ada@example.com');
        self::assertTrue($first?->pending);
        $this->shop->jobs->runAll();
        $asked = \count($this->shop->mail->emails);

        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'Monthly news.', ['test_list']));
        $this->shop->clock->modify('+1 day');
        $this->shop->customers->chooseEmails($ada, new ChooseEmails(true, true));
        $this->shop->jobs->runAll();

        $after = $this->shop->newsletter->subscription('ada@example.com');
        self::assertSame([true, 'News and offers.', 'account', $first->subscribedAt], [$after?->pending, $after?->consent, $after?->source, $after?->subscribedAt], 'saving the account form changes nothing of it');
        self::assertCount($asked, $this->shop->mail->emails, 'nor sends the link again');

        $this->shop->newsletter->subscribe('ada@example.com', 'Ada', 'Lovelace', SignUpSource::Checkout);
        $this->shop->jobs->runAll();
        $again = $this->shop->newsletter->subscription('ada@example.com');
        self::assertSame(['News and offers.', 'account'], [$again?->consent, $again?->source], 'a sign-up elsewhere keeps the first words too');
        self::assertCount($asked + 1, $this->shop->mail->emails, 'and sends the link again, in case the first was lost');
    }

    public function testOnlyAListAnAddOnBringsIsChosen(): void
    {
        $this->expectException(NewsletterRuleViolation::class);
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['mailchimp'], confirmNew: false));
    }

    public function testThePrivacyToolsExportTheSignUpAndEraseItEverywhere(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');

        $export = $this->shop->personalData->export('ada@example.com', 1);
        $newsletter = array_values(array_filter($export['items'], static fn(array $item): bool => $item['id'] === 'orillacart-newsletter'));
        self::assertSame('News.', array_column($newsletter[0]['data'] ?? [], 'value', 'name')['Agreed to'] ?? null);

        self::assertTrue($this->shop->personalData->erase('ada@example.com', 1)['removed']);
        $this->shop->jobs->runAll();
        self::assertNull($this->shop->newsletter->subscription('ada@example.com'));
        self::assertSame([], $this->list->members, 'the list took them off');
    }

    public function testErasingDeletesThePersonAtEveryListTheShopKnows(): void
    {
        $forgetting = new ForgettingMailingList();
        $this->shop->extensions->mailingLists[] = $forgetting;
        $this->shop->extensions->mailingLists[] = $never = new RecordingMailingList('never_chosen');
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', [$forgetting->id()]));
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();

        $this->shop->personalData->erase('ada@example.com', 1);
        $this->shop->jobs->runAll();

        self::assertSame(['ada@example.com'], $forgetting->forgotten, 'a list the sign-ups no longer go to deletes them too');
        self::assertSame([], $this->list->members, 'one that cannot delete takes them off');
        self::assertSame([], $never->heard, 'one the owner never turned on is given no address');
    }

    /**
     * PLAN 1565: the erasure and the new sign-up were two jobs, and the erasure, tried again after the list was down,
     * took off the one who had signed up since.
     */
    public function testOneErasedWhoSignsUpAgainBeforeTheListHeardStaysOnIt(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();
        $this->list->down = true;
        $this->shop->personalData->erase('ada@example.com', 1);
        $this->shop->jobs->runAll();
        self::assertSame(1, $this->shop->jobs->jobs->waiting(SyncSubscriber::TYPE)->retrying, 'the list is down');

        $this->list->down = false;
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();
        $this->shop->clock->modify('+1 day');
        $this->shop->jobs->runAll();

        self::assertSame(0, $this->shop->jobs->jobs->pending(SyncSubscriber::TYPE));
        self::assertSame(['ada@example.com'], array_keys($this->list->members));
    }

    /** The owner turned on a list, not an id: another add-on's that takes the id gets nobody until it is turned on itself. */
    public function testAListThatComesUnderAnothersIdGetsNobody(): void
    {
        $chosen = new UpdateNewsletterSettings(true, 'News.', ['crm'], confirmNew: false);
        $this->shop->extensions->mailingLists = [$first = self::held('acme:first')];
        $this->shop->newsletter->updateSettings($chosen);
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();
        self::assertSame(['+ada@example.com'], $first->heard);

        $this->shop->extensions->mailingLists = [$second = self::held('acme:second')];
        self::assertSame([false], array_column($this->shop->newsletter->settings()->lists, 'on'));
        $this->order('bob@example.com');
        $this->shop->personalData->erase('ada@example.com', 1);
        $this->shop->jobs->runAll();
        self::assertSame([], $second->heard);

        $this->shop->newsletter->updateSettings($chosen);
        $this->shop->jobs->runAll();
        self::assertSame(['+bob@example.com'], $second->heard, 'turned on itself, it hears of everyone');

        $this->shop->newsletter->forgetListsOf('acme:second');
        $this->shop->newsletter->unsubscribe('bob@example.com');
        $this->shop->jobs->runAll();
        self::assertSame(['+bob@example.com'], $second->heard, 'what brought it is gone');
        self::assertTrue($this->shop->newsletter->settings()->offered);
    }

    private static function held(string $holder): RecordingMailingList
    {
        return new class ($holder) extends RecordingMailingList implements SettingsHolder {
            public function __construct(private readonly string $holder)
            {
                parent::__construct('crm');
            }

            public function settingsHolder(): string
            {
                return $this->holder;
            }
        };
    }

    public function testOneWhoLeftAtTheListIsOffTheShopsNewsletterAndNoListSignsThemUpAgain(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();

        $this->shop->newsletter->unsubscribedAtList('ada@example.com');
        $other = new RecordingMailingList('other_list');
        $this->shop->extensions->mailingLists[] = $other;
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list', 'other_list'], confirmNew: false));
        $this->shop->jobs->runAll();

        self::assertFalse($this->shop->newsletter->isSubscribed('ada@example.com'));
        self::assertSame([], $other->members);
    }

    public function testASignUpFollowsAChangedEmail(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();

        $this->shop->newsletter->changeEmail('ada@example.com', 'Ada@New.example');
        $this->shop->jobs->runAll();

        self::assertFalse($this->shop->newsletter->isSubscribed('ada@example.com'));
        self::assertTrue($this->shop->newsletter->isPending('ada@new.example'), 'nobody proved the new address is theirs');
        self::assertSame([], array_keys($this->list->members), 'the old address left the list; the new one is not on it yet');
        $asked = array_values(array_filter($this->shop->mail->emails, static fn($email): bool => $email->kind === 'newsletter_confirm'));
        self::assertSame(['ada@new.example'], array_map(static fn($email): string => $email->to, $asked), 'its owner is asked, though the shop does not confirm new sign-ups');

        self::assertTrue($this->shop->newsletter->confirm('ada@new.example'));
        $this->shop->jobs->runAll();
        self::assertSame(['ada@new.example'], array_keys($this->list->members), 'on the list once confirmed');
    }

    public function testAChangedEmailIsAskedToConfirmAlsoWhenTheShopNoLongerOffersTheNewsletter(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(false, 'News.', ['test_list'], confirmNew: false));
        self::assertTrue($this->shop->newsletter->isSubscribed('ada@example.com'), 'those on it stay on it');

        $this->shop->newsletter->changeEmail('ada@example.com', 'ada@new.example');
        $this->shop->jobs->runAll();

        $asked = array_values(array_filter($this->shop->mail->emails, static fn($email): bool => $email->kind === 'newsletter_confirm'));
        self::assertSame(['ada@new.example'], array_map(static fn($email): string => $email->to, $asked), 'or the sign-up would wait for good');
        self::assertTrue($this->shop->newsletter->confirm('ada@new.example'));
        $this->shop->jobs->runAll();
        self::assertSame(['ada@new.example'], array_keys($this->list->members));
    }

    public function testANewSignUpWaitsForItsOwnerToConfirmItFromTheEmailBeforeAnyListHears(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list']));
        self::assertTrue($this->shop->newsletter->settings()->confirmNew, 'on unless the shop turns it off');
        $this->shop->languages->locale = 'de_DE';
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();

        self::assertFalse($this->shop->newsletter->isSubscribed('ada@example.com'));
        self::assertTrue($this->shop->newsletter->isPending('ada@example.com'));
        self::assertSame(0, $this->shop->newsletter->settings()->subscribers);
        self::assertSame([], $this->list->heard, 'no list hears of an address nobody proved is theirs');
        $asked = array_values(array_filter($this->shop->mail->emails, static fn($email): bool => $email->kind === 'newsletter_confirm'));
        self::assertSame(['ada@example.com'], array_map(static fn($email): string => $email->to, $asked), 'asked to confirm');
        self::assertStringContainsString('orillacart_confirm_newsletter=ada%40example.com', $asked[0]->html);
        self::assertContains('de_DE', $this->shop->languages->switched, 'in the language they signed up in');
        self::assertTrue($this->shop->newsletter->subscription('ada@example.com')?->pending);

        self::assertTrue($this->shop->newsletter->confirm('ADA@example.com'));
        self::assertFalse($this->shop->newsletter->confirm('ada@example.com'), 'once');
        $this->shop->jobs->runAll();

        self::assertTrue($this->shop->newsletter->isSubscribed('ada@example.com'));
        self::assertSame(['+ada@example.com'], $this->list->heard);
        self::assertNotNull($this->shop->newsletter->subscription('ada@example.com')?->confirmedAt);
    }

    public function testAnUnsubscribedSignUpIsNotConfirmedByAnOldLink(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list']));
        $this->order('ada@example.com');
        $this->shop->newsletter->unsubscribe('ada@example.com');

        self::assertFalse($this->shop->newsletter->confirm('ada@example.com'));
        self::assertFalse($this->shop->newsletter->isSubscribed('ada@example.com'));
    }

    public function testAnEmailChangedToOneAlreadySignedUpLeavesTheOldAddressOff(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->order('ada@new.example');
        $this->shop->jobs->runAll();

        $this->shop->newsletter->changeEmail('ada@example.com', 'ada@new.example');
        $this->shop->jobs->runAll();

        self::assertFalse($this->shop->newsletter->isSubscribed('ada@example.com'), 'not left subscribed at the address given up');
        self::assertNull($this->shop->newsletter->subscription('ada@example.com'));
        self::assertTrue($this->shop->newsletter->isSubscribed('ada@new.example'));
        self::assertSame(['ada@new.example'], array_keys($this->list->members));
    }

    public function testAnEmailChangedToOneThatLeftLeavesItsUnsubscribeStanding(): void
    {
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list'], confirmNew: false));
        $this->order('ada@new.example');
        $this->shop->newsletter->unsubscribe('ada@new.example');
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();

        $this->shop->newsletter->changeEmail('ada@example.com', 'ada@new.example');
        $this->shop->jobs->runAll();

        self::assertNull($this->shop->newsletter->subscription('ada@example.com'));
        self::assertFalse($this->shop->newsletter->isSubscribed('ada@new.example'), 'the new address\'s owner left, and that stands');
        self::assertNotNull($this->shop->newsletter->subscription('ada@new.example')?->unsubscribedAt);
        self::assertSame([], array_keys($this->list->members));
        self::assertSame([], array_filter($this->shop->mail->emails, static fn($email): bool => $email->kind === 'newsletter_confirm'), 'nor are they asked again');
    }

    private function order(string $email): void
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        $this->shop->placement->placeOrder($owner, new PlaceOrder($email, new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer', newsletter: true));
    }

    public function testAddOnsHearWhoIsOnTheNewsletterAndAskWhoStillIs(): void
    {
        $heard = [];
        $this->shop->events->addListener(NewsletterChanged::class, static function (NewsletterChanged $event) use (&$heard): void {
            $heard[] = $event->hookArguments();
        });
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', [], confirmNew: true));
        $newsletter = new AddOnNewsletter($this->shop->newsletter, $this->shop->subscribers);
        $this->shop->newsletter->subscribe('Ada@example.com', 'Ada', 'Lovelace', SignUpSource::Checkout, 7);

        self::assertSame([false, [], []], [$newsletter->isSubscribed('ada@example.com'), $newsletter->subscribers(), $heard], 'waiting to confirm: not to be written to');

        $this->shop->newsletter->confirm('ada@example.com');
        self::assertTrue($newsletter->isSubscribed('ADA@example.com'));
        $ada = $newsletter->subscribers()[0];
        self::assertSame(['ada@example.com', 'Ada', 'Lovelace', 7, true], [$ada->email, $ada->firstName, $ada->lastName, $ada->customerId, $ada->subscribed]);
        self::assertSame([], $newsletter->subscribers($ada->id), 'none after the last');

        $this->shop->newsletter->unsubscribe('ada@example.com');
        self::assertSame([false, false], [$newsletter->isSubscribed('ada@example.com'), $newsletter->find($ada->id)?->subscribed]);
        self::assertSame([[$ada->id, true], [$ada->id, false]], $heard, 'by the id, never the email');

        $this->shop->newsletter->erase('ada@example.com');
        self::assertNull($newsletter->find($ada->id));
        $this->expectException(\InvalidArgumentException::class);
        $newsletter->subscribers(limit: 501);
    }

    public function testAddOnsHearThatAChangedAddressIsOffTheNewsletterUntilItIsConfirmed(): void
    {
        $heard = [];
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', [], confirmNew: false));
        $this->shop->newsletter->subscribe('ada@example.com', 'Ada', '', SignUpSource::Account);
        $this->shop->newsletter->subscribe('bob@example.com', 'Bob', '', SignUpSource::Account);
        $id = fn(string $email): ?int => $this->shop->subscribers->findByEmail($email)?->id();
        [$ada, $bob] = [$id('ada@example.com'), $id('bob@example.com')];
        $this->shop->events->addListener(NewsletterChanged::class, static function (NewsletterChanged $event) use (&$heard): void {
            $heard[] = $event->hookArguments();
        });

        $this->shop->newsletter->changeEmail('ada@example.com', 'ada@new.example.com');
        self::assertSame($ada, $id('ada@new.example.com'), 'the same sign-up');
        $this->shop->newsletter->changeEmail('bob@example.com', 'ada@new.example.com');

        self::assertSame([[$ada, false], [$bob, false]], $heard, 'one waits to be confirmed, the other went: the address had a sign-up');
    }

    public function testEachListIsReportedAsItIsToldAndOneThatIsDownWaitsAlone(): void
    {
        $other = new RecordingMailingList('other_list');
        $this->shop->extensions->mailingLists[] = $other;
        $this->shop->newsletter->updateSettings(new UpdateNewsletterSettings(true, 'News.', ['test_list', 'other_list'], confirmNew: false));
        $this->order('ada@example.com');
        $this->shop->jobs->runAll();
        [$heard, $otherHeard] = [\count($this->list->heard), \count($other->heard)];
        $other->down = true;
        $job = static fn(string $id, string $list): QueuedJob => new QueuedJob($id, 'mail', SyncSubscriber::TYPE, null, ['email' => 'ada@example.com', 'list' => $list], 1, 1);

        $outcomes = Handled::by($this->shop->jobs->get(SyncSubscriber::TYPE), $job('first', 'test_list'), $job('second', 'other_list'), $job('third', 'gone_list'));

        self::assertSame(['first' => 'done', 'second' => 'retry', 'third' => 'done'], array_map(static fn(JobOutcome $outcome): string => $outcome->kind, $outcomes), 'the first list was settled before the second was asked; a list gone is left alone');
        self::assertSame([['+ada@example.com'], []], [\array_slice($this->list->heard, $heard), \array_slice($other->heard, $otherHeard)]);
    }
}
