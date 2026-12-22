<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress\Hooks;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Packages\Application\ExtensionJobHandler;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * `on order_placed fn(event)`: the shop's public events (the `orillacart_<event>` actions, fired after the
 * commit) each push a job per extension that listens, with the event's arguments; the handler runs in the
 * `extensions` lane, never in the request that fired the event. An add-on's own event is heard the same way, as
 * `on addon_<name>`.
 */
#[AsHook('orillacart_agent_checkout_completed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_cart_item_added', method: 'heard', arguments: 5)]
#[AsHook('orillacart_cart_item_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_cart_item_removed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_catalog_items_removed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_credit_note_issued', method: 'heard', arguments: 5)]
#[AsHook('orillacart_customer_deleted', method: 'heard', arguments: 5)]
#[AsHook('orillacart_customer_registered', method: 'heard', arguments: 5)]
#[AsHook('orillacart_invoice_issued', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_deleted', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_needs_attention', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_note_added', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_paid', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_placed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_ready_for_pickup', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_refunded', method: 'heard', arguments: 5)]
#[AsHook('orillacart_order_status_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_price_rules_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_product_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_return_status_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_settings_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_shipment_booked', method: 'heard', arguments: 5)]
#[AsHook('orillacart_shipment_delivered', method: 'heard', arguments: 5)]
#[AsHook('orillacart_stock_changed', method: 'heard', arguments: 5)]
#[AsHook('orillacart_tax_rates_changed', method: 'heard', arguments: 5)]
#[AsHook('wp_loaded', method: 'listen')]
final readonly class ScriptedEvents
{
    public const string PREFIX = 'orillacart_';

    public function __construct(private PackageService $packages, private Jobs $jobs, private InstalledExtensions $extensions) {}

    /** The add-ons' own events the extensions name; one no active add-on declares never comes. */
    public function listen(): void
    {
        $events = [];
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                $event = $declaration['words'][0] ?? '';
                if (str_starts_with($event, AddOnEvent::PREFIX)) {
                    $events[$event] = true;
                }
            }
        }
        foreach (array_keys($events) as $event) {
            $this->extensions->hear(substr($event, \strlen(AddOnEvent::PREFIX)), $this->heard(...));
        }
    }

    public function heard(mixed ...$arguments): void
    {
        $action = current_action();
        if (!\is_string($action) || !str_starts_with($action, self::PREFIX)) {
            return;
        }
        $event = substr($action, \strlen(self::PREFIX));
        $plain = array_values(array_map(static fn(mixed $argument): mixed => \is_scalar($argument) || $argument === null || \is_array($argument) ? $argument : (string) json_encode($argument), $arguments));
        $named = str_starts_with($event, AddOnEvent::PREFIX) ? $this->declared($event, $plain) : self::named($event, $plain);
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                if (($declaration['words'][0] ?? null) !== $event || $declaration['handler'] === null) {
                    continue;
                }
                $this->jobs->push(ExtensionJobHandler::TYPE, ['extension' => $loaded->slug, ExtensionJobHandler::DECLARED => ExtensionJobHandler::declared($loaded->manifest, $declaration), 'arguments' => [['event' => $event, 'arguments' => $plain] + $named], 'what' => 'on ' . $event]);
            }
        }
    }

    /**
     * The values of an add-on's event by the names it declared.
     *
     * @param list<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function declared(string $event, array $arguments): array
    {
        $declared = array_find($this->extensions->addOnEvents(), static fn(EventDeclaration $declared): bool => AddOnEvent::PREFIX . $declared->name === $event);
        $names = array_keys($declared->values ?? []);

        return \count($names) === \count($arguments) ? array_combine($names, $arguments) : [];
    }

    /**
     * The first argument by a name a script would guess: the order's number, the product's id.
     *
     * @param list<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function named(string $event, array $arguments): array
    {
        $first = $arguments[0] ?? null;
        if (preg_match('/^(order|shipment|return|invoice|credit_note)_/', $event) === 1 || $event === 'agent_checkout_completed') {
            return ['order' => $first];
        }
        if (str_starts_with($event, 'customer_')) {
            return ['customer' => $first];
        }
        if (str_starts_with($event, 'product_') || str_starts_with($event, 'stock_')) {
            return ['product' => $first];
        }
        if (str_starts_with($event, 'cart_')) {
            return ['cart' => $first];
        }

        return [];
    }
}
