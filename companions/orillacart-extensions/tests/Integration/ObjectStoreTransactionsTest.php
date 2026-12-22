<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\WordPress\Extensions\AddOnTransactions;
use OrillaCart\Records\Domain\AddOnField;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Infrastructure\Doctrine\DoctrineObjectStore;
use OrillaCart\Tests\Integration\ShopDatabase;
use OrillaCartExtensions\Packages\Application\RolledBackTests;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Runs inside wp-env. PLAN 1173: the extensions' object store opened transactions of its own (an extension test's,
 * an increment's), which were not the shop's: inside an extension's test, which is rolled back, a transaction of the
 * shop's was the outermost one, and what waited for its commit (telling add-ons, deleting a file) was done for
 * work that was then undone. The store relies on Transactions::run(), the only opener.
 */
final class ObjectStoreTransactionsTest extends TestCase
{
    public function testWorkThatWaitsForACommitInsideAnExtensionsTestIsDroppedWithIt(): void
    {
        $transactions = ShopDatabase::transactions();
        $afterCommit = new \ReflectionProperty(DoctrineTransactions::class, 'afterCommit')->getValue($transactions);
        self::assertInstanceOf(AfterCommit::class, $afterCommit);
        $done = false;

        $answer = new RolledBackTests(new AddOnTransactions($transactions, $afterCommit))->forARun()(static function () use ($transactions, $afterCommit, &$done): TestResult {
            $transactions->run(static function () use ($afterCommit, &$done): void {
                $afterCommit->defer(static function () use (&$done): void {
                    $done = true;
                });
            });

            return new TestResult('waits', true, null, null, [], [], []);
        }, 'waits');

        self::assertTrue($answer->ok, (string) $answer->message);
        self::assertFalse($done, 'the test was rolled back: nothing waiting for its commit ran');
        self::assertFalse($transactions->isOpen());
    }

    /** PLAN 1184: an extension's fields deleted by a statement are let go of, not kept loaded to be found or saved again. */
    public function testFieldsForgottenByAStatementAreNotKeptLoaded(): void
    {
        $entities = ShopDatabase::entities();
        $transactions = ShopDatabase::transactions();
        $store = new DoctrineObjectStore($entities, new MockClock(), $transactions, new DoctrineLoadedEntities($entities));
        $customer = 987_650_001;

        try {
            $transactions->run(static fn() => $store->setField(RecordOwner::plugin('extensions', 'reread_test'), 'customer', $customer, 'tier', 'gold'));
            $loaded = $entities->getRepository(AddOnField::class)->findOneBy(['owner' => RecordOwner::plugin('extensions', 'reread_test')->key(), 'recordId' => $customer]);
            self::assertInstanceOf(AddOnField::class, $loaded);

            $transactions->run(static fn() => $store->forgetCustomer($customer));

            self::assertFalse($entities->contains($loaded), 'the deleted field is no longer held by the request');
            self::assertNull($store->fieldValue(RecordOwner::plugin('extensions', 'reread_test'), 'customer', $customer, 'tier'));
        } finally {
            $transactions->run(static fn() => $store->forgetOwner(RecordOwner::plugin('extensions', 'reread_test')));
        }
    }
}
