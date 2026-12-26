<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Event\Asked;
use OrillaCart\Extension\Event\Question;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `order_adjuster "id" { fn take(order) }`: once an order it took something off is written, the adjuster takes what it
 * promised for that (points, a balance), in the order's transaction. It answers null, or why the order cannot be
 * placed. One that breaks counts as a no: the order would otherwise keep a discount nobody gave anything for.
 */
final readonly class TakenWithOrders
{
    /** @param \Closure(): PackageService $packages */
    public function __construct(private \Closure $packages, private ScriptRunner $runner, private Orders $orders) {}

    #[Asked(Question::PlaceOrder)]
    public function take(int $order): ?string
    {
        $summary = null;
        foreach (($this->packages)()->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('order_adjuster') as $declaration) {
                if (!ScriptRunner::has($declaration, 'take')) {
                    continue;
                }
                $summary ??= $this->orders->find($order) ?? throw new \LogicException(\sprintf('The order %d is being placed and cannot be read.', $order));
                $made = self::madeBy($summary, $declaration['name'] ?? $loaded->slug);
                if ($made === []) {
                    continue;
                }
                $why = $this->ask($loaded, $declaration, ['number' => $summary->number, 'customer_id' => $summary->customerId, 'currency' => $summary->currency, 'test' => $summary->test, 'adjustments' => $made]);
                if ($why !== null) {
                    return $why;
                }
            }
        }

        return null;
    }

    /**
     * @param array{functions: array<string, string>, ...} $declaration
     * @param array<string, mixed>                          $order
     */
    private function ask(Dto\LoadedPackage $loaded, array $declaration, array $order): ?string
    {
        try {
            return $this->runner->runWithin($loaded, ScriptRunner::method($declaration, 'take'), [$order], static fn(mixed $answer): ?string => $answer === null || \is_string($answer)
                ? $answer
                : throw new ScriptError('"take" answers null, or text that says why the order cannot be placed.'));
        } catch (HandlerFailed $e) {
            if ($e->kind === HandlerFailed::REFUSED) {
                return $e->getMessage();
            }

            throw $e;
        }
    }

    /**
     * What the adjuster changed the order's prices by: the shares of one change put together again.
     *
     * @return list<array{label: string, amount: Money, reason: ?string}>
     */
    private static function madeBy(OrderSummary $order, string $adjuster): array
    {
        $made = [];
        foreach ($order->lines as $line) {
            foreach ($line->adjustments as $adjustment) {
                if ($adjustment['kind'] !== 'adjuster' || $adjustment['source'] !== $adjuster) {
                    continue;
                }
                $key = serialize([$adjustment['label'], $adjustment['reason']]);
                $amount = Money::of($adjustment['amount']);
                $made[$key] = ['label' => $adjustment['label'], 'amount' => isset($made[$key]) ? $made[$key]['amount']->add($amount) : $amount, 'reason' => $adjustment['reason']];
            }
        }

        return array_values($made);
    }
}
