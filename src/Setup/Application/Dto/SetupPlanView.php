<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Application\Dto;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Security\Shows;

/**
 * The plan as the owner reads it. Applying it names its fingerprint, so a plan the shop has moved on from since
 * (another manager changed a setting) is not applied unseen.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class SetupPlanView
{
    /**
     * @param list<array{key: string, step: string, summary: Text, details: list<Text>, existing: ?Text, warning: ?Text, replace: bool, removes: bool}> $changes
     */
    public function __construct(
        public array $changes,
        public string $fingerprint,
    ) {}

    /** @param list<PlannedChange> $changes */
    public static function of(array $changes): self
    {
        return new self(
            array_map(static fn(PlannedChange $change): array => ['key' => $change->key, 'step' => $change->step, 'summary' => $change->summary, 'details' => $change->details, 'existing' => $change->existing, 'warning' => $change->warning, 'replace' => $change->replaces() && $change->replacesByDefault, 'removes' => $change->removes], $changes),
            self::fingerprint($changes),
        );
    }

    /** @param list<PlannedChange> $changes */
    public static function fingerprint(array $changes): string
    {
        return hash('sha256', serialize(array_map(
            static fn(PlannedChange $change): array => [$change->key, (string) $change->summary, array_map(strval(...), $change->details), (string) $change->existing, $change->data],
            $changes,
        )));
    }
}
