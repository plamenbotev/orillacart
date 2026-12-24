<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Shared\View\OwnSites;

/** Makes the cleaning of one owner. Only the registry asks, once for each id (WordPressExtensions::markup()). */
final readonly class AddOnMarkups
{
    public function __construct(
        private HtmlCleaner $cleaner,
        private OwnSites $own,
        private Translations $translations,
    ) {}

    public function of(string $owner): Markup
    {
        return new AddOnMarkup($owner, $this->cleaner, $this->own, $this->translations);
    }
}
