<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\MakerView;
use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Extension\Catalog\MakerDraft;
use OrillaCart\Extension\Catalog\Makers as MakersForAddOns;
use OrillaCart\Extension\Catalog\MakerSummary;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Validation\CommandChecks;

/** The makers as add-ons read, add and change them, checked as the Makers screen's are. */
final readonly class AddOnMakers implements MakersForAddOns
{
    public function __construct(private Makers $makers, private CommandChecks $checks) {}

    public function all(): array
    {
        return array_map(self::summary(...), $this->makers->makers());
    }

    public function add(MakerDraft $maker): MakerSummary
    {
        return $this->saved(null, $maker);
    }

    public function change(int $id, MakerDraft $changes): MakerSummary
    {
        return $this->saved(array_find($this->makers->makers(), static fn(MakerView $one): bool => $one->id === $id) ?? throw new \InvalidArgumentException(\sprintf('There is no maker %d.', $id)), $changes);
    }

    /** @param MakerView|null $was null for a new one */
    private function saved(?MakerView $was, MakerDraft $draft): MakerSummary
    {
        $command = new SaveMaker(
            $draft->name ?? $was->name ?? '',
            $draft->address ?? $was->address ?? '',
            $draft->country ?? $was->country ?? '',
            $draft->contact ?? $was->contact ?? '',
            $draft->responsibleId === 0 ? null : $draft->responsibleId ?? $was?->responsibleId,
            $draft->brandIds ?? $was->brandIds ?? [],
            $draft->categoryIds ?? $was->categoryIds ?? [],
            $draft->makesTheRest ?? $was->makesTheRest ?? false,
        );
        $this->checks->check($command);
        try {
            return self::summary($was === null ? $this->makers->create($command) : $this->makers->update($was->id, $command));
        } catch (RuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    private static function summary(MakerView $maker): MakerSummary
    {
        return new MakerSummary($maker->id, $maker->name, $maker->address, $maker->country, $maker->contact, $maker->responsibleId, $maker->inEu, $maker->brandIds, $maker->categoryIds, $maker->makesTheRest);
    }
}
