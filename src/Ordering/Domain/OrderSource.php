<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

/**
 * Where an order came from, when not from the shop's own pages alone, written "kind:name": the kind is what
 * brought it (a shopper's AI agent), the name which one (the host of the agent's profile). The orders list
 * filters by the whole of it, or by the kind alone.
 */
final class OrderSource
{
    /** A shopper's AI agent prepared the checkout (design 75). */
    public const string AGENT = 'agent';

    private const string KIND = '[a-z][a-z0-9_]{0,19}';
    private const string NAME = '[a-z0-9]([a-z0-9.-]{0,77}[a-z0-9])?';

    /** A source, or a kind alone, as a filter may name it. */
    public const string PATTERN = '/^' . self::KIND . '(:' . self::NAME . ')?$/D';

    /**
     * @throws \InvalidArgumentException for a kind or a name that is not written as one
     */
    public static function of(string $kind, string $name): string
    {
        $name = strtolower($name);
        if (preg_match('/^' . self::KIND . '$/D', $kind) !== 1 || preg_match('/^' . self::NAME . '$/D', $name) !== 1) {
            throw new \InvalidArgumentException('An order\'s source is a kind and a host name.');
        }

        return $kind . ':' . $name;
    }

    /** Whether the filter names a kind alone: every source of that kind is meant. */
    public static function isKind(string $source): bool
    {
        return !str_contains($source, ':');
    }
}
