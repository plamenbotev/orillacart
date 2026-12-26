<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Order\OrderAction;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `order_action "id" { label; fn available(order); fn run(order) }`: a button on the order; run answers what to tell the manager. */
final class ScriptedOrderAction extends ScriptedProvider implements OrderAction
{
    public function label(): string
    {
        $label = $this->declaration['props']['label'] ?? null;

        return \is_string($label) ? $this->loaded->word($label) : $this->title();
    }

    public function isAvailable(OrderSummary $order): bool
    {
        if (!$this->has('available')) {
            return true;
        }
        try {
            return $this->call('available', [Values::order($order)], Ops::truthy(...));
        } catch (HandlerFailed) {
            return false;
        }
    }

    public function run(OrderSummary $order): string
    {
        try {
            return $this->call('run', [Values::order($order)], Values::text(...));
        } catch (HandlerFailed $e) {
            return $e->getMessage();
        }
    }
}
