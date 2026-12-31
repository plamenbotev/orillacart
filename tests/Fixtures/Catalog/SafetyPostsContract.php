<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Application\SafetyPosts;
use PHPUnit\Framework\TestCase;

/**
 * What the products' posts say of their safety, WordPress's and the tests' alike (design 96): each language its own
 * warnings, the product's where it has none; and which products lack a picture or a translation.
 */
abstract class SafetyPostsContract extends TestCase
{
    abstract protected function posts(): SafetyPosts;

    abstract protected function product(bool $published = true, bool $picture = false): int;

    /** @param string $locale "" for the product's own language, else that of a published translation of it */
    abstract protected function say(int $product, string $locale, string $warnings): void;

    public function testWarningsAreReadInTheirLanguageOrTheProductsOwn(): void
    {
        $lamp = $this->product();
        $heater = $this->product();
        $this->say($lamp, '', "Hot.\nMind your fingers.");
        $this->say($lamp, 'de_DE', 'Heiß.');
        $this->say($heater, '', 'Hotter.');
        $this->say($heater, 'de_DE', '');

        self::assertSame('Heiß.', $this->posts()->words($lamp, 'de_DE')->warnings);
        self::assertSame("Hot.\nMind your fingers.", $this->posts()->words($lamp, 'en_US')->warnings, 'its lines as written');
        self::assertSame('Hotter.', $this->posts()->words($heater, 'de_DE')->warnings, 'better in another language than not at all');
        self::assertSame(['', []], [$this->posts()->words($this->product())->warnings, $this->posts()->words($this->product())->files]);
        self::assertSame([$heater], $this->posts()->untranslated([$lamp, $heater, $this->product()]));
    }

    public function testTheProductsPublishedAndThoseWithoutAPictureKeepTheirOrder(): void
    {
        $shown = $this->product(picture: true);
        $draft = $this->product(published: false);
        $bare = $this->product();

        self::assertSame([$bare, $shown], $this->posts()->published([$bare, $draft, $shown]));
        self::assertSame([$bare, $draft], $this->posts()->withoutPicture([$bare, $shown, $draft]));
        self::assertSame([[], [], []], [$this->posts()->published([]), $this->posts()->withoutPicture([]), $this->posts()->untranslated([])]);
    }
}
