<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnMarkups;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainTranslations;
use OrillaCart\Tests\Fixtures\View\FakeOwnSites;
use OrillaCartExtensions\Scripting\Application\AgreedSites;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use Psr\Log\NullLogger;

/** The extensions' cleaning as the shop gives it, over a cleaner that needs no WordPress. */
final class MarkupInMemory
{
    /** @param list<string> $sites the other sites agreed to, for any extension */
    public static function with(HtmlCleaner $cleaner = new AllowListHtmlCleaner(), array $sites = []): ExtensionMarkup
    {
        $registry = LoneRegistry::with(new NullLogger(), markups: static fn(): AddOnMarkups => new AddOnMarkups($cleaner, new FakeOwnSites(), PlainTranslations::make()));

        return new ExtensionMarkup(static fn(): Registry => $registry, static fn(): AgreedSites => new readonly class ($sites) implements AgreedSites {
            /** @param list<string> $sites */
            public function __construct(private array $sites) {}

            public function embeds(string $extension): array
            {
                return $this->sites;
            }
        });
    }
}
