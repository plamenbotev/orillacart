<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\LoaderInterface;

/**
 * Templates a companion plugin adds to the storefront's Twig (design 81), such as the extensions': asked before
 * the shop's and the theme's folders, rendered in the sandbox, on the budget and with what they print cleaned. A
 * source is sandboxed by its path, which only such a loader makes (TemplateNames::sourcePath()).
 */
#[AutoconfigureTag(self::TAG)]
interface SandboxedTemplates
{
    public const string TAG = 'orillacart.sandboxed_templates';

    public function loader(): LoaderInterface;

    /**
     * What these templates call besides the shop's functions, such as their words and their files.
     *
     * @return list<ExtensionInterface>
     */
    public function extensions(): array;
}
