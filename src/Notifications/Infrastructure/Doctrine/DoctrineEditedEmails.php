<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\EditedEmails;

final readonly class DoctrineEditedEmails implements EditedEmails
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(string $name): ?EditedEmail
    {
        return $this->entityManager->find(EditedEmail::class, $name);
    }

    public function all(): array
    {
        /** @var list<EditedEmail> */
        return $this->entityManager->getRepository(EditedEmail::class)->findBy([], ['name' => 'ASC']);
    }

    public function save(EditedEmail $email): void
    {
        $this->entityManager->persist($email);
        $this->entityManager->flush();
    }

    public function remove(EditedEmail $email): void
    {
        $this->entityManager->remove($email);
        $this->entityManager->flush();
    }
}
