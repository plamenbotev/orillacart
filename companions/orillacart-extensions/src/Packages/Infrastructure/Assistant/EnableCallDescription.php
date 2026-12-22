<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Assistant;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Packages\Application\PackageService;

/**
 * An assistant's enable, as what it would switch on: the owner's yes then covers the extension's files as they
 * were when asked, not only its id and permissions. A file changed between the yes and the call, and the call is
 * refused as changed since (PLAN 1003).
 */
final readonly class EnableCallDescription implements CallDescription
{
    public function __construct(private PackageService $packages) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        if ($tool->name !== 'enable_package' || !\is_string($arguments['id'] ?? null)) {
            return null;
        }
        $grant = \is_array($arguments['grant'] ?? null) ? array_values(array_filter($arguments['grant'], \is_string(...))) : [];

        return $this->packages->enableSummary($arguments['id'], $grant);
    }
}
