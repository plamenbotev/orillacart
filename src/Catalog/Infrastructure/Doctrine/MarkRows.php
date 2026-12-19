<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Marks kept on a product or an order (MarkedProduct, MarkedOrder): a row of the subject's id and the mark, unique
 * together. The one writer of both (PLAN 1120): a mark is written in one statement, kept whole by the database, so
 * one written by another request meanwhile stays written. A flush would need a transaction, and its failure on
 * the duplicate would close the entity manager.
 */
final readonly class MarkRows
{
    /**
     * @param class-string $subject the entity marked
     * @param class-string $marks   the marks' entity
     * @param string       $field   the marks' field holding the subject's id
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $subject,
        private string $marks,
        private string $field,
    ) {}

    /** Whether the subject is there to be marked: marked once whoever marked it first. */
    public function mark(int $id, string $mark): bool
    {
        if ($this->entityManager->find($this->subject, $id) === null) {
            return false;
        }
        $metadata = $this->entityManager->getClassMetadata($this->marks);
        $this->entityManager->getConnection()->executeStatement(
            "INSERT INTO {$metadata->getTableName()} ({$metadata->getColumnName($this->field)}, mark) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = id",
            [$id, $mark],
        );

        return true;
    }

    public function unmark(int $id, string $mark): void
    {
        $this->entityManager->createQueryBuilder()->delete($this->marks, 'm')
            ->where("m.{$this->field} = :subject AND m.mark = :mark")
            ->setParameter('subject', $id)
            ->setParameter('mark', $mark)
            ->getQuery()
            ->execute();
    }

    public function isMarked(int $id, string $mark): bool
    {
        return $this->entityManager->getRepository($this->marks)->count([$this->field => $id, 'mark' => $mark]) > 0;
    }
}
