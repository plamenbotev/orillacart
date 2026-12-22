<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The real side of a contract about mail (PLAN 1160): the site's mail as config/services.php wires it, caught where
 * WordPress would hand it to the mail system (pre_wp_mail), so nothing leaves; the guard of addresses no mail
 * reaches lets the contracts' made-up ones (and the shop's own address) through for the while. What is queued with a
 * kept transaction is sent by the shop's worker, which takes the oldest first: the queue is worked until it is empty.
 * The queue is emptied the same way before each test (PLAN 1220), so a test counts only what it sent.
 */
trait CaughtMail
{
    /** @var list<string> to whom each caught mail went */
    private array $caught = [];

    /** The shop's email settings before a test switched some off, put back after it. */
    private ?EmailSettings $settingsBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_wp_mail', [$this, 'catchMail'], 10, 2);
        add_filter('orillacart_undeliverable_address', [$this, 'letThrough'], 10, 2);
        // What waited in the queue before the test (letters the browser tests left on the site, which every test
        // class gets back with the database) goes first, caught, and is not counted: a test counts its own.
        $this->sendQueued();
        $this->caught = [];
    }

    protected function tearDown(): void
    {
        if ($this->settingsBefore !== null) {
            $before = $this->settingsBefore;
            SiteWiring::get(Transactions::class)->run(static fn() => SiteWiring::get(EmailSettingsRepository::class)->save($before));
            $this->settingsBefore = null;
        }
        remove_filter('pre_wp_mail', [$this, 'catchMail']);
        remove_filter('orillacart_undeliverable_address', [$this, 'letThrough']);
        parent::tearDown();
    }

    public function catchMail(mixed $short, mixed $mail): bool
    {
        $to = \is_array($mail) ? ($mail['to'] ?? '') : '';
        foreach ((array) $to as $address) {
            $this->caught[] = \is_string($address) ? $address : '';
        }

        return true;
    }

    /** Whether no mail reaches the address: the guard's answer, but for the contracts' own addresses. */
    public function letThrough(mixed $held, mixed $to): bool
    {
        $shop = [get_bloginfo('admin_email'), SiteWiring::get(EmailSettingsRepository::class)->load()->shopAddress];

        return (bool) $held && !(\is_string($to) && (str_ends_with($to, '@mail-contract.org') || \in_array($to, $shop, true)));
    }

    /** Where the shop's own emails go: the address its email settings name, else the site's owner's. */
    protected function shopAddress(): string
    {
        return SiteWiring::get(EmailSettingsRepository::class)->load()->shopAddress ?? get_bloginfo('admin_email');
    }

    /** The shop switches the kinds of email off, for the test. */
    protected function switchOff(EmailKind ...$kinds): void
    {
        $settings = SiteWiring::get(EmailSettingsRepository::class);
        $this->settingsBefore ??= $settings->load();
        $now = $settings->load();
        SiteWiring::get(Transactions::class)->run(static fn() => $settings->save(new EmailSettings($now->fromName, $now->fromAddress, $now->shopAddress, array_values($kinds), $now->reminderDays, $now->cartReminderHours, $now->cartReminderCoupon)));
    }

    protected function inTransaction(\Closure $work): void
    {
        SiteWiring::get(Transactions::class)->run(static fn(): mixed => $work());
    }

    /** @return list<string> */
    protected function reached(): array
    {
        return $this->caught;
    }

    protected function sendQueued(): void
    {
        $runner = SiteWiring::get(JobRunner::class);
        for ($round = 0; $round < 20 && $runner->work(['mail'], 50, 'contract')->done > 0; ++$round) {
        }
    }
}
