<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Languages\OneLanguage;
use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionLegalSettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\LegalSettingsRepositoryContract;

/** The legal pages as the site keeps them, to the same contract as the tests' (InMemoryLegalSettingsTest). */
final class OptionLegalSettingsRepositoryTest extends LegalSettingsRepositoryContract
{
    private mixed $before;
    /** @var list<int> the pages the test made */
    private array $made = [];

    protected function setUp(): void
    {
        $this->before = get_option(OptionLegalSettingsRepository::OPTION, null);
        delete_option(OptionLegalSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionLegalSettingsRepository::OPTION) : update_option(OptionLegalSettingsRepository::OPTION, $this->before, true);
        foreach ($this->made as $page) {
            wp_delete_post($page, true);
        }
    }

    protected function givePassword(int $page): void
    {
        wp_update_post(['ID' => $page, 'post_password' => 'trade']);
    }

    public function testAPrivatePageGivesNoText(): void
    {
        $legal = $this->legal();
        $page = $legal->makePage('Staff handbook', '<p>Not for buyers.</p>', true);
        wp_update_post(['ID' => $page, 'post_status' => 'private']);

        self::assertNull($legal->published($page));
        self::assertTrue($legal->isPage($page));
    }

    public function testAPageInTheBinIsNoPage(): void
    {
        $legal = $this->legal();
        $page = $legal->makePage('Old terms', '<p>Gone.</p>', true);
        wp_trash_post($page);

        self::assertFalse($legal->isPage($page));
        self::assertNull($legal->published($page));
    }

    /** The site's, noting the pages it makes so the test takes them away. */
    protected function legal(): LegalSettingsRepository
    {
        $real = new OptionLegalSettingsRepository(new OneLanguage());

        return new readonly class ($real, function (int $page): void {
            $this->made[] = $page;
        }) implements LegalSettingsRepository {
            /** @param \Closure(int): void $made told of each page made */
            public function __construct(private OptionLegalSettingsRepository $real, private \Closure $made) {}

            public function load(): LegalSettings
            {
                return $this->real->load();
            }

            public function save(LegalSettings $settings): void
            {
                $this->real->save($settings);
            }

            public function isPage(int $id): bool
            {
                return $this->real->isPage($id);
            }

            public function makePage(string $title, string $content, bool $publish): int
            {
                $page = $this->real->makePage($title, $content, $publish);
                ($this->made)($page);

                return $page;
            }

            public function published(int $id): ?array
            {
                return $this->real->published($id);
            }
        };
    }
}
