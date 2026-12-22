<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

/**
 * Whose the records are: a plugin, or one part of it, such as a script extension of OrillaCart Extensions. Each plugin
 * names its parts freely, so the plugin is part of what the rows are kept under: a plugin "bookings" and another's part
 * "bookings" never meet.
 */
final readonly class RecordOwner
{
    /** The kind, the plugin's name and the part's, of up to 40 characters each, with a colon between. */
    public const int LONGEST = 88;
    private const string PLUGIN = 'plugin';
    private const string NAME = '/\A[a-z][a-z0-9_]{0,39}\z/';

    /** What the shop calls it outside: the part's name, or the plugin's. */
    public string $name;

    private function __construct(public string $plugin, public ?string $part)
    {
        foreach ([$plugin, $part ?? $plugin] as $name) {
            if (preg_match(self::NAME, $name) !== 1) {
                throw new \InvalidArgumentException(\sprintf('"%s" cannot keep records: a name has 1 to 40 lowercase letters, digits and underscores.', $name));
            }
        }
        $this->name = $part ?? $plugin;
    }

    public static function plugin(string $plugin, ?string $part = null): self
    {
        return new self($plugin, $part);
    }

    /** As the rows name it. */
    public function key(): string
    {
        return self::PLUGIN . ':' . $this->plugin . ($this->part === null ? '' : ':' . $this->part);
    }

    public static function of(string $key): self
    {
        $parts = explode(':', $key);
        if ($parts[0] !== self::PLUGIN || \count($parts) < 2 || \count($parts) > 3) {
            throw new \UnexpectedValueException(\sprintf('"%s" owns no records.', $key));
        }

        return new self($parts[1], $parts[2] ?? null);
    }
}
