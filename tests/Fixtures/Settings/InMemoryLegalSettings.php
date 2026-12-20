<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

final class InMemoryLegalSettings implements LegalSettingsRepository
{
    use RolledBackWithTransactions;

    /** @param list<int> $pages the ids that are pages */
    public function __construct(
        public LegalSettings $settings = new LegalSettings(),
        public array $pages = [],
    ) {}

    public function load(): LegalSettings
    {
        return $this->settings;
    }

    public function save(LegalSettings $settings): void
    {
        $this->settings = $settings;
    }

    public function isPage(int $id): bool
    {
        return \in_array($id, $this->pages, true);
    }

    /** @var array<int, array{title: string, html: string}> published pages by id */
    public array $published = [];

    public function makePage(string $title, string $content, bool $publish): int
    {
        $id = max([0, ...$this->pages]) + 1;
        $this->pages[] = $id;
        if ($publish) {
            $this->published[$id] = ['title' => $title, 'html' => $content];
        }

        return $id;
    }

    public function published(int $id): ?array
    {
        return $this->published[$id] ?? null;
    }
}
