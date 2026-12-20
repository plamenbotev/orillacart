<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Exchange\Application\ColumnNames;
use OrillaCart\Exchange\Infrastructure\WordPress\TranslatedColumnNames;
use OrillaCart\Tests\Fixtures\Exchange\ColumnNamesContract;

/** The export columns' names as the site gives them, to the same contract as the tests' (EnglishColumnNamesTest). */
final class TranslatedColumnNamesTest extends ColumnNamesContract
{
    protected function names(): ColumnNames
    {
        return new TranslatedColumnNames();
    }

    /** Every column of the shop's own is translated: none is left in English on a site in another language. */
    public function testEveryOwnColumnIsTranslated(): void
    {
        $translate = static fn(string $translation, string $text, string $domain): string => $domain === 'orillacart' ? "[{$text}]" : $translation;
        add_filter('gettext', $translate, 10, 3);

        try {
            $names = $this->names();
            foreach (self::own() as $column) {
                self::assertSame("[{$column->label}]", $names->of($column->id, $column->label), "the column {$column->id}");
            }
            self::assertSame('[Stock: Back room]', $names->of('stock_7', 'Stock: Back room'), 'a stockroom\'s, with its name');
        } finally {
            remove_filter('gettext', $translate, 10);
        }
    }
}
