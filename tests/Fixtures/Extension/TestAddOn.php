<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Cart\CartRefusal;
use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\Catalog\FindsProducts;
use OrillaCart\Extension\Catalog\ProductFilter;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Order\FindsOrders;
use OrillaCart\Extension\Order\OrderAction;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderFilter;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Pricing\PriceQuery;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Extension\Staff\StaffRight;

/**
 * An add-on, registered on orillacart_extensions as another plugin would be: a gateway and a shipping method of
 * its own, a checkout field, a price adjuster (off until a test
 * sets a price), a cart rule (at most 50 of an item), an order action (which marks the order exported) and an order column,
 * an order filter and search, a product filter and search, routes and an admin screen with a staff right of its own
 * (RoutingAddOn), routes that answer files, redirects and the assistant (ToolingAddOn),
 * words to translate (WordyAddOn), an event webhooks may tell of, and a say before the shop's changes (AskedAddOn).
 */
final class TestAddOn
{
    /** The price the adjuster gives every product while set. */
    public static ?string $price = null;
    /** @var array<string, list<int>> the products the barcode search finds, by barcode */
    public static array $barcodes = [];
    /** The registry, for tests marking products as the add-on would. */
    public static ?Registry $registry = null;

    public static function register(Registry $registry): void
    {
        $registry->keepsNoPersonalData();
        $registry->paymentGateway(new TestPayGateway());
        $registry->shippingMethod(new TestShipMethod());
        $registry->checkoutField(new CheckoutField('gift_note', 'Gift note', CheckoutField::TEXTAREA, CheckoutField::ORDER, help: 'We print it on a card.'));
        $registry->priceAdjuster(new class implements PriceAdjuster {
            public function id(): string
            {
                return 'test_price';
            }

            public function adjust(PriceQuery $query): ?string
            {
                return TestAddOn::$price;
            }
        });
        $registry->cartRule(new class implements CartRule {
            public function id(): string
            {
                return 'test_limit';
            }

            public function check(CheckedCart $cart): array
            {
                return array_values(array_map(
                    static fn(CheckedLine $line): CartRefusal => CartRefusal::line($line->id, 'At most 50 of an item.'),
                    array_filter($cart->lines, static fn(CheckedLine $line): bool => $line->quantity > 50),
                ));
            }
        });
        $registry->orderAction(new class ($registry) implements OrderAction {
            public function __construct(private Registry $registry) {}

            public function id(): string
            {
                return 'test_export';
            }

            public function label(): string
            {
                return 'Export';
            }

            public function isAvailable(OrderSummary $order): bool
            {
                return $order->status !== 'cancelled';
            }

            public function run(OrderSummary $order): string
            {
                // Reads the order again, as an add-on reacting to orillacart_order_placed would.
                $again = $this->registry->orders()->find($order->number);
                $this->registry->orders()->mark($order->number, 'test_exported');

                return \sprintf('Exported #%d for %s.', $order->number, $again?->email);
            }
        });
        if ($registry->version() >= 4) {
            $registry->orderColumn(new class implements OrderColumn {
                public function id(): string
                {
                    return 'test_warehouse';
                }

                public function label(): string
                {
                    return 'Warehouse';
                }

                public function value(OrderSummary $order): string
                {
                    return 'W-' . $order->number;
                }
            });
        }
        if ($registry->version() >= 8) {
            self::$registry = $registry;
            $registry->orderFilter(new class implements OrderFilter {
                public function id(): string
                {
                    return 'test_exported';
                }

                public function label(): string
                {
                    return 'Exported';
                }
            });
            // The warehouse's reference of an order: "EXP-" and its number.
            $registry->orderSearch(new class implements FindsOrders {
                public function id(): string
                {
                    return 'test_references';
                }

                public function findOrders(string $text): array
                {
                    return preg_match('/^EXP-(\d+)$/', $text, $found) === 1 ? [(int) $found[1]] : [];
                }
            });
            $registry->productFilter(new class implements ProductFilter {
                public function id(): string
                {
                    return 'test_marketplace';
                }

                public function label(): string
                {
                    return 'On the marketplace';
                }
            });
            $registry->productSearch(new class implements FindsProducts {
                public function id(): string
                {
                    return 'test_barcodes';
                }

                public function findProducts(string $text): array
                {
                    return TestAddOn::$barcodes[$text] ?? [];
                }
            });
        }
        if ($registry->version() >= 41) {
            $registry->staffRight(new StaffRight('test_bookings', 'Bookings', 'Cancels test bookings.'));
            $registry->add(RoutingAddOn::class, static fn(): RoutingAddOn => new RoutingAddOn());
        }
        if ($registry->version() >= 42) {
            $registry->event(new EventDeclaration('test_booked', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int'], webhook: true));
            $registry->event(new EventDeclaration('test_lost', 'An appointment was lost.', ['appointment' => 'int']));
            $registry->words(new WordyAddOn());
            $registry->add(ToolingAddOn::class, static fn(): ToolingAddOn => new ToolingAddOn());
            $registry->route(new Route('GET', '/test-shop/run-time', Access::Anyone), static fn(Request $request): array => ['method' => $request->method]);
            $registry->assistantText(new AssistantText('test-shop://guide', 'test_shop_guide', 'How bookings work', 'Read before moving bookings.', static fn(): string => '# Bookings'));
            $registry->add(AskedAddOn::class, static fn(): AskedAddOn => new AskedAddOn());
            $registry->adminScreen(new AdminScreen('test_bookings', 'Bookings & <b>tables</b>', 'test_bookings', plugins_url('test-shop/bookings.js'), ['wp-element', 'wp-api-fetch'], '1.2', plugins_url('test-shop/bookings.css'), 'Tables <3'));
            $registry->adminScreen(new AdminScreen('test_rates', 'Rates of the test', Access::ViewSettings, plugins_url('test-shop/rates.js'), menuTitle: 'Rates', settings: true));
        }
        if ($registry->version() >= 24) {
            $registry->siteBlock(new class implements \OrillaCart\Extension\Storefront\SiteBlock {
                public function id(): string
                {
                    return 'test_banner';
                }

                public function title(): string
                {
                    return 'Test banner';
                }

                public function description(): string
                {
                    return 'A line of text.';
                }

                public function settings(): array
                {
                    return [
                        new \OrillaCart\Extension\Setting('heading', 'Heading'),
                        new \OrillaCart\Extension\Setting('times', 'Times', \OrillaCart\Extension\Setting::NUMBER),
                        new \OrillaCart\Extension\Setting('loud', 'Loud', \OrillaCart\Extension\Setting::BOOLEAN),
                        new \OrillaCart\Extension\Setting('tone', 'Tone', \OrillaCart\Extension\Setting::CHOICE, choices: ['warm' => 'Warm', 'cool' => 'Cool']),
                        new \OrillaCart\Extension\Setting('key', 'Key', \OrillaCart\Extension\Setting::SECRET),
                    ];
                }

                public function render(array $settings): string
                {
                    return '<p class="test-banner">' . esc_html((string) wp_json_encode($settings)) . '</p>';
                }
            });
            $registry->templateFilter(new class implements \OrillaCart\Extension\Storefront\TemplateFilter {
                public function name(): string
                {
                    return 'shout';
                }

                public function apply(mixed $value, array $arguments): mixed
                {
                    return strtoupper(\is_string($value) ? $value : '') . str_repeat('!', \is_int($arguments[0] ?? null) ? $arguments[0] : 1);
                }

                public function isHtml(): bool
                {
                    return false;
                }
            });
            $registry->untrustedTemplates(new class implements \OrillaCart\Extension\Storefront\UntrustedTemplateFolders {
                public function folders(): array
                {
                    $folder = getenv('ORILLACART_TEST_UNTRUSTED_TEMPLATES');

                    return \is_string($folder) && $folder !== '' ? [$folder] : [];
                }
            });
        }
    }
}
