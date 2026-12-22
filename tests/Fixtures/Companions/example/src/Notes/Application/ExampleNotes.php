<?php

declare(strict_types=1);

namespace CompanionExample\Notes\Application;

use CompanionExample\Notes\Domain\ExampleNote;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\Transactions;

/** The example companion's service: it uses the core's database and transactions as the core's modules do. */
final readonly class ExampleNotes
{
    public function __construct(
        private EntityManagerInterface $entities,
        private Transactions $transactions,
    ) {}

    public function add(string $text): void
    {
        $this->transactions->run(function () use ($text): void {
            $this->entities->persist(new ExampleNote($text));
            $this->entities->flush();
        });
    }

    public function count(): int
    {
        return $this->entities->getRepository(ExampleNote::class)->count([]);
    }
}
