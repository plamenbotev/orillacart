<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain\View;

/**
 * One part of a template, as ViewParser reads it: text, a value, words, a partial or a section. Nothing else a
 * template can be.
 */
final readonly class ViewNode
{
    public const string TEXT = 'text';
    public const string VALUE = 'value';
    public const string WORDS = 'words';
    public const string PARTIAL = 'partial';
    public const string SECTION = 'section';

    /**
     * @param self::TEXT|self::VALUE|self::WORDS|self::PARTIAL|self::SECTION $kind
     * @param string                                                         $text     the text, the words or the partial's path
     * @param list<string>                                                   $path     a value's or a section's names; none for the current item
     * @param list<self>                                                     $nodes    a section's
     * @param bool                                                           $inverted a section shown when its value is empty
     * @param int                                                            $line     the line words are on, for translators
     */
    private function __construct(public string $kind, public string $text = '', public array $path = [], public array $nodes = [], public bool $inverted = false, public int $line = 0) {}

    public static function text(string $html): self
    {
        return new self(self::TEXT, $html);
    }

    /** @param list<string> $path */
    public static function value(array $path): self
    {
        return new self(self::VALUE, path: $path);
    }

    public static function words(string $words, int $line): self
    {
        return new self(self::WORDS, $words, line: $line);
    }

    public static function partial(string $path): self
    {
        return new self(self::PARTIAL, $path);
    }

    /**
     * @param list<string> $path
     * @param list<self>   $nodes
     */
    public static function section(array $path, bool $inverted, array $nodes): self
    {
        return new self(self::SECTION, path: $path, nodes: $nodes, inverted: $inverted);
    }

    /** The path as written: `order.total`, or `.` for the current item. */
    public function written(): string
    {
        return $this->path === [] ? '.' : implode('.', $this->path);
    }
}
