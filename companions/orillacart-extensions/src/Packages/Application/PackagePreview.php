<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\PreviewExtension;
use OrillaCartExtensions\Packages\Application\Dto\PreviewView;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\TestRun;
use OrillaCartExtensions\Scripting\Application\ScriptTests;

/**
 * One of an extension's views drawn on demand (`POST /addons/extensions/{id}/preview`, the assistant's
 * extensions_preview; design 93), for whoever writes the extension or is about to enable it. A preview is a test run that
 * shows instead of asserting (MadeUpRuns): the saved files, enabled or not, on made-up data alone, in the situation of
 * one of the extension's examples when one is named. So it can be asked for unasked and by anyone who may read the
 * extension: it holds nothing of the shop's and changes nothing.
 */
final readonly class PackagePreview
{
    public function __construct(private PackageRepository $packages, private MadeUpRuns $runs, private ScriptTests $tests) {}

    /**
     * @throws PackageNotFound
     * @throws PackageRuleViolation for a view the extension does not declare, or one that fails
     */
    public function render(string $slug, PreviewExtension $command): PreviewView
    {
        $package = $this->packages->find($slug) ?? throw new PackageNotFound($slug);

        return $this->runs->during($slug, null, function (string $source, string $scope, Grant $grant, TestRun $how, array $scripts) use ($command, $package): PreviewView {
            $example = $command->example === null ? null : ($how->examples[$command->example]
                ?? throw new PackageRuleViolation('There is no example "%1$s": the extension has %2$s.', 'orillacart_extension_no_such_example', values: [$command->example, $how->examples === [] ? '–' : implode(', ', array_keys($how->examples))]));
            // What the example itself gives the view, where the call gives nothing.
            $given = $command->given ?? array_find($example->shows ?? [], static fn(array $view): bool => $view['kind'] === $command->kind && $view['name'] === $command->name)['given'] ?? [];
            $result = $this->tests->show($source, $scope, $grant, $how, ['kind' => $command->kind, 'name' => $command->name, 'given' => $given, 'product' => $command->product], $example);
            if ($result->shown === null) {
                $placed = MadeUpRuns::placed($scripts, $result->line);
                throw new PackageRuleViolation('The view failed: %1$s%2$s', 'orillacart_extension_view_failed', values: [(string) $result->message, $placed === null ? '' : \sprintf(' (%s, line %d)', $placed['file'], $placed['line'])]);
            }

            return new PreviewView(
                $result->shown['html'],
                $result->shown['data'],
                $result->http,
                $result->unused,
                $result->effects,
                $package->version(),
                $package->state() === PackageState::Enabled && !$package->isStale(),
            );
        });
    }
}
