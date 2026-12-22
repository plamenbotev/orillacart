<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCartExtensions\Packages\Application\SiteWords;
use OrillaCartExtensions\Scripting\Domain\Refusal;

/** A site whose language a test switches, with the words it was given and no others. */
final readonly class FakeSiteWords implements SiteWords
{
    /** @param array<string, array<string, string>> $words by locale, then the English */
    public function __construct(private FakeLanguages $language = new FakeLanguages(), private array $words = []) {}

    public function locale(): string
    {
        return $this->language->current();
    }

    public function text(string $english, array $values = []): string
    {
        return Refusal::filled($this->word($english), $values);
    }

    public function word(string $text, string $context = ''): string
    {
        return $this->words[$this->locale()][$text] ?? $text;
    }

    public function plural(string $single, string $plural, int $count, string $context = ''): string
    {
        return $this->words[$this->locale()][$single] ?? ($count === 1 ? $single : $plural);
    }
}
