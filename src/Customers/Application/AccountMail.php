<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

/**
 * The emails signing up sends: the link to make the account, or, for an email that has one, word of it. Neither
 * says anything to whoever asked on the page. Once the account is made, a welcome.
 */
interface AccountMail
{
    /**
     * @param bool $guestOrders whether the account takes the orders placed with the email before, as the email says
     * @param bool $invited     the shop invited the customer, rather than they asked
     */
    public function confirm(string $email, string $firstName, string $link, \DateTimeImmutable $until, bool $guestOrders = true, bool $invited = false): void;

    public function exists(string $email, string $loginUrl, string $lostPasswordUrl): void;

    public function welcome(int $customerId, string $email, string $firstName, string $accountUrl): void;

    /**
     * The welcome the shop's staff send, with where to set the password the customer was never given.
     *
     * @return bool whether it went: not when the shop turned the welcome off, or the mail system refused it
     */
    public function welcomeByStaff(int $customerId, string $email, string $firstName): bool;
}
