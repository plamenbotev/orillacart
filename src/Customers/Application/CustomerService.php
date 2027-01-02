<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

use OrillaCart\Customers\Application\Dto\ChooseEmails;
use OrillaCart\Customers\Application\Dto\ConfirmAccount;
use OrillaCart\Customers\Application\Dto\CreateCustomer;
use OrillaCart\Customers\Application\Dto\CustomerPageView;
use OrillaCart\Customers\Application\Dto\CustomerQuery;
use OrillaCart\Customers\Application\Dto\CustomerSettingsView;
use OrillaCart\Customers\Application\Dto\CustomerView;
use OrillaCart\Customers\Application\Dto\InvitationView;
use OrillaCart\Customers\Application\Dto\RegisterAccount;
use OrillaCart\Customers\Application\Dto\SaveAddress;
use OrillaCart\Customers\Application\Dto\UpdateCustomerSettings;
use OrillaCart\Customers\Domain\AccountMode;
use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Customers\Domain\CustomerRuleViolation;
use OrillaCart\Customers\Domain\CustomerSettings;
use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Customers\Domain\Event\CustomerDeleted;
use OrillaCart\Customers\Domain\Event\CustomerErased;
use OrillaCart\Customers\Domain\Event\CustomerRegistered;
use OrillaCart\Customers\Domain\InvitationNotFound;
use OrillaCart\Customers\Domain\PendingAccount;
use OrillaCart\Customers\Domain\PendingAccountRepository;
use OrillaCart\Extension\Privacy\ReservedAddress;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Customer accounts: whether the shop has them, making one (by a link sent to the email), and the address book
 * checkout fills addresses in from.
 */
final readonly class CustomerService
{
    public function __construct(
        private Accounts $accounts,
        private CustomerSettingsRepository $settings,
        private CustomerOrders $orders,
        private CustomerGroupRepository $groups,
        private EventDispatcherInterface $events,
        private PendingAccountRepository $pending,
        private AccountMail $accountMail,
        private AccountLinks $links,
        private ClockInterface $clock,
        private CustomerNoteRepository $notes,
        private Newsletter $newsletter,
        private PersonalDataErasers $erasers,
        private Transactions $transactions,
    ) {}

    /**
     * The person of the email erased, as a privacy request asks: their saved addresses, wishlist, cart-reminder
     * choice and the shop's notes about them go, and they leave their groups. The WordPress account itself is
     * WordPress's to remove.
     *
     * @return bool whether there was anything to erase
     */
    public function erase(string $email): bool
    {
        return $this->transactions->run(function () use ($email): bool {
            // An account asked for and not made holds the email and names too.
            $pending = $this->pending->findByEmail($email);
            if ($pending !== null) {
                $this->pending->remove($pending);
            }
            $id = $this->accounts->idOf($email);
            $record = $id === null ? null : $this->accounts->find($id);
            if ($id === null || $record === null) {
                return $pending !== null;
            }
            $groupIds = $this->groups->groupIdsOf($id);
            $noted = $this->notes->ofCustomer($id) !== [];
            $wished = $this->accounts->wishlist($id) !== [];
            $this->accounts->saveAddresses($id, new AddressBook());
            $this->accounts->saveWishlist($id, []);
            $this->accounts->saveCartReminders($id, true);
            $this->notes->removeOfCustomer($id);
            foreach ($groupIds as $groupId) {
                $group = $this->groups->find($groupId);
                if ($group !== null) {
                    $group->remove($id);
                    $this->groups->save($group);
                }
            }
            $this->erasers->erasedCustomer($id);
            $this->events->dispatch(new CustomerErased($id));

            return $record->addresses->addresses !== [] || $groupIds !== [] || $noted || $wished;
        });
    }

    /** @return list<string> the names of the groups the customer is in, for their export */
    public function groupsOf(int $id): array
    {
        return array_map(fn(int $groupId): string => $this->groups->find($groupId)?->name() ?? "#{$groupId}", $this->groups->groupIdsOf($id));
    }

    /** An account the email asked for and has not confirmed: the names given, for the person's export. */
    public function pendingAccount(string $email): ?string
    {
        $pending = $this->pending->findByEmail($email);

        return $pending === null ? null : trim($pending->firstName() . ' ' . $pending->lastName());
    }

    /** The account of the email, if any. */
    public function customerIdOf(string $email): ?int
    {
        return $this->accounts->idOf($email);
    }

    /**
     * A customer's account was deleted: the shop's notes about them go, they leave their groups, and the other areas let go of them too (their
     * orders become guest orders, their carts go).
     */
    public function forget(int $customerId): void
    {
        $this->transactions->run(function () use ($customerId): void {
            $this->notes->removeOfCustomer($customerId);
            foreach ($this->groups->groupIdsOf($customerId) as $groupId) {
                $group = $this->groups->find($groupId);
                if ($group !== null) {
                    $group->remove($customerId);
                    $this->groups->save($group);
                }
            }
            $this->events->dispatch(new CustomerDeleted($customerId));
        });
    }

    public function settings(): CustomerSettingsView
    {
        $settings = $this->settings->load();

        $available = $this->accounts->availableRoles();

        return new CustomerSettingsView(
            $settings->accounts->value,
            AccountMode::values(),
            $settings->guestOrders,
            array_values(array_filter($settings->roles, static fn(string $role): bool => isset($available[$role]))),
            array_map(static fn(string $name, string $label): array => ['name' => $name, 'label' => $label], array_keys($available), array_values($available)),
        );
    }

    public function updateSettings(UpdateCustomerSettings $command): CustomerSettingsView
    {
        $current = $this->settings->load();
        // Only roles the site has and that manage nothing can be customers' roles.
        $available = $this->accounts->availableRoles();
        $roles = $command->roles === null ? $current->roles : array_values(array_filter($command->roles, static fn(string $role): bool => isset($available[$role])));
        $this->settings->save(new CustomerSettings(AccountMode::from($command->accounts), $command->guestOrders ?? $current->guestOrders, $roles));

        return $this->settings();
    }

    /** "optional", "required" or "disabled". */
    public function accountMode(): string
    {
        return $this->settings->load()->accounts->value;
    }

    public function accountsRequired(): bool
    {
        return $this->settings->load()->accounts === AccountMode::Required;
    }

    public function accountsOffered(): bool
    {
        return $this->settings->load()->accounts !== AccountMode::Disabled;
    }

    /**
     * One of the shop's customers, as its managers and add-ons read them. Whoever is not one (the site's staff, a
     * user with another job on it, on a network a user of another site) is not found, wherever the number came
     * from: a path, an order being made, a script.
     *
     * @throws CustomerNotFound
     */
    public function customer(int $id): CustomerView
    {
        if (!$this->accounts->isShopCustomer($id)) {
            throw new CustomerNotFound($id);
        }

        return $this->account($id);
    }

    /**
     * The addresses of the customer's latest order, for where their account keeps none (a guest's orders taken
     * into an account, an order placed by hand): its number, billing and shipping address; null without orders.
     *
     * @return array{int, AddressData, ?AddressData}|null
     */
    public function latestOrderAddresses(int $id): ?array
    {
        return $this->orders->latestAddresses($id);
    }

    /** Whether the user is one of the shop's customers: see customer(). */
    public function isCustomer(int $id): bool
    {
        return $this->accounts->isShopCustomer($id);
    }

    /**
     * The account of a logged-in user as they see it themselves: anyone who logs in has one, an administrator
     * ordering at their own shop too. Never for a number someone else gave: customer() is.
     *
     * @throws CustomerNotFound
     */
    public function account(int $id): CustomerView
    {
        $record = $this->accounts->find($id) ?? throw new CustomerNotFound($id);

        return CustomerView::fromRecord($record, $this->orders->counts([$id])[$id] ?? 0, $this->groups->groupIdsOf($id), $this->orders->lifetimeValues([$id])[$id] ?? null, $this->newsletter->subscription($record->email));
    }

    public function customers(CustomerQuery $query): CustomerPageView
    {
        $search = $query->search === null || trim($query->search) === '' ? null : trim($query->search);
        [$records, $total] = $this->accounts->search($search, ($query->page - 1) * $query->perPage, $query->perPage);
        // Three queries for the page, not three a customer.
        $ids = array_map(static fn($record): int => $record->id, $records);
        $orders = $this->orders->counts($ids);
        $groups = $this->groups->groupIdsOfMany($ids);
        $values = $this->orders->lifetimeValues($ids);

        return new CustomerPageView(
            array_map(static fn($record): CustomerView => CustomerView::fromRecord($record, $orders[$record->id] ?? 0, $groups[$record->id] ?? [], $values[$record->id] ?? null), $records),
            $total,
            $query->page,
            max(1, (int) ceil($total / $query->perPage)),
        );
    }

    /** Where a customer has things sent, as they saved it: their shipping address, or their billing one. */
    public function savedAddress(int $id): ?AddressData
    {
        return $this->accounts->find($id)?->addresses->shipping();
    }

    /**
     * Saves an address in a logged-in user's own address book: a new one, or in place of the one of the id.
     *
     * @throws CustomerNotFound
     * @throws CustomerRuleViolation for an id the book does not have, or a full book
     */
    public function saveAddress(int $id, ?string $addressId, SaveAddress $command): CustomerView
    {
        $record = $this->accounts->find($id) ?? throw new CustomerNotFound($id);
        [$book] = $record->addresses->with($addressId, $command->address, $command->billing, $command->shipping);
        $this->accounts->saveAddresses($id, $book);

        return $this->account($id);
    }

    /**
     * The shop saves an address in one of its customers' address books.
     *
     * @throws CustomerNotFound      for a user who is not one of the shop's customers
     * @throws CustomerRuleViolation for an id the book does not have, or a full book
     */
    public function saveAddressOf(int $customerId, ?string $addressId, SaveAddress $command): CustomerView
    {
        $this->customer($customerId);

        return $this->saveAddress($customerId, $addressId, $command);
    }

    /**
     * The shop removes an address from one of its customers' address books.
     *
     * @throws CustomerNotFound      for a user who is not one of the shop's customers
     * @throws CustomerRuleViolation for an id the book does not have
     */
    public function removeAddressOf(int $customerId, string $addressId): CustomerView
    {
        $this->customer($customerId);

        return $this->removeAddress($customerId, $addressId);
    }

    /**
     * @throws CustomerNotFound
     * @throws CustomerRuleViolation for an id the book does not have
     */
    public function removeAddress(int $id, string $addressId): CustomerView
    {
        $record = $this->accounts->find($id) ?? throw new CustomerNotFound($id);
        $this->accounts->saveAddresses($id, $record->addresses->without($addressId));

        return $this->account($id);
    }

    /**
     * A visitor asks for an account, on the account page or with an order: the link to make it goes to the email,
     * or word that it has one already. Whoever asked learns nothing either way, so nobody can find out from the
     * shop whose email is a customer's. Asking again sends a new link; the old one stops working.
     *
     * @param int|null $orderId the order placed while asking, for the account to have
     *
     * @throws RuleViolation when the shop makes no accounts
     */
    public function requestAccount(RegisterAccount $command, ?int $orderId = null): void
    {
        if (!$this->accountsOffered()) {
            throw new RuleViolation('The shop does not make accounts.', 'orillacart_accounts_disabled');
        }
        if ($this->accounts->isRegistered($command->email)) {
            $this->accountMail->exists($command->email, $this->links->loginUrl(), $this->links->lostPasswordUrl());

            return;
        }
        // The account asked for is kept before its link goes: the mail is sent once nothing can take it back.
        [$account, $token] = $this->transactions->run(function () use ($command, $orderId): array {
            $earlier = $this->pending->findByEmail($command->email);
            $orderIds = [...($earlier?->orderIds() ?? []), ...($orderId === null ? [] : [$orderId])];
            if ($earlier !== null) {
                $this->pending->remove($earlier);
            }
            [$account, $token] = PendingAccount::start($command->email, $command->firstName, $command->lastName, $orderIds, $this->clock->now());
            $inviter = $earlier?->inviter();
            if ($earlier !== null && $inviter !== null) {
                // The customer the shop invited signs up themselves: the shop's groups still come with the account.
                $account->invitedBy($inviter, $earlier->groupIds());
            }
            $this->pending->save($account);

            return [$account, $token];
        });
        $this->accountMail->confirm($account->email(), $account->firstName(), $this->links->confirmUrl($token), $account->expiresAt(), $this->settings->load()->guestOrders);
    }

    /**
     * The shop makes a customer's account itself, without the sign-up emails and without telling the customer
     * (welcome() does). On a network only someone who sees every user of the network ($seesNetwork: the network's
     * administrators) does so, a user of another of its sites joining this one as they are; the shop's other staff
     * invite the customer instead (invite()), so they do not learn which emails the network's other sites have. A
     * test customer (design 62) is never emailed, so on a network, whoever makes it, it is made with an address of a
     * domain kept for tests (example.com, .test, .invalid, .example) that no other site's user has.
     *
     * @throws RuleViolation for an email that has an account here; on a network, for staff who invite instead
     */
    public function create(CreateCustomer $command, bool $seesNetwork = false): CustomerView
    {
        $email = mb_strtolower(trim($command->email));
        if ($this->accounts->isRegistered($email)) {
            throw new RuleViolation('This email has an account already.', 'orillacart_account_exists');
        }
        if ($this->accounts->onNetwork() && !$seesNetwork && !$command->test) {
            throw new RuleViolation('On a network of sites, invite the customer: they make their account from the link the shop sends.', 'orillacart_invite_instead');
        }
        // A test customer on a network, whoever makes it, has an address nobody has: of a domain kept for tests,
        // and no user of another site, who would become a test customer here.
        if ($this->accounts->onNetwork() && $command->test) {
            if (!ReservedAddress::is($email)) {
                throw new RuleViolation('On a network of sites, a test customer\'s email is of a domain kept for tests, such as tester@example.com or buyer@shop.test.', 'orillacart_test_email');
            }
            if ($this->accounts->elsewhere($email) !== null) {
                throw new RuleViolation('Choose another email for the test customer.', 'orillacart_test_email');
            }
        }
        $elsewhere = $this->accounts->onNetwork() ? $this->accounts->elsewhere($email) : null;

        return $this->customer($this->transactions->run(function () use ($command, $email, $elsewhere): int {
            if ($elsewhere !== null) {
                // A user of another of the network's sites joins this one, their password and details as they are.
                $this->accounts->join($elsewhere);
                $id = $elsewhere;
            } else {
                // No password given: one nobody knows, until the customer sets theirs through the lost-password link.
                $id = $this->accounts->register($email, $command->password ?? bin2hex(random_bytes(24)), trim($command->firstName), trim($command->lastName));
            }
            if ($command->test) {
                $this->accounts->markTest($id);
            }
            $this->events->dispatch(new CustomerRegistered($id));

            return $id;
        }));
    }

    /**
     * The shop invites a customer to make their account: the link goes to the email, whoever has it elsewhere on
     * the network or nobody yet, and the account joins the groups chosen once made. The answer is the same either
     * way. While the link sent is still good no other goes: the invitation takes the new names and groups.
     *
     * @throws RuleViolation for an email that has an account here, or a shop that makes no accounts
     */
    public function invite(CreateCustomer $command, int $by): InvitationView
    {
        $email = mb_strtolower(trim($command->email));
        if ($this->accounts->isRegistered($email)) {
            throw new RuleViolation('This email has an account already.', 'orillacart_account_exists');
        }
        if (!$this->accountsOffered()) {
            throw new RuleViolation('The shop does not make accounts.', 'orillacart_accounts_disabled');
        }
        $now = $this->clock->now();
        [$account, $token] = $this->transactions->run(function () use ($email, $command, $by, $now): array {
            $pending = $this->pending->findByEmail($email);
            if ($pending !== null && !$pending->isExpired($now)) {
                $pending->invitedBy($by, $command->groupIds);
                $pending->named($command->firstName, $command->lastName);
                $this->pending->save($pending);

                return [$pending, null];
            }
            if ($pending !== null) {
                $this->pending->remove($pending);
            }
            [$account, $token] = PendingAccount::start($email, $command->firstName, $command->lastName, $pending?->orderIds() ?? [], $now);
            $account->invitedBy($by, $command->groupIds);
            $this->pending->save($account);

            return [$account, $token];
        });
        if ($token === null) {
            // The link sent is still good: the invitation took the new names and groups, and no other goes.
            return $this->invitationView($account);
        }
        $this->accountMail->confirm($account->email(), $account->firstName(), $this->links->confirmUrl($token), $account->expiresAt(), $this->settings->load()->guestOrders, true);

        return $this->invitationView($account);
    }

    /**
     * Whether the shop's staff invite customers rather than make their accounts: on a network, unless they see
     * every user of it.
     */
    public function invites(bool $seesNetwork): bool
    {
        return $this->accounts->onNetwork() && !$seesNetwork;
    }

    /** @return list<InvitationView> the shop's invitations not yet followed, the newest first */
    public function invitations(): array
    {
        return array_map($this->invitationView(...), $this->pending->invitations());
    }

    /**
     * The invitation's link again, as a new one: once a day at most, or once the last stopped working.
     *
     * @throws InvitationNotFound
     * @throws RuleViolation for one sent less than a day ago whose link still works
     */
    public function resendInvitation(int $id): InvitationView
    {
        $invitation = $this->invitation($id);
        $now = $this->clock->now();
        if (!$invitation->mayResend($now)) {
            throw new RuleViolation('The invitation went less than a day ago and its link still works.', 'orillacart_invitation_recent');
        }
        $token = $invitation->renew($now);
        $this->transactions->run(function () use ($invitation): void {
            $this->pending->save($invitation);
        });
        $this->accountMail->confirm($invitation->email(), $invitation->firstName(), $this->links->confirmUrl($token), $invitation->expiresAt(), $this->settings->load()->guestOrders, true);

        return $this->invitationView($invitation);
    }

    /**
     * The invitation is withdrawn: its link stops working.
     *
     * @throws InvitationNotFound
     */
    public function withdrawInvitation(int $id): void
    {
        $this->transactions->run(function () use ($id): void {
            $this->pending->remove($this->invitation($id));
        });
    }

    /** @throws InvitationNotFound */
    private function invitation(int $id): PendingAccount
    {
        $invitation = $this->pending->find($id);
        if ($invitation === null || !$invitation->isInvitation()) {
            throw new InvitationNotFound($id);
        }

        return $invitation;
    }

    private function invitationView(PendingAccount $account): InvitationView
    {
        $now = $this->clock->now();

        return new InvitationView($account->id(), $account->email(), $account->firstName(), $account->lastName(), $account->groupIds(), $account->inviter(), $account->sentAt()->format(\DATE_ATOM), $account->expiresAt()->format(\DATE_ATOM), $account->isExpired($now), $account->mayResend($now));
    }

    /**
     * The welcome email to a customer the shop made an account for: how to log in, and the lost-password link for
     * a password they were never given.
     *
     * @throws RuleViolation when it did not go
     */
    public function welcome(int $id): CustomerView
    {
        $customer = $this->customer($id);
        if (!$this->accountMail->welcomeByStaff($id, $customer->email, $customer->firstName)) {
            throw new RuleViolation('The welcome email was not sent. Check that it is switched on among the shop\'s emails, and that the site can send mail.', 'orillacart_welcome_not_sent');
        }

        return $customer;
    }

    /**
     * The visitor followed the link and chose a password: the account is made (on a network, a user of another of
     * its shops joins this one instead, keeping their password), with the orders placed while
     * asking for it (and, as the shop chooses, the earlier guest orders of the email) and the addresses of the
     * latest placed while asking, or else of the latest guest order; and the browser is logged in to a new account.
     *
     * @throws RuleViolation for a link that does not work (any more), a password that is too short, or an email
     *                       that has an account since
     */
    public function confirmAccount(ConfirmAccount $command): CustomerView
    {
        // The account, its orders and groups, and the link used up are one change; the browser is logged in and
        // the welcome mail sent once it is kept.
        [$account, $id, $joined] = $this->transactions->run(fn(): array => $this->confirmed($command));
        if ($id === null) {
            throw new RuleViolation('This email has an account: log in instead.', 'orillacart_account_exists');
        }
        // A new account is logged in; one that joined from elsewhere on the network logs in as it always does,
        // with its own password and whatever else the network asks (two factors), not on an emailed link alone.
        if (!$joined) {
            $this->accounts->logIn($id);
        }
        $this->accountMail->welcome($id, $account->email(), $account->firstName(), $this->links->accountUrl());

        return $this->account($id);
    }

    /**
     * @return array{PendingAccount, int|null, bool} the account asked for, the customer made of it (null for an
     *                                               email that has an account already: the link is used up all the
     *                                               same), and whether they joined from elsewhere on the network
     *
     * @throws RuleViolation
     */
    private function confirmed(ConfirmAccount $command): array
    {
        $account = $this->pending->findByToken($command->token);
        if ($account === null || $account->isExpired($this->clock->now())) {
            throw new RuleViolation('This link does not work any more. Sign up again for a new one.', 'orillacart_invalid_link');
        }
        if ($this->accounts->isRegistered($account->email())) {
            $this->pending->remove($account);

            return [$account, null, false];
        }
        // On a network, a customer of another of its shops: the email proved it is theirs, so they become this
        // shop's customer too, their password and details as they are; the one typed here is not theirs to change.
        $id = $this->accounts->elsewhere($account->email());
        $joined = $id !== null;
        if ($id !== null) {
            $this->accounts->join($id);
        } else {
            if (mb_strlen($command->password) < CustomerSettings::MIN_PASSWORD_LENGTH) {
                throw new RuleViolation('Choose a password of at least %d characters.', 'orillacart_weak_password', values: [CustomerSettings::MIN_PASSWORD_LENGTH]);
            }
            $id = $this->accounts->register($account->email(), $command->password, $account->firstName(), $account->lastName());
        }
        // The link came to the email, so its owner made the account: the orders placed with it as a guest join
        // it, the ones placed while asking first, as the confirmation email says; unless the shop chose only those.
        $guestOrders = $this->settings->load()->guestOrders ? $this->orders->guestOrdersOf($account->email()) : [];
        // The address book starts with the addresses the customer gave last: an order of years ago may be from a
        // home they left. Of the orders the account was asked for with, whichever is the latest. Of those found by
        // the email alone, only one that was bought: anybody can type an email at the checkout, and an order nobody
        // paid for would put a stranger's address where the customer's next order is sent by default.
        $own = $account->orderIds();
        $remembered = [];
        foreach (array_values(array_unique([...$own, ...$guestOrders])) as $orderId) {
            $given = $this->orders->giveTo($orderId, $id);
            if ($given === null) {
                continue;
            }
            [$billing, $shipping, $bought] = $given;
            if ($bought || \in_array($orderId, $own, true)) {
                $remembered[$orderId] = [$billing, $shipping];
            }
        }
        $asked = array_filter($remembered, static fn(int $orderId): bool => \in_array($orderId, $own, true), ARRAY_FILTER_USE_KEY);
        $latest = $asked === [] ? $remembered : $asked;
        if ($latest !== []) {
            $this->accounts->saveAddresses($id, new AddressBook()->remembering(...$latest[max(array_keys($latest))]));
        }
        // The groups the shop invited the customer into, those still there.
        foreach ($account->groupIds() as $groupId) {
            $group = $this->groups->find($groupId);
            if ($group !== null) {
                $group->add($id);
                $this->groups->save($group);
            }
        }
        $this->pending->remove($account);
        $this->events->dispatch(new CustomerRegistered($id));

        return [$account, $id, $joined];
    }

    /** Forgets the accounts asked for whose links stopped working, daily. */
    public function forgetUnconfirmed(): void
    {
        $this->transactions->run(function (): void {
            $this->pending->removeExpired($this->clock->now());
        });
    }

    /**
     * The emails a customer chooses in their account: the newsletter (when the shop has one; a sign-up still to be
     * confirmed counts as chosen), and whether checkout starts with the box ticked to remind them of a cart they
     * leave.
     *
     * @throws CustomerNotFound
     */
    public function chooseEmails(int $id, ChooseEmails $command): CustomerView
    {
        $record = $this->accounts->find($id) ?? throw new CustomerNotFound($id);
        $this->transactions->run(function () use ($id, $command, $record): void {
            $this->accounts->saveCartReminders($id, $command->cartReminders);
            // The box reads ticked for one on the newsletter and for one still to confirm it: ticked is how it
            // stands, not a new sign-up, so a save neither sends the link again nor replaces what they agreed to.
            if ($command->newsletter === true && $this->newsletter->offer() !== null && !$this->newsletter->isPending($record->email)) {
                $this->newsletter->subscribe($record->email, $record->firstName, $record->lastName, SignUpSource::Account, $id);
            } elseif ($command->newsletter === false) {
                $this->newsletter->unsubscribe($record->email);
            }
        });

        return $this->account($id);
    }

    /**
     * Remembers the addresses a logged-in customer ordered with in their address book, as the ones to start
     * from next time.
     */
    public function rememberAddresses(int $id, AddressData $billing, ?AddressData $shippingAddress): void
    {
        $record = $this->accounts->find($id);
        if ($record !== null) {
            $this->accounts->saveAddresses($id, $record->addresses->remembering($billing, $shippingAddress));
        }
    }
}
