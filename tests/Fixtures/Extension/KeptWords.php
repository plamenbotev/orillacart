<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Extension\HeldWords;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Translations\InMemoryTranslations;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\TranslationPackages;
use OrillaCart\Translations\Application\TranslationService;
use OrillaCart\Translations\Application\WordLists;
use OrillaCart\Translations\Infrastructure\TaggedTranslatableTypes;
use OrillaCart\Translations\Infrastructure\TaggedTranslationPackageSources;

/** The words add-ons hold and their translations, in memory. */
final readonly class KeptWords
{
    public FixedExtensions $extensions;
    public InMemoryTranslations $rows;
    public ImmediateTransactions $transactions;
    public ContentTranslations $content;
    public TranslationPackages $packages;
    public WordLists $lists;

    public function __construct(ContentLanguages $site, Languages $shown, ?TranslationService $service = null, HeldWords ...$held)
    {
        $this->extensions = new FixedExtensions();
        $this->extensions->heldWords = array_values($held);
        $this->transactions = new ImmediateTransactions();
        $this->rows = new InMemoryTranslations()->in($this->transactions);
        $this->content = new ContentTranslations($this->rows, new TaggedTranslatableTypes([], $this->extensions), $site, $shown);
        $this->packages = new TranslationPackages(new TaggedTranslationPackageSources([], $this->extensions), $service ?? new FakeTranslationService(), $this->content, $this->transactions);
        $this->lists = new WordLists($this->content, $this->packages, $this->transactions, $this->transactions, self::asWritten(), $this->extensions);
    }

    /** The shop's own translations where it has none: every text as written. */
    public static function asWritten(): Translations
    {
        return new class implements Translations {
            public function text(Text|string $text): string
            {
                return (string) $text;
            }

            public function message(string $template, array $parameters = [], ?int $count = null): string
            {
                return $template;
            }

            public function word(string $text, string $context = ''): string
            {
                return $text;
            }

            public function plural(string $single, string $plural, int $count, string $context = ''): string
            {
                return $count === 1 ? $single : $plural;
            }
        };
    }
}
