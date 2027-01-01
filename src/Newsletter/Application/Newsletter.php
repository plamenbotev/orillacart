<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Application;

use OrillaCart\Extension\Marketing\MailingList;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Newsletter\Application\Dto\MailingListView;
use OrillaCart\Newsletter\Application\Dto\NewsletterSettingsView;
use OrillaCart\Newsletter\Application\Dto\SubscriptionView;
use OrillaCart\Newsletter\Application\Dto\UpdateNewsletterSettings;
use OrillaCart\Newsletter\Domain\Event\NewsletterChanged;
use OrillaCart\Newsletter\Domain\NewsletterRuleViolation;
use OrillaCart\Newsletter\Domain\NewsletterSettings;
use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Newsletter\Domain\SignUp;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Shared\Extension\HeldSettings;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The shop's newsletter: who signed up, with the words they agreed to, when and where. The shop keeps them all;
 * the mailing lists the shop manager turned on (add-ons') hear of each sign-up and each unsubscribe, through a
 * job (SyncSubscriber), so a newsletter service that is slow or down never holds up an order.
 */
final readonly class Newsletter
{
    /** The job that emails the link confirming a sign-up (SendNewsletterConfirmation). */
    public const string CONFIRM_JOB = 'mail.newsletter_confirm';

    /** How many sign-ups a job lot sends a newly turned-on list. */
    private const int BATCH = 500;

    public function __construct(
        private SubscriberRepository $subscribers,
        private NewsletterSettingsRepository $settings,
        private InstalledExtensions $extensions,
        private Jobs $jobs,
        private ClockInterface $clock,
        private Languages $languages,
        private Transactions $transactions,
        private EventDispatcherInterface $events,
    ) {}

    public function settings(): NewsletterSettingsView
    {
        $settings = $this->settings->load();

        return new NewsletterSettingsView(
            $settings->offered,
            $settings->consent,
            array_map(static fn(MailingList $list): MailingListView => new MailingListView($list->id(), $list->name(), ($settings->lists[$list->id()] ?? null) === HeldSettings::holder($list)), $this->extensions->mailingLists()),
            $this->subscribers->countSubscribed(),
            $settings->confirmNew,
        );
    }

    /**
     * A list turned on gets everyone subscribed so far, and is told of everyone who left.
     *
     * @throws NewsletterRuleViolation for a list no add-on brings, or words too long
     */
    public function updateSettings(UpdateNewsletterSettings $command): NewsletterSettingsView
    {
        return $this->transactions->run(function () use ($command): NewsletterSettingsView {
            $known = [];
            foreach ($this->extensions->mailingLists() as $list) {
                $known[$list->id()] = HeldSettings::holder($list);
            }
            $unknown = array_diff($command->lists, array_keys($known));
            if ($unknown !== []) {
                throw new NewsletterRuleViolation('No add-on brings the mailing list %s.', 'orillacart_unknown_mailing_list', values: [implode(', ', $unknown)]);
            }
            $before = $this->settings->load();
            $lists = array_intersect_key($known, array_flip($command->lists));
            $left = array_diff_assoc($before->lists, $lists) + $before->left;
            $this->settings->save(new NewsletterSettings($command->offered, trim($command->consent), $lists, $command->confirmNew, array_diff_assoc($left, $lists)));
            foreach (array_keys(array_diff_assoc($lists, $before->lists)) as $list) {
                $this->sendEveryone($list);
            }

            return $this->settings();
        });
    }

    /** The lists of a holder (HeldSettings::holder) are chosen no more, nor told of anybody: what brought them is gone. */
    public function forgetListsOf(string $holder): void
    {
        $this->transactions->run(function () use ($holder): void {
            $before = $this->settings->load();
            $others = static fn(string $of): bool => $of !== $holder;
            $this->settings->save(new NewsletterSettings($before->offered, $before->consent, array_filter($before->lists, $others), $before->confirmNew, array_filter($before->left, $others)));
        });
    }

    /** The words of the box to tick, when the shop offers the newsletter; null when it does not. */
    public function offer(): ?string
    {
        $settings = $this->settings->load();

        return $settings->offered ? $settings->consent : null;
    }

    public function isSubscribed(string $email): bool
    {
        return $this->subscribers->isSubscribed($email);
    }

    public function subscription(string $email): ?SubscriptionView
    {
        $subscriber = $this->subscribers->findByEmail($email);

        return $subscriber === null ? null : SubscriptionView::of($subscriber);
    }

    /**
     * Someone ticked the box: they are subscribed, with the words the box had, and the lists hear of it. Signing
     * up again while subscribed changes nothing; while waiting to confirm, it keeps what they first agreed to and
     * sends the link again. When the shop confirms new sign-ups by email (the default, as the
     * GDPR expects one to prove it), they are asked to, and only once they followed the link are they on the
     * newsletter and do the lists hear of them: nobody signs up an address that is not theirs.
     *
     * @throws NewsletterRuleViolation when the shop does not offer the newsletter
     */
    public function subscribe(string $email, string $firstName, string $lastName, SignUpSource $source, ?int $customerId = null): void
    {
        $this->transactions->run(function () use ($email, $firstName, $lastName, $source, $customerId): void {
            $consent = $this->offer() ?? throw new NewsletterRuleViolation('The shop has no newsletter to sign up for.', 'orillacart_no_newsletter');
            $confirm = $this->settings->load()->confirmNew;
            $signUp = new SignUp($firstName, $lastName, $consent, $source, $this->clock->now(), $customerId, $confirm);
            $subscriber = $this->subscribers->findByEmail($email);
            $waiting = $subscriber?->isPending() ?? false;
            if ($subscriber === null) {
                $subscriber = new Subscriber($email, $signUp);
            } elseif (!$subscriber->subscribe($signUp) && !$waiting) {
                return;
            }
            // One still waiting keeps what they agreed to, and is sent the link again (once, however often asked
            // while it waits to go): they may have lost the first.
            $this->subscribers->save($subscriber);
            if ($subscriber->isPending()) {
                // Asked in the language they signed up in, by a job in the mail lane, as the shop's other emails.
                $this->jobs->push(self::CONFIRM_JOB, ['email' => $subscriber->email(), 'locale' => $this->languages->current()], "confirm:{$subscriber->email()}");

                return;
            }
            $this->changed($subscriber->id(), $subscriber->email(), $subscriber->isSubscribed());
        });
    }

    /**
     * The owner of the email followed the link that confirms their sign-up: they are on the newsletter, and the
     * lists hear of it.
     *
     * @return bool false for an email not waiting to be confirmed: confirmed already, unsubscribed or unknown
     */
    public function confirm(string $email): bool
    {
        return $this->transactions->run(function () use ($email): bool {
            $subscriber = $this->subscribers->findByEmail($email);
            if ($subscriber === null || !$subscriber->confirm($this->clock->now())) {
                return false;
            }
            $this->subscribers->save($subscriber);
            $this->changed($subscriber->id(), $subscriber->email(), $subscriber->isSubscribed());

            return true;
        });
    }

    /** Whether the email signed up and has yet to confirm it. */
    public function isPending(string $email): bool
    {
        return $this->subscribers->findByEmail($email)?->isPending() ?? false;
    }

    public function unsubscribe(string $email): void
    {
        $this->transactions->run(function () use ($email): void {
            $subscriber = $this->subscribers->findByEmail($email);
            if ($subscriber !== null && $subscriber->unsubscribe($this->clock->now())) {
                $this->subscribers->save($subscriber);
                $this->changed($subscriber->id(), $subscriber->email(), $subscriber->isSubscribed());
            }
        });
    }

    /**
     * The privacy tools erase the person: the shop forgets the sign-up, and every list its sign-ups go to or went to
     * deletes them, or takes them off when it cannot delete. One never turned on has nobody, and hears nothing.
     *
     * @return bool whether there was one
     */
    public function erase(string $email): bool
    {
        return $this->transactions->run(function () use ($email): bool {
            $subscriber = $this->subscribers->findByEmail($email);
            if ($subscriber === null) {
                return false;
            }
            $this->subscribers->remove($subscriber);
            $settings = $this->settings->load();
            foreach (array_keys($settings->lists + $settings->left) as $list) {
                $this->jobs->push(SyncSubscriber::TYPE, ['list' => $list, 'email' => $subscriber->email(), 'forget' => true], SyncSubscriber::keyOf($list, $subscriber->email()));
            }

            return true;
        });
    }

    /**
     * A list's service says the person unsubscribed there (from its own link): they are off the shop's newsletter
     * too, and the other lists hear it, so turning on another list never signs them up again.
     */
    public function unsubscribedAtList(string $email): void
    {
        $this->unsubscribe($email);
    }

    /**
     * The person changed their email address: the sign-up follows it, as one waiting to be confirmed from the new
     * address, and the lists hear the old address left. Nobody proved the new address is theirs (WordPress does not
     * confirm a change made over its REST API, nor one an administrator makes), so it is on the newsletter once its
     * owner follows the link emailed there, as a new sign-up is. A sign-up the new address had already stands as
     * it is, subscribed or left (its owner's unsubscribe is theirs), and the old address's goes.
     */
    public function changeEmail(string $from, string $to): void
    {
        $this->transactions->run(function () use ($from, $to): void {
            $subscriber = $this->subscribers->findByEmail($from);
            if ($subscriber === null || Subscriber::normalize($from) === Subscriber::normalize($to)) {
                return;
            }
            $existing = $this->subscribers->findByEmail($to);
            if ($existing !== null) {
                $id = $subscriber->id();
                $this->subscribers->remove($subscriber);
                $this->changed($id, Subscriber::normalize($from), false);

                return;
            }
            $subscriber->moveTo($to);
            $this->subscribers->save($subscriber);
            $this->changed($subscriber->id(), Subscriber::normalize($from), $subscriber->isSubscribed());
            // Asked also by a shop that no longer offers the newsletter: those on it stay on it, and one nobody asks
            // would wait for good.
            if ($subscriber->isPending()) {
                $this->jobs->push(self::CONFIRM_JOB, ['email' => $subscriber->email(), 'locale' => $this->languages->current()], "confirm:{$subscriber->email()}");
            }
        });
    }

    /**
     * Everyone subscribed now, a page at a time, for the shop's export.
     *
     * @return iterable<SubscriptionView>
     */
    public function everyone(): iterable
    {
        $after = 0;
        do {
            $page = $this->subscribers->subscribed($after, self::BATCH);
            foreach ($page as $subscriber) {
                yield SubscriptionView::of($subscriber);
                $after = $subscriber->id();
            }
        } while (\count($page) === self::BATCH);
    }

    /** Someone is on the newsletter, or no longer: add-ons are told, and each list the sign-ups go to hears how the email stands now. */
    private function changed(int $id, string $email, bool $subscribed): void
    {
        $this->events->dispatch(new NewsletterChanged($id, $subscribed));
        foreach (array_keys($this->settings->load()->lists) as $list) {
            $this->jobs->push(SyncSubscriber::TYPE, ['list' => $list, 'email' => $email], SyncSubscriber::keyOf($list, $email));
        }
    }

    /**
     * A list turned on hears of everyone subscribed, and of everyone who left: it may have them from before it was
     * turned off, and an unsubscribe made meanwhile must reach it too.
     */
    private function sendEveryone(string $list): void
    {
        foreach ([$this->subscribers->subscribed(...), $this->subscribers->unsubscribed(...)] as $pages) {
            $after = 0;
            do {
                $page = $pages($after, self::BATCH);
                $this->jobs->pushMany(SyncSubscriber::TYPE, array_map(static fn(Subscriber $subscriber): array => ['key' => SyncSubscriber::keyOf($list, $subscriber->email()), 'payload' => ['list' => $list, 'email' => $subscriber->email()]], $page));
                $after = $page === [] ? $after : $page[\count($page) - 1]->id();
            } while (\count($page) === self::BATCH);
        }
    }

    /**
     * How the email stands now, for a list: subscribed (with what they agreed to), or not.
     *
     * @internal for SyncSubscriber
     */
    public function standing(string $email): ?Subscriber
    {
        $subscriber = $this->subscribers->findByEmail($email);

        return $subscriber?->isSubscribed() === true ? $subscriber : null;
    }

    /**
     * The list of the id, when the sign-ups still go to it, or with $left went to it: the one the owner turned on, and no
     * other that comes under its id.
     *
     * @internal for SyncSubscriber
     */
    public function list(string $id, bool $left = false): ?MailingList
    {
        $settings = $this->settings->load();
        $holders = [$settings->lists[$id] ?? null, $left ? $settings->left[$id] ?? null : null];
        foreach ($this->extensions->mailingLists() as $list) {
            if ($list->id() === $id && \in_array(HeldSettings::holder($list), $holders, true)) {
                return $list;
            }
        }

        return null;
    }
}
