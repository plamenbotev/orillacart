<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;
use OrillaCartExtensions\Packages\Application\RunningExtensions;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;

/**
 * The list and its mark as two options of the site, read with the options every request reads anyway. The mark
 * changes when the plugin is switched on or updated (OwnLifecycle), where a migration may have changed the extensions without
 * saving them one by one. A list is read back only in the shape it was written in and with the
 * site's signature, since what it names decides what an extension answers to: anything else is no list.
 */
final readonly class OptionRunningExtensions implements RunningExtensions
{
    public const string OPTION = 'orillacart_extensions_running';
    public const string MARK = 'orillacart_extensions_mark';

    private const string PURPOSE = 'list of extensions';
    private const string CHECKSUM_PATTERN = '/^[0-9a-f]{64}$/D';

    public function __construct(private SiteKeys $keys) {}

    public function listed(): ?array
    {
        $kept = get_option(self::OPTION);
        $mark = get_option(self::MARK);
        if (!\is_array($kept) || !\is_string($mark) || $mark === '' || ($kept['mark'] ?? null) !== $mark || !\is_array($kept['extensions'] ?? null)) {
            return null;
        }
        if (!\is_string($kept['signature'] ?? null) || !$this->keys->verify(self::PURPOSE, self::text($mark, $kept['extensions']), $kept['signature'])) {
            return null;
        }
        $entries = [];
        foreach ($kept['extensions'] as $entry) {
            if (!\is_array($entry)) {
                return null;
            }
            [$slug, $name, $state, $checksum] = [$entry['slug'] ?? null, $entry['name'] ?? null, $entry['state'] ?? null, $entry['checksum'] ?? null];
            $state = \is_string($state) ? PackageState::tryFrom($state) : null;
            if (!\is_string($slug) || preg_match(Package::SLUG_PATTERN, $slug) !== 1 || !\is_string($name) || $state === null || !\is_string($checksum) || preg_match(self::CHECKSUM_PATTERN, $checksum) !== 1) {
                return null;
            }
            $entries[] = new ListedExtension($slug, $name, $state, $checksum);
        }

        return $entries;
    }

    public function mark(): string
    {
        $mark = get_option(self::MARK);
        if (\is_string($mark) && $mark !== '') {
            return $mark;
        }
        // add_option() writes nothing over a mark another request made meanwhile.
        add_option(self::MARK, self::fresh(), '', true);
        $mark = get_option(self::MARK);

        return \is_string($mark) ? $mark : '';
    }

    public function keep(string $mark, array $entries): void
    {
        if ($mark === '') {
            return;
        }
        $extensions = array_map(static fn(ListedExtension $entry): array => ['slug' => $entry->slug, 'name' => $entry->name, 'state' => $entry->state->value, 'checksum' => $entry->checksum], $entries);
        update_option(self::OPTION, ['mark' => $mark, 'extensions' => $extensions, 'signature' => $this->keys->sign(self::PURPOSE, self::text($mark, $extensions))], true);
    }

    public function changed(): void
    {
        update_option(self::MARK, self::fresh(), true);
    }

    /** @param array<array-key, mixed> $extensions */
    private static function text(string $mark, array $extensions): string
    {
        return $mark . "\n" . json_encode($extensions, \JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    private static function fresh(): string
    {
        return bin2hex(random_bytes(8));
    }
}
