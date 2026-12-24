<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Markup\CleanSvg;
use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Markup\TakenOut;
use OrillaCart\Platform\Twig\HtmlFindings;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Shared\View\LeftOut;
use OrillaCart\Shared\View\OwnSites;
use OrillaCart\Shared\View\PlainSvg;

/** The shop's cleaning for one owner, whose id the registry gave to nobody else (design 84, PLAN 1311). */
final readonly class AddOnMarkup implements Markup
{
    public function __construct(
        private string $owner,
        private HtmlCleaner $cleaner,
        private OwnSites $own,
        private Translations $translations,
        private ?Addresses $within = null,
    ) {}

    public function within(\Closure $sites): Markup
    {
        return clone($this, ['within' => new Addresses($this->own, $sites)]);
    }

    public function html(string $html, bool $part = false): string
    {
        return $this->cleaner->clean($html, $this->owner, $part, $this->within);
    }

    public function template(string $html, bool $part = false): string
    {
        return $this->cleaner->template($html, $this->owner, $part, $this->within);
    }

    public function takenOut(string $html): array
    {
        return $this->said(HtmlFindings::of($html, $this->owner, $this->within));
    }

    public function svg(string $svg): CleanSvg
    {
        [$clean, $leftOut] = PlainSvg::read($svg);

        return new CleanSvg($clean, $this->said($leftOut));
    }

    /**
     * @param list<LeftOut> $leftOut
     *
     * @return list<TakenOut>
     */
    private function said(array $leftOut): array
    {
        return array_map(fn(LeftOut $one): TakenOut => new TakenOut($one->line, $this->translations->text($one->why), $one->runs), $leftOut);
    }
}
