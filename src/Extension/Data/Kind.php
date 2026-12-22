<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What a field in the shop's store holds (Registry::store()). Each may also hold nothing: null. Since version 42.
 *
 * An amount in the shop's currency can be a Text ("12.50"), as everywhere in this API; one that is filtered or sorted by,
 * or names its currency, is a Money.
 */
enum Kind: string
{
    /** Up to 2000 characters, or as many as the field says. */
    case Text = 'text';
    /** A whole number or a decimal; one that is indexed is below 1 000 000 000 000 000, and compared by four decimals. */
    case Number = 'number';
    case Bool = 'bool';
    /** A moment: a DateTimeImmutable, kept to the second and given back in UTC. */
    case Date = 'date';
    /** A day without a time: '2026-12-24'. */
    case Day = 'day';
    /**
     * An amount with its currency: ['amount' => '12.50', 'currency' => 'EUR'], with a currency of null when
     * none was said. Filters and sorts go by the amount, whatever the currency, and a query compares it with an amount
     * alone: '12.50'.
     */
    case Money = 'money';
    /** One of the texts the field names. */
    case Choice = 'choice';
    /** A list of plain values, up to 64 KB as JSON. */
    case List = 'list';
    /** Plain values by name, up to 64 KB as JSON. No name begins with a $. */
    case Map = 'map';
    /** An order's number. The object belongs to it: it goes when the order is deleted, or its customer erased from it. */
    case Order = 'order';
    /** A product's id. The object belongs to it: it goes when the product is deleted. */
    case Product = 'product';
    /** A customer's id. The object belongs to them: it goes when they are erased. */
    case Customer = 'customer';
}
