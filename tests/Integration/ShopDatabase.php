<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\DoctrineKeptClaims;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\Persistence\Transactions;
use PHPUnit\Framework\Assert;

/** The plugin's own transactions and entity manager, for a test that makes a class on them itself. */
final class ShopDatabase
{
    public static function transactions(): Transactions
    {
        $transactions = Plugin::booted()?->container()->get(Transactions::class);
        Assert::assertInstanceOf(Transactions::class, $transactions);

        return $transactions;
    }

    /** The entity manager the shop's transactions are begun on: only services are public. */
    public static function entities(): EntityManagerInterface
    {
        $entities = new \ReflectionProperty(DoctrineTransactions::class, 'entityManager')->getValue(self::transactions());
        Assert::assertInstanceOf(EntityManagerInterface::class, $entities);

        return $entities;
    }

    public static function keptClaims(): KeptClaims
    {
        return new DoctrineKeptClaims(self::entities(), self::transactions());
    }
}
