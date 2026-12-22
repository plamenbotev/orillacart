<?php

declare(strict_types=1);

namespace CompanionExample\Notes\Domain;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'companion_example_notes')]
class ExampleNote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'string', length: 100)]
        public string $text,
    ) {}
}
