<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Shared\Http\Routing\Tool;

/**
 * A deletion as what it deletes: the tool's own path read as the admin's screen reads it ("the carrier
 * Courier"), or, for something listed in another thing (a customer's address), that thing. The read goes
 * through the same checks as any call, and changes nothing. Tools another description knows are left to it.
 */
final readonly class DeletionDescription implements CallDescription
{
    /** Described by others, with more than a name. */
    private const array ELSEWHERE = ['anonymise_order', 'delete_failed_jobs', 'remove_sample_data', 'reset_email_template'];

    public function __construct(
        private RouteReads $reads,
        private Records $records,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        if ($tool->risk !== Tool::DELETING || \in_array($tool->name, self::ELSEWHERE, true)) {
            return null;
        }
        $route = $this->reads->tool($tool->name);
        if ($route === null) {
            return null;
        }
        $about = $this->records->about($route, $arguments);
        $what = $about['name'] ?? null;
        $of = $about['of'] ?? null;
        if ($what === null && $of === null) {
            return null;
        }
        // "Delete tax group": the thing is the title's words after its verb, as the shop names its tools.
        $thing = mb_strtolower((string) preg_replace('/^\S+\s+/', '', $tool->title));
        if ($what === null) {
            $place = array_last($route->placeholders);
            $id = $place === null ? null : $arguments[$place] ?? null;

            return \sprintf('Removes the %s%s of %s for good.', $thing, \is_scalar($id) && \count($route->placeholders) > 1 ? ' ' . Words::plain((string) $id) : '', $of) . self::extra($tool->name);
        }

        return "Deletes the {$thing} {$what}" . ($of === null ? '' : " of {$of}") . ' for good.' . self::extra($tool->name);
    }

    private static function extra(string $tool): string
    {
        return match ($tool) {
            'delete_order' => "\nOnly an order cancelled or failed, never paid, can go: the shop refuses any other.",
            default => '',
        };
    }
}
