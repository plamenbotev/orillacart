<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * The secrets one run hides wherever it leaves text: its log lines, its errors, its recording. It starts with the
 * extension's secret settings and grows as the run learns more (a token saved with settings.set, one met under a
 * name that says so), so a line written after the run met a secret hides it too. One list per run, shared by the
 * run's grant and its recorder.
 */
final class RunSecrets
{
    /** The shortest value taken as a secret: a shorter one would hide ordinary words and numbers. */
    public const int SHORTEST = 4;
    /** How many values a run learns, past those it started with. */
    private const int MOST_LEARNED = 200;

    /** @var list<string> */
    private array $values = [];
    private int $learned = 0;

    /** @param list<string> $values the extension's secret settings' values */
    public function __construct(array $values = [])
    {
        foreach ($values as $value) {
            $this->keep($value);
        }
    }

    /** A value the run met that is a secret: hidden from now on, and in what it left before (Recorder::events()). */
    public function learn(string $value): void
    {
        if ($this->learned < self::MOST_LEARNED && $this->keep($value)) {
            ++$this->learned;
        }
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->values;
    }

    private function keep(string $value): bool
    {
        if (\strlen($value) < self::SHORTEST || \in_array($value, $this->values, true)) {
            return false;
        }
        $this->values[] = $value;

        return true;
    }
}
