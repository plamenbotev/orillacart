<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Notifications\Application\EmailSettingsService;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;

/**
 * The emails the customer wants.
 */
final readonly class AccountEmailChoicesBlock extends CustomerPartBlock
{
    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private Newsletter $newsletter,
        private EmailSettingsService $emails,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-email-choices';
    }

    protected function read(): array
    {
        $newsletter = $this->account->customer()?->newsletter;
        $subscribed = $newsletter->subscribed ?? false;
        $pending = $newsletter->pending ?? false;

        return [
            // One who signed up can leave even after the shop stopped offering it.
            'newsletter' => $this->newsletter->offer() ?? ($subscribed || $pending ? __('The shop\'s newsletter', 'orillacart') : null),
            'subscribed' => $subscribed,
            'newsletter_pending' => $pending,
            'cart_reminders' => !\in_array(EmailKind::CartReminder->value, $this->emails->current()->disabled, true),
        ];
    }

    protected function sample(): array
    {
        return ['newsletter' => __('The shop\'s newsletter', 'orillacart'), 'subscribed' => true, 'newsletter_pending' => false, 'cart_reminders' => true];
    }
}
