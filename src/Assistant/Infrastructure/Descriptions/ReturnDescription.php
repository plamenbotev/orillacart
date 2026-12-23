<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Returns\Application\Dto\ReturnedItemView;
use OrillaCart\Returns\Application\Dto\ReturnView;
use OrillaCart\Returns\Application\Returns;
use OrillaCart\Shared\Domain\NotFound;

/**
 * An answer to a return, as the owner weighs it: what comes back, of which order and customer, what it is worth, and
 * the words the customer is sent.
 */
final readonly class ReturnDescription implements CallDescription
{
    private const array TOOLS = ['approve_return', 'refuse_return', 'refund_return'];

    public function __construct(
        private Returns $returns,
        private OrderService $orders,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        $id = Words::int($arguments, 'id');
        $orderId = $id === null || !\in_array($tool->name, self::TOOLS, true) ? null : $this->returns->orderOf($id);
        if ($orderId === null) {
            return null;
        }
        try {
            $order = $this->orders->order($orderId);
            $return = array_find($this->returns->forOrder($orderId)->returns, static fn(ReturnView $return): bool => $return->id === $id);
        } catch (NotFound) {
            return null;
        }
        if ($return === null) {
            return null;
        }
        $what = "return {$return->id} of " . Words::order($order) . ': ' . implode(', ', array_map(static fn(ReturnedItemView $item): string => "{$item->quantity} × " . Words::plain($item->name), $return->items));
        $worth = "The items are worth {$return->amount} {$order->currency} with their tax. The return is {$return->status}.";
        $answer = Words::string($arguments, 'answer');
        $told = $answer === '' ? 'The customer is told, with no words of yours.' : 'The customer is told: ' . Words::quoted($answer);

        return match ($tool->name) {
            'approve_return' => "Approves {$what}. The customer may send them back.\n{$worth}\n{$told}",
            'refuse_return' => "Refuses {$what}.\n{$worth}\n{$told}",
            default => "Gives back {$return->amount} {$order->currency} for {$what}.\nThe return is {$return->status}; the shop refunds one once its items came back.\n" . match (true) {
                Words::yes($arguments, 'store_credit') => $order->customerId === null ? 'As a gift card for the customer, not to their payment.' : 'As store credit on the customer\'s account, not to their payment.',
                Words::yes($arguments, 'outside') => 'Recorded as given back by the shop itself (a bank transfer, cash): no provider is asked.',
                default => 'To the customer\'s payment, through its provider where it can.',
            } . "\n" . (($arguments['restock'] ?? true) === false ? 'The items do not go back in stock.' : 'The items go back in stock.') . "\nThe customer is emailed about it.",
        };
    }
}
