<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Shared\View\TemplateContextSource;
use OrillaCart\Shared\View\TemplateRenderer;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Twig\Environment;
use Twig\Error\RuntimeError;

/**
 * Renders templates with view DTOs turned into the same arrays the REST API sends, so templates name fields
 * as the API does: {{ order.shipping_total }}. Twig is strict about variables: with WP_DEBUG a template naming
 * one it was not given fails; on a live site that is logged, and the template rendered again as if it were empty.
 */
final readonly class TwigRenderer implements TemplateRenderer
{
    /**
     * @param iterable<TemplateContextSource> $sources
     */
    public function __construct(
        private Environment $twig,
        private ?NormalizerInterface $normalizer = null,
        private LoggerInterface $logger = new NullLogger(),
        #[AutowireIterator(TemplateContextSource::TAG)]
        private iterable $sources = [],
    ) {}

    public function render(string $template, array $context = []): string
    {
        $context = $this->shown($template, $context);

        return $this->begun($template, $context, fn(): string => $this->budgeted(fn(): string => $this->leniently($template, fn(): string => $this->twig->render($template, $context))));
    }

    /**
     * The context as the template sees it: arrays, with what the extensions add under `ext`. They find theirs by the
     * records themselves (an order, a product), so they are asked with what the page was given, not with its arrays.
     *
     * @param array<string, mixed> $given
     *
     * @return array<string, mixed>
     */
    private function shown(string $template, array $given): array
    {
        $context = $this->normalized($given);
        foreach ($this->sources as $source) {
            $added = $source->add($template, $given);
            if ($added === []) {
                continue;
            }
            $ext = \is_array($context['ext'] ?? null) ? $context['ext'] : [];
            $context['ext'] = $added + $ext;
        }

        return $context;
    }

    /**
     * One render, with what it includes and the slots it reaches, is one budget for the extensions' templates.
     *
     * @param \Closure(): string $render
     */
    private function budgeted(\Closure $render): string
    {
        if (!$this->twig->hasExtension(TemplateBudgetExtension::class)) {
            return $render();
        }
        $budget = $this->twig->getExtension(TemplateBudgetExtension::class);
        $budget->enter();
        try {
            return $render();
        } finally {
            $budget->leave();
        }
    }

    /**
     * The render the shop began, kept while it runs: an extension's override fills a slot with what the shop gave
     * the page, not with what its template says it was given.
     *
     * @param array<string, mixed> $context
     * @param \Closure(): string    $render
     */
    private function begun(string $template, array $context, \Closure $render): string
    {
        if (!$this->twig->hasExtension(ShopExtension::class)) {
            return $render();
        }
        $shop = $this->twig->getExtension(ShopExtension::class);
        $budget = $this->twig->hasExtension(TemplateBudgetExtension::class) ? $this->twig->getExtension(TemplateBudgetExtension::class) : null;
        $shop->enter($template, $context, $budget?->nests() ?? 0);
        try {
            return $render();
        } finally {
            $shop->leave($budget?->nests() ?? 0);
        }
    }

    /**
     * @param \Closure(): string $render
     */
    private function leniently(string $template, \Closure $render): string
    {
        if (!$this->twig->isStrictVariables() || $this->twig->isDebug()) {
            return $render();
        }
        try {
            return $render();
        } catch (RuntimeError $e) {
            // Only what strictness found: a template that fails leniently too fails as it is.
            $this->twig->disableStrictVariables();
            try {
                $html = $render();
            } finally {
                $this->twig->enableStrictVariables();
            }
            $this->logger->warning('Template {template} names what it was not given: {message}', ['template' => $template, 'message' => $e->getMessage()]);

            return $html;
        }
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function normalized(array $context): array
    {
        if ($this->normalizer === null) {
            return $context;
        }

        // Arrays too: they may hold view DTOs, such as a list of products with their links.
        return array_map(fn(mixed $value): mixed => \is_object($value) || \is_array($value) ? $this->normalizer->normalize($value, 'json') : $value, $context);
    }
}
