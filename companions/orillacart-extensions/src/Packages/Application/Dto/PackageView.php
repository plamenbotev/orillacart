<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageFile;

/**
 * An extension as the admin and the tools see it. The files come with one extension, not with the list, and their
 * contents only where asked: all when it is read, put in place or restored; the one saved after a save; none after
 * a check, a delete, a settings save or a switch (each file then as it was when last read). The settings come as
 * the add-on API shows them: secrets as whether one is set, never the value.
 */
final readonly class PackageView
{
    /**
     * @param list<string>                    $granted
     * @param list<string>                    $needs       what the scripts declare they need, when they compile
     * @param list<FailureView>               $failures    which of its functions failed lately; why is in its runs, for who may change it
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
        public array $failures,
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
         * After an enable or a disable: the extension's files on the web that could not be made what it
         * serves (PHP may not write there), so the old ones may still be served or new ones missing (PLAN 996).
         *
         * @var list<string>|null
         */
        public ?array $filesNotRight = null,
        /** @var list<string>|null the sites the scripts may call (`needs.http`), when they compile */
        public ?array $hosts = null,
        /** @var list<string>|null the headers its routes and gateways read besides those every script does, when they compile */
        public ?array $headers = null,
        /** @var array<string, string>|null what each permission it needs lets it do, in words, for who grants them */
        public ?array $needsSaid = null,
        /** Names the files as they are here: what an enable says yes to. Null in the list. */
        public ?string $filesDigest = null,
    ) {}

    /**
     * An extension as the list shows it: without its files, settings or findings.
     *
     * @param list<string>      $needs what the scripts declare they need, when they compile
     * @param list<FailureView> $failures
     */
    public static function listed(Package $package, array $needs, array $failures): self
    {
        return self::of($package, $needs, $failures, null, null, null, null, null, null, null, null);
    }

    /**
     * One extension as it is read: with what its details say.
     *
     * @param list<FailureView> $failures
     */
    public static function shown(Package $package, PackageDetails $details, array $failures): self
    {
        $contents = $details->contents;
        $files = $contents === false ? null : array_map(static fn(PackageFile $file): PackageFileView => PackageFileView::fromFile($file, $contents === true || \in_array($file->path(), $contents, true)), $package->files());

        return self::of($package, $details->needs, $failures, $files, $details->settings, $details->findings, $details->routes, $details->filesNotRight, $details->hosts, $details->headers, $details->needsSaid, $package->filesDigest());
    }

    /**
     * @param list<string>                                                $needs
     * @param list<FailureView>                                           $failures
     * @param list<PackageFileView>|null                                  $files
     * @param list<array<string, mixed>>|null                             $settings
     * @param list<string>|null                                           $findings
     * @param list<array{method: string, path: string, who: string}>|null $routes
     * @param list<string>|null                                           $filesNotRight
     * @param list<string>|null                                           $hosts
     * @param list<string>|null                                           $headers
     * @param array<string, string>|null                                  $needsSaid
     */
    private static function of(Package $package, array $needs, array $failures, ?array $files, ?array $settings, ?array $findings, ?array $routes, ?array $filesNotRight, ?array $hosts, ?array $headers, ?array $needsSaid, ?string $filesDigest = null): self
    {
        return new self(
            $package->slug(),
            $package->name(),
            $package->version(),
            $package->state()->value,
            $package->isStale(),
            $package->granted(),
            $needs,
            $failures,
            $package->createdAt()->format(\DATE_ATOM),
            $package->updatedAt()->format(\DATE_ATOM),
            $files,
            $settings,
            $findings,
            $routes,
            $filesNotRight,
            $hosts,
            $headers,
            $needsSaid,
            $filesDigest,
        );
    }
}
