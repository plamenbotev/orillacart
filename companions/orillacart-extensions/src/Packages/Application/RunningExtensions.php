<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;

/**
 * The list of installed extensions, kept where every request reads it without asking the database (PLAN 1027), as
 * WordPress keeps the list of its active plugins: each start loads the compiled classes the list names, and they
 * register what they declare. An extension's row is read when something of it is used.
 *
 * A list that says an extension runs after it was switched off would keep it running, so a list is believed only
 * while it carries the current mark. Whoever saves or removes an extension changes the mark, when the change is
 * written and again when its transaction is kept; whoever reads the rows to make a list takes the mark first and
 * keeps the list under the mark taken. A list made from rows read before a change therefore carries an old mark
 * and is not believed.
 */
interface RunningExtensions
{
    /** @return list<ListedExtension>|null null where no list is kept, or the one kept is not to be believed */
    public function listed(): ?array;

    /** The current mark: taken before the rows are read. */
    public function mark(): string;

    /**
     * @param string                $mark    the mark taken before the rows were read
     * @param list<ListedExtension> $entries
     */
    public function keep(string $mark, array $entries): void;

    /** An extension was saved or removed: no list made before now is believed. */
    public function changed(): void;
}
