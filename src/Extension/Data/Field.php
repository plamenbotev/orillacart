<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/** One field of an ObjectType. Since version 42. */
final readonly class Field
{
    /** A letter, then letters, digits and underscores: up to 40 characters. */
    public const string NAME = '/\A[a-z][A-Za-z0-9_]{0,39}\z/';

    /**
     * @param string       $name    lowercase first letter, then letters, digits and underscores, up to 40. Values are kept
     *                              by it: another name is another field
     * @param bool         $indexed whether queries may filter and sort by it. Orders, products and customers always are
     * @param list<string> $of      the texts of a Kind::Choice
     * @param int          $longest the most characters of a Kind::Text
     */
    public function __construct(
        public string $name,
        public Kind $kind,
        public bool $indexed = false,
        public array $of = [],
        public int $longest = 2000,
    ) {
        if (preg_match(self::NAME, $name) !== 1 || \in_array(strtolower($name), ['id', 'type', 'created_at', 'updated_at'], true)) {
            throw new \LogicException(\sprintf('A field cannot be called "%s": it takes a lowercase letter, then letters, digits and underscores, up to 40, and is not id, type, created_at or updated_at.', $name));
        }
        if (($kind === Kind::Choice) !== ($of !== [])) {
            throw new \LogicException(\sprintf('The field "%s": a choice names the texts to choose from, and no other kind does.', $name));
        }
        if ($indexed && ($kind === Kind::List || $kind === Kind::Map)) {
            throw new \LogicException(\sprintf('The field "%s" is a list or a map, which queries do not filter or sort by.', $name));
        }
        if ($longest < 1) {
            throw new \LogicException(\sprintf('The field "%s" takes no text at all.', $name));
        }
    }
}
