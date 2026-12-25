<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;

/**
 * The files of an extension while its tests run over them (PLAN 1386), for what else reads an extension's files: its
 * templates and the filters it declares. A test of a draft, or of files changed since they were enabled, uses the
 * files it tests, not the ones customers use.
 */
final class FilesUnderTest
{
    /** @var array<string, array{manifest: PackageManifest, files: array<string, string>}> by extension */
    private array $tested = [];

    /**
     * @template T
     *
     * @param array<string, string> $files path → content
     * @param \Closure(): T         $work
     *
     * @return T
     */
    public function during(string $slug, PackageManifest $manifest, array $files, \Closure $work): mixed
    {
        $before = $this->tested;
        $this->tested[$slug] = ['manifest' => $manifest, 'files' => $files];
        try {
            return $work();
        } finally {
            $this->tested = $before;
        }
    }

    public function has(string $slug): bool
    {
        return isset($this->tested[$slug]);
    }

    /** What the files under test declare; null when none of the extension's are. */
    public function manifest(string $slug): ?PackageManifest
    {
        return $this->tested[$slug]['manifest'] ?? null;
    }

    public function file(string $slug, string $path): ?string
    {
        return $this->tested[$slug]['files'][$path] ?? null;
    }
}
