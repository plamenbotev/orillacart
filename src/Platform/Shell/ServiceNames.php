<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use Psy\Completion\AnalysisResult;
use Psy\Completion\Source\SourceInterface;

/**
 * Tab at `$app->get('…` offers the services' names (ShellServices::names()): `OrderRepo` finds `OrderRepository`.
 */
final readonly class ServiceNames implements SourceInterface
{
    public function __construct(private ShellServices $services) {}

    public function appliesToKind(int $kinds): bool
    {
        return true;
    }

    /** @return list<string> */
    public function getCompletions(AnalysisResult $analysis): array
    {
        if (preg_match('/\$app\s*->\s*get\(\s*[\'"]([\w\\\\]*)\z/', $analysis->input, $typed) !== 1) {
            return [];
        }

        return $this->services->names($typed[1]);
    }
}
