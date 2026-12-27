<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Returns\Application\Dto\CustomerOrderView;
use OrillaCart\Returns\Application\WithdrawalHandles;
use OrillaCart\Returns\Application\WithdrawalRequests;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\KeptTokens;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontWithdrawalLinks;

/**
 * The withdrawal function: anyone withdraws without logging in, by the order's number and email, in one step. A
 * logged-in customer chooses one of their orders and its items instead, and so does whoever opens the link in the
 * acknowledgement of a withdrawal from part of an order. The order's items show to nobody else.
 */
final readonly class WithdrawalBlock implements BlockDefinition
{
    public function __construct(
        private Shopper $shopper,
        private CustomerService $customers,
        private WithdrawalRequests $withdrawals,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/withdrawal';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $id = $this->shopper->customerId();
        $customer = $id === null ? null : $this->customers->account($id);

        $token = KeptTokens::token(StorefrontWithdrawalLinks::QUERY);
        $handle = match (true) {
            $token === null => $id === null ? null : $this->ownOrder($id),
            $token === '' => null,
            // The browser keeps the token for the withdrawal's actions too: the form says only which order.
            KeptTokens::kept(StorefrontWithdrawalLinks::QUERY) => WithdrawalHandles::of($token),
            // What the address itself says, when it could not be taken out of it.
            default => $token,
        };

        return $this->templates->render('storefront/withdrawal.html.twig', [
            'email' => $customer->email ?? '',
            'name' => $customer === null ? '' : trim($customer->firstName . ' ' . $customer->lastName),
            'orders' => $id === null || $handle !== null ? [] : array_map(static fn(CustomerOrderView $order): array => [
                'number' => $order->number,
                'placed_at' => $order->placedAt,
                'url' => add_query_arg([StorefrontWithdrawalLinks::ORDER_QUERY => $order->number, StorefrontWithdrawalLinks::QUERY => false]),
            ], $this->withdrawals->ordersOf($id)),
            'handle' => $handle,
            'linked' => $token !== null && $handle !== null,
            'expired' => $token !== null && $handle === null,
        ]);
    }

    /** The handle of the order the address names, when it is this customer's. */
    private function ownOrder(int $customerId): ?string
    {
        $number = $_GET[StorefrontWithdrawalLinks::ORDER_QUERY] ?? null;
        if (!\is_string($number) || preg_match('/^[1-9]\d{0,17}$/D', $number) !== 1 || $this->withdrawals->tokenFor($customerId, (int) $number) === null) {
            return null;
        }

        return WithdrawalHandles::ofOrder((int) $number);
    }
}
