<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/**
 * The fake side of a contract about mail (PLAN 1160): the test's transactions and email settings, which the fake is
 * given, so what it sends inside one is kept with it and a kind switched off is not sent; nothing waits for a worker.
 */
trait MailInTestTransactions
{
    private ?ImmediateTransactions $mailTransactions = null;

    private ?InMemoryEmailSettingsRepository $mailSettings = null;

    /** The email settings the fake is given. */
    private function mailSettings(): InMemoryEmailSettingsRepository
    {
        return $this->mailSettings ??= new InMemoryEmailSettingsRepository();
    }

    protected function switchOff(EmailKind ...$kinds): void
    {
        $settings = $this->mailSettings()->load();
        $this->mailSettings()->save(new EmailSettings($settings->fromName, $settings->fromAddress, $settings->shopAddress, array_values($kinds), $settings->reminderDays, $settings->cartReminderHours, $settings->cartReminderCoupon));
    }

    /** The transactions the fake is given. */
    private function mailTransactions(): ImmediateTransactions
    {
        return $this->mailTransactions ??= new ImmediateTransactions();
    }

    protected function inTransaction(\Closure $work): void
    {
        $this->mailTransactions()->run($work);
    }

    protected function sendQueued(): void {}
}
