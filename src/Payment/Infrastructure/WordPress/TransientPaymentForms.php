<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\WordPress;

use OrillaCart\Payment\Application\Dto\PaymentForm;
use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\WordPress\Transients;

/** The forms as transients, under the token's hash: who reads the database cannot open one. */
final readonly class TransientPaymentForms implements PaymentForms
{
    private const string KEY = 'orillacart_payform_';

    public function keep(PaymentForm $form): ?string
    {
        $token = bin2hex(random_bytes(32));
        if (!Transients::keep(self::KEY . IssuedTokens::digest($token), ['action' => $form->action, 'fields' => $form->fields], self::SECONDS)) {
            return null;
        }

        return add_query_arg(self::TOKEN, $token, home_url('/'));
    }

    public function find(#[\SensitiveParameter] string $token): ?PaymentForm
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return null;
        }
        $kept = get_transient(self::KEY . IssuedTokens::digest($token));
        if (!\is_array($kept) || !\is_string($kept['action'] ?? null) || !\is_array($kept['fields'] ?? null)) {
            return null;
        }
        $fields = [];
        foreach ($kept['fields'] as $name => $value) {
            if (!\is_string($value)) {
                return null;
            }
            $fields[(string) $name] = $value;
        }

        return new PaymentForm($kept['action'], $fields);
    }
}
