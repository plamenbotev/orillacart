<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\Dto\RouteTool;

/**
 * What a call is about, as the shop's own reads show it: its path's read, the row of the list it is in, or, for a
 * part with no read of its own, the thing it is a part of. The one place that finds and names it.
 */
final readonly class Records
{
    /** What names a thing in the shop's answers, in this order. */
    private const array NAMES = ['name', 'title', 'label', 'code', 'number', 'email', 'file_name', 'filename'];

    /** Paths whose values another read shows. */
    private const array SHOWN_AT = ['/tax/eu-threshold' => '/tax/settings', '/payment-methods/{gateway}' => '/payment-methods'];

    /** What a list calls its rows' id, where it is not "id". */
    private const array IDS = ['id', 'line', 'position', 'gateway', 'key', 'file'];

    public function __construct(private RouteReads $reads) {}

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{name: ?string, of: ?string, data: array<mixed>}|null its name, the name of what it is part of, and
     *                                                                    what the shop shows of it; null for nothing found
     */
    public function about(RouteTool $tool, array $arguments): ?array
    {
        // Something new, or work on no one thing: the path's read is the list of the others.
        return str_contains($tool->path, '{') || $tool->method === 'PUT' ? $this->at($tool->path, $tool, $arguments) : null;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{name: ?string, of: ?string, data: array<mixed>}|null
     */
    private function at(string $path, RouteTool $tool, array $arguments): ?array
    {
        $data = $this->reads->read(self::SHOWN_AT[$path] ?? $path, $tool, $arguments);
        if ($path === '/tax/eu-threshold' && \array_key_exists('eu_threshold', $data ?? [])) {
            $data = ['threshold' => $data['eu_threshold']];
        }
        if ($data !== null && !isset(self::SHOWN_AT[$path])) {
            return ['name' => str_contains($path, '{') ? self::named($data) : null, 'of' => null, 'data' => $data];
        }
        if (preg_match('#^(.*)/([^/{}]+)/\{([^}]+)\}$#D', $path, $found) !== 1) {
            if ($data !== null) {
                return ['name' => null, 'of' => null, 'data' => $data];
            }
            // "/orders/{id}/contact": the order's.
            $of = preg_replace('#/[^/{}]+$#', '', $path);

            $whole = \is_string($of) && $of !== $path && str_contains($of, '{') ? $this->at($of, $tool, $arguments) : null;

            return $whole === null ? null : ['name' => null, 'of' => $whole['name'] ?? $whole['of'], 'data' => $whole['data']];
        }
        [, $parentPath, $kind, $placeholder] = $found;
        $id = $arguments[$tool->placeholders[$placeholder] ?? $placeholder] ?? null;
        $row = self::row($data ?? $this->reads->read("{$parentPath}/{$kind}", $tool, $arguments), $id);
        $parent = str_contains($parentPath, '{') ? $this->at($parentPath, $tool, $arguments) : null;
        $row ??= $parent === null || !\is_array($parent['data'][$kind] ?? null) ? null : self::row($parent['data'][$kind], $id);
        if ($row === null) {
            return $parent === null ? null : ['name' => null, 'of' => $parent['name'], 'data' => []];
        }

        return ['name' => self::named($row), 'of' => $parent['name'] ?? null, 'data' => $row];
    }

    /**
     * @param array<mixed>|null $list the rows, or an answer with the rows under its one list ({"stockrooms": […]})
     *
     * @return array<mixed>|null
     */
    private static function row(?array $list, mixed $id): ?array
    {
        if ($list === null || !\is_scalar($id)) {
            return null;
        }
        $rows = array_is_list($list) ? $list : (array_values(array_filter($list, static fn(mixed $value): bool => \is_array($value) && array_is_list($value)))[0] ?? []);
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            foreach (self::IDS as $key) {
                if (\is_scalar($row[$key] ?? null) && (string) $row[$key] === (string) $id) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $data
     */
    public static function named(array $data): ?string
    {
        foreach ([$data, ...array_filter($data, \is_array(...))] as $level) {
            foreach (self::NAMES as $key) {
                $value = $level[$key] ?? null;
                if ((\is_string($value) && trim($value) !== '') || \is_int($value)) {
                    // An order is known by its number and its customer.
                    return $key === 'number' ? "#{$value}" . (\is_string($level['email'] ?? null) ? ' (' . Words::plain($level['email']) . ')' : '') : '"' . Words::plain((string) $value) . '"';
                }
            }
        }

        return null;
    }
}
