<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What a field in the shop's store holds (Registry::store()). Each may also hold nothing: null. Since version 42.
 *
 * An amount of money is a Text ("12.50") with its currency in a Text beside it, as everywhere in this API.
 */
enum Kind: string
{
    /** Up to 2000 characters. */
    case Text = 'text';
    /** A whole number or a decimal, below 1 000 000 000 000 000; filters and sorts go by four decimals. */
    case Number = 'number';
    case Bool = 'bool';
    /** A moment: a DateTimeImmutable, kept to the second and given back in UTC. */
    case Date = 'date';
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
