<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

/** What an email cannot be without, for the law's sake or its own: put back at its end where the shop's layout lost it. */
final readonly class EmailNeeds
{
    /**
     * @param list<string> $parts
     * @param list<string> $places where one of its buttons must go; the button it started with is put back
     * @param list<string> $values said in one of its texts
     */
    public function __construct(
        public array $parts = [],
        public array $places = [],
        public array $values = [],
    ) {}
}
