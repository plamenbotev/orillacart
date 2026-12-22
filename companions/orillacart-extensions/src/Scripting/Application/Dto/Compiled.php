<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

/**
 * What compiling a package gave: its prepared program (plain data the Engine makes into closures, design 82), or
 * the findings that stopped it.
 */
final readonly class Compiled
{
    /**
     * @param array{manifest: list<mixed>, functions: array<string, array<string, mixed>>}|null $program
     * @param list<Finding>                                                                     $findings
     * @param list<array{text: string, plural: ?string, context: string, line: int}>             $words    what `__`, `_x`, `_n` and `_nx` mark for translation, by the line of the call
     */
    public function __construct(
        public ?array $program,
        public array $findings,
        public array $words = [],
    ) {}

    public function ok(): bool
    {
        return $this->program !== null && $this->findings === [];
    }
}
