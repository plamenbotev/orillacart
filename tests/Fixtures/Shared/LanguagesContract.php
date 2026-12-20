<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Lifecycle\Languages;
use PHPUnit\Framework\TestCase;

/**
 * What every source of the language text is written in does, WordPress's and the tests' alike (PLAN 1160): work run
 * in a language sees it as the current one, a language within it as well, and the one before comes back after it,
 * however it ends; the site's language stays the site's.
 */
abstract class LanguagesContract extends TestCase
{
    abstract protected function languages(): Languages;

    public function testWorkRunsInTheLanguageAndTheOneBeforeComesBack(): void
    {
        $languages = $this->languages();
        $before = $languages->current();
        $site = $languages->site();

        $seen = $languages->in('de_DE', static function () use ($languages): array {
            $outer = $languages->current();
            $inner = $languages->in('fr_FR', $languages->current(...));

            return [$outer, $inner, $languages->current(), $languages->site()];
        });

        self::assertSame(['de_DE', 'fr_FR', 'de_DE', $site], $seen, 'the language, one within it, back to the first after it; the site\'s stays the site\'s');
        self::assertSame($before, $languages->current(), 'the one before, after the work');
        self::assertSame($site, $languages->in(null, $languages->current(...)), 'null is the site\'s');
        self::assertSame('xx_XX', $languages->in('xx_XX', $languages->current(...)), 'one the site has no files for, too');
    }

    public function testTheLanguageBeforeComesBackWhenTheWorkFails(): void
    {
        $languages = $this->languages();
        $before = $languages->current();
        $failure = new \RuntimeException('failed');

        $caught = null;
        try {
            $languages->in('de_DE', static function () use ($failure): string {
                throw $failure;
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }
        self::assertSame($failure, $caught, 'the failure goes on');
        self::assertSame($before, $languages->current());
    }
}
