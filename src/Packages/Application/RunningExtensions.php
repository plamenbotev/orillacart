<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/**
 * Whether any extension is enabled, known without reading the extensions (PLAN 1026): every request asks, and on
 * most shops the answer is that none is, which should cost neither the database layer nor the scripts' runtime.
 *
 * The note is one of three: an extension runs, none does, or nothing is known; only "none" spares the reading, so
 * it is the one written with care. It is written only where nothing was known and the extensions were just read
 * outside a transaction; saving an enabled extension writes "one runs" over it, and any other save forgets the
 * note, so the next request reads the extensions again. A reader that found none and a save that enables one at
 * the same moment therefore end at "one runs" or at nothing known, never at "none".
 */
interface RunningExtensions
{
    /** True only when it is known that no extension is enabled. */
    public function none(): bool;

    /** An enabled extension was saved. */
    public function running(): void;

    /** An extension was saved as something else, or removed: nothing is known until the extensions are read. */
    public function changed(): void;

    /** The extensions were read and none is enabled: kept only where nothing was known. */
    public function noneFound(): void;
}
