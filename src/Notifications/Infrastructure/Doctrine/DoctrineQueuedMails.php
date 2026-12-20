<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Notifications\Domain\QueuedMail;
use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineQueuedMails implements QueuedMails
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function keep(QueuedMail $mail): int
    {
        $this->entityManager->persist($mail);
        $this->entityManager->flush();

        return $mail->id();
    }

    public function find(int $id): ?QueuedMail
    {
        return $this->entityManager->find(QueuedMail::class, $id);
    }

    public function forget(int $id): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(QueuedMail::class, 'q')
            ->where('q.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
        $this->loaded->reread(QueuedMail::class);
    }

    public function forgetAbout(string $mark): int
    {
        $removed = $this->entityManager->createQueryBuilder()
            ->delete(QueuedMail::class, 'q')
            ->where('q.about = :mark')
            ->setParameter('mark', $mark)
            ->getQuery()
            ->execute();
        $this->loaded->reread(QueuedMail::class);

        return \is_int($removed) ? $removed : 0;
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $removed = $this->entityManager->createQueryBuilder()
            ->delete(QueuedMail::class, 'q')
            ->where('q.queuedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
        $this->loaded->reread(QueuedMail::class);

        return \is_int($removed) ? $removed : 0;
    }
}
