<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Extension\Event\OnAddOnEvent;
use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Event\ShopEvent;
use OrillaCartExtensions\Packages\Application\AddOnEventReference;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\PackageService;

/**
 * `on order_placed fn(event)`: the shop's public events, told after the commit, each push a job per extension that
 * listens, with the event's arguments; the handler runs in the background, never in the request the event happened in.
 * An add-on's own event is heard the same way, as `on addon_<name>`.
 */
final readonly class ScriptedEvents
{
    /** Before the name of the WordPress action of each. */
    private const string PREFIX = 'orillacart_';

    public function __construct(private PackageService $packages, private Jobs $jobs) {}

    #[OnEvent(ShopEvent::AgentCheckoutCompleted)]
    #[OnEvent(ShopEvent::CartItemAdded)]
    #[OnEvent(ShopEvent::CartItemChanged)]
    #[OnEvent(ShopEvent::CartItemRemoved)]
    #[OnEvent(ShopEvent::CatalogItemsRemoved)]
    #[OnEvent(ShopEvent::CreditNoteIssued)]
    #[OnEvent(ShopEvent::CustomerDeleted)]
    #[OnEvent(ShopEvent::CustomerRegistered)]
    #[OnEvent(ShopEvent::InvoiceIssued)]
    #[OnEvent(ShopEvent::NewsletterChanged)]
    #[OnEvent(ShopEvent::OrderChanged)]
    #[OnEvent(ShopEvent::OrderDeleted)]
    #[OnEvent(ShopEvent::OrderNeedsAttention)]
    #[OnEvent(ShopEvent::OrderNoteAdded)]
    #[OnEvent(ShopEvent::OrderPaid)]
    #[OnEvent(ShopEvent::OrderPlaced)]
    #[OnEvent(ShopEvent::OrderReadyForPickup)]
    #[OnEvent(ShopEvent::OrderRefunded)]
    #[OnEvent(ShopEvent::OrderStatusChanged)]
    #[OnEvent(ShopEvent::PriceRulesChanged)]
    #[OnEvent(ShopEvent::ProductChanged)]
    #[OnEvent(ShopEvent::RecordFieldsChanged)]
    #[OnEvent(ShopEvent::ReturnStatusChanged)]
    #[OnEvent(ShopEvent::SettingsChanged)]
    #[OnEvent(ShopEvent::ShipmentBooked)]
    #[OnEvent(ShopEvent::ShipmentDelivered)]
    #[OnEvent(ShopEvent::StockChanged)]
    #[OnEvent(ShopEvent::TaxRatesChanged)]
    public function heard(mixed ...$arguments): void
    {
        $action = current_action();
        if (!\is_string($action) || !str_starts_with($action, self::PREFIX)) {
            return;
        }
        $event = substr($action, \strlen(self::PREFIX));
        $plain = array_values(array_map(static fn(mixed $argument): mixed => \is_scalar($argument) || $argument === null || \is_array($argument) ? $argument : (string) json_encode($argument), $arguments));
        $this->tell($event, $plain, self::named($event, $plain));
    }

    /** @param array<string, mixed> $values */
    #[OnAddOnEvent(OnAddOnEvent::ANY)]
    public function heardOfAddOn(string $event, array $values): void
    {
        $this->tell(AddOnEventReference::PREFIX . $event, array_values($values), $values);
    }

    /**
     * @param list<mixed>          $arguments in order
     * @param array<string, mixed> $named     what of them has a name
     */
    private function tell(string $event, array $arguments, array $named): void
    {
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                if (($declaration['words'][0] ?? null) === $event && $declaration['handler'] !== null) {
                    $this->jobs->push(ExtensionWork::RUN, ExtensionWork::given($loaded, $declaration, 'on ' . $event, [['event' => $event, 'arguments' => $arguments] + $named]));
                }
            }
        }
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
        if ($event === 'record_fields_changed' && \is_string($first)) {
            return [$first => $arguments[1] ?? null];
        }
        if ($event === 'newsletter_changed') {
            return ['subscriber' => $first];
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
