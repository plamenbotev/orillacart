<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/**
 * What one extension's view shows beside the extension itself (PackageView::shown): every part named, none left
 * out by its place in a long list.
 */
final readonly class PackageDetails
{
    /**
     * @param list<string>                                           $needs         what the scripts declare they need,
     *                                                                              when they compile
     * @param bool|list<string>                                      $contents      the files with every content (true),
     *                                                                              with these paths' only, or none (false)
     * @param list<array<string, mixed>>|null                        $settings      the declared settings, shown values
     * @param list<string>|null                                      $findings      what the static check says
     * @param list<array{method: string, path: string, who: string}>|null $routes  the routes, when they compile
     * @param list<string>|null                                      $filesNotRight after an enable, a disable or a stop:
     *                                                                              files on the web not made right
     */
    public function __construct(
        public array $needs,
        public bool|array $contents,
        public ?array $settings,
        public ?array $findings,
        public ?array $routes,
        public ?array $filesNotRight,
        /** @var list<string>|null the sites the scripts may call, when they compile */
        public ?array $hosts = null,
        /** @var list<string>|null the headers its routes and gateways read besides those every script does, when they compile */
        public ?array $headers = null,
        /** @var array<string, string>|null what each permission it needs lets it do, in words */
        public ?array $needsSaid = null,
    ) {}
}
