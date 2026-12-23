<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\KeptTokens;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontAccountLinks;

/**
 * The customer's account page (design 86): one block for visitors, with the ways in, and one for customers, with
 * their sections, of which the page shows the one that holds.
 */
final readonly class AccountBlock implements HoldsBlocks
{
    public function __construct(
        private AccountOnPage $account,
        private Shopper $shopper,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/account';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountVisitorBlock::name(), AccountCustomerBlock::name());
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $customerId = $this->shopper->customerId();
        // From the link in the email, kept in the browser since it was opened (KeptTokens).
        $token = $customerId === null ? KeptTokens::token(StorefrontAccountLinks::CONFIRM_QUERY) : null;
        if ($token !== null && preg_match('/^[a-f0-9]{64}\z/', $token) === 1) {
            return $this->templates->render('storefront/_account_confirm.html.twig', ['confirm_token' => $token]);
        }

        return $this->account->during($customerId, fn(): string => $this->templates->render('storefront/_account.html.twig', [
            'inside' => $context->state($customerId === null ? AccountVisitorBlock::name() : AccountCustomerBlock::name(), $this->layout()),
            ...$this->account->shown() ?? [],
        ]));
    }
}
