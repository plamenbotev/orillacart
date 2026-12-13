<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Privacy\HeldEmail;

/**
 * Deletes the rows of an entity's table that hold a person's email in one of the columns: the address whole, in
 * any case and form (HeldEmail). The database chooses the rows worth reading, the text read decides, so
 * `ann@x.com` erased leaves what was kept of `joann@x.com`.
 */
final class RowsHoldingEmail
{
    /**
     * @param class-string $entity
     * @param list<string> $columns
     */
    public static function forget(EntityManagerInterface $entityManager, string $entity, array $columns, string $email): void
    {
        if (trim($email) === '') {
            return;
        }
        $connection = $entityManager->getConnection();
        $table = $entityManager->getClassMetadata($entity)->getTableName();
        $all = 'LOWER(CONCAT_WS(\' \', ' . implode(', ', array_map(static fn(string $column): string => 'CAST(' . $column . ' AS CHAR)', $columns)) . '))';
        $likes = HeldEmail::likes($email);
        $ids = [];
        $rows = $connection->iterateAssociative(
            'SELECT id, ' . implode(', ', $columns) . ' FROM ' . $table . ($likes === [] ? '' : ' WHERE ' . implode(' AND ', array_fill(0, \count($likes), $all . ' LIKE ?'))),
            $likes,
        );
        foreach ($rows as $row) {
            $id = $row['id'];
            unset($row['id']);
            if (HeldEmail::in(implode("\n", array_filter($row, \is_string(...))), $email)) {
                $ids[] = is_numeric($id) ? (int) $id : 0;
            }
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $connection->executeStatement('DELETE FROM ' . $table . ' WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
        }
    }
}
