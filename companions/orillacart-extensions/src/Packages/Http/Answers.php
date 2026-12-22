<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCartExtensions\Packages\Application\PackageRefusals;
use OrillaCartExtensions\Packages\Application\SiteWords;

/**
 * How the extensions' own routes read what they are sent and answer: views as JSON with names in snake_case.
 *
 * @phpstan-import-type Schema from Input
 */
final readonly class Answers
{
    public function __construct(private SiteWords $words, private PackageRefusals $refusals) {}

    /**
     * @param \Closure(): mixed $work what the route does; what it returns is sent
     *
     * @throws Refused
     */
    public function ok(\Closure $work, int $status = 200): Answer
    {
        return Answer::json(self::plain($this->refusals->around($work)), $status);
    }

    /**
     * @param Schema $schema the tool's input
     * @param array<string, string> $words in English, what is said when a field does not match its pattern
     *
     * @throws Refused naming the fields at fault
     */
    public function input(Request $request, array $schema, array $words = []): Input
    {
        return Input::of($request, $schema, $this->words, $words);
    }

    /**
     * What one field is refused for.
     *
     * @param string $english with sprintf() placeholders for the values
     * @param list<int|float|string> $values
     *
     * @throws Refused
     */
    public function refuse(string $field, string $english, array $values = []): never
    {
        throw Input::invalid([['field' => $field, 'message' => $this->words->text($english, $values)]], $this->words);
    }

    /**
     * The number in the path, for something counted from 1.
     *
     * @throws Refused 404 for a number nothing can have
     */
    public function number(Request $request, string $part): int
    {
        $number = filter_var($request->params[$part] ?? '', \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return \is_int($number) ? $number : throw new Refused($this->words->text('Not found.'), 404, 'orillacart_not_found');
    }

    /** A view as an array: its public properties, their names in snake_case. The keys of a map stay as they are. */
    private static function plain(mixed $value): mixed
    {
        $value = match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            $value instanceof \Traversable => iterator_to_array($value),
            $value instanceof \stdClass => (array) $value,
            \is_object($value) => self::named(get_object_vars($value)),
            default => $value,
        };

        return \is_array($value) ? array_map(self::plain(...), $value) : $value;
    }

    /**
     * @param array<mixed> $properties
     *
     * @return array<string, mixed>
     */
    private static function named(array $properties): array
    {
        $named = [];
        foreach ($properties as $name => $value) {
            $named[strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', (string) $name))] = $value;
        }

        return $named;
    }
}
