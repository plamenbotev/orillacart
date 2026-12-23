<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Application\Dto\CustomerView;
use OrillaCart\Storefront\Application\LinkedAssistants;
use OrillaCart\Storefront\Application\StorefrontSettingsService;
use OrillaCart\Storefront\Domain\WishlistPolicy;
use OrillaCart\Tax\Application\ExemptionCertificates;

/**
 * The customer's account while the Customer account block draws the blocks inside it: who views it, the section they
 * chose (?section=…, or ?order=ID for one order) and the ways to the others. What a section shows is read by its own
 * part.
 */
final class AccountOnPage implements PageData
{
    /** The sections there always are; the rest while they have something to show. */
    private const array ALWAYS = ['orders', 'order', 'downloads', 'addresses', 'emails'];

    /** @var array<string, mixed>|null */
    private ?array $shown = null;

    private ?CustomerView $customer = null;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly ShopLinks $links,
        private readonly StorefrontSettingsService $storefront,
        private readonly ExemptionCertificates $certificates,
        private readonly LinkedAssistants $assistants,
    ) {}

    /**
     * @param int|null          $customerId null for a visitor
     * @param \Closure(): string $draw       draws the blocks, which read the account with shown()
     */
    public function during(?int $customerId, \Closure $draw): string
    {
        $before = [$this->shown, $this->customer];
        $this->customer = $customerId === null ? null : $this->customers->account($customerId);
        $this->shown = $this->customer === null ? ['section' => null, 'me' => null] + $this->waysIn() : $this->ofCustomer($this->customer, (string) get_permalink());
        try {
            return $draw();
        } finally {
            [$this->shown, $this->customer] = $before;
        }
    }

    /**
     * For a visitor. accounts: optional, required or disabled; link_expired:
     * sent here from a way back to an order that expired. For a customer. customer (with its address book); assistants:
     * those linked to the account (design 76); tax_exemptions and wishlist: whether there are such sections; urls:
     * {orders, downloads, addresses, emails, assistants, wishlist, tax_exemptions, logout}. For both. section: the one
     * shown, null for a visitor; me: who is viewing {id, email, first_name, last_name}, for the add-ons' account_after
     * slot; links: the shop's pages.
     */
    public function shown(): ?array
    {
        return $this->shown;
    }

    /** The customer whose account is drawn; null for a visitor, and while none is. */
    public function customer(): ?CustomerView
    {
        return $this->customer;
    }

    /** Whether the page of a visitor is drawn: the ways in. */
    public function isVisitors(): bool
    {
        return $this->shown !== null && $this->customer === null;
    }

    public function section(): ?string
    {
        $section = $this->shown['section'] ?? null;

        return \is_string($section) ? $section : null;
    }

    public function example(): array
    {
        $urls = array_fill_keys(['orders', 'downloads', 'addresses', 'emails', 'assistants', 'wishlist', 'tax_exemptions', 'logout'], '#');

        return [
            'customer' => null,
            'assistants' => [['id' => 0, 'platform' => 'assistant.example', 'scopes' => ['dev.ucp.shopping.order:read'], 'linked_at' => '2026-01-15T10:00:00+00:00', 'last_used_at' => null]],
            'tax_exemptions' => true,
            'wishlist' => $this->storefront->current()->wishlist !== WishlistPolicy::Off,
            'urls' => $urls,
            'section' => 'orders',
            'me' => null,
        ] + $this->waysIn();
    }

    /**
     * @return array<string, mixed>
     */
    private function waysIn(): array
    {
        return [
            'accounts' => $this->customers->accountMode(),
            // Sent here from a way back to an order that expired, such as a payment provider's long after.
            'link_expired' => ($_GET[StorefrontOrderLinks::LOOKUP_QUERY] ?? null) === 'expired',
            'links' => $this->links->pages(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ofCustomer(CustomerView $customer, string $here): array
    {
        $wishlist = $this->storefront->current()->wishlist !== WishlistPolicy::Off;
        // Customers who sent certificates still see them when the shop no longer takes new ones.
        $taxExemptions = $this->certificates->accepts() || $this->certificates->mine($customer->id) !== [];
        // Shown while the customer linked one.
        $assistants = $this->assistants->ofCustomer($customer->id);
        $sections = [...self::ALWAYS, ...($assistants === [] ? [] : ['assistants']), ...($wishlist ? ['wishlist'] : []), ...($taxExemptions ? ['tax-exemptions'] : [])];
        $asked = \is_string($_GET['section'] ?? null) ? sanitize_key($_GET['section']) : 'orders';
        $url = static fn(string $section): string => add_query_arg('section', $section, $here);

        return [
            'customer' => $customer,
            'assistants' => $assistants,
            'tax_exemptions' => $taxExemptions,
            'wishlist' => $wishlist,
            'urls' => [
                'orders' => $here,
                'downloads' => $url('downloads'),
                'addresses' => $url('addresses'),
                'emails' => $url('emails'),
                'assistants' => $url('assistants'),
                'wishlist' => $url('wishlist'),
                'tax_exemptions' => $url('tax-exemptions'),
                // wp_logout_url() returns the address escaped for HTML (&amp;); the template escapes it.
                'logout' => html_entity_decode(wp_logout_url($here), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ],
            'section' => self::orderAsked() > 0 ? 'order' : (\in_array($asked, $sections, true) ? $asked : 'orders'),
            'me' => ['id' => $customer->id, 'email' => $customer->email, 'first_name' => $customer->firstName, 'last_name' => $customer->lastName],
            'links' => $this->links->pages(),
        ];
    }

    /** The number of the order the address asks for; 0 for none. */
    public static function orderAsked(): int
    {
        return self::number('order');
    }

    public static function number(string $name): int
    {
        $value = $_GET[$name] ?? null;

        return \is_string($value) && ctype_digit($value) ? (int) $value : 0;
    }
}
