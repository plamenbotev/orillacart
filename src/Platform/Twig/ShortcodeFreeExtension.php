<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use Twig\Extension\AbstractExtension;

/** The storefront's escaping leaves no shortcode for WordPress to find (ShortcodeFreeVisitor). */
final class ShortcodeFreeExtension extends AbstractExtension
{
    public function getNodeVisitors(): array
    {
        return [new ShortcodeFreeVisitor()];
    }
}
