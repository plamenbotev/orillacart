<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

/**
 * Adds to what one of the shop's templates sees before it renders, under `ext.<extension>`: the fields the
 * extensions keep on the record it shows, for a theme's template to print. Tagged by the kernel.
 */
interface TemplateContextSource
{
    public const string TAG = 'orillacart.template_context';

    /**
     * @param array<string, mixed> $context what the shop gives the template: its views, not yet the arrays the template sees
     *
     * @return array<string, mixed> what to add, merged under the key `ext`
     */
    public function add(string $template, array $context): array;
}
