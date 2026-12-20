<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application\Dto;

use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardCode;

/**
 * The email that brings a gift card its code (GiftCardMail), read whole from the card, so no sender leaves a
 * part out.
 */
final readonly class GiftCardLetter
{
    /**
     * @param string|null $expiresOn "2027-10-21"
     * @param string|null $locale    the reader's language, as the order that bought or refunded it was placed in; null for the site's
     */
    private function __construct(
        public string $to,
        #[\SensitiveParameter]
        public string $code,
        public string $amount,
        public string $currency,
        public ?string $expiresOn,
        public string $recipientName,
        public string $message,
        public ?string $locale,
    ) {}

    /** A card the shop issued or gave as a refund: what is on it now, with the giver's message. */
    public static function ofBalance(GiftCard $card, GiftCardCode $code, ?string $locale, \DateTimeZone $shop): self
    {
        return new self($card->recipientEmail(), (string) $code, (string) $card->balance(), $card->currency(), self::lastDay($card, $shop), $card->recipientName(), $card->message(), $locale);
    }

    /** A card a customer bought: what it was bought for, to the buyer, in the order's language. */
    public static function ofPurchase(GiftCard $card, GiftCardCode $code, ?string $locale, \DateTimeZone $shop): self
    {
        return new self($card->recipientEmail(), (string) $code, (string) $card->initial(), $card->currency(), self::lastDay($card, $shop), $card->recipientName(), '', $locale);
    }

    /** The day of the shop's calendar the card runs out on: the moment is kept in UTC, the day is the shop's. */
    private static function lastDay(GiftCard $card, \DateTimeZone $shop): ?string
    {
        return $card->expiresAt()?->setTimezone($shop)->format('Y-m-d');
    }
}
