<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/**
 * Which file a line is in, and which line of it: an extension's `.ocs` files are compiled joined, a line break
 * between them, and whoever mends one looks in the file. The one place that tells, for the check's findings, the
 * debugger, a run's errors and the words to translate (PLAN 1473).
 */
final readonly class ScriptLines
{
    /** @var list<array{int, string}> the joined text's line each file starts at, in order */
    private array $starts;

    /** @param array<string, string> $scripts path → content, in the order they were joined */
    public function __construct(array $scripts)
    {
        $starts = [];
        $line = 1;
        foreach ($scripts as $path => $content) {
            $starts[] = [$line, $path];
            $line += substr_count($content, "\n") + 1;
        }
        $this->starts = $starts;
    }

    /**
     * @param int $line of the joined text, from 1; 0 where it is not known
     *
     * @return array{file: string, line: int} no file for a line before the first
     */
    public function at(int $line): array
    {
        $file = '';
        $before = 0;
        foreach ($this->starts as [$start, $path]) {
            if ($line < $start) {
                break;
            }
            $file = $path;
            $before = $start - 1;
        }

        return ['file' => $file, 'line' => max(0, $line - $before)];
    }
}
