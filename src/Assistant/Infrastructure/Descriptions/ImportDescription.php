<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Exchange\Application\Dto\ColumnView;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Shared\Domain\NotFound;

/**
 * An import of products as what its file holds: its name and size, the columns it changes, its first rows whole, and a
 * mark that stands for the rest, so a yes is for this file.
 */
final readonly class ImportDescription implements CallDescription
{
    /** Rows told; a longer file is for the owner to read where it was made. */
    private const int ROWS = 50;

    public function __construct(private ProductImports $imports) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        $id = Words::int($arguments, 'id');
        if ($id === null || $tool->name !== 'start_product_import') {
            return null;
        }
        try {
            $import = $this->imports->import($id);
            [$rows, $mark] = $this->imports->peek($id, self::ROWS);
        } catch (NotFound) {
            return null;
        }
        $lines = [
            "Imports {$import->rows} " . ($import->rows === 1 ? 'row' : 'rows') . ' of the file ' . Words::quoted($import->filename) . " ({$mark}), each a product changed or made.",
            'A new product goes on sale at once, unless its row has another status.',
            'It sets: ' . implode(', ', array_map(static fn(ColumnView $column): string => Words::plain($column->id), $import->columns)) . '.',
        ];
        if ($import->ignored !== []) {
            $lines[] = 'It passes over the columns: ' . implode(', ', array_map(Words::plain(...), $import->ignored)) . '.';
        }
        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $column => $cell) {
                if ($cell !== '') {
                    $cells[] = Words::plain($column) . ': ' . Words::plain($cell);
                }
            }
            $lines[] = '• ' . implode('; ', $cells);
        }
        if ($import->rows > \count($rows)) {
            $lines[] = 'And ' . ($import->rows - \count($rows)) . ' more rows. Ask for the file to read them all before you say yes.';
        }

        return implode("\n", $lines);
    }
}
