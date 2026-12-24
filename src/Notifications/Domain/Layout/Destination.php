<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/** Where a button or a picture leads: one of the email's own places (the order's page, the page to pay on), or an address. */
final readonly class Destination
{
    private function __construct(
        /** The place's name, "order"; empty for an address. */
        public string $place,
        public string $url,
    ) {}

    public static function place(string $name): self
    {
        return new self($name, '');
    }

    public static function from(PieceFields $fields): ?self
    {
        $place = $fields->name('to');
        $url = $fields->string('url', 2000);
        if ($place !== '') {
            return new self($place, '');
        }
        if ($url === '') {
            return null;
        }

        return new self('', EmailText::address($url) ?? throw new EmailRuleViolation('"%s" is not an address a button can go to: write one of the web, https://…, of mail, mailto:…, or of a telephone, tel:….', 'orillacart_email_address', values: [$url]));
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->place !== '' ? ['to' => $this->place] : ['url' => $this->url];
    }
}
