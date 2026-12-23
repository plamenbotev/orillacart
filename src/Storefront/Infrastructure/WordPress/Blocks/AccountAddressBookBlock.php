<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Customers\Application\AddressBook;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\AddressChoices;

/**
 * The customer's saved addresses.
 */
final readonly class AccountAddressBookBlock extends CustomerPartBlock
{
    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private AddressChoices $addresses,
        private SettingsService $settings,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-address-book';
    }

    protected function read(): array
    {
        return $this->choices($this->account->customer()->shippingAddress->country ?? null);
    }

    protected function sample(): array
    {
        $address = new AddressData(__('Example', 'orillacart'), __('Customer', 'orillacart'), '1 Main Street', 'Springfield', '12345', $this->settings->current()->shopCountry ?? 'US', '+1 555 010 0000');

        return ['customer' => ['addresses' => [['id' => 'example', 'address' => $address, 'billing' => true, 'shipping' => true]]]] + $this->choices(null);
    }

    /**
     * @return array<string, mixed>
     */
    private function choices(?string $country): array
    {
        return ['max_addresses' => AddressBook::MAX_ADDRESSES, 'default_country' => $country ?? $this->settings->current()->shopCountry] + $this->addresses->all();
    }
}
