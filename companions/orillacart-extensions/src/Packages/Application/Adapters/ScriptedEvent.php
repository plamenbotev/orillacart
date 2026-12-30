<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `event "points_reached" { says: "A customer has 100 points", values: { customer: customer, points: number } }`: what an
 * extension tells the other add-ons happened, with events.announce.
 */
final readonly class ScriptedEvent
{
    /** The most characters of a text it gives: whoever hears looks the rest up. */
    public const int LONGEST_TEXT = 1000;

    /** Its name in the shop. */
    public string $name;
    private string $says;
    /** @var array<string, string> by the value's name, its kind as the script writes it */
    private array $values;

    /** @param array{name: ?string, props: array<string, mixed>, ...} $declaration */
    public function __construct(string $extension, array $declaration)
    {
        $this->name = ExtensionDeclarations::registeredName($extension, 'event', $declaration['name'] ?? '');
        $says = $declaration['props']['says'] ?? null;
        $this->says = \is_string($says) ? $says : '';
        $values = $declaration['props']['values'] ?? null;
        $kinds = [];
        foreach (\is_array($values) ? $values : [] as $name => $kind) {
            $kinds[(string) $name] = ObjectDefinitions::word($kind);
        }
        $this->values = $kinds;
    }

    /**
     * As the shop has it: every value may be left out.
     *
     * @param \Closure(string): string $word its words in the language shown
     */
    public function declared(\Closure $word): EventDeclaration
    {
        return new EventDeclaration(
            $this->name,
            $word($this->says),
            array_map(static fn(string $kind): string => match ($kind) {
                'number' => '?float',
                'text' => '?string',
                'boolean' => '?bool',
                default => '?int',
            }, $this->values),
            order: $this->first('order'),
            customer: $this->first('customer'),
        );
    }

    /**
     * What the script announces it with, as declared: null for a value left out.
     *
     * @return array<string, mixed>
     */
    public function given(mixed $values): array
    {
        if ($values !== null && (!\is_array($values) || ($values !== [] && array_is_list($values)))) {
            throw new ScriptError('events.announce takes its values as a map: events.announce("points_reached", { customer: 12 })');
        }
        $other = array_key_first(array_diff_key($values ?? [], $this->values));
        if ($other !== null) {
            throw new ScriptError(\sprintf('The event declares no value "%s"', mb_strimwidth((string) $other, 0, 40, '…')));
        }
        $given = [];
        foreach ($this->values as $name => $kind) {
            $value = $values[$name] ?? null;
            $given[$name] = $value === null ? null : self::value($name, $kind, $value);
        }

        return $given;
    }

    private static function value(string $name, string $kind, mixed $value): int|float|string|bool
    {
        if ($kind === 'number') {
            return \is_int($value) || \is_float($value) ? (float) $value : throw new ScriptError(\sprintf('"%s" is a number', $name));
        }
        if ($kind === 'boolean') {
            return \is_bool($value) ? $value : throw new ScriptError(\sprintf('"%s" is true or false', $name));
        }
        if ($kind !== 'text') {
            return Ops::integer($value);
        }
        $text = Ops::text($value);

        return mb_strlen($text) <= self::LONGEST_TEXT ? $text : throw new ScriptError(\sprintf('"%s" is a text of at most %d characters: give an id, and let whoever hears look the rest up', $name, self::LONGEST_TEXT));
    }

    private function first(string $kind): ?string
    {
        $name = array_search($kind, $this->values, true);

        return $name === false ? null : (string) $name;
    }
}
