<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use OrillaCartExtensions\Scripting\Application\Dto\TestRun;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Domain\Refusal;

/**
 * An extension's own tests, run against the shop whether or not the extension is enabled. The shop's own functions
 * hold to what a manager granted when enabling it (nothing, for one never enabled or since disabled); what the
 * files declare beyond that reaches only the stand-ins, which reach no one. A test reads only the settings it
 * gives itself, never the stored ones, so no stored secret can be read or carried out by a test. Its records and field values are rolled back after each test, its HTTP calls answered
 * from the test's map, its jobs recorded, its mail held and its orders placed as test orders (never sent, never
 * invoiced), so files sent with the request reach no one. Files sent with the request lie over the saved ones (a path sent
 * replaces its file or is added, null removes one), so an editor tests what is on screen and an assistant sends only
 * the file it changed. On a request that may only read (a read-only key), files cannot be sent, and every
 * function that writes refuses in the tests too, as in the extension's runs: the HTTP answers and the jobs, which
 * only record, aside.
 */
final readonly class PackageTests
{
    public function __construct(
        private PackageRepository $packages,
        private Scripts $scripts,
        private ScriptTests $tests,
        private ObjectDefinitions $definitions,
        private Transactions $transactions,
        private \Psr\Clock\ClockInterface $clock,
        private ?Shop $shop = null,
        private ?RolledBackCaches $caches = null,
        private ?Recordings $recordings = null,
    ) {}

    /**
     * @param array<string, string|null>|null $files path → content laid over the saved files: a path sent stands in
     *                                         for the saved one or is added, null removes one, the others stay
     *
     * @param string|null                $debug the test to record for the debugger (design 71), by name
     *
     * @return list<array{name: string, ok: bool, message: ?string, file: ?string, line: ?int, http: list<array{method: string, url: string, status: int}>, jobs: list<array{name: string, payload: mixed, at: ?string}>, used: array<string, int|float>, effects: list<array{function: string, arguments: list<mixed>}>, mocked: list<array{function: string, arguments: list<mixed>}>, stack: list<array{fn: string, file: string, line: int}>, recording: array<string, mixed>|null}>
     */
    public function run(string $slug, ?array $files = null, ?string $debug = null): array
    {
        $package = $this->packages->find($slug) ?? throw new PackageNotFound($slug);
        $readOnly = $this->shop?->isReadOnly() === true;
        if ($readOnly && $files !== null) {
            throw new Refusal('This API key only reads: it tests the saved files, not files sent with the request.', 'orillacart_read_only_key', status: 403);
        }
        $scripts = [];
        foreach ($package->scripts() as $file) {
            $scripts[$file->path()] = $file->content();
        }
        // What was sent lies over the saved files: a path stands in for its file or is added, null removes it.
        foreach ($files ?? [] as $path => $content) {
            if (!str_ends_with((string) $path, '.ocs')) {
                continue;
            }
            if ($content === null) {
                unset($scripts[(string) $path]);
            } else {
                $scripts[(string) $path] = $content;
            }
        }
        $source = implode("\n", $scripts);
        $scope = $files === null ? $slug : 'test/' . $slug;
        $compiled = $this->scripts->compile($source, $scope);
        if (!$compiled->ok()) {
            $findings = array_map(static fn(array $f): string => \sprintf('%s%s (line %d, column %d)', $f['file'] === '' ? '' : $f['file'] . ': ', $f['message'], $f['line'], $f['column']), PackageService::locate($scripts, $compiled->findings));

            throw new PackageRuleViolation('The extension does not compile: %s', 'orillacart_extension_does_not_compile', values: [implode('; ', $findings)]);
        }
        $manifest = PackageManifest::of($this->scripts->load($source, $scope)->program());
        $grant = new Grant($slug, array_values(array_intersect($manifest->needs(), $package->granted())), $manifest->hosts());
        $this->definitions->use($slug, $manifest);
        try {
            $narrow = $readOnly ? static fn(HostCatalog $host): HostCatalog => ScriptRunner::readingOnly($host, ScriptTests::RECORDED) : null;
            $isolate = new RolledBackTests($this->transactions, $this->caches)->forARun();
            $results = $this->tests->run($source, $scope, $grant, TestRun::isolated($isolate)->narrowedBy($narrow)->declaring($manifest->needs())->recording($debug, Debugging::secrets($package, $manifest)));
        } finally {
            $this->definitions->forget($slug);
        }

        return array_map(function (TestResult $result) use ($scripts, $slug): array {
            $placed = $result->line === null ? null : (PackageService::locate($scripts, [new Finding($result->line, 1, '')])[0] ?? null);
            $recording = null;
            if ($result->recorder !== null) {
                $outcome = $result->ok ? ExtensionRun::OK : ExtensionRun::ERROR;
                $recording = Debugging::recording($result->recorder, $scripts, 'test "' . $result->name . '"', $outcome, $result->message, $result->stack);
                $recording = ['id' => $this->keep($slug, 'test "' . $result->name . '"', $outcome, $result->message === null ? null : $result->recorder->clean($result->message), $recording)] + $recording;
            }

            return [
                'name' => $result->name,
                'ok' => $result->ok,
                'message' => $result->message,
                'file' => $placed === null ? null : $placed['file'],
                'line' => $placed === null ? null : $placed['line'],
                'http' => $result->http,
                'jobs' => $result->jobs,
                'used' => $result->used,
                'effects' => $result->effects,
                'mocked' => $result->mocked,
                'stack' => Debugging::stack($scripts, $result->stack),
                'recording' => $recording,
            ];
        }, $results);
    }

    /**
     * Keeps a test's recording for the debugger to open again; a read-only key keeps none, nor does a run whose
     * database refused a write (the tests after it are not run either).
     *
     * @param array<string, mixed> $recording
     */
    private function keep(string $slug, string $what, string $outcome, ?string $message, array $recording): ?int
    {
        if ($this->recordings === null || $this->shop?->isReadOnly() === true || !RolledBackTests::writes($this->transactions)) {
            return null;
        }
        $saved = new ExtensionRecording($slug, ExtensionRecording::TEST, mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH), $outcome, $message, $recording, $this->clock->now());
        $recordings = $this->recordings;
        // After the test's own rolled-back transaction: the recording is kept in one of its own.
        $this->transactions->run(fn() => $recordings->save($saved));

        return $saved->id();
    }
}
