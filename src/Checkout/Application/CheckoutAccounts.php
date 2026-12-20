<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Application\Dto\RegisterAccount;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Shared\Domain\RuleViolation;
use Psr\Log\LoggerInterface;

/**
 * The shopper who places an order: whether they must have an account, whether they shop for tests, and what the
 * order leaves them (an account asked for, their addresses kept, the newsletter).
 */
final readonly class CheckoutAccounts
{
    public function __construct(
        private CustomerService $customers,
        private Newsletter $newsletter,
        private LoggerInterface $logger,
    ) {}

    /**
     * Whether the order makes the customer an account, refused before anything is placed when it cannot.
     *
     * @throws CheckoutRuleViolation when the shop requires an account
     */
    public function registering(CartOwner $owner, PlaceOrder $command): bool
    {
        if ($owner->customerId !== null) {
            return false;
        }
        if ($command->createAccount && $this->customers->accountsOffered()) {
            return true;
        }
        if ($this->customers->accountsRequired()) {
            throw new CheckoutRuleViolation('Log in or make an account to order.', 'orillacart_account_required');
        }

        return false;
    }

    /** Whether the customer was made to try the shop out: they place test orders (design 62). */
    public function tests(CartOwner $owner): bool
    {
        if ($owner->customerId === null) {
            return false;
        }
        try {
            return $this->customers->account($owner->customerId)->test;
        } catch (CustomerNotFound) {
            return false;
        }
    }

    /** What the placed order leaves the shopper: the account they asked for, their addresses, the newsletter. */
    public function remember(CartOwner $owner, PlaceOrder $command, bool $registering, int $orderId, AddressData $billing, ?AddressData $shippingAddress): void
    {
        if ($registering) {
            // The order is a guest's until the customer follows the emailed link; the account then has it.
            try {
                $this->customers->requestAccount(new RegisterAccount($command->email, $billing->firstName, $billing->lastName), $orderId);
            } catch (RuleViolation $e) {
                $this->logger->warning('No account was asked for with order {order}: {reason}', ['order' => $orderId, 'reason' => $e->getMessage()]);
            }
        } elseif ($owner->customerId !== null && $command->rememberAddresses) {
            $this->customers->rememberAddresses($owner->customerId, $billing, $shippingAddress);
        }
        if ($command->newsletter && $this->newsletter->offer() !== null) {
            $this->newsletter->subscribe($command->email, $billing->firstName, $billing->lastName, SignUpSource::Checkout, $owner->customerId);
        }
    }
}
