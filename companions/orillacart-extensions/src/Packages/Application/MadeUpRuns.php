<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\TestRun;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * How an extension's files run on made-up data alone (design 93), for its tests and its previews both, so that they cannot
 * differ in what they may do: nothing of the shop's is read, whatever a manager granted, nor its stored records and
 * settings; what a run writes is rolled back. The saved files, or files laid over them, enabled or not; a failure
 * counts towards nothing.
 */
final readonly class MadeUpRuns
{
    public function __construct(
        private PackageRepository $packages,
        private Scripts $scripts,
        private ObjectDefinitions $definitions,
        private Transactions $transactions,
        private FilesUnderTest $tested,
        private DrawnViews $drawn,
        private ?Shop $shop = null,
        private ?RolledBackCaches $caches = null,
    ) {}

    /**
     * @template T
     *
     * @param array<string, string|null>|null $files path → content laid over the saved files: a path sent stands in
     *                                         for the saved one or is added, null removes one, the others stay
     * @param \Closure(string $source, string $scope, Grant $grant, TestRun $how, array<string, string> $scripts): T $work
     *
     * @return T
     */
    public function during(string $slug, ?array $files, \Closure $work): mixed
    {
        $package = $this->packages->find($slug) ?? throw new PackageNotFound($slug);
        $readOnly = $this->shop?->isReadOnly() === true;
        if ($readOnly && $files !== null) {
            throw new Refusal('This API key only reads: it tests the saved files, not files sent with the request.', 'orillacart_read_only_key', status: 403);
        }
        $laid = [];
        foreach ($package->files() as $file) {
            $laid[$file->path()] = $file->content();
        }
        // What was sent lies over the saved files: a path stands in for its file or is added, null removes it.
        foreach ($files ?? [] as $path => $content) {
            if ($content === null) {
                unset($laid[(string) $path]);
            } else {
                $laid[(string) $path] = $content;
            }
        }
        try {
            $examples = Example::among($laid);
        } catch (ScriptError $e) {
            throw PackageRuleViolation::example($e);
        }
        $scripts = array_filter($laid, static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY);
        $source = implode("\n", $scripts);
        $scope = $files === null ? $slug : 'test/' . $slug;
        $compiled = $this->scripts->compile($source, $scope);
        if (!$compiled->ok()) {
            $findings = array_map(static fn(array $f): string => \sprintf('%s%s (line %d, column %d)', $f['file'] === '' ? '' : $f['file'] . ': ', $f['message'], $f['line'], $f['column']), PackageService::locate($scripts, $compiled->findings));

            throw new PackageRuleViolation('The extension does not compile: %s', 'orillacart_extension_does_not_compile', values: [implode('; ', $findings)]);
        }
        $manifest = PackageManifest::of($this->scripts->load($source, $scope)->program());
        // What it declares, granted or not: a run on made-up data reaches nothing of the shop's. Its records are kept
        // under a name of the run's, where there are none yet, and go with it.
        $keeps = 't_' . bin2hex(random_bytes(12));
        $grant = new Grant($slug, $manifest->needs(), $manifest->hosts(), keeps: $keeps);
        $this->definitions->use($keeps, $manifest);
        try {
            $narrow = $readOnly ? static fn(HostCatalog $host): HostCatalog => ScriptRunner::readingOnly($host, ScriptTests::RECORDED) : null;
            $how = TestRun::isolated(new RolledBackTests($this->transactions, $this->caches)->forARun())
                ->narrowedBy($narrow)
                ->recording(null, Debugging::secrets($package, $manifest))
                ->with($examples)
                ->drawing($this->drawn->draw(...));

            return $this->tested->during($slug, $manifest, $laid, static fn(): mixed => $work($source, $scope, $grant, $how, $scripts));
        } finally {
            $this->definitions->forget($keeps);
        }
    }

    /**
     * Where a line of the files run together stands.
     *
     * @param array<string, string> $scripts
     *
     * @return array{file: string, line: int}|null
     */
    public static function placed(array $scripts, ?int $line): ?array
    {
        $found = $line === null ? null : (PackageService::locate($scripts, [new Finding($line, 1, '')])[0] ?? null);

        return $found === null ? null : ['file' => $found['file'], 'line' => $found['line']];
    }
}
