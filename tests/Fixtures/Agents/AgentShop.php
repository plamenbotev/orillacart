<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\AgentOrders;
use OrillaCart\Agents\Application\AgentTotals;
use OrillaCart\Agents\Application\PlatformProfiles;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Shipping\Application\ShipmentTracking;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Ordering\FakeOrderLinks;

/** A shop that sells through shoppers' agents: a bottle (10) and a cork (11), the agents' sessions and their orders. */
final class AgentShop
{
    public readonly TestShop $shop;
    public readonly AgentCheckouts $checkouts;
    public readonly AgentOrders $orders;
    public readonly InMemoryAgentCheckouts $sessions;
    public readonly CountingAgentActivityLog $activity;
    public readonly AgentEndpoints $endpoints;
    /** What the fake translations put before a sentence: the language the request is answered in. */
    public string $language = '';

    public function __construct()
    {
        $this->shop = new TestShop(shippingMethods: [new TestShipMethod()]);
        $this->shop->content->add(10, 'Bottle');
        $this->shop->products->save(10, new SaveProduct('3', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(11, 'Cork');
        $this->shop->products->save(11, new SaveProduct('1', weight: '1', stockMode: 'always_available'));
        $links = new FakeOrderLinks($this->shop->receipts);
        $this->endpoints = new class implements AgentEndpoints {
            public function profile(): string
            {
                return 'https://shop.example/.well-known/ucp';
            }

            public function rest(): string
            {
                return 'https://shop.example/ucp';
            }

            public function mcp(): string
            {
                return 'https://shop.example/mcp';
            }

            public function shop(): string
            {
                return 'https://shop.example/';
            }

            public function product(int $productId): string
            {
                return 'https://shop.example/?p=' . $productId;
            }

            public function continueUrl(string $handoverId): string
            {
                return 'https://shop.example/continue/' . $handoverId;
            }
        };
        $translations = new class (fn(): string => $this->language) implements Translations {
            /** @param \Closure(): string $language put before every translated sentence */
            public function __construct(private \Closure $language) {}

            public function text(Text|string $text): string
            {
                return ($this->language)() . (\is_string($text) ? $text : Text::format($text->template, $text->values));
            }

            public function message(string $template, array $parameters = [], ?int $count = null): string
            {
                return $template;
            }

            public function word(string $text, string $context = ''): string
            {
                return $text;
            }

            public function plural(string $single, string $plural, int $count, string $context = ''): string
            {
                return $count === 1 ? $single : $plural;
            }
        };
        $totals = new AgentTotals($translations, new ShopMoneyText($this->shop->settingsService));
        $this->checkouts = new AgentCheckouts(
            $this->sessions = new InMemoryAgentCheckouts($this->shop->transactions),
            $this->shop->cartReads,
            $this->shop->cartAdding,
            $this->shop->cartClearing,
            $this->shop->checkoutSummary,
            $this->shop->catalog,
            $this->shop->currencies,
            $links,
            $this->endpoints,
            $translations,
            $this->shop->clock,
            $this->shop->orders,
            $this->shop->events,
            $this->activity = new CountingAgentActivityLog(),
            $this->shop->customers,
            $this->shop->transactions,
            $totals,
        );
        // The shop's transactions, so a record written outside one is refused (PLAN 1190).
        $this->activity->transactions = $this->shop->transactions;
        $this->orders = new AgentOrders($this->sessions, $this->shop->orders, new ShipmentTracking($this->shop->consignmentRecords, $this->shop->orders), $this->shop->refunds, $links, $totals);
    }

    /** What the owner chose: whether agents buy here, only by signed requests, and which platforms'. */
    public bool $on = true;
    public bool $signedOnly = false;
    /** @var AgentCommerceSwitch::ANY|AgentCommerceSwitch::ONLY|AgentCommerceSwitch::EXCEPT */
    public string $which = AgentCommerceSwitch::ANY;
    /** @var list<string> */
    public array $platforms = [];
    /** @var list<array<string, mixed>> the keys every platform's profile publishes */
    public array $keys = [];

    /** The rate orders ship by: 5. */
    private ?string $rate = null;

    public function switch(): AgentCommerceSwitch
    {
        return new class ($this) implements AgentCommerceSwitch {
            public function __construct(private readonly AgentShop $chosen) {}

            public function on(): bool
            {
                return $this->chosen->on;
            }

            public function set(bool $on): void {}

            public function signaturesRequired(): bool
            {
                return $this->chosen->signedOnly;
            }

            public function requireSignatures(bool $required): void {}

            public function whichPlatforms(): string
            {
                return $this->chosen->which;
            }

            public function namedPlatforms(): array
            {
                return $this->chosen->platforms;
            }

            public function choosePlatforms(string $which, array $hosts): void {}
        };
    }

    /** Every platform's profile: every capability, order updates sent to it, and the keys. */
    public function profiles(): PlatformProfiles
    {
        return new class ($this) implements PlatformProfiles {
            public function __construct(private readonly AgentShop $published) {}

            public function fetch(string $url): array
            {
                $capabilities = array_fill_keys(array_keys(Ucp::CAPABILITIES), [['version' => Ucp::VERSION]]);
                $capabilities[Ucp::ORDER] = [['version' => Ucp::VERSION, 'config' => ['webhook_url' => 'https://agent.example/orders']]];

                return ['version' => Ucp::VERSION, 'capabilities' => $capabilities];
            }

            public function keys(string $url, bool $anew = false): array
            {
                return $this->published->keys;
            }
        };
    }

    /** The session an answer is of, as it is kept. */
    public function session(string $id): AgentCheckout
    {
        return $this->sessions->find($id) ?? throw new \LogicException('There is no such session.');
    }

    /**
     * A paid order the shop holds, shipped for 5, of these products and how many of each.
     *
     * @param array<int, int> $items
     */
    public function order(array $items, bool $test = false, ?int $customerId = null): int
    {
        $this->rate ??= 'rate:' . $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Parcels', '5')]))->rates[0]->id;
        $lines = array_map(static fn(int $product, int $quantity): EditedItem => new EditedItem($product, $quantity), array_keys($items), $items);

        return $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), $lines, customerId: $customerId, shippingOption: $this->rate, paid: true, test: $test), 7)->number;
    }
}
