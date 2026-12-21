<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Scripting\Application\TemplateNames;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * The shop's, the theme's and the untrusted folders' templates, never under an extension's name (`x/…`, as written
 * or as the folders would read it): such a name is the extensions' loader's alone. Otherwise a name an extension
 * gave, such as `x/<it>/../../storefront/…`, would fall through the chain to one of the shop's templates and render
 * it with the extension's data outside the sandbox and the cleaning of what it prints.
 */
final readonly class ShopTemplateFolders implements LoaderInterface
{
    public function __construct(private LoaderInterface $folders) {}

    public function getSourceContext(string $name): Source
    {
        return $this->folders->getSourceContext(self::allowed($name));
    }

    public function getCacheKey(string $name): string
    {
        return $this->folders->getCacheKey(self::allowed($name));
    }

    public function isFresh(string $name, int $time): bool
    {
        return $this->folders->isFresh(self::allowed($name), $time);
    }

    public function exists(string $name): bool
    {
        return !TemplateNames::isReserved($name) && $this->folders->exists($name);
    }

    private static function allowed(string $name): string
    {
        return TemplateNames::isReserved($name) ? throw new LoaderError(\sprintf('The template "%s" is an extension\'s name: only the extensions\' templates answer it.', $name)) : $name;
    }
}
