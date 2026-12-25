<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\Dto\PreviewableViews;
use OrillaCartExtensions\Packages\Application\Dto\PreviewExtension;
use OrillaCartExtensions\Packages\Application\Dto\PreviewPage;
use OrillaCartExtensions\Packages\Application\Dto\PreviewView;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Dto\Example;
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
    public function __construct(
        private PackageRepository $packages,
        private MadeUpRuns $runs,
        private ScriptTests $tests,
        private FilesUnderTest $tested,
        private ExtensionFrames $frames,
    ) {}

    /** What can be looked at, for the owner to choose from. */
    public function views(string $slug): PreviewableViews
    {
        $package = $this->package($slug);

        return $this->runs->during($slug, null, function (string $source, string $scope, Grant $grant, TestRun $how) use ($slug, $package): PreviewableViews {
            $views = [];
            foreach (array_keys(Example::VIEWS) as $kind) {
                foreach (DrawnViews::shown($this->manifest($slug), $kind) as $declaration) {
                    $title = $declaration['props']['title'] ?? null;
                    // A slot with several of the extension's in it is drawn as one.
                    $views[$kind . ' ' . $declaration['name']] = ['kind' => $kind, 'name' => (string) $declaration['name'], 'title' => \is_string($title) ? $title : (string) $declaration['name']];
                }
            }

            return new PreviewableViews(
                array_values($views),
                array_values(array_map(static fn(Example $example): array => ['name' => $example->name, 'title' => $example->title, 'shows' => $example->shows], $how->examples)),
                $package->version(),
                self::live($package),
            );
        });
    }

    /**
     * @throws PackageNotFound
     * @throws PackageRuleViolation for a view the extension does not declare, or one that fails
     */
    public function render(string $slug, PreviewExtension $command): PreviewView
    {
        return $this->drawn($slug, $command, static fn(PreviewView $view): PreviewView => $view);
    }

    /**
     * As render(), with the document of the sandboxed frame it is looked at in.
     *
     * @throws PackageNotFound
     * @throws PackageRuleViolation
     */
    public function page(string $slug, PreviewExtension $command): PreviewPage
    {
        return $this->drawn($slug, $command, function (PreviewView $view, Package $package) use ($slug, $command): PreviewPage {
            $declarations = DrawnViews::named($this->manifest($slug), $command->kind, $command->name);

            return new PreviewPage($this->frames->previewed(
                $slug,
                $view->html,
                array_values(array_unique(array_merge([], ...array_map(ShownViews::files(...), $declarations)))),
                match ($command->kind) {
                    'admin_page' => ExtensionFrames::IN_THE_ADMIN,
                    'email_part' => ExtensionFrames::IN_AN_EMAIL,
                    default => ExtensionFrames::ON_THE_SHOP,
                },
                array_all($declarations, static fn(array $one): bool => ($one['props']['theme'] ?? true) !== false),
                Grant::embedsIn($package->granted()),
            ), $view);
        });
    }

    /**
     * @template T
     *
     * @param \Closure(PreviewView, Package): T $answer
     *
     * @return T
     */
    private function drawn(string $slug, PreviewExtension $command, \Closure $answer): mixed
    {
        $package = $this->package($slug);

        return $this->runs->during($slug, null, function (string $source, string $scope, Grant $grant, TestRun $how, array $scripts) use ($command, $package, $answer): mixed {
            $example = $command->example === null ? null : ($how->examples[$command->example]
                ?? throw new PackageRuleViolation('There is no example "%1$s": the extension has %2$s.', 'orillacart_extension_no_such_example', values: [$command->example, $how->examples === [] ? '–' : implode(', ', array_keys($how->examples))]));
            // What the example itself gives the view, where the call gives nothing.
            $given = $command->given ?? array_find($example->shows ?? [], static fn(array $view): bool => $view['kind'] === $command->kind && $view['name'] === $command->name)['given'] ?? [];
            $result = $this->tests->show($source, $scope, $grant, $how, ['kind' => $command->kind, 'name' => $command->name, 'given' => $given, 'product' => $command->product], $example);
            if ($result->shown === null) {
                $placed = MadeUpRuns::placed($scripts, $result->line);
                throw new PackageRuleViolation('The view failed: %1$s%2$s', 'orillacart_extension_view_failed', values: [(string) $result->message, $placed === null ? '' : \sprintf(' (%s, line %d)', $placed['file'], $placed['line'])]);
            }

            return $answer(new PreviewView(
                $result->shown['html'],
                $result->shown['data'],
                $result->http,
                $result->unused,
                $result->effects,
                $package->version(),
                self::live($package),
            ), $package);
        });
    }

    private function package(string $slug): Package
    {
        return $this->packages->find($slug) ?? throw new PackageNotFound($slug);
    }

    /** What the files being drawn declare. */
    private function manifest(string $slug): PackageManifest
    {
        return $this->tested->manifest($slug) ?? throw new \LogicException('No files of the extension are being drawn.');
    }

    /** Whether customers have the saved files now. */
    private static function live(Package $package): bool
    {
        return $package->state() === PackageState::Enabled && !$package->isStale();
    }
}
