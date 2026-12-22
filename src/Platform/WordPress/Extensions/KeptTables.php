<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Tables;

/** How far an add-on's tables are on a site, as the shop keeps it in an option there (AddOnTables). */
final readonly class KeptTables
{
    /**
     * @param string $plugin the plugin's main file, as WordPress names it: "acme-bookings/acme-bookings.php"
     * @param list<string> $done a hash of each step finished, in order
     * @param int|null $running the step begun and not known to have ended
     * @param array{step: int, hash: string, message: string, at: int}|null $failed
     */
    public function __construct(
        public string $plugin,
        public array $done = [],
        public ?int $running = null,
        public ?array $failed = null,
    ) {}

    /** @return array<string, self> by the add-ons' names */
    public static function all(mixed $option): array
    {
        $all = [];
        foreach (\is_array($option) ? $option : [] as $name => $kept) {
            if (!\is_string($name) || !\is_array($kept) || !\is_string($kept['plugin'] ?? null) || !\is_array($kept['done'] ?? null)) {
                continue;
            }
            $failed = \is_array($kept['failed'] ?? null) ? $kept['failed'] : [];
            $all[$name] = new self(
                $kept['plugin'],
                array_values(array_filter($kept['done'], \is_string(...))),
                \is_int($kept['running'] ?? null) ? $kept['running'] : null,
                \is_int($failed['step'] ?? null) && \is_string($failed['hash'] ?? null) && \is_string($failed['message'] ?? null) && \is_int($failed['at'] ?? null)
                    ? ['step' => $failed['step'], 'hash' => $failed['hash'], 'message' => $failed['message'], 'at' => $failed['at']]
                    : null,
            );
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public function toOption(): array
    {
        return array_filter(['plugin' => $this->plugin, 'done' => $this->done, 'running' => $this->running, 'failed' => $this->failed], static fn(mixed $value): bool => $value !== null);
    }

    /** @return list<string> a hash of each step of the add-on's, blind to how its spaces and lines are laid out */
    public static function hashes(Tables $tables): array
    {
        return array_values(array_map(static fn(string $sql): string => hash('xxh3', preg_replace('/\s+/', ' ', trim($sql)) ?? $sql), $tables->steps));
    }

    /**
     * Whether the site has run every step of the add-on's, as they are now. One with more steps done than the add-on
     * has is an older version put back.
     */
    public function hasAll(Tables $tables, string $plugin): bool
    {
        $steps = self::hashes($tables);

        return $this->plugin === $plugin && \array_slice($this->done, 0, \count($steps)) === $steps;
    }

    /** Whether a step it has run says something else now. */
    public function hasChanged(Tables $tables): bool
    {
        $steps = self::hashes($tables);
        $both = min(\count($steps), \count($this->done));

        return \array_slice($steps, 0, $both) !== \array_slice($this->done, 0, $both);
    }
}
