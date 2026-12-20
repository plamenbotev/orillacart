<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Pdf;

use Psr\Clock\ClockInterface;

/**
 * The fonts a site names with the `orillacart_invoice_fonts` filter: a list of
 * ['family' => 'Noto Sans SC', 'normal' => '/path/NotoSansSC-Regular.ttf', 'bold' => '/path/NotoSansSC-Bold.ttf'],
 * TrueType files (.ttf: not .otf, nor .ttc collections) on the server; bold is optional.
 *
 *     add_filter('orillacart_invoice_fonts', fn(array $fonts): array => [...$fonts, [
 *         'family' => 'Noto Sans SC',
 *         'normal' => WP_CONTENT_DIR . '/fonts/NotoSansSC-Regular.ttf',
 *         'bold' => WP_CONTENT_DIR . '/fonts/NotoSansSC-Bold.ttf',
 *     ]]);
 */
final readonly class FilteredInvoiceFonts implements InvoiceFonts
{
    public const string FILTER = 'orillacart_invoice_fonts';
    private const string MISSING_OPTION = 'orillacart_invoice_cjk_without_font';

    public function __construct(private ClockInterface $clock) {}

    public function cjk(): array
    {
        return self::kept(\function_exists('apply_filters') ? apply_filters(self::FILTER, []) : []);
    }

    /**
     * Of the fonts named, those whose TrueType files are there, under a family name of plain characters (nothing
     * after them, not even a line break: the name is written into the page's styles), in the order named.
     *
     * @return list<array{family: string, normal: string, bold: string|null}>
     */
    public static function kept(mixed $named): array
    {
        $fonts = [];
        foreach (\is_array($named) ? $named : [] as $font) {
            if (!\is_array($font) || !\is_string($font['family'] ?? null) || preg_match('/^[\w \-]{1,60}$/uD', $font['family']) !== 1) {
                continue;
            }
            $normal = self::file($font['normal'] ?? null);
            if ($normal !== null) {
                $fonts[] = ['family' => $font['family'], 'normal' => $normal, 'bold' => self::file($font['bold'] ?? null)];
            }
        }

        return $fonts;
    }

    public function printedCjk(bool $withFont): void
    {
        if (!\function_exists('get_option')) {
            return;
        }
        $since = get_option(self::MISSING_OPTION);
        if (!$withFont && $since === false) {
            update_option(self::MISSING_OPTION, $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM), false);
        } elseif ($withFont && $since !== false) {
            delete_option(self::MISSING_OPTION);
        }
    }

    public function missingSince(): ?string
    {
        $since = \function_exists('get_option') ? get_option(self::MISSING_OPTION) : false;

        return \is_string($since) ? $since : null;
    }

    private static function file(mixed $path): ?string
    {
        if (!\is_string($path) || strtolower(pathinfo($path, \PATHINFO_EXTENSION)) !== 'ttf' || !is_readable($path)) {
            return null;
        }
        $real = realpath($path);

        return $real === false ? null : $real;
    }
}
