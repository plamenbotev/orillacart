<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * WordPress's log-in on the account page.
 */
final readonly class AccountLoginBlock extends VisitorPartBlock
{
    public static function name(): string
    {
        return 'orillacart/account-login';
    }

    protected function read(): array
    {
        return self::logIn((string) get_permalink());
    }

    protected function sample(): array
    {
        return self::logIn('');
    }

    /**
     * login_form (HTML); lost_password_url.
     *
     * @return array<string, string>
     */
    private static function logIn(string $here): array
    {
        return [
            // The theme's button style for WordPress's login button, like the shop's own buttons.
            'login_form' => str_replace('class="button button-primary"', 'class="button button-primary wp-element-button"', (string) wp_login_form(['echo' => false, 'redirect' => $here, 'form_id' => 'orillacart-login', 'remember' => true])),
            'lost_password_url' => wp_lostpassword_url($here),
        ];
    }
}
