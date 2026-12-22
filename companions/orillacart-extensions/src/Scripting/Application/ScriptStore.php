<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * Where prepared programs live (design 82): plain data, in a cache folder per site and build, or nowhere when there
 * is none. A program that is there is made ready from it; one that is not is compiled again by the caller and put.
 */
interface ScriptStore
{
    /** The site whose programs the store keeps: its id, part of every key. */
    public function site(): string;

    /**
     * The program kept under the key, as plain data, if the store has one it vouches for.
     *
     * @return array<mixed>|null
     */
    public function load(string $key): ?array;

    /**
     * Keeps the program under the key.
     *
     * @param array<mixed> $program
     */
    public function put(string $key, array $program): void;
}
