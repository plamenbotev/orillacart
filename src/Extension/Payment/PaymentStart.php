<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Payment;

/**
 * How a gateway started a payment.
 */
final readonly class PaymentStart
{
    /** The most fields a form sent to a provider has, and the most bytes their names and values take together. */
    public const int MOST_FIELDS = 300;
    public const int MOST_BYTES = 65536;

    /** @param array<string, string>|null $fields */
    private function __construct(
        public ?string $redirectUrl,
        public ?string $reference,
        /** The fields the customer's browser posts to $redirectUrl, in the order given; null when it follows a link (API 58). */
        public ?array $fields = null,
    ) {}

    /** The shop waits for the money, as with a bank transfer. */
    public static function offline(): self
    {
        return new self(null, null);
    }

    /**
     * The customer goes to the provider.
     *
     * @param string $reference the provider's id of the payment, which its returns and notifications name
     */
    public static function redirect(string $url, string $reference): self
    {
        return new self($url, $reference);
    }

    /**
     * The customer goes to a provider that takes them only by a form posted from their browser, as many banks do
     * (API 58). The shop shows a page of its own that posts the fields, and keeps them an hour. A browser sends a
     * line break in a value as CR LF: a signature over the fields is made over values without one.
     *
     * @param array<array-key, string> $fields    name => value, sent in this order
     * @param string                   $reference the provider's id of the payment, which its returns and notifications name
     *
     * @throws \InvalidArgumentException for no field, more than MOST_FIELDS or MOST_BYTES, or a name or value no form sends as it is
     */
    public static function post(string $url, array $fields, string $reference): self
    {
        if ($fields === [] || \count($fields) > self::MOST_FIELDS) {
            throw new \InvalidArgumentException(\sprintf('A form sent to a payment provider has 1 to %d fields.', self::MOST_FIELDS));
        }
        $bytes = 0;
        $sent = [];
        foreach ($fields as $name => $value) {
            $name = (string) $name;
            if (preg_match('/\A[A-Za-z0-9_.:\[\]-]{1,100}\z/', $name) !== 1) {
                throw new \InvalidArgumentException('A field of a form sent to a payment provider is named with letters, digits and _ . : - [ ].');
            }
            if (preg_match('/\A[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*\z/u', $value) !== 1) {
                throw new \InvalidArgumentException(\sprintf('The field "%s" of a form sent to a payment provider is not text.', $name));
            }
            $bytes += \strlen($name) + \strlen($value);
            $sent[$name] = $value;
        }
        if ($bytes > self::MOST_BYTES) {
            throw new \InvalidArgumentException(\sprintf('A form sent to a payment provider has up to %d bytes.', self::MOST_BYTES));
        }

        return new self($url, $reference, $sent);
    }
}
