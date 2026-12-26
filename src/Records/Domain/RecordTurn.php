<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * The turn at an add-on's records of one kind: who looks for a record and makes it when there is none locks its row
 * until the record is saved, so the next to ask finds it (ObjectStore::takeTurn()). Rows are written with SQL; this
 * mapping makes the migrations create the table. One row a kind: the work behind it is a look and a save.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'addon_record_turns')]
class RecordTurn
{
    public function __construct(
        /** Whose, as RecordOwner::key() writes it. */
        #[ORM\Id]
        #[ORM\Column(length: RecordOwner::LONGEST)]
        private string $owner,
        #[ORM\Id]
        #[ORM\Column(length: 40)]
        private string $type,
    ) {}
}
