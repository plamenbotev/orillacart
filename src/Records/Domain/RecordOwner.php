<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

/**
 * Whose the records are: a script extension or a PHP plugin, by its name. Both kinds choose their names freely, so the
 * kind is part of what the rows are kept under: a script "bookings" and a plugin "bookings" never meet.
 */
final readonly class RecordOwner
{
    /** The kind, a colon and a name of up to 40 characters. */
    public const int LONGEST = 48;
    private const string SCRIPT = 'script';
    private const string PLUGIN = 'plugin';

    private function __construct(public bool $isScript, public string $name)
    {
        if ($name === '' || mb_strlen($this->key()) > self::LONGEST) {
            throw new \InvalidArgumentException(\sprintf('"%s" cannot keep records: a name has 1 to 40 characters.', $name));
        }
    }

    public static function script(string $extension): self
    {
        return new self(true, $extension);
    }

    public static function plugin(string $plugin): self
    {
        return new self(false, $plugin);
    }

    /** As the rows name it. */
    public function key(): string
    {
        return ($this->isScript ? self::SCRIPT : self::PLUGIN) . ':' . $this->name;
    }

    public static function of(string $key): self
    {
        [$kind, $name] = explode(':', $key, 2) + [1 => ''];

        return match ($kind) {
            self::SCRIPT => self::script($name),
            self::PLUGIN => self::plugin($name),
            default => throw new \UnexpectedValueException(\sprintf('"%s" owns no records.', $key)),
        };
    }
}
