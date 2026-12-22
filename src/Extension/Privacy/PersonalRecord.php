<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/** One thing an add-on keeps of a person, as their export shows it. Since version 42. */
final readonly class PersonalRecord
{
    /**
     * @param string $group what kind of thing it is, translated; those of one group stand together: "Appointments"
     * @param array<string, string> $values by name, translated: ['Date' => '22 December 2026']
     */
    public function __construct(
        public string $group,
        public array $values,
    ) {}
}
