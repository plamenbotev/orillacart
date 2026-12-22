<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Scripting;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnMarkups;
use OrillaCart\Scripting\Application\ExtensionMarkup;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainTranslations;
use Psr\Log\NullLogger;

/** The extensions' cleaning as the shop gives it, over a cleaner that needs no WordPress. */
final class MarkupInMemory
{
    public static function with(HtmlCleaner $cleaner = new AllowListHtmlCleaner()): ExtensionMarkup
    {
        $registry = LoneRegistry::with(new NullLogger(), markups: static fn(): AddOnMarkups => new AddOnMarkups($cleaner, PlainTranslations::make()));

        return new ExtensionMarkup(static fn(): Registry => $registry);
    }
}
