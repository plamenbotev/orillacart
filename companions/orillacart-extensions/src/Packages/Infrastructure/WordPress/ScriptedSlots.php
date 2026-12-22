<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\ShownSlots;
use OrillaCartExtensions\Packages\Application\ShownViews;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;
use Psr\Log\LoggerInterface;

/**
 * `slot "product_after_details" { template: "note.html" } fn(context)`: the extension's template printed in
 * one of the storefront's slots, with what the slot gives and what the handler adds; in a frame of its own when it
 * names `assets` (ShownViews).
 */
final readonly class ScriptedSlots implements ShownSlots
{
    public function __construct(
        private PackageService $packages,
        private ScriptRunner $runner,
        private ShownViews $views,
        private LoggerInterface $logger,
    ) {}

    public function render(string $slot, array $arguments): string
    {
        $html = '';
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('slot') as $declaration) {
                if ($declaration['name'] !== $slot || !\is_string($declaration['props']['template'] ?? null)) {
                    continue;
                }
                $html .= $this->one($loaded, $declaration, $arguments);
            }
        }

        return $html;
    }

    /**
     * @param array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string} $declaration
     * @param list<mixed>                                                                                                                                                                  $arguments
     */
    private function one(LoadedPackage $loaded, array $declaration, array $arguments): string
    {
        $context = ['slot' => $declaration['name'], 'arguments' => Ops::plain(array_map(static fn(mixed $argument): mixed => \is_object($argument) ? Values::record($argument) : $argument, $arguments))];
        if ($declaration['handler'] !== null) {
            try {
                $added = $this->runner->run($loaded, $declaration['handler'], [$context]);
            } catch (HandlerFailed) {
                return '';
            }
            $context = ShownViews::data($added) + $context;
        }
        try {
            return $this->views->show($loaded, $declaration, $context);
        } catch (\Throwable $e) {
            $this->logger->warning('The extension "{extension}" could not render its slot {slot}: {message}', ['extension' => $loaded->slug, 'slot' => $declaration['name'], 'message' => $e->getMessage()]);

            return '';
        }
    }
}
