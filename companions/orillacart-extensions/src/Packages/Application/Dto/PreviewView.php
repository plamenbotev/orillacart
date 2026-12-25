<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** What a preview drew, on made-up data alone. */
final readonly class PreviewView
{
    /**
     * @param mixed                                                  $data    what the handler answered; null for a block that answers HTML
     * @param list<array{method: string, url: string, status: int}>  $http    the requests it made, as the example answered them
     * @param list<string>                                           $unused  the requests the example answers and nobody made
     * @param list<array{function: string, arguments: list<mixed>}>  $effects what it would have changed or sent
     * @param string                                                 $version the version of the files drawn, which are the saved ones
     * @param bool                                                   $live    whether customers have these files now: enabled, and not changed since
     */
    public function __construct(
        public string $html,
        public mixed $data,
        public array $http,
        public array $unused,
        public array $effects,
        public string $version,
        public bool $live,
    ) {}
}
