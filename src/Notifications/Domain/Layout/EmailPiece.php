<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/**
 * One piece of an email (design 90): words, a picture, a button, something the shop draws. Each is made of known fields,
 * checked as it is made, and given back as the same fields.
 */
interface EmailPiece
{
    /** @return array<string, mixed> the piece as it is kept and sent to the editor: its type and the fields it has */
    public function toArray(): array;

    /**
     * Its words that differ by language.
     *
     * @return list<string>
     */
    public function texts(): array;

    /** @param \Closure(string): string $words the piece with its words changed, as a translation does */
    public function withTexts(\Closure $words): self;

    /**
     * Itself and the pieces in it.
     *
     * @return list<self>
     */
    public function all(): array;
}
