<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;

/**
 * `email "birthday" { title, values, places, samples, subject, pieces }`: an email the extension sends with
 * shop.email.send_own, which the owner lays out beside the shop's. All of it is written down, so none of the extension's
 * code runs to show or send one, and each of its words is translated as a declaration's.
 */
final readonly class ScriptedOwnEmail implements OwnEmail
{
    /**
     * @param array{name: ?string, props: array<string, mixed>, ...} $declaration
     * @param \Closure(string): string                               $word  one of its words in the language of the moment
     * @param \Closure(): list<string>                               $hosts the sites the manager granted it
     */
    public function __construct(
        private string $extension,
        private string $extensionName,
        private array $declaration,
        private \Closure $word,
        private \Closure $hosts,
    ) {}

    /** With the extension's own before it: no extension sends another's. */
    public function id(): string
    {
        return ExtensionDeclarations::registeredName($this->extension, 'email', $this->declaration['name'] ?? '');
    }

    public function title(): string
    {
        return $this->said('title');
    }

    /** With its id: an extension may call itself anything (PLAN 975). */
    public function addOn(): string
    {
        return \sprintf('%s (%s)', $this->extensionName, $this->extension);
    }

    public function values(): array
    {
        return array_map($this->word, self::texts($this->declaration['props']['values'] ?? null));
    }

    public function places(): array
    {
        return array_map($this->word, self::texts($this->declaration['props']['places'] ?? null));
    }

    public function samples(): array
    {
        return self::texts($this->declaration['props']['samples'] ?? null);
    }

    public function subject(): string
    {
        return $this->said('subject');
    }

    public function pieces(): array
    {
        return self::worded($this->declaration['props']['pieces'] ?? null, $this->word);
    }

    public function sites(): array
    {
        return ($this->hosts)();
    }

    /**
     * The pieces with each of their words as $word has it; a part of one that is no piece is left as it is, for the shop
     * to refuse.
     *
     * @param \Closure(string): string $word
     *
     * @return list<array<string, mixed>>
     */
    public static function worded(mixed $pieces, \Closure $word): array
    {
        $worded = [];
        foreach (\is_array($pieces) ? $pieces : [] as $piece) {
            $fields = [];
            foreach (\is_array($piece) ? $piece : [] as $name => $value) {
                $fields[(string) $name] = match (true) {
                    \in_array($name, ['text', 'alt'], true) && \is_string($value) && $value !== '' => $word($value),
                    $name === 'items' && \is_array($value) => array_map(static fn(mixed $item): mixed => \is_string($item) ? $word($item) : $item, $value),
                    $name === 'columns' && \is_array($value) => array_map(static fn(mixed $column): array => self::worded($column, $word), $value),
                    default => $value,
                };
            }
            $worded[] = $fields;
        }

        return $worded;
    }

    /** @return array<string, string> */
    public static function texts(mixed $named): array
    {
        $texts = [];
        foreach (\is_array($named) ? $named : [] as $name => $text) {
            if (\is_string($text)) {
                $texts[(string) $name] = $text;
            }
        }

        return $texts;
    }

    private function said(string $prop): string
    {
        $text = $this->declaration['props'][$prop] ?? null;

        return \is_string($text) ? ($this->word)($text) : '';
    }
}
