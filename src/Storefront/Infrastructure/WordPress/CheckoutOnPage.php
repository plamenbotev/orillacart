<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Checkout\Application\Dto\CheckoutLineView;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\ShippingChoiceView;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Settings\Application\SettingsService;

/**
 * The checkout while the Checkout form block draws the blocks inside it, and which of its parts were drawn already.
 */
final class CheckoutOnPage implements PageData
{
    /** @var array<string, mixed>|null */
    private ?array $shown = null;

    /** @var array<string, true> */
    private array $drawn = [];

    private string $putBack = '';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AddressChoices $addresses,
        private readonly ShopLinks $links,
    ) {}

    /**
     * Draws the blocks of the checkout. A part an order needs that is not among them, whatever took it out (an
     * import, a script, a block hidden in the editor), is put back just above the order button, so that no
     * arrangement keeps the shop from taking orders.
     *
     * @param array<string, mixed>          $data   what shown() gives
     * @param list<string>                  $needed the blocks an order needs, the order button last
     * @param \Closure(): string            $draw   draws the page's blocks
     * @param \Closure(list<string>): string $blocks draws the blocks of these names
     */
    public function during(array $data, array $needed, \Closure $draw, \Closure $blocks): string
    {
        $before = [$this->shown, $this->drawn, $this->putBack];
        [$this->shown, $this->drawn, $this->putBack] = [$data, [], ''];
        try {
            $html = $draw();
            $missing = array_values(array_filter($needed, static fn(string $name): bool => !PartOfPage::isIn(substr($name, \strlen('orillacart/')), $html)));
            if ($missing === []) {
                return $html;
            }
            $this->drawn = [];
            $putBack = $blocks($missing);
            if (\in_array(end($needed), $missing, true)) {
                return $html . $putBack;
            }
            [$this->drawn, $this->putBack] = [[], $putBack];

            return $draw();
        } finally {
            [$this->shown, $this->drawn, $this->putBack] = $before;
        }
    }

    /** Whether the part of this name is to be drawn: once in a checkout, always as an example. */
    public function draws(string $name): bool
    {
        if ($this->shown === null) {
            return true;
        }
        $first = !isset($this->drawn[$name]);
        $this->drawn[$name] = true;

        return $first;
    }

    /** The parts the page left out, for the order button to show above it. */
    public function putBack(): string
    {
        return $this->putBack;
    }

    /**
     * summary: the priced cart; trial: whether the page is a copy to look at, which takes no order (PageTrial); email; billing and shipping: the addresses to start from; address_checks: whether
     * add-ons check addresses before the order is placed; address_known: whether the summary had a country;
     * ship_elsewhere; countries; states: {country: [states]}; logged_in; accounts: optional, required or disabled;
     * saved_addresses: the logged-in customer's address book; cart_reminders: whether the shop reminds customers who
     * ask of a cart they leave at checkout; remind_ticked: whether its box starts ticked; newsletter: the words of
     * the newsletter's box, when the shop offers one and the customer is not subscribed; newsletter_pending: the
     * customer signed up and has yet to confirm it; login_url; links: the shop's pages; exemption_states: the states
     * a tax exemption may hold in, when the customer may send one; legal: accept_terms, whether the customer must
     * tick that they accept the terms of sale, ask_downloads_now, whether buyers of downloads must tick that they get
     * them at once and lose the right to withdraw, the addresses of the terms, withdrawal and delivery pages (null for
     * none published), and button, the words of the order button (place_order, buy_now, order_and_pay); example:
     * set for the editor's example, where no slot is printed.
     */
    public function shown(): ?array
    {
        return $this->shown;
    }

    public function example(): array
    {
        $settings = $this->settings->current();
        $address = ['country' => $settings->shopCountry, 'state' => $settings->shopState];

        return [
            'example' => true,
            'summary' => new CheckoutView(
                [
                    new CheckoutLineView(__('An example product', 'orillacart'), [], 2, '20', '40', '0'),
                    new CheckoutLineView(__('Another product', 'orillacart'), [], 1, '15', '15', '0'),
                ],
                true,
                [new ShippingChoiceView('example', __('Delivery', 'orillacart'), __('Standard', 'orillacart'), '5', '0', '5')],
                'example',
                true,
                [new PaymentOptionView('example', __('Bank transfer', 'orillacart'), '')],
                [],
                '55',
                '0',
                '5',
                '0',
                '60',
                $settings->currency,
                'optional',
                paymentMethod: 'example',
                amountDue: '60',
            ),
            'email' => '',
            'billing' => $address,
            'shipping' => $address,
            'address_known' => true,
            'ship_elsewhere' => false,
            'logged_in' => false,
            'accounts' => 'optional',
            'saved_addresses' => [],
            'cart_reminders' => false,
            'newsletter' => null,
            'login_url' => '',
            'links' => $this->links->pages(),
            'legal' => ['accept_terms' => true, 'ask_downloads_now' => false, 'terms' => null, 'withdrawal' => null, 'delivery' => null, 'button' => 'place_order'],
        ] + $this->addresses->all();
    }
}
