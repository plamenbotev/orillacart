<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Shop;

/**
 * What a frame's scripts are told of the shop (design 83): its language and currency, how it writes a price, and the
 * extension's own words in that language. Nothing of the visitor is in it: the page may be kept by a cache.
 */
final readonly class FrameSettings
{
    /** Forms of a plural repeat after a hundred in every language: beyond the first two hundred, by the last two digits. */
    private const int COUNTS = 200;

    public function __construct(private Shop $shop, private ExtensionTranslations $words) {}

    /**
     * @param list<string> $scripts the frame's scripts, as text
     *
     * @return array{language: string, currency: string, prices: array<string, array{before: string, thousands: string, point: string, after: string, decimals: int}>, words: array<string, string>, plurals: array<string, array{forms: list<string>, by: list<int>}>}
     */
    public function of(string $extension, array $scripts): array
    {
        $shop = $this->shop;
        $prices = [];
        foreach ([$shop->currency(), $shop->shopperCurrency()] as $currency) {
            $prices[$currency] ??= self::price($shop, $currency);
        }
        $words = [];
        $plurals = [];
        $seen = [];
        $counted = 0;
        foreach ($scripts as $code) {
            foreach (BrowserWords::of($code) as ['text' => $text, 'plural' => $plural, 'context' => $context]) {
                // As the frame looks it up (words.ts).
                $key = $context . "\x04" . $text;
                // The same words once, and no more than files are enabled with.
                if (isset($seen[$key . "\0" . $plural]) || \count($seen) >= BrowserWords::MOST || ($plural !== null && ++$counted > BrowserWords::MOST_PLURALS)) {
                    continue;
                }
                $seen[$key . "\0" . $plural] = true;
                if ($plural !== null) {
                    $forms = $this->forms($extension, $text, $plural);
                    if ($forms !== null) {
                        $plurals[$key . "\0" . $plural] = $forms;
                    }
                    continue;
                }
                $shown = $this->words->word($extension, $text, $context);
                if ($shown !== $text) {
                    $words[$key] = $shown;
                }
            }
        }

        return ['language' => str_replace('_', '-', $shop->language()), 'currency' => $shop->shopperCurrency(), 'prices' => $prices, 'words' => $words, 'plurals' => $plurals];
    }

    /**
     * How the shop writes an amount, read from one it wrote: every setting of it is the shop's to know.
     *
     * @return array{before: string, thousands: string, point: string, after: string, decimals: int}
     */
    private static function price(Shop $shop, string $currency): array
    {
        $decimals = $shop->decimals($currency);
        $written = $shop->money('1234' . ($decimals > 0 ? '.' . str_repeat('5', $decimals) : ''), $currency);
        if (preg_match('/^(.*?)1(\D*)234' . ($decimals > 0 ? '(\D*)5{' . $decimals . '}' : '()') . '(.*)\z/us', $written, $parts) !== 1) {
            return ['before' => '', 'thousands' => '', 'point' => '.', 'after' => ' ' . $currency, 'decimals' => $decimals];
        }

        return ['before' => $parts[1], 'thousands' => $parts[2], 'point' => $parts[3], 'after' => $parts[4], 'decimals' => $decimals];
    }

    /** @return array{forms: list<string>, by: list<int>}|null the forms, and which one each count takes; null where they stand as written */
    private function forms(string $extension, string $single, string $plural): ?array
    {
        $forms = [];
        $by = [];
        $written = true;
        for ($count = 0; $count < self::COUNTS; ++$count) {
            $form = $this->words->plural($extension, $single, $plural, $count);
            $written = $written && $form === ($count === 1 ? $single : $plural);
            $at = array_search($form, $forms, true);
            if ($at === false) {
                $at = \count($forms);
                $forms[] = $form;
            }
            $by[] = $at;
        }

        return $written ? null : ['forms' => $forms, 'by' => $by];
    }
}
