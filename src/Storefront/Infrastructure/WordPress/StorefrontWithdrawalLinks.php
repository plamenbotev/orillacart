<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Settings\Application\LegalSettingsService;

/** An order's withdrawal opens on the shop's withdrawal page (?orillacart_withdrawal=TOKEN), or the home page without one. */
final readonly class StorefrontWithdrawalLinks implements WithdrawalLinks
{
    public const string QUERY = 'orillacart_withdrawal';
    /** Names an order of the logged-in customer's, for the page to show its items (?orillacart_withdrawal_order=NUMBER). */
    public const string ORDER_QUERY = 'orillacart_withdrawal_order';

    public function __construct(
        private LegalSettingsService $legal,
        private ShopLinks $links,
    ) {}

    public function url(#[\SensitiveParameter] string $token): string
    {
        // In the language the email is written in (design 51).
        $page = $this->links->pageUrl($this->legal->current()->withdrawalForm) ?? home_url('/');

        return add_query_arg(self::QUERY, rawurlencode($token), $page);
    }
}
