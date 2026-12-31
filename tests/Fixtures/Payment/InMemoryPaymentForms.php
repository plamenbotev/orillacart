<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Dto\PaymentForm;
use OrillaCart\Payment\Application\PaymentForms;

final class InMemoryPaymentForms implements PaymentForms
{
    public bool $refuse = false;
    public ?\Throwable $failure = null;

    /** @var array<string, PaymentForm> */
    private array $forms = [];

    public function keep(PaymentForm $form): ?string
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        if ($this->refuse) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $this->forms[$token] = $form;

        return 'https://shop.test/?' . self::TOKEN . '=' . $token;
    }

    public function find(#[\SensitiveParameter] string $token): ?PaymentForm
    {
        return $this->forms[$token] ?? null;
    }

    /** The form at the address a customer was sent to. */
    public function at(?string $url): ?PaymentForm
    {
        parse_str((string) parse_url((string) $url, \PHP_URL_QUERY), $query);
        $token = $query[self::TOKEN] ?? null;

        return \is_string($token) ? $this->find($token) : null;
    }
}
