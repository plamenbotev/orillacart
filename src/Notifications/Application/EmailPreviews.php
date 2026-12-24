<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

/**
 * Whether the emails written now are previews (the email editor's, its test emails): they carry no reader's own
 * links, such as the one that takes the customer off the newsletter, and are written with what is tried, not what is
 * saved. Everything the shop could put in the email is drawn, for the editor to show.
 */
final class EmailPreviews
{
    private ?EmailTrial $trial = null;
    /** @var array<string, string> */
    private array $drawn = [];

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function during(\Closure $work, EmailTrial $trial): mixed
    {
        $was = $this->trial;
        $this->trial = $trial;
        $this->drawn = [];
        try {
            return $work();
        } finally {
            $this->trial = $was;
        }
    }

    /** What is tried; null outside a preview. */
    public function trial(): ?EmailTrial
    {
        return $this->trial;
    }

    /** @param array<string, string> $parts by name, as HTML */
    public function drew(array $parts): void
    {
        $this->drawn = $parts;
    }

    /** @return array<string, string> every part the last preview's email may show, by name, as HTML */
    public function drawn(): array
    {
        return $this->drawn;
    }
}
