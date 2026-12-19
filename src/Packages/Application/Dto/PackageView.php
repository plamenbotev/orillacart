<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageFile;
use OrillaCart\Shared\Security\Shows;

/**
 * An extension as the admin and the tools see it. The files come with one extension, not with the list, and their
 * contents only where asked: all when it is read, put in place or restored; the one saved after a save; none after
 * a check, a delete, a settings save or a switch (each file then as it was when last read). The settings come as
 * the add-on API shows them: secrets as whether one is set, never the value.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PackageView
{
    /**
     * @param list<string>                    $granted
     * @param list<string>                    $needs       what the scripts declare they need, when they compile
     * @param list<PackageFileView>|null      $files
     * @param list<array<string, mixed>>|null $settings    the declared settings with their shown values
     * @param list<string>|null               $findings    what the static check says, when asked
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $state,
        public bool $stale,
        public array $granted,
        public array $needs,
        public int $failures,
        public ?string $lastProblem,
        public string $createdAt,
        public string $updatedAt,
        public ?array $files = null,
        public ?array $settings = null,
        public ?array $findings = null,
        /**
         * The routes the scripts declare, when they compile (design 59's editor completes their paths).
         *
         * @var list<array{method: string, path: string, who: string}>|null
         */
        public ?array $routes = null,
        /**
         * After an enable, a disable or a stop: the extension's files on the web that could not be made what it
         * serves (PHP may not write there), so the old ones may still be served or new ones missing (PLAN 996).
         *
         * @var list<string>|null
         */
        public ?array $filesNotRight = null,
    ) {}

    /**
     * An extension as the list shows it: without its files, settings or findings.
     *
     * @param list<string> $needs what the scripts declare they need, when they compile
     */
    public static function listed(Package $package, array $needs): self
    {
        return self::of($package, $needs, null, null, null, null, null);
    }

    /** One extension as it is read: with what its details say. */
    public static function shown(Package $package, PackageDetails $details): self
    {
        $contents = $details->contents;
        $files = $contents === false ? null : array_map(static fn(PackageFile $file): PackageFileView => PackageFileView::fromFile($file, $details->currentHashes[$file->path()] ?? null, $contents === true || \in_array($file->path(), $contents, true)), $package->files());

        return self::of($package, $details->needs, $files, $details->settings, $details->findings, $details->routes, $details->filesNotRight);
    }

    /**
     * @param list<string>                                                $needs
     * @param list<PackageFileView>|null                                  $files
     * @param list<array<string, mixed>>|null                             $settings
     * @param list<string>|null                                           $findings
     * @param list<array{method: string, path: string, who: string}>|null $routes
     * @param list<string>|null                                           $filesNotRight
     */
    private static function of(Package $package, array $needs, ?array $files, ?array $settings, ?array $findings, ?array $routes, ?array $filesNotRight): self
    {
        return new self(
            $package->slug(),
            $package->name(),
            $package->version(),
            $package->state()->value,
            $package->isStale(),
            $package->granted(),
            $needs,
            $package->failures(),
            $package->lastProblem(),
            $package->createdAt()->format(\DATE_ATOM),
            $package->updatedAt()->format(\DATE_ATOM),
            $files,
            $settings,
            $findings,
            $routes,
            $filesNotRight,
        );
    }
}
