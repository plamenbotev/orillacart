<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/** The names an add-on's tool may not have, because the shop's own tools do. */
final class TakenToolNames
{
    /**
     * @param iterable<ToolSource>       $sources
     * @param class-string<ToolSource>   ...$except the sources that ask, or come after them
     *
     * @return array<string, true>
     */
    public static function of(iterable $sources, string ...$except): array
    {
        $taken = array_fill_keys(McpServer::FINDER, true);
        foreach ($sources as $source) {
            if (!\in_array($source::class, $except, true)) {
                foreach ($source->tools() as $tool) {
                    $taken[$tool->name] = true;
                }
            }
        }

        return $taken;
    }
}
