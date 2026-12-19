<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Invoicing\Domain\Invoice;
use OrillaCart\Invoicing\Domain\InvoiceCounter;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;

final readonly class DoctrineInvoiceRepository implements InvoiceRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function findByNumber(string $number): ?Invoice
    {
        return $this->entityManager->getRepository(Invoice::class)->findOneBy(['number' => $number]);
    }

    public function ofOrder(int $orderId): array
    {
        /** @var list<Invoice> */
        return $this->entityManager->getRepository(Invoice::class)->findBy(['orderId' => $orderId], ['id' => 'ASC']);
    }

    public function orderIdsNumbered(string $text, int $limit): array
    {
        $ids = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT i.orderId')
            ->from(Invoice::class, 'i')
            ->where('i.number LIKE :text')
            ->setParameter('text', '%' . addcslashes($text, '%_\\') . '%')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
    }

    public function lockedCounter(string $series): InvoiceCounter
    {
        // A new series starts at 1; two requests starting it together both find the one row then.
        $table = $this->entityManager->getClassMetadata(InvoiceCounter::class)->getTableName();
        $this->entityManager->getConnection()->executeStatement("INSERT IGNORE INTO {$table} (series, next) VALUES (?, 1)", [$series]);
        return LockedReads::find($this->entityManager, InvoiceCounter::class, $series)
            ?? throw new \LogicException("The invoice series {$series} was not made.");
    }

    public function save(Invoice $invoice): void
    {
        $this->entityManager->persist($invoice);
        $this->entityManager->flush();
    }

    public function saveCounter(InvoiceCounter $counter): void
    {
        $this->entityManager->persist($counter);
        $this->entityManager->flush();
    }
}
