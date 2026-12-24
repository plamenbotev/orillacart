<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/**
 * The fields of one piece as they came, from the editor, the assistant or the database: each read as what it must be, and
 * none left that the piece does not know (done()).
 */
final class PieceFields
{
    /** @var array<string, true> */
    private array $read = ['type' => true];

    /** @param array<array-key, mixed> $fields */
    public function __construct(
        public readonly string $type,
        private readonly array $fields,
    ) {}

    /** Words with bold, links and values. */
    public function text(string $name): string
    {
        return EmailText::clean($this->raw($name));
    }

    /**
     * @return list<string>
     */
    public function texts(string $name, int $most): array
    {
        return array_map(fn(mixed $text): string => EmailText::clean(\is_string($text) ? $text : throw $this->wrong($name)), $this->list($name, $most));
    }

    /** Plain words on one line. */
    public function string(string $name, int $longest): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->raw($name)));
        if (mb_strlen($text) > $longest) {
            throw $this->wrong($name);
        }

        return $text;
    }

    /** Where a file of the web is; null where the piece says none. */
    public function address(string $name): ?string
    {
        $url = $this->string($name, 2000);
        if ($url === '') {
            return null;
        }

        return preg_match('#^https?://#i', $url) === 1 ? EmailText::address($url) ?? throw $this->wrong($name) : throw $this->wrong($name);
    }

    /** The name of a place or a part. */
    public function name(string $name): string
    {
        $value = $this->raw($name);

        return $value === '' || preg_match('/^[a-z][a-z0-9_-]{0,63}\z/', $value) === 1 ? $value : throw $this->wrong($name);
    }

    /** @param int|null $usual where the field is left out; null when it must be there */
    public function number(string $name, int $least, int $most, ?int $usual): int
    {
        $value = $this->field($name) ?? $usual;

        return \is_int($value) && $value >= $least && $value <= $most ? $value : throw $this->wrong($name);
    }

    public function flag(string $name): bool
    {
        $value = $this->field($name) ?? false;

        return \is_bool($value) ? $value : throw $this->wrong($name);
    }

    /** "#rrggbb"; null where the piece says none. */
    public function color(string $name): ?string
    {
        $value = $this->field($name);

        return $value === null || $value === '' ? null : EmailColor::of($value) ?? throw $this->wrong($name);
    }

    public function align(): ?Align
    {
        return $this->choice('align', Align::class);
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $of
     *
     * @return T|null null where the piece says none
     */
    public function choice(string $name, string $of): ?\BackedEnum
    {
        $value = $this->field($name);
        if ($value === null || $value === '') {
            return null;
        }

        return (\is_string($value) ? $of::tryFrom($value) : null) ?? throw $this->wrong($name);
    }

    /** @return list<mixed> */
    public function list(string $name, int $most): array
    {
        $value = $this->field($name) ?? [];

        return \is_array($value) && array_is_list($value) && \count($value) <= $most ? $value : throw $this->wrong($name);
    }

    /** Refuses a field the piece does not have. */
    public function done(): void
    {
        foreach (array_keys($this->fields) as $name) {
            if (!isset($this->read[$name])) {
                throw new EmailRuleViolation('A piece of the kind "%1$s" has no "%2$s".', 'orillacart_email_piece', values: [$this->type, $name]);
            }
        }
    }

    private function raw(string $name): string
    {
        $value = $this->field($name) ?? '';

        return \is_string($value) ? $value : throw $this->wrong($name);
    }

    private function field(string $name): mixed
    {
        $this->read[$name] = true;

        return $this->fields[$name] ?? null;
    }

    private function wrong(string $name): EmailRuleViolation
    {
        return new EmailRuleViolation('In a piece of the kind "%1$s", "%2$s" is not one the email can have.', 'orillacart_email_piece', values: [$this->type, $name]);
    }
}
