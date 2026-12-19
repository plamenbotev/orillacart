<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

/**
 * What a payment method tells the customer in words: how to pay (the instructions checkout and the order show), and
 * the note on the receipt. Checked here, once, for every way a method is made or changed.
 */
final readonly class PaymentMethodTexts
{
    public string $instructions;
    public string $receiptNote;

    /**
     * @throws PaymentRuleViolation for a text longer than a method keeps
     */
    public function __construct(string $instructions = '', string $receiptNote = '')
    {
        if (mb_strlen($instructions) > PaymentMethod::MAX_TEXT_LENGTH || mb_strlen($receiptNote) > PaymentMethod::MAX_TEXT_LENGTH) {
            throw new PaymentRuleViolation('Texts of a payment method have up to %d characters.', 'orillacart_invalid_payment_method_text', values: [PaymentMethod::MAX_TEXT_LENGTH]);
        }
        $this->instructions = trim($instructions);
        $this->receiptNote = trim($receiptNote);
    }
}
