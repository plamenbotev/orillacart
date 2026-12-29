<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Tests\Fixtures\SentWithTransactions;

/**
 * Remembers what signing up would have emailed, and makes the links: the account page, log-in, lost password.
 */
final class RecordingAccountMail implements AccountMail, AccountLinks
{
    use SentWithTransactions;

    /** @var list<array{kind: string, to: string, link: ?string}> */
    public array $sent = [];

    public function confirm(string $email, string $firstName, string $link, \DateTimeImmutable $until, bool $guestOrders = true, bool $invited = false): void
    {
        $this->whenSent(function () use ($email, $invited, $link): void {
            $this->sent[] = ['kind' => $invited ? 'invite' : 'confirm', 'to' => $email, 'link' => $link];
        });
    }

    public function exists(string $email, string $loginUrl, string $lostPasswordUrl): void
    {
        $this->whenSent(function () use ($email): void {
            $this->sent[] = ['kind' => 'exists', 'to' => $email, 'link' => null];
        });
    }

    public function welcome(int $customerId, string $email, string $firstName, string $accountUrl): void
    {
        // The confirming emails go whatever the settings say: an account is not made without them.
        if (!$this->sends(EmailKind::AccountWelcome)) {
            return;
        }
        $this->whenSent(function () use ($email): void {
            $this->sent[] = ['kind' => 'welcome', 'to' => $email, 'link' => null];
        });
    }

    public function welcomeByStaff(int $customerId, string $email, string $firstName): bool
    {
        $this->welcome($customerId, $email, $firstName, $this->accountUrl());

        return $this->sends(EmailKind::AccountWelcome);
    }

    /** The token of the last link sent to the email. */
    public function tokenFor(string $email): string
    {
        foreach (array_reverse($this->sent) as $mail) {
            if ($mail['to'] === $email && $mail['link'] !== null) {
                parse_str((string) parse_url($mail['link'], \PHP_URL_QUERY), $query);

                return \is_string($query['orillacart_account'] ?? null) ? $query['orillacart_account'] : '';
            }
        }

        return '';
    }

    public function accountUrl(): string
    {
        return 'https://shop.test/account/';
    }

    public function confirmUrl(string $token): string
    {
        return $this->accountUrl() . '?orillacart_account=' . rawurlencode($token);
    }

    /** As WordPress's: coming back to the account page. */
    public function loginUrl(): string
    {
        return 'https://shop.test/wp-login.php?redirect_to=' . rawurlencode($this->accountUrl());
    }

    public function lostPasswordUrl(): string
    {
        return 'https://shop.test/wp-login.php?action=lostpassword&redirect_to=' . rawurlencode($this->accountUrl());
    }
}
