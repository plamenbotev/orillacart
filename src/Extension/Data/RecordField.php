<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * A field of the add-on's own on the shop's products, orders or customers. It is the add-on's alone until it says who
 * else may see or change it. Since version 42.
 *
 *     new RecordField(ShopRecord::Order, 'gate', Kind::Text, __('Gate', 'bookings'), edited: true)
 */
final readonly class RecordField
{
    /**
     * @param string       $name   lowercase first letter, then letters, digits and underscores, up to 40. Values are kept
     *                             by it: another name is another field
     * @param Kind         $kind   any but Order, Product and Customer
     * @param string       $title  what people read, translated
     * @param list<string> $of     the texts of a Kind::Choice
     * @param bool         $shown  staff see it on the record's screen, and it is in the shop's REST answers to staff,
     *                             under extensions.<the store's name>
     * @param bool         $edited staff may change it there too, whoever may change the record; it is shown then
     * @param bool         $themes the shop's templates that show the record may print it, for anyone to read:
     *                             {{ ext.<the store's name>.product.<field> }}, .order or .customer
     * @param string|null  $filter products only: shoppers may filter the catalogue by it, under this name. The owner
     *                             picks the name for a filter, so it is the same in every language: not translated
     * @param string|null  $help    a line under the field on the record's screen, translated
     * @param mixed        $default what the shop shows while nothing is set, as the add-on would set it
     * @param (\Closure(mixed): mixed)|null $check given what staff typed, as JSON has it, before it is saved: answers it as
     *                             the add-on would set it, or throws an \InvalidArgumentException that says what is
     *                             wrong. Without one the shop reads it by the field's kind
     * @param bool         $column whether the add-on has a column of it in the exports (Registry::orderColumn(),
     *                             productColumn()), for who asks which fields there are
     * @param int          $longest the most characters of a Kind::Text
     * @param bool         $shared  whether other add-ons may read it (Registry::sharedFields()), such as to group customers
     *                              by it; not a list or a map. Since version 71
     */
    public function __construct(
        public ShopRecord $on,
        public string $name,
        public Kind $kind,
        public string $title,
        public array $of = [],
        public bool $shown = false,
        public bool $edited = false,
        public bool $themes = false,
        public ?string $filter = null,
        public ?string $help = null,
        public mixed $default = null,
        public ?\Closure $check = null,
        public bool $column = false,
        public int $longest = 2000,
        public bool $shared = false,
    ) {
        if (preg_match(Field::NAME, $name) !== 1) {
            throw new \LogicException(\sprintf('A field cannot be called "%s": it takes a lowercase letter, then letters, digits and underscores, up to 40.', $name));
        }
        if (\in_array($kind, [Kind::Order, Kind::Product, Kind::Customer], true)) {
            throw new \LogicException(\sprintf('The field "%s" names another record: keep an object that belongs to both.', $name));
        }
        if (trim($title) === '') {
            throw new \LogicException(\sprintf('The field "%s" has no title.', $name));
        }
        if (($kind === Kind::Choice) !== ($of !== [])) {
            throw new \LogicException(\sprintf('The field "%s": a choice names the texts to choose from, and no other kind does.', $name));
        }
        if ($filter !== null && ($on !== ShopRecord::Product || $kind === Kind::Map || $kind === Kind::Date || trim($filter) === '')) {
            throw new \LogicException(\sprintf('The field "%s" cannot be a filter: only a product\'s is, with a name, and not a date or a map.', $name));
        }
        if ($shared && \in_array($kind, [Kind::List, Kind::Map], true)) {
            throw new \LogicException(\sprintf('The field "%s" cannot be shared: a list or a map says nothing to other add-ons.', $name));
        }
        if ($longest < 1) {
            throw new \LogicException(\sprintf('The field "%s" takes no text at all.', $name));
        }
    }
}
